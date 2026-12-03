<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$rawId = $_GET['pu_uniqueid'] ?? $_GET['polling_unit_id'] ?? $_GET['id'] ?? null;
$puUniqueId = parsePositiveInt($rawId);
if ($puUniqueId === null) {
    jsonResponse(['success' => false, 'error' => 'A valid positive polling unit unique ID is required.'], 400);
}

try {
    $pdo = getDbConnection();
    $detail = fetchPollingUnitDetailAndResults($pdo, $puUniqueId);

    if ($detail === null) {
        jsonResponse(['success' => false, 'error' => 'No polling unit found with unique ID #' . $puUniqueId . '.'], 404);
    }

    jsonResponse([
        'success' => true,
        'data'    => $detail,
    ]);
} catch (Throwable $e) {
    error_log('[API get-polling-results] ' . $e->getMessage());
    jsonResponse(['success' => false, 'error' => 'Unable to retrieve polling unit results.'], 500);
}
