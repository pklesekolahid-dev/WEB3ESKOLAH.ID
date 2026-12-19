<?php
/**
 * Installer ESEKOLAH Web3.
 *
 * Upload this file to the web root (for example public_html), open /install.php,
 * fill in the database and admin account, and press Install. It downloads the
 * latest release from GitHub, keeps the application code, .env and storage outside
 * the web root, creates the tables and the admin account, then deletes itself.
 */

declare(strict_types=1);

const ESEKOLAH_REPOSITORY = 'pklesekolahid-dev/WEB3ESKOLAH.ID';
const ESEKOLAH_PACKAGE = '/^esekolah-web3-[0-9A-Za-z.\-]+\.zip$/';
const MIN_PHP = '8.2.0';
const REQUIRED_EXTENSIONS = ['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'mbstring', 'openssl', 'pdo_mysql', 'tokenizer', 'xml', 'zip'];

ini_set('display_errors', '0');
error_reporting(E_ALL);

$docroot = __DIR__;
$home = installer_home($docroot);

if (is_file($docroot.'/esekolah-config.php') && is_file($home.'/installed.flag')) {
    render_page('<h1>Website sudah terpasang</h1><p>Hapus file <code>install.php</code> dari hosting. Untuk masuk ke admin, buka <a href="panel-login">halaman login</a>.</p>');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    @set_time_limit(0);
    try {
        $input = read_input();
        $result = match ($_POST['step'] ?? '') {
            'check' => step_check($input, $docroot, $home),
            'download' => step_download($home),
            'extract' => step_extract($home, max(0, (int) ($_POST['offset'] ?? 0))),
            'publish' => step_publish($home, $docroot),
            'configure' => step_configure($input, $home, $docroot),
            'migrate' => step_migrate($home, $docroot),
            'seed' => step_seed($input, $home, $docroot),
            'admin' => step_admin($input, $home, $docroot),
            default => throw new RuntimeException('Langkah tidak dikenal.'),
        };
        echo json_encode(['ok' => true] + $result);
    } catch (Throwable $e) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

render_page(form_html());

// ---------------------------------------------------------------- steps

function step_check(array $in, string $docroot, string $home): array
{
    $problems = [];
    if (version_compare(PHP_VERSION, MIN_PHP, '<')) {
        $problems[] = 'PHP minimal '.MIN_PHP.' (sekarang '.PHP_VERSION.'). Ganti versi PHP di cPanel → Select PHP Version.';
    }
    $missing = array_values(array_filter(REQUIRED_EXTENSIONS, fn ($ext) => ! extension_loaded($ext)));
    if ($missing) {
        $problems[] = 'Ekstensi PHP belum aktif: '.implode(', ', $missing).'.';
    }
    if (! is_writable($docroot)) {
        $problems[] = 'Folder website tidak bisa ditulisi.';
    }
    if (! is_dir($home) && ! is_writable(dirname($home))) {
        $problems[] = 'Folder untuk menyimpan aplikasi tidak bisa dibuat: '.$home;
    }
    if (! filter_var($in['admin_email'], FILTER_VALIDATE_EMAIL)) {
        $problems[] = 'Email admin tidak valid.';
    }
    if (strlen($in['admin_password']) < 8) {
        $problems[] = 'Password admin minimal 8 karakter.';
    }
    if ($problems) {
        throw new RuntimeException(implode("\n", $problems));
    }

    $pdo = connect_database($in);
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    // Tables left by an earlier attempt of this installer that stopped halfway may be resumed.
    $resuming = $tables && in_array('migrations', $tables, true)
        && is_file($docroot.'/esekolah-config.php') && ! is_file($home.'/installed.flag');
    if ($tables && ! $resuming) {
        throw new RuntimeException('Database "'.$in['db_name'].'" sudah berisi '.count($tables).' tabel. Gunakan database yang masih kosong.');
    }

    return ['message' => $resuming ? 'Melanjutkan instalasi sebelumnya.' : 'Server dan database siap.'];
}

function step_download(string $home): array
{
    $release = latest_release();
    ensure_dir($home.'/tmp');
    $package = $home.'/tmp/package.zip';
    http_download($release['package'], $package);

    $expected = strtolower(strtok(trim(http_get($release['checksum'])), " \t\n") ?: '');
    if (! preg_match('/^[0-9a-f]{64}$/', $expected) || ! hash_equals($expected, hash_file('sha256', $package))) {
        throw new RuntimeException('Paket yang diunduh rusak (checksum tidak cocok). Coba lagi.');
    }
    file_put_contents($home.'/tmp/version', $release['version']);

    return ['message' => 'Versi '.$release['version'].' berhasil diunduh.', 'version' => $release['version']];
}

/**
 * Extracts in slices of about ten seconds so hosts with a short max_execution_time
 * still finish; the page repeats this step with the returned offset until done.
 */
function step_extract(string $home, int $offset): array
{
    $version = trim((string) @file_get_contents($home.'/tmp/version'));
    $package = $home.'/tmp/package.zip';
    if ($version === '' || ! is_file($package)) {
        throw new RuntimeException('Paket belum diunduh.');
    }

    $zip = new ZipArchive();
    if ($zip->open($package) !== true) {
        throw new RuntimeException('Paket tidak bisa dibuka.');
    }
    $target = $home.'/releases/'.$version;
    $total = $zip->numFiles;

    if ($offset === 0) {
        for ($i = 0; $i < $total; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if ($name === '' || $name[0] === '/' || str_contains($name, '\\') || str_contains($name, ':')
                || in_array('..', explode('/', $name), true)) {
                $zip->close();
                throw new RuntimeException('Paket berisi path yang tidak aman.');
            }
        }
        remove_dir($target);
        ensure_dir($target);
    }

    $started = microtime(true);
    while ($offset < $total && microtime(true) - $started < 10) {
        $batch = [];
        for ($i = $offset; $i < min($offset + 200, $total); $i++) {
            $batch[] = (string) $zip->getNameIndex($i);
        }
        if (! $zip->extractTo($target, $batch)) {
            $zip->close();
            throw new RuntimeException('Gagal mengekstrak paket. Periksa sisa kuota hosting.');
        }
        $offset += count($batch);
    }
    $zip->close();

    if ($offset < $total) {
        return ['done' => false, 'offset' => $offset, 'message' => 'Memasang file '.$offset.' dari '.$total.'…'];
    }
    if (! is_file($target.'/artisan') || ! is_file($target.'/vendor/autoload.php')) {
        throw new RuntimeException('Isi paket tidak lengkap.');
    }
    ensure_dir($target.'/bootstrap/cache');

    return ['done' => true, 'message' => 'File aplikasi terpasang.'];
}

/** Web assets go to the web root; index.php is replaced by the bridge in the next step. */
function step_publish(string $home, string $docroot): array
{
    $version = trim((string) @file_get_contents($home.'/tmp/version'));
    $source = $home.'/releases/'.$version.'/public';
    if ($version === '' || ! is_dir($source)) {
        throw new RuntimeException('File aplikasi belum dipasang.');
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1));
        if ($relative === 'index.php') {
            continue;
        }
        ensure_dir(dirname($docroot.'/'.$relative));
        copy($file->getPathname(), $docroot.'/'.$relative);
    }

    return ['message' => 'Aset website disalin.'];
}

function step_configure(array $in, string $home, string $docroot): array
{
    $version = trim((string) @file_get_contents($home.'/tmp/version'));
    $release = $home.'/releases/'.$version;
    if ($version === '' || ! is_dir($release)) {
        throw new RuntimeException('File aplikasi belum dipasang.');
    }

    foreach (['app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $dir) {
        ensure_dir($home.'/storage/'.$dir);
    }

    $scheme = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $env = [
        'APP_NAME' => $in['site_name'],
        'APP_ENV' => 'production',
        'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
        'APP_DEBUG' => 'false',
        'APP_URL' => $scheme.'://'.($_SERVER['HTTP_HOST'] ?? 'localhost').$path,
        'APP_LOCALE' => 'id',
        'APP_FALLBACK_LOCALE' => 'en',
        'LOG_CHANNEL' => 'single',
        'LOG_LEVEL' => 'error',
        'DB_CONNECTION' => 'mysql',
        'DB_HOST' => $in['db_host'],
        'DB_PORT' => $in['db_port'],
        'DB_DATABASE' => $in['db_name'],
        'DB_USERNAME' => $in['db_user'],
        'DB_PASSWORD' => $in['db_password'],
        'SESSION_DRIVER' => 'database',
        'SESSION_LIFETIME' => '120',
        'CACHE_STORE' => 'database',
        'QUEUE_CONNECTION' => 'sync',
        'FILESYSTEM_DISK' => 'local',
        'MAIL_MAILER' => 'log',
        'ESEKOLAH_HOME' => $home,
    ];
    $lines = array_map(fn ($key, $value) => $key.'='.env_value((string) $value), array_keys($env), $env);
    write_file($home.'/.env', implode("\n", $lines)."\n", 0600);
    write_file($home.'/active.php', "<?php\n\nreturn ".var_export($release, true).";\n", 0644);
    write_file($docroot.'/esekolah-config.php', "<?php\n\nreturn ['home' => ".var_export($home, true)."];\n", 0644);

    // A host's default index.html would be served before index.php.
    if (is_file($docroot.'/index.html')) {
        rename($docroot.'/index.html', $docroot.'/index.html.bak');
    }
    write_file($docroot.'/index.php', bridge_index(), 0644);

    return ['message' => 'Konfigurasi tersimpan.'];
}

/**
 * Runs pending migrations a few at a time: some shared hosts are slow at creating
 * tables and cut off a long request. The page repeats this step until done.
 */
function step_migrate(string $home, string $docroot): array
{
    $app = boot_laravel($home, $docroot);
    $migrator = $app->make('migrator');
    $repository = $migrator->getRepository();
    if (! $repository->repositoryExists()) {
        $repository->createRepository();
    }
    $files = $migrator->getMigrationFiles([$app->databasePath('migrations')]);
    $pending = array_values(array_diff(array_keys($files), $repository->getRan()));

    $started = microtime(true);
    $ran = 0;
    foreach ($pending as $name) {
        if ($ran > 0 && microtime(true) - $started > 8) {
            break;
        }
        try {
            $migrator->runPending([$files[$name]], []);
        } catch (Illuminate\Database\QueryException $e) {
            // A request cut off mid-migration can leave its table created but not recorded.
            // MySQL DDL is not transactional, so on resume record that table creation as done.
            if (($e->errorInfo[0] ?? '') !== '42S01' || ! str_contains($name, '_create_')) {
                throw new RuntimeException('Gagal membuat tabel ('.$name.'): '.$e->getMessage());
            }
            $repository->log($name, $repository->getNextBatchNumber());
        } catch (Throwable $e) {
            throw new RuntimeException('Gagal membuat tabel ('.$name.'): '.$e->getMessage());
        }
        $ran++;
    }

    $total = count($files);
    $left = count($pending) - $ran;
    if ($left > 0) {
        return ['done' => false, 'offset' => $total - $left, 'message' => 'Membuat tabel '.($total - $left).' dari '.$total.'…'];
    }

    return ['done' => true, 'message' => 'Semua tabel dibuat.'];
}

function step_seed(array $in, string $home, string $docroot): array
{
    if (! $in['demo']) {
        return ['message' => 'Data demo dilewati.'];
    }
    // Web3DemoSeeder refuses to run in production unless asked explicitly (fresh database only).
    putenv('ESEKOLAH_ALLOW_DEMO=1');
    $_ENV['ESEKOLAH_ALLOW_DEMO'] = $_SERVER['ESEKOLAH_ALLOW_DEMO'] = '1';

    $app = boot_laravel($home, $docroot);
    $output = new Symfony\Component\Console\Output\BufferedOutput();
    $code = $app->make(Illuminate\Contracts\Console\Kernel::class)
        ->call('db:seed', ['--class' => 'Web3DemoSeeder', '--force' => true], $output);
    if ($code !== 0) {
        throw new RuntimeException("Gagal mengisi data demo:\n".trim($output->fetch()));
    }

    return ['message' => 'Data demo terisi.'];
}

function step_admin(array $in, string $home, string $docroot): array
{
    boot_laravel($home, $docroot);

    App\Models\User::query()->updateOrCreate(['email' => $in['admin_email']], [
        'name' => $in['admin_name'],
        'password' => Illuminate\Support\Facades\Hash::make($in['admin_password']),
        'email_verified_at' => now(),
    ]);

    write_file($home.'/installed.flag', date('c')."\n", 0644);
    remove_dir($home.'/tmp');
    $removed = @unlink(__FILE__);

    return [
        'message' => 'Instalasi selesai.',
        'login' => 'panel-login',
        'removed' => $removed,
    ];
}

// ---------------------------------------------------------------- helpers

function installer_home(string $docroot): string
{
    $parent = dirname($docroot);
    $slug = preg_replace('/[^A-Za-z0-9_.-]/', '-', basename($docroot));
    if (is_dir($parent.'/esekolah-'.$slug) || is_writable($parent)) {
        return $parent.'/esekolah-'.$slug;
    }
    // Fallback when the parent folder is not writable: a private folder in the web root.
    $home = $docroot.'/.esekolah';
    ensure_dir($home);
    write_file($home.'/.htaccess', "Require all denied\nDeny from all\n", 0644);

    return $home;
}

function read_input(): array
{
    $get = fn (string $key, string $default = '') => trim((string) ($_POST[$key] ?? $default));

    return [
        'site_name' => $get('site_name', 'Website Sekolah') ?: 'Website Sekolah',
        'db_host' => $get('db_host', 'localhost') ?: 'localhost',
        'db_port' => (string) (int) ($get('db_port', '3306') ?: '3306'),
        'db_name' => $get('db_name'),
        'db_user' => $get('db_user'),
        'db_password' => (string) ($_POST['db_password'] ?? ''),
        'admin_name' => $get('admin_name', 'Administrator') ?: 'Administrator',
        'admin_email' => $get('admin_email'),
        'admin_password' => (string) ($_POST['admin_password'] ?? ''),
        'demo' => ($_POST['demo'] ?? '') === '1',
    ];
}

function connect_database(array $in): PDO
{
    if ($in['db_name'] === '' || $in['db_user'] === '') {
        throw new RuntimeException('Nama database dan username wajib diisi.');
    }
    try {
        return new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $in['db_host'], $in['db_port'], $in['db_name']),
            $in['db_user'], $in['db_password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10],
        );
    } catch (PDOException $e) {
        throw new RuntimeException('Tidak bisa terhubung ke database. Periksa nama database, username, password, dan pastikan user sudah ditambahkan ke database dengan ALL PRIVILEGES.');
    }
}

function latest_release(): array
{
    $api = getenv('ESEKOLAH_RELEASE_API') ?: 'https://api.github.com/repos/'.ESEKOLAH_REPOSITORY.'/releases/latest';
    $data = json_decode(http_get($api, ['Accept: application/vnd.github+json']), true);
    $version = ltrim((string) ($data['tag_name'] ?? ''), 'vV');
    $assets = [];
    foreach ($data['assets'] ?? [] as $asset) {
        $assets[$asset['name']] = $asset['browser_download_url'];
    }
    $package = null;
    foreach (array_keys($assets) as $name) {
        if (preg_match(ESEKOLAH_PACKAGE, $name)) {
            $package = $name;
        }
    }
    if (! preg_match('/^\d+\.\d+\.\d+/', $version) || ! $package || ! isset($assets[$package.'.sha256'])) {
        throw new RuntimeException('Belum ada rilis yang bisa dipasang di GitHub.');
    }

    return ['version' => $version, 'package' => $assets[$package], 'checksum' => $assets[$package.'.sha256']];
}

function curl_handle(string $url, array $headers = [])
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_TIMEOUT => 600,
        CURLOPT_USERAGENT => 'esekolah-web3-installer',
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
    ]);

    return $ch;
}

function http_get(string $url, array $headers = []): string
{
    $ch = curl_handle($url, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    if ($body === false || $status >= 400) {
        throw new RuntimeException('Gagal menghubungi GitHub'.($status ? ' (HTTP '.$status.')' : ': '.$error).'.');
    }

    return (string) $body;
}

function http_download(string $url, string $destination): void
{
    @set_time_limit(0);
    $handle = fopen($destination, 'wb');
    $ch = curl_handle($url);
    curl_setopt($ch, CURLOPT_FILE, $handle);
    $ok = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    fclose($handle);
    if (! $ok || $status >= 400) {
        @unlink($destination);
        throw new RuntimeException('Gagal mengunduh paket'.($status ? ' (HTTP '.$status.')' : '').'.');
    }
}

function boot_laravel(string $home, string $docroot)
{
    $release = require $home.'/active.php';
    require $release.'/vendor/autoload.php';
    $app = require $release.'/bootstrap/app.php';
    $app->usePublicPath($docroot);
    $app->useStoragePath($home.'/storage');
    $app->useEnvironmentPath($home);
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    return $app;
}

function bridge_index(): string
{
    return <<<'PHP'
<?php
// Written by the ESEKOLAH installer. Application code lives outside the web root.

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$esekolah = require __DIR__.'/esekolah-config.php';
$home = $esekolah['home'];

if (file_exists($maintenance = $home.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

$release = require $home.'/active.php';
require $release.'/vendor/autoload.php';

$app = require $release.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);
$app->useStoragePath($home.'/storage');
$app->useEnvironmentPath($home);

$app->handleRequest(Request::capture());

PHP;
}

function env_value(string $value): string
{
    if ($value !== '' && preg_match('/^[A-Za-z0-9_.:\/@+=-]+$/', $value)) {
        return $value;
    }

    return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
}

function ensure_dir(string $dir): void
{
    if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
        throw new RuntimeException('Gagal membuat folder '.$dir);
    }
}

function write_file(string $path, string $contents, int $mode): void
{
    ensure_dir(dirname($path));
    $temp = $path.'.tmp-'.bin2hex(random_bytes(4));
    if (file_put_contents($temp, $contents) === false) {
        throw new RuntimeException('Gagal menulis '.basename($path));
    }
    @chmod($temp, $mode);
    if (! rename($temp, $path)) {
        @unlink($temp);
        throw new RuntimeException('Gagal menyimpan '.basename($path));
    }
}

function remove_dir(string $dir): void
{
    if (! is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($items as $item) {
        $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}

// ---------------------------------------------------------------- page

function render_page(string $body): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    echo <<<HTML
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instal Website Sekolah</title>
<style>
  body{margin:0;background:#f3f4f6;font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;color:#111827}
  main{max-width:560px;margin:40px auto;padding:0 16px}
  .card{background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:24px;margin-bottom:16px}
  h1{font-size:22px;margin:0 0 4px} h2{font-size:15px;margin:0 0 12px;color:#374151}
  p{color:#4b5563} label{display:block;font-weight:600;font-size:13px;margin:12px 0 4px}
  input[type=text],input[type=password],input[type=email],input[type=number]{width:100%;box-sizing:border-box;padding:9px 11px;border:1px solid #d1d5db;border-radius:8px;font:inherit}
  .row{display:grid;grid-template-columns:2fr 1fr;gap:12px}
  .hint{font-size:12px;color:#6b7280;margin-top:4px}
  button{background:#059669;color:#fff;border:0;border-radius:8px;padding:11px 18px;font:600 15px system-ui;cursor:pointer;width:100%}
  button:disabled{opacity:.6;cursor:wait}
  ol{padding-left:20px;margin:0} li{margin:6px 0;color:#6b7280} li.run{color:#111827;font-weight:600} li.done{color:#059669} li.fail{color:#dc2626}
  .error{white-space:pre-line;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:8px;padding:10px 12px;margin-top:12px}
  .ok{background:#ecfdf5;border:1px solid #a7f3d0;color:#047857;border-radius:8px;padding:12px}
  code{background:#f3f4f6;padding:1px 5px;border-radius:4px}
</style>
</head>
<body><main>{$body}</main></body>
</html>
HTML;
}

function form_html(): string
{
    return <<<'HTML'
<div class="card">
  <h1>Instal Website Sekolah</h1>
  <p>Isi data di bawah, lalu klik <b>Instal</b>. Aplikasi akan diunduh otomatis dari GitHub.</p>
</div>
<form id="installer">
  <div class="card">
    <h2>Website</h2>
    <label for="site_name">Nama website</label>
    <input type="text" id="site_name" name="site_name" value="Website Sekolah" required>
    <label><input type="checkbox" name="demo" value="1" checked> Isi dengan data demo</label>
  </div>
  <div class="card">
    <h2>Database</h2>
    <p class="hint">Buat dulu di cPanel → MySQL® Databases: database baru, user baru, lalu tambahkan user ke database dengan ALL PRIVILEGES.</p>
    <div class="row">
      <div><label for="db_host">Host</label><input type="text" id="db_host" name="db_host" value="localhost" required></div>
      <div><label for="db_port">Port</label><input type="number" id="db_port" name="db_port" value="3306" required></div>
    </div>
    <label for="db_name">Nama database</label>
    <input type="text" id="db_name" name="db_name" placeholder="contoh: user_sekolah" required>
    <label for="db_user">Username database</label>
    <input type="text" id="db_user" name="db_user" required>
    <label for="db_password">Password database</label>
    <input type="password" id="db_password" name="db_password" autocomplete="new-password">
  </div>
  <div class="card">
    <h2>Akun admin</h2>
    <label for="admin_name">Nama</label>
    <input type="text" id="admin_name" name="admin_name" value="Administrator" required>
    <label for="admin_email">Email</label>
    <input type="email" id="admin_email" name="admin_email" required>
    <label for="admin_password">Password</label>
    <input type="password" id="admin_password" name="admin_password" minlength="8" autocomplete="new-password" required>
    <p class="hint">Minimal 8 karakter.</p>
  </div>
  <div class="card">
    <button type="submit" id="go">Instal</button>
    <ol id="steps" hidden>
      <li data-step="check">Memeriksa server dan database</li>
      <li data-step="download">Mengunduh aplikasi dari GitHub</li>
      <li data-step="extract">Memasang file aplikasi</li>
      <li data-step="publish">Menyalin aset website</li>
      <li data-step="configure">Menyimpan konfigurasi</li>
      <li data-step="migrate">Membuat tabel database</li>
      <li data-step="seed">Mengisi data demo</li>
      <li data-step="admin">Membuat akun admin</li>
    </ol>
    <div id="error" class="error" hidden></div>
  </div>
</form>
<script>
document.getElementById('installer').addEventListener('submit', async (event) => {
  event.preventDefault();
  const form = event.target, button = document.getElementById('go'), error = document.getElementById('error');
  const list = document.getElementById('steps');
  button.disabled = true; error.hidden = true; list.hidden = false;
  for (const item of list.children) item.className = '';
  for (const item of list.children) {
    item.className = 'run';
    const label = item.textContent;
    let data, offset = 0;
    do {
      const body = new FormData(form);
      body.append('step', item.dataset.step);
      body.append('offset', offset);
      try {
        const response = await fetch(location.pathname, { method: 'POST', body });
        data = await response.json();
      } catch (e) {
        data = { ok: false, message: 'Server tidak merespons atau waktu habis. Coba klik Instal lagi.' };
      }
      if (data.ok && data.done === false) {
        offset = data.offset;
        item.textContent = label + ' — ' + data.message;
      }
    } while (data.ok && data.done === false);
    item.textContent = label;
    if (!data.ok) {
      item.className = 'fail'; error.textContent = data.message; error.hidden = false; button.disabled = false;
      return;
    }
    item.className = 'done';
    if (data.login) {
      form.outerHTML = '<div class="card ok"><b>Instalasi selesai.</b><br>Masuk ke admin lewat <a href="' + data.login + '">halaman login</a> dengan email dan password yang tadi diisi.'
        + (data.removed ? '' : '<br><br>Hapus file <code>install.php</code> dari hosting sekarang.') + '</div>';
    }
  }
});
</script>
HTML;
}
