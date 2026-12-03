<?php
declare(strict_types=1);

/**
 * NaijaVote Front Controller / Entry Point
 * Routes `?page=` cleanly against an explicit allowlist (prevents unauthorized file inclusion).
 */

require_once __DIR__ . '/includes/bootstrap.php';

$pageParam = trim((string) ($_GET['page'] ?? 'dashboard'));

$allowedPages = [
    'dashboard'        => __DIR__ . '/pages/dashboard.php',
    'polling-units'    => __DIR__ . '/pages/polling-units.php',
    'polling-results'  => __DIR__ . '/pages/polling-results.php',
    'lga-results'      => __DIR__ . '/pages/lga-results.php',
    'add-polling-unit' => __DIR__ . '/pages/add-polling-unit.php',
    'reports'          => __DIR__ . '/pages/reports.php',
];

if ($pageParam === '') {
    $pageParam = 'dashboard';
}

if (!array_key_exists($pageParam, $allowedPages)) {
    http_response_code(404);
    require __DIR__ . '/pages/not-found.php';
    exit;
}

require $allowedPages[$pageParam];
