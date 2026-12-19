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

    /**
     * One step of an update, called repeatedly by the Pembaruan page:
     * prepare → extract (repeated with offset) → publish → activate.
     * Short requests keep slow shared hosts from cutting the update off.
     */
    public function langkah(Request $request, ReleaseChecker $checker)
    {
        $installer = PackageInstaller::forThisSite();
        if (! $installer) {
            return response()->json(['ok' => false, 'message' => 'Website ini tidak dipasang lewat installer, jadi pembaruan dilakukan oleh pengelola server.'], 422);
        }

        try {
            switch ($request->input('step')) {
                case 'prepare':
                    $latest = $checker->latest();
                    if (! ReleaseChecker::isNewer($latest->version, config('esekolah.version'))) {
                        return response()->json(['ok' => false, 'message' => 'Website sudah memakai versi terbaru.'], 422);
                    }
                    $installer->prepare($latest);
                    $request->session()->put('pembaruan.version', $latest->version);

                    return response()->json(['ok' => true, 'message' => 'Paket versi '.$latest->version.' diunduh.']);

                case 'extract':
                    $result = $installer->extract(max(0, (int) $request->input('offset', 0)));

                    return response()->json(['ok' => true] + $result + [
                        'message' => $result['done'] ? 'File terpasang.' : 'Memasang file '.$result['offset'].' dari '.$result['total'].'…',
                    ]);

                case 'publish':
                    $installer->publish();

                    return response()->json(['ok' => true, 'message' => 'Aset website disalin.']);

                case 'activate':
                    $installer->activate();
                    Cache::forget(self::CACHE_KEY);
                    $request->session()->put('pembaruan.pending', $request->session()->pull('pembaruan.version', '?'));

                    // The next request runs on the new code, which applies its own migrations.
                    return response()->json(['ok' => true, 'redirect' => route('admin.pembaruan.selesai')]);
            }
        } catch (Throwable $e) {
            Log::error('Pembaruan gagal', ['step' => $request->input('step'), 'error' => $e->getMessage()]);

            return response()->json(['ok' => false, 'message' => 'Pembaruan gagal: '.$e->getMessage()], 422);
        }

        return response()->json(['ok' => false, 'message' => 'Langkah tidak dikenal.'], 422);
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
