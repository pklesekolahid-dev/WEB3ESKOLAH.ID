<?php

namespace Tests\Feature;

use App\Models\Berita;
use App\Models\KategoriBerita;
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

    public function test_news_shows_its_category_on_home_and_news_pages(): void
    {
        $kategori = KategoriBerita::create(['nama' => 'Keagamaan']);
        Berita::create([
            'judul' => 'Berita Uji',
            'slug' => 'berita-uji',
            'konten' => 'Isi berita uji.',
            'gambar' => 'bg1.jpg',
            'kategori_berita_id' => $kategori->id,
            'penulis' => 'Admin',
        ]);

        $this->get('/')->assertOk()->assertSee('Keagamaan');
        $this->get('/berita')->assertOk()->assertSee("activeFilter === 'Keagamaan'", false);
    }
}
