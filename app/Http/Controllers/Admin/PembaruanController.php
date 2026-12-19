<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Pembaruan\PackageInstaller;
use App\Services\Pembaruan\Release;
use App\Services\Pembaruan\ReleaseChecker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class PembaruanController extends Controller
{
    private const CACHE_KEY = 'esekolah.pembaruan.latest';

    public function index()
    {
        $current = config('esekolah.version');
        $cached = Cache::get(self::CACHE_KEY);
        $latest = $cached ? Release::fromArray($cached['release']) : null;

        return view('pages.admin.pembaruan.index', [
            'current' => $current,
            'latest' => $latest,
            'checkedAt' => $cached['checked_at'] ?? null,
            'hasUpdate' => $latest && ReleaseChecker::isNewer($latest->version, $current),
            'canUpdate' => PackageInstaller::forThisSite() !== null,
        ]);
    }

    public function cek(ReleaseChecker $checker)
    {
        try {
            $latest = $checker->latest();
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        Cache::put(self::CACHE_KEY, ['release' => $latest->toArray(), 'checked_at' => now()->toDateTimeString()], now()->addHour());

        return back()->with('success', ReleaseChecker::isNewer($latest->version, config('esekolah.version'))
            ? 'Versi baru tersedia: '.$latest->version.'.'
            : 'Website sudah memakai versi terbaru.');
    }

    public function update(Request $request, ReleaseChecker $checker)
    {
        $installer = PackageInstaller::forThisSite();
        if (! $installer) {
            return back()->with('error', 'Website ini tidak dipasang lewat installer, jadi pembaruan dilakukan oleh pengelola server.');
        }

        try {
            $latest = $checker->latest();
            if (! ReleaseChecker::isNewer($latest->version, config('esekolah.version'))) {
                return back()->with('success', 'Website sudah memakai versi terbaru.');
            }
            $installer->install($latest);
        } catch (Throwable $e) {
            Log::error('Pembaruan gagal', ['error' => $e->getMessage()]);

            return back()->with('error', 'Pembaruan gagal: '.$e->getMessage());
        }

        Cache::forget(self::CACHE_KEY);
        $request->session()->put('pembaruan.pending', $latest->version);

        // The next request runs on the new code, which applies its own migrations.
        return redirect()->route('admin.pembaruan.selesai');
    }

    public function selesai(Request $request)
    {
        $version = $request->session()->pull('pembaruan.pending');
        if (! $version) {
            return redirect()->route('admin.pembaruan.index');
        }

        try {
            Artisan::call('migrate', ['--force' => true]);
            Artisan::call('view:clear');
        } catch (Throwable $e) {
            Log::error('Migrasi setelah pembaruan gagal', ['error' => $e->getMessage()]);

            return redirect()->route('admin.pembaruan.index')
                ->with('error', 'Kode versi '.$version.' sudah terpasang, tetapi pembaruan database gagal: '.$e->getMessage());
        }

        return redirect()->route('admin.pembaruan.index')
            ->with('success', 'Berhasil diperbarui ke versi '.config('esekolah.version').'.');
    }
}
