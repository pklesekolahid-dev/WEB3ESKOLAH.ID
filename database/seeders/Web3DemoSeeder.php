<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\Beasiswa;
use App\Models\Berita;
use App\Models\DanaBantuan;
use App\Models\Faq;
use App\Models\Footer;
use App\Models\Gallery;
use App\Models\Geografis;
use App\Models\InformasiUmum;
use App\Models\KategoriBerita;
use App\Models\KategoriDemografi;
use App\Models\KategoriLayanan;
use App\Models\KategoriProduk;
use App\Models\KepalaSekolah;
use App\Models\Keunggulan;
use App\Models\Layanan;
use App\Models\OrganisasiSekolah;
use App\Models\Pengumuman;
use App\Models\Produk;
use App\Models\ProfilDesa;
use App\Models\Rombel;
use App\Models\Sejarah;
use App\Models\Statistic;
use App\Models\VisiMisi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Data demo yang meniru isi web3.esekolah.id. Nomor telepon dan email sengaja palsu.
 * Aman dijalankan ulang. Tidak menyentuh tabel users.
 *
 * php artisan db:seed --class=Web3DemoSeeder
 */
class Web3DemoSeeder extends Seeder
{
    private const SEKOLAH = 'SMK MERAH PUTIH';
    private const WA = '6281200000000';
    private const EMAIL = 'info@smkmerahputih.example';

    public function run(): void
    {
        // Refuse on a live site unless the installer explicitly asked for demo data on a fresh database.
        if (app()->environment('production') && ! env('ESEKOLAH_ALLOW_DEMO')) {
            $this->command?->error('Web3DemoSeeder tidak boleh dijalankan di production.');

            return;
        }

        $this->identitas();
        $this->profil();
        $this->berita();
        $this->produk();
        $this->layanan();
        $this->statistik();
        $this->beranda();
    }

    /** Demo images shipped in public/<folder>, in file-name order. */
    private function images(string $folder): array
    {
        $files = glob(public_path($folder).'/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
        sort($files);

        return array_map(fn ($file) => $folder.'/'.basename($file), $files);
    }

    private function image(string $folder, int $index, string $fallback = 'bg1.jpg'): string
    {
        $images = $this->images($folder);

        return $images ? $images[$index % count($images)] : $fallback;
    }

    /** Tabel satu baris: isi baris pertama, buat kalau belum ada. */
    private function single(string $model, array $data): Model
    {
        $row = $model::query()->first() ?? new $model;
        $row->forceFill($data)->save();

        return $row;
    }

    private function identitas(): void
    {
        $this->single(InformasiUmum::class, [
            'nama_sekolah' => self::SEKOLAH,
            'kecamatan' => 'Kecamatan Panajam',
            'kabupaten' => 'Ibukota Nusantara',
            'kode_pos' => '65432',
            'slogan' => 'Sekolah Berwawasan Nusantara',
            'jumlah_sekolah' => 42,
            'jumlah_ibadah' => 8,
            'jumlah_puskesmas' => 3,
            'jumlah_balai' => 1,
            'nama_fasilitas_1' => 'Ruang Belajar',
            'nama_fasilitas_2' => 'Laboratorium',
            'nama_fasilitas_3' => 'Lab. Komputer',
            'nama_fasilitas_4' => 'UKS',
            'logo' => $this->image('informasi_umum_folder', 0, 'logodesa2.png'),
            'foto_fasilitas' => $this->image('informasi_umum_folder', 1, 'fasilitasdesa.jpg'),
            'foto_identitas' => $this->image('informasi_umum_folder', 2),
            'kontak_wa' => self::WA,
            'kontak_email' => self::EMAIL,
        ]);

        $this->single(ProfilDesa::class, [
            'nama_desa' => self::SEKOLAH,
            'alamat' => 'Jl. Raya Merdeka, Kota IKN',
            'email' => self::EMAIL,
            'telepon' => self::WA,
            'jam_pelayanan' => "Senin - Kamis: 08.00 - 15.00\nJumat: 08.00 - 12.00",
        ]);

        $this->single(Footer::class, [
            'nama' => 'SMK Merah Putih',
            'deskripsi' => 'Sekolah Berwawasan Nusantara',
            'copyright' => '© 2026 SMK Merah Putih. All rights reserved.',
            'jam' => [
                ['hari' => 'Senin - Kamis', 'waktu' => '08:00 - 15:00'],
                ['hari' => 'Jumat', 'waktu' => '08:00 - 12:00'],
                ['hari' => 'Sabtu - Minggu', 'waktu' => 'Tutup'],
            ],
            'menu' => [
                ['label' => 'Sejarah Sekolah', 'url' => '/profil/sejarah'],
                ['label' => 'Visi Misi', 'url' => '/profil/visi-misi'],
                ['label' => 'Struktur Organisasi', 'url' => '/profil/struktur-organisasi-sekolah'],
                ['label' => 'Peta Geografis', 'url' => '/profil/geografis'],
                ['label' => 'Erapor', 'url' => 'https://eraporonline.com'],
            ],
            'kontak' => [
                ['icon' => 'fas fa-phone', 'nilai' => '+'.self::WA],
                ['icon' => 'fas fa-envelope', 'nilai' => self::EMAIL],
            ],
        ]);
    }

    private function profil(): void
    {
        $this->single(KepalaSekolah::class, [
            'nama' => 'Bambang, S.Pd. M.Pd.',
            'nip' => '198271212121',
            'tempat_lahir' => 'Jakarta',
            'tanggal_lahir' => '1980-03-22',
            'alamat' => 'Jalan Teratai No. 1 (alamat dummy)',
            'visi_misi' => 'Puji syukur atas tersedianya website sekolah ini sebagai sarana informasi dan komunikasi bagi warga sekolah dan masyarakat. Kami berkomitmen memberikan pendidikan berkualitas, membentuk karakter siswa, serta membekali mereka dengan kompetensi sesuai perkembangan zaman.',
            'pendidikan' => "SDN 1 Sukarejo (1986-1991)\nSMPN 1 Sukarejo (1991-1994)\nSMAN 1 Sukarejo (1994-1997)\nUniversitas Indonesia (1997-2002)",
            'organisasi' => 'Ketua MKKS (2022 - 2026)',
            'foto' => $this->image('kepsek_folder', 0),
        ]);

        $misi = [
            ['green', 'fas fa-laptop-code', 'Pendidikan Berkualitas', 'Menyelenggarakan pembelajaran yang berkualitas, inovatif, dan berbasis teknologi.'],
            ['red', 'fas fa-star', 'Pengembangan Karakter', 'Membentuk karakter peserta didik yang disiplin, jujur, dan bertanggung jawab.'],
            ['yellow', 'fas fa-users', 'Pengembangan Potensi Siswa', 'Mengembangkan kompetensi siswa sesuai kebutuhan dunia kerja dan industri.'],
            ['purple', 'fas fa-road', 'Lingkungan Belajar Nyaman', 'Meningkatkan keterampilan melalui praktik kerja lapangan (PKL) dan teaching factory.'],
            ['yellow', 'fas fa-road', 'Kerjasama DUDI', 'Menjalin kerjasama dengan dunia usaha dan dunia industri.'],
            ['purple', 'fas fa-road', 'Kewirausahaan', 'Menumbuhkan jiwa kewirausahaan dan kreativitas siswa.'],
            ['red', 'fas fa-road', 'Sekolah Aman dan Nyaman', 'Menciptakan lingkungan sekolah yang aman, nyaman, dan berbudaya.'],
        ];

        $this->single(VisiMisi::class, [
            'visi' => 'Menjadi sekolah unggul yang menghasilkan lulusan berkarakter, kompeten, berdaya saing global, serta siap kerja, berwirausaha, dan melanjutkan pendidikan.',
            'visi_subtitle' => '',
            'header_subtitle' => 'Arah dan tujuan pendidikan sekolah kami: menciptakan generasi yang berkarakter, berprestasi, dan siap menghadapi masa depan.',
            'misi' => array_map(fn ($m) => array_combine(['warna', 'icon', 'judul', 'deskripsi'], $m), $misi),
            'nilai' => [
                ['judul' => 'Integritas', 'deskripsi' => 'Menjunjung tinggi kejujuran, tanggung jawab, dan etika.'],
                ['judul' => 'Disiplin', 'deskripsi' => 'Membiasakan sikap tertib, tepat waktu, dan konsisten.'],
                ['judul' => 'Prestasi', 'deskripsi' => 'Selalu berusaha mencapai hasil terbaik di bidang akademik maupun non-akademik.'],
            ],
        ]);

        $timeline = [
            ['1975', 'Pendirian Sekolah', 'Sekolah resmi didirikan dengan 3 kelas dan 90 siswa angkatan pertama.'],
            ['1985', 'Akreditasi Pertama', 'Mendapatkan akreditasi resmi dan mulai menerima siswa dari luar kecamatan.'],
            ['2002', 'Pembangunan Gedung Baru', 'Dibangun gedung dua lantai beserta laboratorium dan perpustakaan.'],
            ['2024', 'Sekolah Penggerak & Digital', 'Ditetapkan sebagai Sekolah Penggerak dan meluncurkan e-learning mandiri.'],
            ['2026', 'Sekolah Berbasis Digital', 'Mengembangkan ekosistem digital untuk pelayanan sekolah.'],
        ];
        $pimpinan = [
            ['Drs. H. Ahmad Fauzi', '1975 - 1990'],
            ['Dra. Hj. Sri Rahayu', '1990 - 2005'],
            ['Bpk. Eko Prasetyo, M.Pd.', '2005 - 2020'],
            ['Ibu Dr. Sari Dewi, M.Pd.', '2020 - 2025'],
            ['Bambang, S.Pd., M.Pd.', '2025 - Sekarang'],
        ];

        $portraits = array_values(array_filter($this->images('sejarah_folder'), fn ($f) => ! str_contains($f, 'hero_img')));
        $this->single(Sejarah::class, [
            'hero_desc' => 'Menelusuri jejak langkah, asal usul, dan perjalanan panjang terbentuknya sekolah.',
            'hero_img' => collect($this->images('sejarah_folder'))->first(fn ($f) => str_contains($f, 'hero_img')) ?? 'suasana1985.jpg',
            'hero_caption' => 'Suasana sekolah tahun 1975',
            'asal_tag' => 'Sejarah & Pendirian',
            'asal_title' => 'Bermula dari semangat mencerdaskan bangsa',
            'paragraf' => [
                'Sekolah ini berdiri atas prakarsa tokoh masyarakat yang peduli terhadap pendidikan generasi penerus. Didirikan pada tahun 1975 untuk menjawab kebutuhan pendidikan di wilayah ini.',
                'Nama sekolah dipilih sebagai simbol tekad mencetak generasi yang cerdas, berakhlak mulia, dan berdaya saing tinggi.',
                'Kini sekolah telah berkembang menjadi institusi pendidikan unggulan dengan berbagai prestasi akademik dan non-akademik.',
            ],
            'timeline_title' => 'Jejak Langkah Sekolah',
            'timeline_sub' => 'Perjalanan panjang dari masa ke masa.',
            'timeline' => array_map(fn ($t) => array_combine(['tahun', 'judul', 'deskripsi'], $t), $timeline),
            'kepala_title' => 'Pimpinan Sekolah dari Masa ke Masa',
            'kepala' => array_map(fn ($k, $i) => [
                'nama' => $k[0],
                'periode' => $k[1],
                'aktif' => str_contains($k[1], 'Sekarang'),
                'foto' => $portraits[$i] ?? null,
            ], $pimpinan, array_keys($pimpinan)),
        ]);

        $json = fn (array $value) => json_encode($value, JSON_UNESCAPED_UNICODE);
        $batas = [
            ['green', 'U', 'Sebelah Utara', 'Desa Sumber Rejeki'],
            ['blue', 'T', 'Sebelah Timur', 'Sungai Bah Bolon'],
            ['yellow', 'S', 'Sebelah Selatan', 'Kecamatan Kota Lama'],
            ['red', 'B', 'Sebelah Barat', 'Perkebunan PTPN IV'],
        ];
        $topografi = [
            ['fas fa-mountain', 'Dataran Rendah', 'Ketinggian tanah rata-rata 25 meter di atas permukaan laut.'],
            ['fas fa-cloud-rain', 'Curah Hujan', 'Rata-rata 2.000 - 3.000 mm per tahun.'],
            ['fas fa-temperature-high', 'Suhu Udara', 'Berkisar 26°C hingga 32°C dengan kelembaban sedang.'],
        ];
        $casts = (new Geografis)->getCasts();
        $pack = fn (string $key, array $value) => isset($casts[$key]) ? $value : $json($value);

        $this->single(Geografis::class, [
            'hero_desc' => 'Informasi letak wilayah, batas administrasi, serta kondisi topografi sekolah.',
            'maps_caption' => 'Letak & Batas Wilayah',
            'letak_desc' => 'Sekolah terletak di dataran rendah dengan ketinggian rata-rata 25 mdpl dan berbatasan langsung dengan:',
            'batas' => $pack('batas', array_map(fn ($b) => array_combine(['warna', 'singkatan', 'arah', 'nama'], $b), $batas)),
            'topografi_title' => 'Kondisi Topografi & Iklim',
            'topografi' => $pack('topografi', array_map(fn ($t) => array_combine(['icon', 'judul', 'deskripsi'], $t), $topografi)),
        ]);

        $staf = [
            ['Guru A', 'Waka Kurikulum', 'Staf Inti'],
            ['Guru B', 'Waka Kesiswaan', 'Staf Inti'],
            ['Guru C', 'Waka Sarpras', 'Staf Inti'],
            ['Guru D', 'Waka Humas', 'Staf Inti'],
            ['Guru E', 'Walikelas 1', 'Guru/Walikelas'],
            ['Guru F', 'Walikelas 2', 'Guru/Walikelas'],
            ['Guru G', 'Walikelas 3', 'Guru/Walikelas'],
        ];
        foreach ($staf as $i => [$nama, $jabatan, $tipe]) {
            OrganisasiSekolah::query()->firstOrNew(['nama' => $nama])
                ->forceFill([
                    'jabatan' => $jabatan, 'tipe' => $tipe, 'nip' => '000000'.($i + 1), 'urutan' => $i + 1,
                    'foto' => $this->images('organisasi_sekolah_folder')[$i] ?? null,
                ])
                ->save();
        }
    }

    private function berita(): void
    {
        $items = [
            ['Keagamaan', 'Peringatan Maulid Nabi Muhammad SAW di Sekolah', 'Sekolah menggelar peringatan Maulid Nabi Muhammad SAW dengan ceramah agama dan pembacaan shalawat bersama.'],
            ['Ekstrakurikuler', 'Tim Pramuka Gelar Perkemahan Sabtu Minggu (Persami)', 'Ekstrakurikuler pramuka mengadakan Persami yang diikuti siswa dengan penuh semangat.'],
            ['Lingkungan & Sosial', 'Gerakan Jumat Bersih Wujudkan Sekolah Sehat', 'Seluruh warga sekolah mengikuti Jumat Bersih dengan membersihkan lingkungan sekolah bersama-sama.'],
            ['Kerjasama & Industri', 'Kerjasama dengan Dunia Industri untuk Program PKL', 'Sekolah menjalin kerjasama dengan beberapa perusahaan untuk mendukung program Praktik Kerja Lapangan.'],
            ['Akademik', 'Workshop Pembelajaran Berbasis Digital untuk Guru', 'Sekolah mengadakan workshop penggunaan media digital bagi para guru.'],
            ['Pengumuman', 'Jadwal Ujian Tengah Semester Telah Diumumkan', 'Sekolah telah mengumumkan jadwal Ujian Tengah Semester.'],
            ['Prestasi Siswa', 'Siswa SMK Raih Juara 1 Lomba Desain Grafis Tingkat Kabupaten', 'Salah satu siswa meraih juara 1 lomba desain grafis tingkat kabupaten.'],
            ['Kegiatan Sekolah', 'Semarak Class Meeting Akhir Semester', 'Suasana meriah terasa saat class meeting digelar setelah ujian akhir semester.'],
        ];

        foreach ($items as $i => [$kategori, $judul, $konten]) {
            $berita = Berita::query()->firstOrNew(['slug' => Str::slug($judul)]);
            $berita->forceFill([
                'judul' => $judul,
                'konten' => $konten,
                'gambar' => $this->image('berita_folder', $i),
                'kategori_berita_id' => KategoriBerita::firstOrCreate(['nama' => $kategori])->id,
                'penulis' => 'Admin Sekolah',
                'created_at' => now()->setDate(2026, 3, 17)->subMinutes($i),
            ])->save();
        }
    }

    private function produk(): void
    {
        $items = [
            ['Agribisnis / Produk Kreatif', 'Tanaman Hias Mini', 'Dewi Lestari', 140000, 'Tanaman hias dalam pot kecil untuk dekorasi meja atau ruangan.'],
            ['Multimedia', 'Jasa Foto & Video Dokumentasi', 'Fajar Nugroho', 500000, 'Dokumentasi acara sekolah, ulang tahun, dan kegiatan lainnya.'],
            ['Fashion & Tata Busana', 'Jasa Jahit & Permak Pakaian', 'Rina Wulandari', 250000, 'Jahit baru dan permak pakaian seperti celana, rok, dan seragam.'],
            ['Elektronika', 'Perbaikan Peralatan Elektronik', 'Budi Santoso', 200000, 'Servis TV, kipas angin, dan alat elektronik rumah tangga.'],
            ['Desain & Kreatif', 'Jasa Desain Poster & Banner', 'Dika Saputra', 160000, 'Desain poster, banner, dan konten media sosial.'],
            ['Kuliner', 'Brownies Coklat Homemade', 'Siti Aisyah', 45000, 'Brownies lembut dengan topping coklat.'],
            ['IT & Digital', 'Jasa Instalasi Windows & Software', 'Rudi Hartono', 100000, 'Instal ulang laptop/PC beserta software penting.'],
            ['Teknik & Otomotif', 'Jasa Servis Motor Ringan', 'Andi Pratama', 45000, 'Ganti oli, servis ringan, dan pengecekan mesin.'],
        ];

        foreach ($items as $i => [$kategori, $usaha, $pemilik, $harga, $deskripsi]) {
            Produk::query()->firstOrNew(['nama_usaha' => $usaha])->forceFill([
                'pemilik' => $pemilik,
                'no_wa' => self::WA,
                'kategori_produk_id' => KategoriProduk::firstOrCreate(['nama' => $kategori])->id,
                'harga_mulai' => $harga,
                'deskripsi' => $deskripsi,
                'foto' => $this->image('produk_folder', $i),
                'status' => 'disetujui',
                'created_at' => now()->setDate(2026, 3, 17)->subMinutes($i),
            ])->save();
        }
    }

    private function layanan(): void
    {
        $items = [
            ['Kesehatan & Keamanan', 'Pengajuan Izin UKS (Sakit di Sekolah)', 'Penanganan siswa yang sakit saat berada di lingkungan sekolah.'],
            ['Orang Tua/Wali', 'Konsultasi Perkembangan Siswa', 'Layanan orang tua untuk memantau perkembangan akademik dan karakter siswa.'],
            ['Informasi & Digital', 'Permintaan Reset Akun Siswa', 'Mengatasi lupa password atau kendala akses sistem sekolah.'],
            ['Hubungan Industri', 'Pengajuan Praktik Kerja Lapangan (PKL)', 'Pengajuan dan penempatan siswa ke dunia industri.'],
            ['Sarana & Prasarana', 'Peminjaman Laboratorium Komputer', 'Peminjaman ruang laboratorium untuk belajar atau ujian.'],
            ['Administrasi', 'Pengajuan Surat Keterangan Aktif Sekolah', 'Surat resmi bahwa siswa masih aktif bersekolah.'],
            ['Kesiswaan', 'Pengajuan Izin Tidak Masuk Sekolah', 'Untuk siswa yang tidak dapat mengikuti kegiatan belajar.'],
            ['Akademik', 'Pengajuan Cetak Rapor', 'Cetak ulang rapor siswa yang hilang atau rusak.'],
        ];

        foreach ($items as $i => [$kategori, $judul, $deskripsi]) {
            Layanan::query()->firstOrNew(['slug' => Str::slug($judul)])->forceFill([
                'kategori_layanan_id' => KategoriLayanan::firstOrCreate(['nama' => $kategori])->id,
                'judul' => $judul,
                'deskripsi_singkat' => $deskripsi,
                'persyaratan' => "Kartu pelajar\nFormulir permohonan",
                'biaya' => 'Gratis',
                'durasi' => '1 Hari Kerja',
                'kontak_wa' => self::WA,
                'created_at' => now()->setDate(2026, 3, 17)->subMinutes($i),
            ])->save();
        }
    }

    private function statistik(): void
    {
        $this->single(KategoriDemografi::class, [
            'nama_1' => 'Murid', 'nama_2' => 'Guru & Karyawan', 'nama_3' => 'Konsentrasi Keahlian', 'nama_4' => 'Rombel',
            'icon_1' => 'fas fa-user', 'icon_2' => 'fas fa-male', 'icon_3' => 'fas fa-star', 'icon_4' => 'fas fa-home',
        ]);

        $values = [
            ['kategori_demografi_nama_1', 'Murid', 1450, 'demografi'],
            ['kategori_demografi_nama_2', 'Guru & Karyawan', 110, 'demografi'],
            ['kategori_demografi_nama_3', 'Konsentrasi Keahlian', 5, 'demografi'],
            ['kategori_demografi_nama_4', 'Rombel', 42, 'demografi'],
            ['gender_laki', 'Laki-laki', 750, 'gender'],
            ['gender_perempuan', 'Perempuan', 700, 'gender'],
        ];
        foreach ($values as [$key, $name, $value, $category]) {
            Statistic::updateOrCreate(['key' => $key], compact('name', 'value', 'category'));
        }

        foreach (['Kelas XII' => 500, 'Kelas XI' => 480, 'Kelas X' => 470] as $nama => $jumlah) {
            Rombel::updateOrCreate(['nama' => $nama], ['jumlah' => $jumlah]);
        }

        $beasiswa = ['Kartu Keluarga Sejahtera (KKS)' => 63, 'Kartu Indonesia Pintar (KIP)' => 283, 'Kartu Perlindungan Sosial (KPS)' => 120];
        foreach ($beasiswa as $nama => $jumlah) {
            Beasiswa::updateOrCreate(['nama' => $nama], ['icon' => 'fas fa-graduation-cap', 'jumlah' => (string) $jumlah]);
        }

        foreach ([2026, 2025, 2024] as $i => $tahun) {
            DanaBantuan::updateOrCreate(['judul' => "Realisasi BOS {$tahun}"], ['url' => '#', 'gambar' => $this->image('dana_bantuan_folder', $i)]);
        }
    }

    private function beranda(): void
    {
        foreach (['Sekolah Budaya Industri', 'Sekolah Adiwiyata Nasional', 'Gerakan Sekolah Menyenangkan'] as $i => $judul) {
            Keunggulan::updateOrCreate(['judul' => $judul], ['deskripsi' => $judul, 'icon' => $this->image('keunggulan_folder', $i, '')]);
        }

        $banner = [
            ['Selamat Datang di Website '.self::SEKOLAH, 'Sekolah berwawasan nusantara yang siap mencetak generasi unggul.'],
            ['Penerimaan Peserta Didik Baru', 'Pendaftaran siswa baru tahun ajaran 2026/2027 telah dibuka.'],
            ['Prestasi Siswa', 'Siswa kami meraih berbagai prestasi di tingkat kabupaten hingga nasional.'],
            ['Teaching Factory', 'Belajar langsung dengan standar dunia industri.'],
            ['Kegiatan Ekstrakurikuler', 'Beragam kegiatan untuk mengembangkan bakat dan minat siswa.'],
        ];
        foreach ($banner as $i => [$judul, $deskripsi]) {
            Banner::updateOrCreate(['judul' => $judul], ['deskripsi' => $deskripsi, 'gambar' => $this->image('banner', $i), 'is_active' => true]);
        }

        $pengumuman = [
            'Pelaksanaan santunan anak yatim pada 22 Maret 2026 pukul 09.00 WIB di Masjid Ar-Rahman',
            'Jadwal Pengambilan Rapor Tanggal 1 Juni 2026',
        ];
        foreach ($pengumuman as $teks) {
            Pengumuman::updateOrCreate(['teks' => $teks], ['is_active' => true]);
        }

        $galeri = [
            ['Tampak Depan', 'Potret tampak depan sekolah'],
            ['Gazebo', 'Tempat berkumpul dan belajar di luar kelas'],
            ['Kantor Guru', 'Ruang kerja guru'],
            ['Lapangan Olahraga', 'Fasilitas olahraga yang dimiliki sekolah'],
            ['Fasilitas Sekolah', 'Fasilitas penunjang pembelajaran'],
        ];
        foreach ($galeri as $i => [$title, $description]) {
            $image = $this->image('gallery', $i);
            Gallery::updateOrCreate(['position' => $i + 1], compact('title', 'description', 'image'));
        }

        $faqs = [
            'Jam masuk dan pulang sekolah?' => 'Jam masuk pukul 07.00 WIB dan pulang sekitar pukul 15.30 WIB, tergantung jadwal kelas.',
            'Apakah ada kegiatan tambahan setelah jam sekolah?' => 'Ya, terdapat ekstrakurikuler dan program pengembangan diri setelah jam pelajaran.',
            'Apa saja jurusan yang tersedia?' => "1. Teknik Kendaraan Ringan (TKR)\n2. Teknik Komputer dan Jaringan (TKJ)\n3. Rekayasa Perangkat Lunak (RPL)\n4. Tata Boga",
            'Bagaimana cara mendaftar di sekolah ini?' => 'Pendaftaran dapat dilakukan online melalui website sekolah atau datang ke bagian tata usaha.',
            'Apa saja syarat pendaftaran?' => "1. Fotokopi ijazah/SKL\n2. Fotokopi KK\n3. Fotokopi akta kelahiran\n4. Pas foto\n5. Formulir pendaftaran",
            'Fasilitas apa saja yang tersedia?' => "1. Ruang kelas nyaman\n2. Laboratorium praktik\n3. Perpustakaan\n4. Lapangan olahraga\n5. Gazebo",
            'Apakah tersedia akses internet?' => 'Ya, sekolah menyediakan WiFi untuk mendukung kegiatan belajar.',
            'Bagaimana cara menghubungi sekolah?' => 'Melalui telepon, WhatsApp resmi, atau email sekolah.',
            'Apakah ada layanan informasi online?' => 'Ya, melalui website dan media sosial resmi.',
        ];
        $urutan = 0;
        foreach ($faqs as $pertanyaan => $jawaban) {
            Faq::updateOrCreate(['pertanyaan' => $pertanyaan], ['jawaban' => $jawaban, 'urutan' => ++$urutan]);
        }
    }
}
