<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Pembaruan\PackageInstaller;
use App\Services\Pembaruan\Release;
use App\Services\Pembaruan\ReleaseChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class PembaruanTest extends TestCase
{
    use RefreshDatabase;

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir().'/pembaruan-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->tmp);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    private function githubRelease(string $tag = 'v1.2.0'): array
    {
        $name = 'esekolah-web3-'.ltrim($tag, 'v').'.zip';

        return [
            'tag_name' => $tag,
            'body' => 'Perbaikan tampilan',
            'published_at' => '2026-12-19T00:00:00Z',
            'assets' => [
                ['name' => $name, 'browser_download_url' => 'https://example.test/'.$name],
                ['name' => $name.'.sha256', 'browser_download_url' => 'https://example.test/'.$name.'.sha256'],
            ],
        ];
    }

    public function test_release_is_read_from_github_assets(): void
    {
        $release = Release::fromGitHub($this->githubRelease());

        $this->assertSame('1.2.0', $release->version);
        $this->assertSame('https://example.test/esekolah-web3-1.2.0.zip', $release->packageUrl);
        $this->assertSame('https://example.test/esekolah-web3-1.2.0.zip.sha256', $release->checksumUrl);
    }

    public function test_release_without_package_is_rejected(): void
    {
        $data = $this->githubRelease();
        $data['assets'] = [];

        $this->expectException(RuntimeException::class);
        Release::fromGitHub($data);
    }

    public function test_version_comparison(): void
    {
        $this->assertTrue(ReleaseChecker::isNewer('1.2.0', '1.1.9'));
        $this->assertFalse(ReleaseChecker::isNewer('1.2.0', '1.2.0'));
        $this->assertFalse(ReleaseChecker::isNewer('1.1.0', '1.2.0'));
        $this->assertTrue(ReleaseChecker::isNewer('1.0.0', 'dev'));
    }

    public function test_admin_sees_version_and_can_check_for_updates(): void
    {
        Http::fake(['api.github.com/*' => Http::response($this->githubRelease('v9.9.9'))]);
        $admin = User::factory()->create();

        $this->actingAs($admin)->get(route('admin.pembaruan.index'))
            ->assertOk()->assertSee('Versi terpasang')->assertSee('Cek pembaharuan');

        $this->actingAs($admin)->from(route('admin.pembaruan.index'))
            ->post(route('admin.pembaruan.cek'))
            ->assertRedirect(route('admin.pembaruan.index'))
            ->assertSessionHas('success', 'Versi baru tersedia: 9.9.9.');

        $this->actingAs($admin)->get(route('admin.pembaruan.index'))->assertSee('9.9.9')
            ->assertSee('tidak dipasang lewat installer');
    }

    public function test_guests_cannot_reach_the_updater(): void
    {
        $this->get(route('admin.pembaruan.index'))->assertRedirect();
        $this->post(route('admin.pembaruan.langkah'), ['step' => 'prepare'])->assertRedirect();
    }

    public function test_update_is_refused_outside_the_installer_layout(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('admin.pembaruan.langkah'), ['step' => 'prepare'])
            ->assertStatus(422)->assertJson(['ok' => false]);
    }

    public function test_update_runs_step_by_step_through_the_admin_page(): void
    {
        [$home, $docroot] = [$this->tmp.'/home', $this->tmp.'/public_html'];
        File::ensureDirectoryExists($home.'/releases/1.0.0');
        File::ensureDirectoryExists($docroot);
        File::put($home.'/active.php', "<?php return ".var_export($home.'/releases/1.0.0', true).';');
        config(['esekolah.home' => $home, 'esekolah.version' => '1.0.0']);
        $this->app->usePublicPath($docroot);

        $zipPath = $this->tmp.'/package.zip';
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('artisan', '#!/usr/bin/env php');
        $zip->addFromString('vendor/autoload.php', '<?php');
        $zip->addFromString('public/build/app.css', 'body{}');
        $zip->close();
        $bytes = file_get_contents($zipPath);
        Http::fake([
            'api.github.com/*' => Http::response($this->githubRelease('v1.2.0')),
            'example.test/esekolah-web3-1.2.0.zip' => Http::response($bytes),
            'example.test/esekolah-web3-1.2.0.zip.sha256' => Http::response(hash('sha256', $bytes)),
        ]);

        $admin = User::factory()->create();
        $step = fn (array $data) => $this->actingAs($admin)->postJson(route('admin.pembaruan.langkah'), $data)->assertOk();

        $step(['step' => 'prepare']);
        $offset = 0;
        do {
            $result = $step(['step' => 'extract', 'offset' => $offset])->json();
            $offset = $result['offset'];
        } while (! $result['done']);
        $step(['step' => 'publish']);
        $step(['step' => 'activate'])->assertJson(['redirect' => route('admin.pembaruan.selesai')]);

        $this->assertSame($home.'/releases/1.2.0', require $home.'/active.php');
        $this->assertSame('body{}', file_get_contents($docroot.'/build/app.css'));
        $this->assertSame('1.2.0', session('pembaruan.pending'));
    }

    public function test_package_installer_switches_release_and_keeps_uploads(): void
    {
        [$home, $docroot] = [$this->tmp.'/home', $this->tmp.'/public_html'];
        File::ensureDirectoryExists($home.'/releases/1.0.0');
        File::put($home.'/active.php', "<?php return ".var_export($home.'/releases/1.0.0', true).';');
        File::ensureDirectoryExists($docroot.'/banner');
        File::put($docroot.'/banner/foto.jpg', 'upload');
        File::put($docroot.'/index.php', 'bridge');

        $zipPath = $this->tmp.'/package.zip';
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('artisan', '#!/usr/bin/env php');
        $zip->addFromString('vendor/autoload.php', '<?php');
        $zip->addFromString('public/index.php', 'laravel index');
        $zip->addFromString('public/build/app.css', 'body{}');
        $zip->close();
        $bytes = file_get_contents($zipPath);

        Http::fake([
            'example.test/esekolah-web3-1.2.0.zip' => Http::response($bytes),
            'example.test/esekolah-web3-1.2.0.zip.sha256' => Http::response(hash('sha256', $bytes).'  esekolah-web3-1.2.0.zip'),
        ]);

        (new PackageInstaller($home, $docroot))->install(Release::fromGitHub($this->githubRelease()));

        $this->assertSame($home.'/releases/1.2.0', require $home.'/active.php');
        $this->assertFileExists($home.'/releases/1.2.0/artisan');
        $this->assertSame('body{}', file_get_contents($docroot.'/build/app.css'));
        $this->assertSame('bridge', file_get_contents($docroot.'/index.php'));
        $this->assertSame('upload', file_get_contents($docroot.'/banner/foto.jpg'));
        $this->assertDirectoryDoesNotExist($home.'/tmp');
    }

    public function test_package_with_wrong_checksum_is_not_installed(): void
    {
        [$home, $docroot] = [$this->tmp.'/home', $this->tmp.'/public_html'];
        File::ensureDirectoryExists($home.'/releases/1.0.0');
        File::ensureDirectoryExists($docroot);
        File::put($home.'/active.php', "<?php return ".var_export($home.'/releases/1.0.0', true).';');

        Http::fake([
            'example.test/esekolah-web3-1.2.0.zip' => Http::response('not a zip'),
            'example.test/esekolah-web3-1.2.0.zip.sha256' => Http::response(str_repeat('a', 64)),
        ]);

        try {
            (new PackageInstaller($home, $docroot))->install(Release::fromGitHub($this->githubRelease()));
            $this->fail('Expected the checksum check to fail.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('checksum', $e->getMessage());
        }
        $this->assertSame($home.'/releases/1.0.0', require $home.'/active.php');
        $this->assertDirectoryDoesNotExist($home.'/releases/1.2.0');
    }
}
