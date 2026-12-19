<?php

namespace App\Services\Pembaruan;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads the latest published release from GitHub.
 */
class ReleaseChecker
{
    public function latest(): Release
    {
        $api = config('esekolah.release_api')
            ?: 'https://api.github.com/repos/'.config('esekolah.repository').'/releases/latest';

        $response = Http::withHeaders([
            'Accept' => 'application/vnd.github+json',
            'User-Agent' => 'esekolah-web3-updater',
        ])->timeout(20)->get($api);

        if ($response->status() === 404) {
            throw new RuntimeException('Belum ada rilis yang diterbitkan.');
        }
        if (! $response->successful()) {
            throw new RuntimeException('Gagal menghubungi GitHub (HTTP '.$response->status().').');
        }

        return Release::fromGitHub($response->json() ?? []);
    }

    public static function isNewer(string $latest, string $current): bool
    {
        if (! preg_match('/^\d+\.\d+\.\d+/', $current)) {
            return true; // A development build: any release is newer.
        }

        return version_compare($latest, $current, '>');
    }
}
