<?php

namespace App\Services\Pembaruan;

use RuntimeException;

final class Release
{
    public function __construct(
        public readonly string $version,
        public readonly string $notes,
        public readonly ?string $publishedAt,
        public readonly string $packageUrl,
        public readonly string $checksumUrl,
    ) {}

    public static function fromGitHub(array $data): self
    {
        $version = ltrim((string) ($data['tag_name'] ?? ''), 'vV');
        if (! preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.\-]+)?$/', $version)) {
            throw new RuntimeException('Format versi rilis tidak dikenali.');
        }

        $assets = collect($data['assets'] ?? [])->keyBy('name');
        $package = $assets->keys()->first(fn ($name) => preg_match(config('esekolah.package_pattern'), $name));
        if (! $package || ! $assets->has($package.'.sha256')) {
            throw new RuntimeException('Rilis '.$version.' tidak memiliki paket pembaruan.');
        }

        return new self(
            version: $version,
            notes: (string) ($data['body'] ?? ''),
            publishedAt: $data['published_at'] ?? null,
            packageUrl: (string) $assets[$package]['browser_download_url'],
            checksumUrl: (string) $assets[$package.'.sha256']['browser_download_url'],
        );
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public static function fromArray(array $data): self
    {
        return new self(...$data);
    }
}
