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

$mode = ($_GET['mode'] ?? 'explorer') === 'registration' ? 'registration' : 'explorer';

try {
    $pdo = getDbConnection();
    $wards = fetchWardsByLga($pdo, $lgaId, $mode);
    jsonResponse([
        'success' => true,
        'lga_id'  => $lgaId,
        'mode'    => $mode,
        'count'   => count($wards),
        'data'    => $wards,
    ]);
} catch (Throwable $e) {
    error_log('[API get-wards] ' . $e->getMessage());
    jsonResponse(['success' => false, 'error' => 'Unable to load wards for the selected LGA.'], 500);
}
