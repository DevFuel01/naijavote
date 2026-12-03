<?php
declare(strict_types=1);

/**
 * Local / Production Environment Override Template
 *
 * Copy this file to `config/local.php` on your production server (e.g., cPanel)
 * or local environment and fill in your real credentials.
 * `config/local.php` is listed in `.gitignore` and must never be committed.
 */

return [
    'app' => [
        // 'local' or 'production'
        'env'      => 'production',
        // Optional explicit base URL without trailing slash (e.g. '' for root domain, or '/naijavote')
        // Leave null to auto-detect from server document root.
        'base_url' => null,
    ],
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => '3306',
        'dbname'   => 'your_cpanel_db_name',
        'username' => 'your_cpanel_db_user',
        'password' => 'your_strong_database_password',
        'charset'  => 'utf8mb4',
    ],
];
