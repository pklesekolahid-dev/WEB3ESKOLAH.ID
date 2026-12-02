<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_layout_renders_the_default_logo_when_no_school_logo_is_configured(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('href="'.asset('logodesa2.png').'"', false)
            ->assertSee('src="'.asset('logodesa2.png').'" alt="Logo Sekolah"', false);
    }

    public function test_home_exposes_school_identity_and_primary_links_in_server_rendered_html(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('<h1 id="school-heading">', false)
            ->assertSeeText('Portal Sekolah')
            ->assertSeeText('Profil sekolah')
            ->assertSeeText('Lihat berita')
            ->assertSee('href="#main-content"', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('<summary>Menu</summary>', false);
    }

    public function test_home_keeps_all_active_banners_visible_in_the_rendered_page(): void
    {
        foreach ([['bg1.jpg', 'Kegiatan Pramuka', true], ['bg2.jpg', 'Pameran Sains', true], ['bg3.jpg', 'Banner arsip', false]] as [$image, $title, $active]) {
            \App\Models\Banner::create(['gambar' => $image, 'judul' => $title, 'is_active' => $active]);
        }

        $this->get('/')->assertOk()
            ->assertSee('src="'.asset('bg1.jpg').'"', false)
            ->assertSee('src="'.asset('bg2.jpg').'"', false)
            ->assertDontSee('src="'.asset('bg3.jpg').'"', false);
    }

    public function test_login_renders_the_default_logo_when_no_school_logo_is_configured(): void
    {
        $response = $this->get('/panel-login')->assertOk();

        $response->assertSee('href="'.asset('logodesa2.png').'"', false)
            ->assertSee('src="'.asset('logodesa2.png').'"', false);
    }

    public function test_public_pages_render_without_content_records(): void
    {
        foreach ([
            '/',
            '/panel-login',
            '/berita',
            '/produk',
            '/layanan',
            '/statistik',
            '/profil/kepala-sekolah',
            '/profil/struktur-organisasi-sekolah',
            '/profil/informasi-umum',
            '/profil/visi-misi',
            '/profil/sejarah',
            '/profil/geografis',
        ] as $uri) {
            $this->get($uri)->assertOk();
        }
    }
}
