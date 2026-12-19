<?php

$versionFile = base_path('VERSION');

return [

    // Installed version. Release packages write the tag into VERSION.
    'version' => is_file($versionFile) ? trim((string) file_get_contents($versionFile)) : 'dev',

    // GitHub repository that publishes releases (owner/name).
    'repository' => env('ESEKOLAH_REPOSITORY', 'pklesekolahid-dev/WEB3ESKOLAH.ID'),

    // Endpoint that describes the latest release. Override only for testing.
    'release_api' => env('ESEKOLAH_RELEASE_API'),

    // Folder outside the web root that holds releases, .env and storage.
    // Set by install.php; empty on servers deployed another way, which disables the updater.
    'home' => env('ESEKOLAH_HOME'),

    // Release asset names.
    'package_pattern' => '/^esekolah-web3-[0-9A-Za-z.\-]+\.zip$/',

];
