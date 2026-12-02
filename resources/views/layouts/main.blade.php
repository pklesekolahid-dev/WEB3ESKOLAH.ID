<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        $schoolName = trim((string) informasi_umum('nama_sekolah')) ?: 'Portal Sekolah';
        $schoolLocation = trim((string) informasi_umum('kabupaten'));
        $schoolLogoUrl = asset(informasi_umum('logo') ?: 'logodesa2.png');
    @endphp
    <title>@yield('title', 'Profil Sekolah') | {{ $schoolName }}</title>
    <link rel="icon" type="image/png" href="{{ $schoolLogoUrl }}">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <script defer src="https://cdn.jsdelivr.net/npm/@alpinejs/intersect@3.x.x/dist/cdn.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <style>
        .reveal-on-scroll {
            transition: all 1s cubic-bezier(0.16, 1, 0.3, 1);
        }

        [x-cloak] {
            display: none !important;
        }
    </style>
</head>

<body class="public-site font-sans antialiased flex flex-col min-h-screen w-full overflow-x-hidden">
    @php
        $navbar = navbar();
        $primaryLabels = $navbar?->menu_utama ?? [];
        $primaryLabels['produk'] = ($primaryLabels['produk'] ?? '') ?: ($primaryLabels['umkm'] ?? '');
        $profileLabels = $navbar?->dropdown_items ?? [];
        $profileLabels['struktur_organisasi_sekolah'] = ($profileLabels['struktur_organisasi_sekolah'] ?? '') ?: ($profileLabels['struktur_aparat'] ?? '');
        $profileLabel = $navbar?->dropdown_label ?: 'Profil Sekolah';
        $navigation = [
            'berita' => ['/berita', 'Berita'],
            'produk' => ['/produk', 'Produk'],
            'layanan' => ['/layanan', 'Layanan'],
            'statistik' => ['/statistik', 'Statistik'],
        ];
        $profileLinks = [
            'informasi_umum' => ['/profil/informasi-umum', 'Informasi Umum'],
            'visi_misi' => ['/profil/visi-misi', 'Visi & Misi'],
            'sejarah' => ['/profil/sejarah', 'Sejarah Sekolah'],
            'struktur_organisasi_sekolah' => ['/profil/struktur-organisasi-sekolah', 'Struktur Organisasi'],
            'geografis' => ['/profil/geografis', 'Geografis Sekolah'],
        ];
    @endphp

    <a class="portal-skip" href="#main-content">Lewati ke konten</a>
    <header class="portal-header">
        <nav class="portal-shell portal-nav" aria-label="Navigasi utama">
            <a href="{{ url('/') }}" class="portal-brand">
                <img src="{{ $schoolLogoUrl }}" alt="Logo Sekolah" width="40" height="40">
                <span><strong>{{ $schoolName }}</strong>@if($schoolLocation !== '')<small>{{ $schoolLocation }}</small>@endif</span>
            </a>

            @foreach(['desktop', 'mobile'] as $mode)
                @if($mode === 'mobile')
                    <details class="portal-mobile" name="portal-nav">
                        <summary>Menu</summary>
                @endif
                <ul class="portal-links portal-links--{{ $mode }}">
                    <li><a href="{{ url('/') }}" @if(request()->is('/')) aria-current="page" @endif>{{ ($primaryLabels['beranda'] ?? '') ?: 'Beranda' }}</a></li>
                    <li>
                        <details class="portal-profile">
                            <summary>{{ $profileLabel }}</summary>
                            <ul class="portal-submenu">
                                @foreach($profileLinks as $key => [$path, $fallback])
                                    <li><a href="{{ url($path) }}" @if(request()->is(ltrim($path, '/'))) aria-current="page" @endif>{{ ($profileLabels[$key] ?? '') ?: $fallback }}</a></li>
                                @endforeach
                            </ul>
                        </details>
                    </li>
                    @foreach($navigation as $key => [$path, $fallback])
                        <li><a href="{{ url($path) }}" @if(request()->is($key)) aria-current="page" @endif>{{ ($primaryLabels[$key] ?? '') ?: $fallback }}</a></li>
                    @endforeach
                </ul>
                @if($mode === 'mobile')
                    </details>
                @endif
            @endforeach
        </nav>
    </header>

    <main id="main-content" class="flex-grow w-full" tabindex="-1">
        @yield('content')
    </main>

    <footer class="bg-gray-900 text-white pt-20 pb-10 w-full overflow-x-hidden">
        <div class="container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid md:grid-cols-4 gap-12 mb-16">

                <div>
                    <h3 class="font-bold text-lg mb-6 text-white border-b border-gray-700 pb-2">Jam Pelayanan</h3>
                    <ul class="space-y-3">
                        @foreach(footer('jam') ?? [] as $jam)
                        <li class="flex justify-between items-center text-sm">
                            <span class="text-gray-400">{{ $jam['hari'] }}</span>
                            @if($jam['waktu'] == 'Tutup' || $jam['waktu'] == 'tutup')
                            <span class="text-red-400 font-bold uppercase text-xs tracking-wider px-2 py-1 bg-red-400/10 rounded">{{ $jam['waktu'] }}</span>
                            @else
                            <span class="text-white font-medium">{{ $jam['waktu'] }}</span>
                            @endif
                        </li>
                        @endforeach
                    </ul>
                    <p class="text-[10px] text-gray-500 mt-4 leading-relaxed italic">
                        {{ footer('jam_catatan') }}
                    </p>
                </div>

                <div>
                    <h3 class="font-bold text-lg mb-6 text-white">Jelajahi</h3>
                    <ul class="space-y-4 text-gray-400">
                        @foreach(footer('menu') ?? [] as $menu)
                        <li><a href="{{ $menu['url'] }}" class="hover:text-green-500 transition">
                                {{ $menu['label'] }}
                            </a></li>
                        @endforeach
                    </ul>
                </div>

                <div>
                    <h3 class="font-bold text-lg mb-6 text-white">Kontak Sekolah</h3>
                    <ul class="space-y-4 text-gray-400">
                        @foreach(footer('kontak') ?? [] as $kontak)
                        <li class="flex gap-3">
                            <i class="{{ $kontak['icon'] }} text-green-500"></i>
                            {{ $kontak['nilai'] }}
                        </li>
                        @endforeach
                    </ul>
                </div>

                <div class="col-span-1">
                    <div class="flex items-center gap-2 mb-6">
                        <img src="{{ $schoolLogoUrl }}" alt="Logo Sekolah" class="w-8 h-8 rounded-full">
                        <span class="font-bold text-xl">{{ footer('nama') }}</span>
                    </div>
                    <p class="text-gray-400 text-sm leading-relaxed mb-6">
                        {{ footer('deskripsi') }}
                    </p>
                </div>

            </div>

            <div class="border-t border-gray-800 pt-8 text-center md:text-left flex flex-col md:flex-row justify-between items-center text-sm text-gray-500">
                <p>{{ footer('copyright') }}</p>
            </div>
        </div>
    </footer>

</body>

</html>
