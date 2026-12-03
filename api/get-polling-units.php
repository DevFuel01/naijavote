<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$lgaId = parsePositiveInt($_GET['lga_id'] ?? null);
if ($lgaId === null) {
    jsonResponse(['success' => false, 'error' => 'A valid numeric lga_id is required.'], 400);
}

$rawWard = trim((string) ($_GET['ward_uniqueid'] ?? ''));
if ($rawWard !== '' && $rawWard !== 'unmapped' && parsePositiveInt($rawWard) === null) {
    jsonResponse(['success' => false, 'error' => 'Invalid ward_uniqueid parameter.'], 400);
}

try {
    $pdo = getDbConnection();
    $units = fetchPollingUnitsFilter($pdo, $lgaId, $rawWard);
    jsonResponse([
        'success' => true,
        'lga_id'  => $lgaId,
        'count'   => count($units),
        'data'    => $units,
    ]);
} catch (Throwable $e) {
    error_log('[API get-polling-units] ' . $e->getMessage());
    jsonResponse(['success' => false, 'error' => 'Unable to load polling units.'], 500);
}
