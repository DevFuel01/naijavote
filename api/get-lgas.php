<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$stateId = parsePositiveInt($_GET['state_id'] ?? null);
if ($stateId === null) {
    jsonResponse(['success' => false, 'error' => 'A valid numeric state_id is required.'], 400);
}

try {
    $pdo = getDbConnection();
    $lgas = fetchLgasByState($pdo, $stateId);
    jsonResponse([
        'success'  => true,
        'state_id' => $stateId,
        'count'    => count($lgas),
        'data'     => $lgas,
    ]);
} catch (Throwable $e) {
    error_log('[API get-lgas] ' . $e->getMessage());
    jsonResponse(['success' => false, 'error' => 'Unable to load LGAs for the selected state.'], 500);
}
