<?php

namespace App\Services\Pembaruan;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

/**
 * Installs a release package into the layout created by install.php:
 *
 *   <home>/.env, <home>/storage            shared between releases
 *   <home>/releases/<version>/              application code from the package
 *   <home>/active.php                       returns the live release folder
 *   <docroot>/                              web root: index.php bridge, assets, uploads
 *
 * The work is split into short steps (prepare, extract slices, publish, activate) so a
 * slow shared host never has to finish it inside one web request. Uploaded files and
 * .env are never touched. Database migrations run afterwards, from the new code.
 */
class PackageInstaller
{
    private const KEEP_RELEASES = 2;

    private const SLICE_SECONDS = 8;

    public function __construct(private string $home, private string $docroot) {}

    public static function forThisSite(): ?self
    {
        $home = config('esekolah.home');

        return $home && is_file($home.'/active.php') ? new self($home, public_path()) : null;
    }

    public function activeRelease(): string
    {
        return require $this->home.'/active.php';
    }

    /** Runs every step in one go (tests, or hosts without request limits). */
    public function install(Release $release): void
    {
        $this->prepare($release);
        $offset = 0;
        do {
            $step = $this->extract($offset, PHP_INT_MAX);
            $offset = $step['offset'];
        } while (! $step['done']);
        $this->publish();
        $this->activate();
    }

    /** Step 1: download the package and check it against the published checksum. */
    public function prepare(Release $release): void
    {
        $this->withLock(function () use ($release) {
            File::deleteDirectory($this->tmp());
            File::ensureDirectoryExists($this->tmp());
            $package = $this->tmp().'/package.zip';

            $response = Http::withHeaders(['User-Agent' => 'esekolah-web3-updater'])
                ->timeout(600)->sink($package)->get($release->packageUrl);
            if (! $response->successful()) {
                throw new RuntimeException('Gagal mengunduh paket pembaruan (HTTP '.$response->status().').');
            }
            if (! is_file($package) || filesize($package) === 0) {
                File::put($package, $response->body());
            }

            $checksum = Http::withHeaders(['User-Agent' => 'esekolah-web3-updater'])
                ->timeout(30)->get($release->checksumUrl);
            $expected = strtolower(strtok(trim($checksum->body()), " \t\n") ?: '');
            if (! $checksum->successful() || ! preg_match('/^[0-9a-f]{64}$/', $expected)) {
                throw new RuntimeException('Checksum paket tidak bisa dibaca.');
            }
            if (! hash_equals($expected, hash_file('sha256', $package))) {
                File::deleteDirectory($this->tmp());
                throw new RuntimeException('Paket rusak atau tidak cocok dengan checksum. Pembaruan dibatalkan.');
            }

            File::put($this->tmp().'/version', $release->version);
        });
    }

    /**
     * Step 2: extract part of the package. Repeat with the returned offset until done.
     *
     * @return array{done: bool, offset: int, total: int}
     */
    public function extract(int $offset, int $seconds = self::SLICE_SECONDS): array
    {
        return $this->withLock(function () use ($offset, $seconds) {
            $zip = new ZipArchive;
            if ($zip->open($this->tmp().'/package.zip') !== true) {
                throw new RuntimeException('Paket pembaruan tidak bisa dibuka. Ulangi dari awal.');
            }
            $total = $zip->numFiles;
            $staging = $this->staging();

            if ($offset === 0) {
                for ($i = 0; $i < $total; $i++) {
                    $name = (string) $zip->getNameIndex($i);
                    if ($name === '' || str_starts_with($name, '/') || str_contains($name, '\\')
                        || str_contains($name, ':') || in_array('..', explode('/', $name), true)) {
                        $zip->close();
                        throw new RuntimeException('Paket berisi path yang tidak aman. Pembaruan dibatalkan.');
                    }
                }
                File::deleteDirectory($staging);
                File::ensureDirectoryExists($staging);
            }

            $started = microtime(true);
            while ($offset < $total && microtime(true) - $started < $seconds) {
                $batch = [];
                for ($i = $offset; $i < min($offset + 200, $total); $i++) {
                    $batch[] = (string) $zip->getNameIndex($i);
                }
                if (! $zip->extractTo($staging, $batch)) {
                    $zip->close();
                    throw new RuntimeException('Gagal mengekstrak paket. Periksa sisa kuota hosting.');
                }
                $offset += count($batch);
            }
            $zip->close();

            $done = $offset >= $total;
            if ($done && (! is_file($staging.'/artisan') || ! is_file($staging.'/vendor/autoload.php'))) {
                File::deleteDirectory($staging);
                throw new RuntimeException('Isi paket pembaruan tidak lengkap.');
            }

            return ['done' => $done, 'offset' => $offset, 'total' => $total];
        });
    }

    /** Step 3: copy web assets into the web root. index.php stays the installer's bridge. */
    public function publish(): void
    {
        $this->withLock(function () {
            $source = $this->staging().'/public';
            if (! is_dir($source)) {
                return;
            }
            foreach (File::allFiles($source, true) as $file) {
                $relative = str_replace('\\', '/', $file->getRelativePathname());
                if ($relative === 'index.php') {
                    continue;
                }
                $destination = $this->docroot.'/'.$relative;
                File::ensureDirectoryExists(dirname($destination));
                File::copy($file->getPathname(), $destination);
            }
        });
    }

    /** Step 4: move the new release into place and point active.php at it. */
    public function activate(): string
    {
        return $this->withLock(function () {
            $staging = $this->staging();
            if (! is_file($staging.'/artisan')) {
                throw new RuntimeException('Rilis baru belum diekstrak. Ulangi dari awal.');
            }
            File::ensureDirectoryExists($staging.'/bootstrap/cache');

            $target = $this->home.'/releases/'.$this->version();
            if (realpath($target) === realpath($this->activeRelease())) {
                $target .= '-'.date('YmdHis'); // Reinstalling the live version: never overwrite it in place.
            }
            File::deleteDirectory($target);
            if (! rename($staging, $target)) {
                throw new RuntimeException('Gagal memindahkan rilis baru.');
            }

            $temp = $this->home.'/active.php.tmp';
            File::put($temp, "<?php\n\nreturn ".var_export($target, true).";\n");
            if (! rename($temp, $this->home.'/active.php')) {
                throw new RuntimeException('Gagal mengaktifkan rilis baru.');
            }
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($this->home.'/active.php', true);
            }

            $this->prune($target);
            File::deleteDirectory($this->tmp());

            return $target;
        });
    }

    private function version(): string
    {
        $version = trim((string) @file_get_contents($this->tmp().'/version'));
        if (! preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.\-]+)?$/', $version)) {
            throw new RuntimeException('Data pembaruan tidak ditemukan. Ulangi dari awal.');
        }

        return $version;
    }

    private function tmp(): string
    {
        return $this->home.'/tmp';
    }

    private function staging(): string
    {
        return $this->home.'/releases/'.$this->version().'.incoming';
    }

    private function withLock(callable $work): mixed
    {
        @set_time_limit(0);
        $lock = fopen($this->home.'/update.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Pembaruan lain sedang berjalan. Coba lagi beberapa menit lagi.');
        }
        try {
            return $work();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function prune(string $live): void
    {
        $releases = collect(File::directories($this->home.'/releases'))
            ->reject(fn ($dir) => str_ends_with($dir, '.incoming'))
            ->sortByDesc(fn ($dir) => filemtime($dir))
            ->values();

        foreach ($releases->slice(self::KEEP_RELEASES) as $old) {
            if (realpath($old) !== realpath($live)) {
                File::deleteDirectory($old);
            }
        }
    }
}
