<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

try {
    $pdo = getDbConnection();
    $states = fetchAllStates($pdo);
    jsonResponse([
        'success' => true,
        'count'   => count($states),
        'data'    => $states,
    ]);
} catch (Throwable $e) {
    error_log('[API get-states] ' . $e->getMessage());
    jsonResponse(['success' => false, 'error' => 'Unable to load states at this time.'], 500);
}
