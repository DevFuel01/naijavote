<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

initSecureSession();

$redirectBack = static function (?int $registeredId = null): never {
    $target = appUrl('pages/add-polling-unit.php');
    if ($registeredId !== null) {
        $target .= '?registered=' . $registeredId;
    }
    header('Location: ' . $target, true, 303);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    setFlash('pu_errors', ['Invalid request method. Please submit the registration form normally.']);
    $redirectBack();
}

// 1. CSRF verification
if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    setFlash('pu_errors', ['Your security session expired or the CSRF token is invalid. Please try submitting again.']);
    $redirectBack();
}

// 2. Single-use submission token to prevent duplicate submissions
if (!consumeSubmissionToken($_POST['submission_token'] ?? null, 'add_pu')) {
    setFlash('pu_errors', ['Duplicate or expired form submission detected. Please review the form and submit once.']);
    $redirectBack();
}

// Preserve submitted input so users do not lose work on validation failure
$oldInput = [
    'state_id'                 => trim((string) ($_POST['state_id'] ?? '')),
    'lga_id'                   => trim((string) ($_POST['lga_id'] ?? '')),
    'ward_uniqueid'            => trim((string) ($_POST['ward_uniqueid'] ?? '')),
    'polling_unit_name'        => trim((string) ($_POST['polling_unit_name'] ?? '')),
    'polling_unit_number'      => trim((string) ($_POST['polling_unit_number'] ?? '')),
    'polling_unit_description' => trim((string) ($_POST['polling_unit_description'] ?? '')),
    'lat'                      => trim((string) ($_POST['lat'] ?? '')),
    'long'                     => trim((string) ($_POST['long'] ?? '')),
    'entered_by_user'          => trim((string) ($_POST['entered_by_user'] ?? '')),
    'scores'                   => is_array($_POST['scores'] ?? null) ? $_POST['scores'] : [],
];

$errors = [];

$stateId = parsePositiveInt($oldInput['state_id']);
$lgaId = parsePositiveInt($oldInput['lga_id']);
$wardUniqueId = parsePositiveInt($oldInput['ward_uniqueid']);

if ($stateId === null) {
    $errors[] = 'Please select a valid State.';
}
if ($lgaId === null) {
    $errors[] = 'Please select a valid Local Government Area (LGA).';
}
if ($wardUniqueId === null) {
    $errors[] = 'Please select a valid Ward.';
}

if ($oldInput['polling_unit_name'] === '') {
    $errors[] = 'Polling unit name is required.';
} elseif (mb_strlen($oldInput['polling_unit_name']) > 50 || strlen($oldInput['polling_unit_name']) > 50) {
    $errors[] = 'Polling unit name must not exceed 50 characters (database column limit).';
}

if ($oldInput['polling_unit_number'] === '') {
    $errors[] = 'Polling unit number / code is required.';
} elseif (mb_strlen($oldInput['polling_unit_number']) > 50 || strlen($oldInput['polling_unit_number']) > 50) {
    $errors[] = 'Polling unit number must not exceed 50 characters.';
}

if (mb_strlen($oldInput['polling_unit_description']) > 1000) {
    $errors[] = 'Polling unit description must not exceed 1,000 characters.';
}

$latValue = $oldInput['lat'];
$lngValue = $oldInput['long'];
if ($latValue !== '') {
    if (preg_match('/^-?\d+(?:\.\d+)?$/', $latValue) !== 1 || !is_finite((float) $latValue) || (float) $latValue < -90.0 || (float) $latValue > 90.0) {
        $errors[] = 'Latitude must be a valid decimal coordinate between -90 and 90.';
    }
}
if ($lngValue !== '') {
    if (preg_match('/^-?\d+(?:\.\d+)?$/', $lngValue) !== 1 || !is_finite((float) $lngValue) || (float) $lngValue < -180.0 || (float) $lngValue > 180.0) {
        $errors[] = 'Longitude must be a valid decimal coordinate between -180 and 180.';
    }
}
if (($latValue !== '' && $lngValue === '') || ($latValue === '' && $lngValue !== '')) {
    $errors[] = 'Please provide both Latitude and Longitude coordinates, or leave both blank.';
}

$enteredBy = $oldInput['entered_by_user'] !== '' ? $oldInput['entered_by_user'] : 'NaijaVote Operator';
if (mb_strlen($enteredBy) > 50 || strlen($enteredBy) > 50) {
    $errors[] = 'Entered-by name must not exceed 50 characters.';
}

try {
    $pdo = getDbConnection();

    // 3. Validate State -> LGA -> Ward relational hierarchy against actual DB rows
    $stateRow = null;
    $lgaRow = null;
    $wardRow = null;

    if ($stateId !== null) {
        $stStmt = $pdo->prepare('SELECT state_id, state_name FROM states WHERE state_id = :state_id LIMIT 1');
        $stStmt->execute([':state_id' => $stateId]);
        $stateRow = $stStmt->fetch();
        if (!$stateRow) {
            $errors[] = 'The selected State does not exist.';
        }
    }

    if ($lgaId !== null) {
        $lgaStmt = $pdo->prepare('SELECT uniqueid, lga_id, lga_name, state_id FROM lga WHERE lga_id = :lga_id LIMIT 1');
        $lgaStmt->execute([':lga_id' => $lgaId]);
        $lgaRow = $lgaStmt->fetch();
        if (!$lgaRow) {
            $errors[] = 'The selected LGA does not exist.';
        } elseif ($stateId !== null && (int) $lgaRow['state_id'] !== $stateId) {
            $errors[] = 'The selected LGA does not belong to the selected State.';
        }
    }

    if ($wardUniqueId !== null) {
        $wardStmt = $pdo->prepare('SELECT uniqueid, ward_id, ward_name, lga_id FROM ward WHERE uniqueid = :uniqueid LIMIT 1');
        $wardStmt->execute([':uniqueid' => $wardUniqueId]);
        $wardRow = $wardStmt->fetch();
        if (!$wardRow) {
            $errors[] = 'The selected Ward does not exist.';
        } elseif ($lgaId !== null && (int) $wardRow['lga_id'] !== $lgaId) {
            $errors[] = 'The selected Ward does not belong to the selected LGA.';
        }
    }

    // 4. Validate scores for EVERY registered party in the `party` table (zero allowed; negative/missing rejected)
    $registeredParties = getRegisteredParties($pdo);
    if ($registeredParties === []) {
        $errors[] = 'No political parties are registered in the database.';
    }

    $validatedScores = [];
    $totalVotes = 0;

    foreach ($registeredParties as $party) {
        $partyKey = (string) $party['partyid'];
        if (!array_key_exists($partyKey, $oldInput['scores'])) {
            $errors[] = sprintf('Vote score for %s (%s) is missing.', $party['canonical_code'], $party['full_name']);
            continue;
        }

        $parsedScore = parseNonNegativeInt($oldInput['scores'][$partyKey]);
        if ($parsedScore === null) {
            $errors[] = sprintf(
                'Vote score for %s (%s) must be a whole non-negative integer (0 or greater).',
                $party['canonical_code'],
                $party['full_name']
            );
            continue;
        }

        try {
            $storageCode = toStoragePartyCode($partyKey);
        } catch (InvalidArgumentException $ex) {
            $errors[] = $ex->getMessage();
            continue;
        }

        $validatedScores[] = [
            'partyid'      => $partyKey,
            'storage_code' => $storageCode,
            'full_name'    => (string) $party['full_name'],
            'score'        => $parsedScore,
        ];
        $totalVotes += $parsedScore;
    }

    if ($errors !== []) {
        setFlash('pu_errors', $errors);
        setFlash('pu_old', $oldInput);
        $redirectBack();
    }

    // 5. Execute Atomic PDO Transaction: Insert Polling Unit + All Party Result Rows
    $now = date('Y-m-d H:i:s');
    $clientIp = getClientIpAddress();

    $pdo->beginTransaction();

    $nextPuIdStmt = $pdo->prepare('SELECT COALESCE(MAX(polling_unit_id), 0) + 1 FROM polling_unit WHERE lga_id = :lga_id FOR UPDATE');
    $nextPuIdStmt->execute([':lga_id' => $lgaId]);
    $nextLocalPuId = (int) $nextPuIdStmt->fetchColumn();

    $insertPuSql = '
        INSERT INTO polling_unit (
            polling_unit_id,
            ward_id,
            lga_id,
            uniquewardid,
            polling_unit_number,
            polling_unit_name,
            polling_unit_description,
            lat,
            `long`,
            entered_by_user,
            date_entered,
            user_ip_address
        ) VALUES (
            :polling_unit_id,
            :ward_id,
            :lga_id,
            :uniquewardid,
            :polling_unit_number,
            :polling_unit_name,
            :polling_unit_description,
            :lat,
            :lng,
            :entered_by_user,
            :date_entered,
            :user_ip_address
        )
    ';
    $insertPuStmt = $pdo->prepare($insertPuSql);
    $insertPuStmt->execute([
        ':polling_unit_id'          => $nextLocalPuId,
        ':ward_id'                  => (int) $wardRow['ward_id'],
        ':lga_id'                   => (int) $lgaRow['lga_id'],
        ':uniquewardid'             => (int) $wardRow['uniqueid'],
        ':polling_unit_number'      => $oldInput['polling_unit_number'],
        ':polling_unit_name'        => $oldInput['polling_unit_name'],
        ':polling_unit_description' => $oldInput['polling_unit_description'] !== '' ? $oldInput['polling_unit_description'] : null,
        ':lat'                      => $latValue !== '' ? $latValue : null,
        ':lng'                      => $lngValue !== '' ? $lngValue : null,
        ':entered_by_user'          => $enteredBy,
        ':date_entered'             => $now,
        ':user_ip_address'          => $clientIp,
    ]);

    $newPuUniqueId = (int) $pdo->lastInsertId();
    if ($newPuUniqueId <= 0) {
        throw new RuntimeException('Failed to obtain generated polling_unit uniqueid.');
    }

    $insertResSql = '
        INSERT INTO announced_pu_results (
            polling_unit_uniqueid,
            party_abbreviation,
            party_score,
            entered_by_user,
            date_entered,
            user_ip_address
        ) VALUES (
            :polling_unit_uniqueid,
            :party_abbreviation,
            :party_score,
            :entered_by_user,
            :date_entered,
            :user_ip_address
        )
    ';
    $insertResStmt = $pdo->prepare($insertResSql);

    foreach ($validatedScores as $item) {
        $insertResStmt->execute([
            ':polling_unit_uniqueid' => (string) $newPuUniqueId,
            ':party_abbreviation'    => $item['storage_code'],
            ':party_score'           => $item['score'],
            ':entered_by_user'       => $enteredBy,
            ':date_entered'          => $now,
            ':user_ip_address'       => $clientIp,
        ]);
    }

    $pdo->commit();

    setFlash('pu_success', [
        'uniqueid'            => $newPuUniqueId,
        'polling_unit_id'     => $nextLocalPuId,
        'polling_unit_name'   => $oldInput['polling_unit_name'],
        'polling_unit_number' => $oldInput['polling_unit_number'],
        'state_name'          => (string) $stateRow['state_name'],
        'lga_name'            => (string) $lgaRow['lga_name'],
        'ward_name'           => (string) $wardRow['ward_name'],
        'total_votes'         => $totalVotes,
        'party_count'         => count($validatedScores),
        'scores'              => $validatedScores,
    ]);

    $redirectBack($newPuUniqueId);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[Action save-polling-unit] Transaction failed and rolled back: ' . $e->getMessage());
    setFlash('pu_errors', ['A database error prevented saving the polling unit. All changes were safely rolled back.']);
    setFlash('pu_old', $oldInput);
    $redirectBack();
}
