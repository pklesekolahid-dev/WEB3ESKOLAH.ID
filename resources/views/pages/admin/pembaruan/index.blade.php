@extends('layouts.admin')

@section('title', 'Pembaruan Website')

@section('content')
<div class="max-w-3xl mx-auto px-4 py-8" x-data="{ updating: false }">

    <div class="mb-8">
        <h1 class="text-2xl font-bold text-gray-900">Pembaruan Website</h1>
        <p class="text-sm text-gray-500 mt-1">Cek versi terbaru dan perbarui website tanpa mengunggah file manual.</p>
    </div>

    @if(session('success'))
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm px-4 py-3 rounded-xl mb-6">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl mb-6">{{ session('error') }}</div>
    @endif

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm mb-6">
        <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-6">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Versi terpasang</p>
                <p class="text-2xl font-bold text-gray-900 mt-1">{{ $current }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Versi terbaru</p>
                <p class="text-2xl font-bold mt-1 {{ $hasUpdate ? 'text-emerald-600' : 'text-gray-900' }}">{{ $latest?->version ?? '—' }}</p>
                @if($checkedAt)
                <p class="text-xs text-gray-400 mt-1">Dicek {{ \Illuminate\Support\Carbon::parse($checkedAt)->diffForHumans() }}</p>
                @endif
            </div>
        </div>

        <div class="px-6 py-4 border-t border-gray-100 flex flex-wrap items-center gap-3">
            <form action="{{ route('admin.pembaruan.cek') }}" method="POST">
                @csrf
                <button type="submit" class="px-4 py-2 rounded-lg text-sm font-semibold bg-white border border-gray-300 text-gray-700 hover:bg-gray-50">
                    Cek pembaharuan
                </button>
            </form>

            @if($hasUpdate && $canUpdate)
            <form action="{{ route('admin.pembaruan.update') }}" method="POST" @submit="updating = true">
                @csrf
                <button type="submit" :disabled="updating"
                    onclick="return confirm('Perbarui website ke versi {{ $latest->version }}? Website bisa tidak dapat diakses sekitar satu menit.')"
                    class="px-4 py-2 rounded-lg text-sm font-semibold bg-emerald-600 text-white hover:bg-emerald-700 disabled:opacity-60">
                    <span x-show="!updating">Update ke {{ $latest->version }}</span>
                    <span x-show="updating" x-cloak>Sedang memperbarui, jangan tutup halaman…</span>
                </button>
            </form>
            @endif
        </div>

        @if($hasUpdate && ! $canUpdate)
        <div class="px-6 py-4 border-t border-gray-100 text-sm text-amber-700 bg-amber-50 rounded-b-2xl">
            Website ini tidak dipasang lewat installer, jadi tombol update tidak tersedia. Pembaruan dilakukan oleh pengelola server.
        </div>
        @endif
    </div>

    @if($hasUpdate && $latest->notes)
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm">
        <div class="px-6 py-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800">Yang baru di versi {{ $latest->version }}</h2>
        </div>
        <div class="px-6 py-5 text-sm text-gray-700 whitespace-pre-line">{{ $latest->notes }}</div>
    </div>
    @endif
</div>
@endsection
