<?php
declare(strict_types=1);

// Arranger settings. Environment variables override these values.
// Keep GitHub credentials in GITHUB_TOKEN; never put secrets in this file.
return [
    'vendor_dir' => 'vendor',
    'repository_url' => 'https://repo.packagist.org',
    'user_agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:128.0) Gecko/20100101 Firefox/128.0',
    'paths' => [
        'storage' => 'storage',
        'tmp' => 'storage/tmp',
        'cache' => 'storage/cache',
        'logs' => 'storage/logs',
        'config' => 'config',
    ],
];
