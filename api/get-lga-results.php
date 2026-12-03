<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$lgaId = parsePositiveInt($_GET['lga_id'] ?? null);
if ($lgaId === null) {
    jsonResponse(['success' => false, 'error' => 'A valid positive lga_id is required.'], 400);
}

try {
    $pdo = getDbConnection();
    $data = fetchLgaAggregatedResults($pdo, $lgaId);

    if ($data === null) {
        jsonResponse(['success' => false, 'error' => 'No Local Government Area found with lga_id #' . $lgaId . '.'], 404);
    }

    jsonResponse([
        'success' => true,
        'data'    => $data,
    ]);
} catch (Throwable $e) {
    error_log('[API get-lga-results] ' . $e->getMessage());
    jsonResponse(['success' => false, 'error' => 'Unable to calculate LGA results.'], 500);
}
