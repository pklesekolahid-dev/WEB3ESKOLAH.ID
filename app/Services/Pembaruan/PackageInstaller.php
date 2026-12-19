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
 * Uploaded files and .env are never touched. Database migrations run afterwards,
 * from the new code (see PembaruanController::selesai).
 */
class PackageInstaller
{
    private const KEEP_RELEASES = 2;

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

    public function install(Release $release): void
    {
        $lock = fopen($this->home.'/update.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Pembaruan lain sedang berjalan. Coba lagi beberapa menit lagi.');
        }

        try {
            @set_time_limit(0);
            $package = $this->download($release);
            $target = $this->extract($package, $release->version);
            $this->syncPublic($target.'/public');
            $this->activate($target);
            $this->prune($target);
        } finally {
            File::deleteDirectory($this->home.'/tmp');
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function download(Release $release): string
    {
        File::ensureDirectoryExists($this->home.'/tmp');
        $package = $this->home.'/tmp/package.zip';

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
            throw new RuntimeException('Paket rusak atau tidak cocok dengan checksum. Pembaruan dibatalkan.');
        }

        return $package;
    }

    private function extract(string $package, string $version): string
    {
        $zip = new ZipArchive;
        if ($zip->open($package) !== true) {
            throw new RuntimeException('Paket pembaruan tidak bisa dibuka.');
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if ($name === '' || str_starts_with($name, '/') || str_contains($name, '\\')
                || str_contains($name, ':') || in_array('..', explode('/', $name), true)) {
                $zip->close();
                throw new RuntimeException('Paket berisi path yang tidak aman. Pembaruan dibatalkan.');
            }
        }

        $releases = $this->home.'/releases';
        $staging = $releases.'/'.$version.'.incoming';
        File::deleteDirectory($staging);
        File::ensureDirectoryExists($staging);
        $ok = $zip->extractTo($staging);
        $zip->close();

        if (! $ok || ! is_file($staging.'/artisan') || ! is_file($staging.'/vendor/autoload.php')) {
            File::deleteDirectory($staging);
            throw new RuntimeException('Isi paket pembaruan tidak lengkap.');
        }
        File::ensureDirectoryExists($staging.'/bootstrap/cache');

        $target = $releases.'/'.$version;
        if (realpath($target) === realpath($this->activeRelease())) {
            $target .= '-'.date('YmdHis'); // Reinstalling the live version: never overwrite it in place.
        }
        File::deleteDirectory($target);
        if (! rename($staging, $target)) {
            throw new RuntimeException('Gagal memindahkan rilis baru.');
        }

        return $target;
    }

    /** Copy web assets into the web root. index.php stays the bridge written by the installer. */
    private function syncPublic(string $source): void
    {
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
    }

    private function activate(string $target): void
    {
        $temp = $this->home.'/active.php.tmp';
        File::put($temp, "<?php\n\nreturn ".var_export($target, true).";\n");
        if (! rename($temp, $this->home.'/active.php')) {
            throw new RuntimeException('Gagal mengaktifkan rilis baru.');
        }
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($this->home.'/active.php', true);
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
