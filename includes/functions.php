<?php
declare(strict_types=1);

/**
 * Shared Domain Functions, Party Mapping, Validation, Formatting & Database Queries
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Direct access is forbidden.');
}

/**
 * Escape text safely for HTML context.
 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build a portable application URL relative to the detected base path.
 */
function appUrl(string $path = ''): string
{
    $base = getBaseUrl();
    $clean = ltrim($path, '/');
    if ($clean === '') {
        return $base !== '' ? $base . '/' : '/';
    }
    return ($base !== '' ? $base : '') . '/' . $clean;
}

/**
 * Send a JSON response with proper security/content headers and exit.
 *
 * @param array<string, mixed> $payload
 */
function jsonResponse(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, max-age=0');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Protect exported CSV cells against spreadsheet formula injection (=, +, -, @, tab, CR).
 */
function sanitizeCsvCell(string|int|float|null $value): string
{
    $str = (string) ($value ?? '');
    if ($str === '') {
        return '';
    }

    $trimmedLeading = ltrim($str, " \t\r\n");
    if ($trimmedLeading !== '' && in_array($trimmedLeading[0], ['=', '+', '-', '@'], true)) {
        return "'" . $str;
    }
    if (in_array($str[0], ["\t", "\r"], true)) {
        return "'" . $str;
    }

    return $str;
}

/**
 * Format an integer/number with thousands separators.
 */
function formatNumber(int|float|null $value): string
{
    return number_format((float) ($value ?? 0));
}

/**
 * Format legacy or modern MySQL datetime strings safely (handles '0000-00-00 00:00:00').
 */
function formatDate(?string $datetime, string $fallback = 'Legacy / Unrecorded'): string
{
    if ($datetime === null) {
        return $fallback;
    }
    $trimmed = trim($datetime);
    if ($trimmed === '' || str_starts_with($trimmed, '0000-00-00')) {
        return $fallback;
    }
    $ts = strtotime($trimmed);
    if ($ts === false || $ts <= 0) {
        return $fallback;
    }
    return date('M j, Y g:i A', $ts);
}

/**
 * Determine client IP address safely without trusting spoofable headers in general hosting.
 */
function getClientIpAddress(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return '0.0.0.0';
    }
    return substr($ip, 0, 50);
}

/**
 * Validate a strict positive integer ID from request input.
 */
function parsePositiveInt(mixed $raw): ?int
{
    if ($raw === null || is_array($raw)) {
        return null;
    }
    $str = trim((string) $raw);
    if ($str === '' || preg_match('/^[1-9][0-9]*$/', $str) !== 1) {
        return null;
    }
    $val = filter_var($str, FILTER_VALIDATE_INT);
    if ($val === false || $val <= 0) {
        return null;
    }
    return $val;
}

/**
 * Validate a non-negative integer (0 or positive) for vote scores.
 */
function parseNonNegativeInt(mixed $raw): ?int
{
    if ($raw === null || is_array($raw)) {
        return null;
    }
    $str = trim((string) $raw);
    if ($str === '' || preg_match('/^(0|[1-9][0-9]*)$/', $str) !== 1) {
        return null;
    }
    $val = filter_var($str, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000000]]);
    if ($val === false) {
        return null;
    }
    return $val;
}

/**
 * Map a stored `announced_pu_results.party_abbreviation` (CHAR(4)) to canonical `party.partyid`.
 */
function normalizePartyCode(string $code): string
{
    $upper = strtoupper(trim($code));
    return PARTY_STORAGE_TO_CANONICAL[$upper] ?? $upper;
}

/**
 * Map a canonical `party.partyid` to the `CHAR(4)` storage code for `announced_pu_results`.
 * Refuses blind truncation for unrecognized >4-char codes.
 */
function toStoragePartyCode(string $partyId): string
{
    $upper = strtoupper(trim($partyId));
    if (isset(PARTY_CANONICAL_TO_STORAGE[$upper])) {
        return PARTY_CANONICAL_TO_STORAGE[$upper];
    }
    if (strlen($upper) <= 4 && $upper !== '') {
        return $upper;
    }
    throw new InvalidArgumentException('Unmapped party abbreviation exceeds CHAR(4) column limit: ' . $upper);
}

/**
 * Resolve rich display metadata for any party code (canonical or stored CHAR(4)).
 *
 * @return array{raw_code:string, canonical_code:string, storage_code:string, party_name:string, color:string, is_mapped:bool}
 */
function getPartyMeta(string $code, ?string $dbPartyName = null): array
{
    $rawUpper = strtoupper(trim($code));
    $canonical = normalizePartyCode($rawUpper);
    $storage = PARTY_CANONICAL_TO_STORAGE[$canonical] ?? (strlen($canonical) <= 4 ? $canonical : $rawUpper);
    $meta = PARTY_DISPLAY_META[$canonical] ?? null;

    return [
        'raw_code'       => $rawUpper,
        'canonical_code' => $canonical,
        'storage_code'   => $storage,
        'party_name'     => $meta['name'] ?? ($dbPartyName !== null && $dbPartyName !== '' ? $dbPartyName : $canonical),
        'color'          => $meta['color'] ?? '#64748B',
        'is_mapped'      => $rawUpper !== $canonical || $storage !== $canonical,
    ];
}

/**
 * Retrieve all registered parties from the `party` table with verified metadata.
 *
 * @return array<int, array<string, mixed>>
 */
function getRegisteredParties(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT id, partyid, partyname FROM party ORDER BY id ASC');
    $rows = $stmt->fetchAll();

    $parties = [];
    foreach ($rows as $row) {
        $partyId = trim((string) $row['partyid']);
        $meta = getPartyMeta($partyId, trim((string) $row['partyname']));
        $parties[] = [
            'id'             => (int) $row['id'],
            'partyid'        => $partyId,
            'partyname'      => trim((string) $row['partyname']),
            'canonical_code' => $meta['canonical_code'],
            'storage_code'   => $meta['storage_code'],
            'full_name'      => $meta['party_name'],
            'color'          => $meta['color'],
            'is_mapped'      => $meta['is_mapped'],
        ];
    }

    return $parties;
}

/**
 * Fetch all states with count of LGAs per state.
 *
 * @return array<int, array<string, mixed>>
 */
function fetchAllStates(PDO $pdo): array
{
    $sql = '
        SELECT
            s.state_id,
            s.state_name,
            COUNT(l.uniqueid) AS lga_count
        FROM states s
        LEFT JOIN lga l ON l.state_id = s.state_id
        GROUP BY s.state_id, s.state_name
        ORDER BY (COUNT(l.uniqueid) > 0) DESC, s.state_name ASC
    ';
    return $pdo->query($sql)->fetchAll();
}

/**
 * Fetch LGAs belonging to a given state, including PU counts.
 *
 * @return array<int, array<string, mixed>>
 */
function fetchLgasByState(PDO $pdo, int $stateId): array
{
    $sql = '
        SELECT
            l.uniqueid,
            l.lga_id,
            l.lga_name,
            l.state_id,
            COALESCE(pu_stats.pu_count, 0) AS pu_count,
            COALESCE(res_stats.reporting_pu_count, 0) AS reporting_pu_count
        FROM lga l
        LEFT JOIN (
            SELECT lga_id, COUNT(*) AS pu_count
            FROM polling_unit
            WHERE lga_id > 0
            GROUP BY lga_id
        ) pu_stats ON pu_stats.lga_id = l.lga_id
        LEFT JOIN (
            SELECT pu.lga_id, COUNT(DISTINCT pu.uniqueid) AS reporting_pu_count
            FROM announced_pu_results apr
            INNER JOIN polling_unit pu ON pu.uniqueid = CAST(apr.polling_unit_uniqueid AS UNSIGNED)
            WHERE apr.polling_unit_uniqueid REGEXP "^[0-9]+$"
              AND pu.lga_id > 0
            GROUP BY pu.lga_id
        ) res_stats ON res_stats.lga_id = l.lga_id
        WHERE l.state_id = :state_id
        ORDER BY l.lga_name ASC
    ';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':state_id' => $stateId]);
    return $stmt->fetchAll();
}

/**
 * Fetch all LGAs across the database joined with state name and result coverage stats.
 *
 * @return array<int, array<string, mixed>>
 */
function fetchAllLgas(PDO $pdo): array
{
    $sql = '
        SELECT
            l.uniqueid,
            l.lga_id,
            l.lga_name,
            l.state_id,
            s.state_name,
            COALESCE(pu_stats.pu_count, 0) AS pu_count,
            COALESCE(res_stats.reporting_pu_count, 0) AS reporting_pu_count,
            COALESCE(res_stats.total_votes, 0) AS total_votes
        FROM lga l
        LEFT JOIN states s ON s.state_id = l.state_id
        LEFT JOIN (
            SELECT lga_id, COUNT(*) AS pu_count
            FROM polling_unit
            WHERE lga_id > 0
            GROUP BY lga_id
        ) pu_stats ON pu_stats.lga_id = l.lga_id
        LEFT JOIN (
            SELECT
                pu.lga_id,
                COUNT(DISTINCT pu.uniqueid) AS reporting_pu_count,
                SUM(apr.party_score) AS total_votes
            FROM announced_pu_results apr
            INNER JOIN polling_unit pu ON pu.uniqueid = CAST(apr.polling_unit_uniqueid AS UNSIGNED)
            WHERE apr.polling_unit_uniqueid REGEXP "^[0-9]+$"
              AND pu.lga_id > 0
            GROUP BY pu.lga_id
        ) res_stats ON res_stats.lga_id = l.lga_id
        ORDER BY l.lga_name ASC
    ';
    return $pdo->query($sql)->fetchAll();
}

/**
 * Fetch wards for an LGA using `ward.uniqueid` as the authoritative primary key
 * (avoids duplicate ward_id=0 collisions in Bomadi, Burutu, Warri North/South/South West).
 * In 'explorer' mode, includes a virtual 'unmapped' bucket if the LGA contains PUs
 * whose `uniquewardid` points outside the LGA or is missing.
 *
 * @return array<int, array<string, mixed>>
 */
function fetchWardsByLga(PDO $pdo, int $lgaId, string $mode = 'explorer'): array
{
    $sql = '
        SELECT
            w.uniqueid,
            w.ward_id,
            w.ward_name,
            w.lga_id,
            COALESCE(pu_cnt.pu_count, 0) AS pu_count
        FROM ward w
        LEFT JOIN (
            SELECT uniquewardid, lga_id, COUNT(*) AS pu_count
            FROM polling_unit
            WHERE lga_id > 0 AND uniquewardid > 0
            GROUP BY uniquewardid, lga_id
        ) pu_cnt ON pu_cnt.uniquewardid = w.uniqueid AND pu_cnt.lga_id = w.lga_id
        WHERE w.lga_id = :lga_id
        ORDER BY w.ward_name ASC, w.uniqueid ASC
    ';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':lga_id' => $lgaId]);
    $wards = $stmt->fetchAll();

    if ($mode !== 'registration') {
        $unmappedSql = '
            SELECT COUNT(*) AS cnt
            FROM polling_unit pu
            LEFT JOIN ward w ON w.uniqueid = pu.uniquewardid
            WHERE pu.lga_id = :lga_id
              AND (w.uniqueid IS NULL OR w.lga_id <> pu.lga_id)
        ';
        $unmappedStmt = $pdo->prepare($unmappedSql);
        $unmappedStmt->execute([':lga_id' => $lgaId]);
        $unmappedCount = (int) $unmappedStmt->fetchColumn();

        if ($unmappedCount > 0) {
            $wards[] = [
                'uniqueid'    => 'unmapped',
                'ward_id'     => null,
                'ward_name'   => 'Cross-LGA / Unmapped Ward PUs',
                'lga_id'      => $lgaId,
                'pu_count'    => $unmappedCount,
                'is_unmapped' => true,
            ];
        }
    }

    return $wards;
}

/**
 * Fetch polling units filtered by LGA and optional ward (`ward.uniqueid` or 'unmapped').
 *
 * @return array<int, array<string, mixed>>
 */
function fetchPollingUnitsFilter(PDO $pdo, int $lgaId, string $wardFilter = ''): array
{
    $baseSql = '
        SELECT
            pu.uniqueid,
            pu.polling_unit_id,
            pu.polling_unit_number,
            pu.polling_unit_name,
            pu.lga_id,
            pu.ward_id,
            pu.uniquewardid,
            w.ward_name,
            w.lga_id AS ward_lga_id,
            COALESCE(res.result_count, 0) AS result_count,
            COALESCE(res.total_votes, 0) AS total_votes
        FROM polling_unit pu
        LEFT JOIN ward w ON w.uniqueid = pu.uniquewardid
        LEFT JOIN (
            SELECT
                CAST(polling_unit_uniqueid AS UNSIGNED) AS pu_uid,
                COUNT(*) AS result_count,
                SUM(party_score) AS total_votes
            FROM announced_pu_results
            WHERE polling_unit_uniqueid REGEXP "^[0-9]+$"
            GROUP BY CAST(polling_unit_uniqueid AS UNSIGNED)
        ) res ON res.pu_uid = pu.uniqueid
        WHERE pu.lga_id = :lga_id
    ';

    $params = [':lga_id' => $lgaId];

    if ($wardFilter === 'unmapped') {
        $baseSql .= ' AND (w.uniqueid IS NULL OR w.lga_id <> pu.lga_id)';
    } elseif ($wardFilter !== '') {
        $wardUniqueId = parsePositiveInt($wardFilter);
        if ($wardUniqueId === null) {
            return [];
        }
        $baseSql .= ' AND pu.uniquewardid = :ward_uniqueid';
        $params[':ward_uniqueid'] = $wardUniqueId;
    }

    $baseSql .= ' ORDER BY (COALESCE(res.result_count, 0) > 0) DESC, pu.polling_unit_name ASC, pu.uniqueid ASC';

    $stmt = $pdo->prepare($baseSql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Retrieve complete metadata, aggregated party scores, and raw submission records for a polling unit.
 *
 * @return array<string, mixed>|null
 */
function fetchPollingUnitDetailAndResults(PDO $pdo, int $puUniqueId): ?array
{
    $puSql = '
        SELECT
            pu.uniqueid,
            pu.polling_unit_id,
            pu.ward_id,
            pu.lga_id,
            pu.uniquewardid,
            pu.polling_unit_number,
            pu.polling_unit_name,
            pu.polling_unit_description,
            pu.lat,
            pu.`long` AS lng,
            pu.entered_by_user,
            pu.date_entered,
            pu.user_ip_address,
            l.lga_name,
            s.state_id,
            s.state_name,
            w.uniqueid AS resolved_ward_uniqueid,
            w.ward_id AS resolved_ward_id,
            w.ward_name,
            w.lga_id AS ward_lga_id,
            wl.lga_name AS ward_lga_name
        FROM polling_unit pu
        LEFT JOIN lga l ON pu.lga_id = l.lga_id
        LEFT JOIN states s ON l.state_id = s.state_id
        LEFT JOIN ward w ON pu.uniquewardid = w.uniqueid
        LEFT JOIN lga wl ON w.lga_id = wl.lga_id
        WHERE pu.uniqueid = :uid
        LIMIT 1
    ';
    $puStmt = $pdo->prepare($puSql);
    $puStmt->execute([':uid' => $puUniqueId]);
    $pu = $puStmt->fetch();

    if (!$pu) {
        return null;
    }

    // Fallback ward lookup only when uniquewardid is missing/unlinked and both ward_id & lga_id > 0
    if (empty($pu['ward_name']) && (int) $pu['ward_id'] > 0 && (int) $pu['lga_id'] > 0) {
        $fallbackStmt = $pdo->prepare(
            'SELECT uniqueid, ward_id, ward_name, lga_id FROM ward WHERE ward_id = :ward_id AND lga_id = :lga_id LIMIT 1'
        );
        $fallbackStmt->execute([
            ':ward_id' => (int) $pu['ward_id'],
            ':lga_id'  => (int) $pu['lga_id'],
        ]);
        $fallbackWard = $fallbackStmt->fetch();
        if ($fallbackWard) {
            $pu['resolved_ward_uniqueid'] = $fallbackWard['uniqueid'];
            $pu['resolved_ward_id'] = $fallbackWard['ward_id'];
            $pu['ward_name'] = $fallbackWard['ward_name'];
            $pu['ward_lga_id'] = $fallbackWard['lga_id'];
        }
    }

    $aggSql = '
        SELECT
            apr.party_abbreviation,
            SUM(apr.party_score) AS votes,
            COUNT(*) AS entry_count
        FROM announced_pu_results apr
        WHERE apr.polling_unit_uniqueid REGEXP "^[0-9]+$"
          AND CAST(apr.polling_unit_uniqueid AS UNSIGNED) = :uid
        GROUP BY apr.party_abbreviation
        ORDER BY votes DESC, apr.party_abbreviation ASC
    ';
    $aggStmt = $pdo->prepare($aggSql);
    $aggStmt->execute([':uid' => $puUniqueId]);
    $aggRows = $aggStmt->fetchAll();

    $rawSql = '
        SELECT
            result_id,
            polling_unit_uniqueid,
            party_abbreviation,
            party_score,
            entered_by_user,
            date_entered,
            user_ip_address
        FROM announced_pu_results
        WHERE polling_unit_uniqueid REGEXP "^[0-9]+$"
          AND CAST(polling_unit_uniqueid AS UNSIGNED) = :uid
        ORDER BY date_entered ASC, result_id ASC
    ';
    $rawStmt = $pdo->prepare($rawSql);
    $rawStmt->execute([':uid' => $puUniqueId]);
    $rawRows = $rawStmt->fetchAll();

    $totalVotes = 0;
    $hasDuplicateEntries = false;
    foreach ($aggRows as $row) {
        $totalVotes += (int) $row['votes'];
        if ((int) $row['entry_count'] > 1) {
            $hasDuplicateEntries = true;
        }
    }

    $results = [];
    foreach ($aggRows as $row) {
        $votes = (int) $row['votes'];
        $meta = getPartyMeta((string) $row['party_abbreviation']);
        $results[] = [
            'stored_abbreviation'    => $meta['raw_code'],
            'canonical_abbreviation' => $meta['canonical_code'],
            'party_name'             => $meta['party_name'],
            'color'                  => $meta['color'],
            'is_mapped'              => $meta['is_mapped'],
            'votes'                  => $votes,
            'percentage'             => $totalVotes > 0 ? round(($votes / $totalVotes) * 100, 2) : 0.0,
            'entry_count'            => (int) $row['entry_count'],
        ];
    }

    $rawSubmissions = [];
    foreach ($rawRows as $raw) {
        $meta = getPartyMeta((string) $raw['party_abbreviation']);
        $rawSubmissions[] = [
            'result_id'          => (int) $raw['result_id'],
            'party_abbreviation' => $meta['raw_code'],
            'canonical_code'     => $meta['canonical_code'],
            'party_name'         => $meta['party_name'],
            'party_score'        => (int) $raw['party_score'],
            'entered_by_user'    => trim((string) $raw['entered_by_user']) !== '' ? trim((string) $raw['entered_by_user']) : 'Unspecified',
            'date_entered'       => formatDate((string) $raw['date_entered']),
            'user_ip_address'    => (string) $raw['user_ip_address'],
        ];
    }

    $anomalies = [];
    if ((int) $pu['lga_id'] <= 0) {
        $anomalies[] = 'This polling unit stub has no LGA or ward assignment in the historical dataset.';
    }
    if ($pu['ward_lga_id'] !== null && (int) $pu['lga_id'] > 0 && (int) $pu['ward_lga_id'] !== (int) $pu['lga_id']) {
        $anomalies[] = sprintf(
            'Historical ward reference anomaly: uniquewardid #%d (%s) belongs to LGA %s (#%d), while this polling unit is assigned to LGA %s (#%d).',
            (int) $pu['uniquewardid'],
            (string) ($pu['ward_name'] ?? 'Unknown'),
            (string) ($pu['ward_lga_name'] ?? 'Unknown'),
            (int) $pu['ward_lga_id'],
            (string) ($pu['lga_name'] ?? 'Unknown'),
            (int) $pu['lga_id']
        );
    }
    if ($hasDuplicateEntries) {
        $anomalies[] = sprintf(
            'Multiple submission batches detected (%d raw result rows for this polling unit). Party totals below sum all stored rows; expand the raw submission log to inspect individual entries.',
            count($rawSubmissions)
        );
    }

    $puName = trim((string) ($pu['polling_unit_name'] ?? ''));

    return [
        'polling_unit' => [
            'uniqueid'                 => (int) $pu['uniqueid'],
            'polling_unit_id'          => (int) $pu['polling_unit_id'],
            'polling_unit_number'      => trim((string) ($pu['polling_unit_number'] ?? '')),
            'polling_unit_name'        => $puName !== '' ? $puName : 'Unnamed Polling Unit #' . (int) $pu['uniqueid'],
            'polling_unit_description' => trim((string) ($pu['polling_unit_description'] ?? '')),
            'lat'                      => trim((string) ($pu['lat'] ?? '')),
            'long'                     => trim((string) ($pu['lng'] ?? '')),
            'state_id'                 => $pu['state_id'] !== null ? (int) $pu['state_id'] : null,
            'state_name'               => $pu['state_name'] ?? null,
            'lga_id'                   => (int) $pu['lga_id'],
            'lga_name'                 => $pu['lga_name'] ?? null,
            'ward_uniqueid'            => $pu['resolved_ward_uniqueid'] !== null ? (int) $pu['resolved_ward_uniqueid'] : null,
            'ward_id'                  => $pu['resolved_ward_id'] !== null ? (int) $pu['resolved_ward_id'] : (int) $pu['ward_id'],
            'ward_name'                => $pu['ward_name'] ?? null,
            'ward_lga_id'              => $pu['ward_lga_id'] !== null ? (int) $pu['ward_lga_id'] : null,
            'entered_by_user'          => trim((string) ($pu['entered_by_user'] ?? '')),
            'date_entered_formatted'   => formatDate($pu['date_entered'] !== null ? (string) $pu['date_entered'] : null),
        ],
        'summary' => [
            'total_votes'           => $totalVotes,
            'party_count'           => count($results),
            'raw_record_count'      => count($rawSubmissions),
            'has_results'           => count($results) > 0,
            'has_duplicate_entries' => $hasDuplicateEntries,
            'leading_party'         => $results[0] ?? null,
        ],
        'results'         => $results,
        'raw_submissions' => $rawSubmissions,
        'anomalies'       => $anomalies,
    ];
}

/**
 * Calculate summed party results for a selected LGA STRICTLY from `announced_pu_results`.
 * Never uses `announced_lga_results`.
 *
 * @return array<string, mixed>|null
 */
function fetchLgaAggregatedResults(PDO $pdo, int $lgaId): ?array
{
    $lgaStmt = $pdo->prepare('
        SELECT
            l.uniqueid,
            l.lga_id,
            l.lga_name,
            l.state_id,
            l.lga_description,
            s.state_name
        FROM lga l
        LEFT JOIN states s ON s.state_id = l.state_id
        WHERE l.lga_id = :lga_id
        LIMIT 1
    ');
    $lgaStmt->execute([':lga_id' => $lgaId]);
    $lga = $lgaStmt->fetch();

    if (!$lga) {
        return null;
    }

    $puCountStmt = $pdo->prepare('SELECT COUNT(*) FROM polling_unit WHERE lga_id = :lga_id');
    $puCountStmt->execute([':lga_id' => $lgaId]);
    $associatedPuCount = (int) $puCountStmt->fetchColumn();

    $coverageStmt = $pdo->prepare('
        SELECT
            COUNT(DISTINCT pu.uniqueid) AS reporting_pu_count,
            COUNT(apr.result_id) AS result_record_count
        FROM announced_pu_results apr
        INNER JOIN polling_unit pu
            ON pu.uniqueid = CAST(apr.polling_unit_uniqueid AS UNSIGNED)
        WHERE apr.polling_unit_uniqueid REGEXP "^[0-9]+$"
          AND pu.lga_id = :lga_id
    ');
    $coverageStmt->execute([':lga_id' => $lgaId]);
    $coverage = $coverageStmt->fetch() ?: ['reporting_pu_count' => 0, 'result_record_count' => 0];

    // Core Assessment Requirement Two aggregation query strictly on `announced_pu_results`
    $aggSql = '
        SELECT
            apr.party_abbreviation,
            SUM(apr.party_score) AS total_votes,
            COUNT(apr.result_id) AS record_count,
            COUNT(DISTINCT pu.uniqueid) AS pu_count
        FROM announced_pu_results apr
        INNER JOIN polling_unit pu
            ON pu.uniqueid = CAST(apr.polling_unit_uniqueid AS UNSIGNED)
        WHERE apr.polling_unit_uniqueid REGEXP "^[0-9]+$"
          AND pu.lga_id = :lga_id
        GROUP BY apr.party_abbreviation
        ORDER BY total_votes DESC, apr.party_abbreviation ASC
    ';
    $aggStmt = $pdo->prepare($aggSql);
    $aggStmt->execute([':lga_id' => $lgaId]);
    $aggRows = $aggStmt->fetchAll();

    $grandTotal = 0;
    foreach ($aggRows as $row) {
        $grandTotal += (int) $row['total_votes'];
    }

    $parties = [];
    $rank = 1;
    foreach ($aggRows as $row) {
        $votes = (int) $row['total_votes'];
        $meta = getPartyMeta((string) $row['party_abbreviation']);
        $parties[] = [
            'rank'                   => $rank++,
            'stored_abbreviation'    => $meta['raw_code'],
            'canonical_abbreviation' => $meta['canonical_code'],
            'party_name'             => $meta['party_name'],
            'color'                  => $meta['color'],
            'is_mapped'              => $meta['is_mapped'],
            'total_votes'            => $votes,
            'percentage'             => $grandTotal > 0 ? round(($votes / $grandTotal) * 100, 2) : 0.0,
            'record_count'           => (int) $row['record_count'],
            'pu_count'               => (int) $row['pu_count'],
        ];
    }

    // Contributing polling units breakdown (grouped separately before ward join to prevent multiplication)
    $puBreakdownSql = '
        SELECT
            pu.uniqueid,
            pu.polling_unit_number,
            pu.polling_unit_name,
            w.ward_name,
            COALESCE(res.record_count, 0) AS record_count,
            COALESCE(res.total_votes, 0) AS total_votes
        FROM polling_unit pu
        LEFT JOIN ward w ON w.uniqueid = pu.uniquewardid
        LEFT JOIN (
            SELECT
                CAST(polling_unit_uniqueid AS UNSIGNED) AS pu_uid,
                COUNT(*) AS record_count,
                SUM(party_score) AS total_votes
            FROM announced_pu_results
            WHERE polling_unit_uniqueid REGEXP "^[0-9]+$"
            GROUP BY CAST(polling_unit_uniqueid AS UNSIGNED)
        ) res ON res.pu_uid = pu.uniqueid
        WHERE pu.lga_id = :lga_id
        ORDER BY COALESCE(res.total_votes, 0) DESC, pu.polling_unit_name ASC, pu.uniqueid ASC
    ';
    $puStmt = $pdo->prepare($puBreakdownSql);
    $puStmt->execute([':lga_id' => $lgaId]);
    $pollingUnits = $puStmt->fetchAll();

    return [
        'lga' => [
            'uniqueid'        => (int) $lga['uniqueid'],
            'lga_id'          => (int) $lga['lga_id'],
            'lga_name'        => (string) $lga['lga_name'],
            'state_id'        => (int) $lga['state_id'],
            'state_name'      => (string) ($lga['state_name'] ?? 'Unknown'),
            'lga_description' => (string) ($lga['lga_description'] ?? ''),
        ],
        'summary' => [
            'associated_pu_count' => $associatedPuCount,
            'reporting_pu_count'  => (int) $coverage['reporting_pu_count'],
            'result_record_count' => (int) $coverage['result_record_count'],
            'total_votes'         => $grandTotal,
            'party_count'         => count($parties),
            'has_results'         => $grandTotal > 0 || (int) $coverage['result_record_count'] > 0,
            'leading_party'       => $parties[0] ?? null,
            'source_table'        => 'announced_pu_results',
        ],
        'parties'       => $parties,
        'polling_units' => $pollingUnits,
    ];
}

/**
 * Compute real-time database metrics and chart datasets for the dashboard.
 *
 * @return array<string, mixed>
 */
function fetchDashboardMetrics(PDO $pdo): array
{
    $countsSql = '
        SELECT
            (SELECT COUNT(*) FROM states) AS total_states,
            (SELECT COUNT(DISTINCT state_id) FROM lga) AS states_with_lgas,
            (SELECT COUNT(*) FROM lga) AS total_lgas,
            (SELECT COUNT(*) FROM ward) AS total_wards,
            (SELECT COUNT(*) FROM polling_unit) AS total_polling_units,
            (SELECT COUNT(*) FROM polling_unit WHERE lga_id > 0) AS named_polling_units,
            (SELECT COUNT(*) FROM polling_unit WHERE lga_id = 0) AS stub_polling_units,
            (SELECT COUNT(*) FROM announced_pu_results) AS total_result_records,
            (SELECT COALESCE(SUM(party_score), 0) FROM announced_pu_results) AS total_votes,
            (SELECT COUNT(DISTINCT CAST(polling_unit_uniqueid AS UNSIGNED))
             FROM announced_pu_results
             WHERE polling_unit_uniqueid REGEXP "^[0-9]+$") AS reporting_polling_units,
            (SELECT COUNT(*) FROM party) AS total_parties
    ';
    $counts = $pdo->query($countsSql)->fetch() ?: [];

    // Party totals across all announced polling unit results
    $partyTotalsStmt = $pdo->query('
        SELECT
            party_abbreviation,
            SUM(party_score) AS total_votes,
            COUNT(*) AS record_count
        FROM announced_pu_results
        GROUP BY party_abbreviation
        ORDER BY total_votes DESC, party_abbreviation ASC
    ');
    $partyRows = $partyTotalsStmt->fetchAll();

    $totalVotes = (int) ($counts['total_votes'] ?? 0);
    $partyOverview = [];
    foreach ($partyRows as $row) {
        $votes = (int) $row['total_votes'];
        $meta = getPartyMeta((string) $row['party_abbreviation']);
        $partyOverview[] = [
            'stored_abbreviation'    => $meta['raw_code'],
            'canonical_abbreviation' => $meta['canonical_code'],
            'party_name'             => $meta['party_name'],
            'color'                  => $meta['color'],
            'is_mapped'              => $meta['is_mapped'],
            'total_votes'            => $votes,
            'record_count'           => (int) $row['record_count'],
            'percentage'             => $totalVotes > 0 ? round(($votes / $totalVotes) * 100, 2) : 0.0,
        ];
    }

    // LGA results overview strictly aggregated from announced_pu_results
    $lgaOverview = fetchAllLgas($pdo);
    $lgasWithResults = 0;
    foreach ($lgaOverview as $lgaRow) {
        if ((int) $lgaRow['reporting_pu_count'] > 0) {
            $lgasWithResults++;
        }
    }
    $counts['lgas_with_results'] = $lgasWithResults;

    // Sort LGAs by total_votes descending for chart & overview table
    $lgaSorted = $lgaOverview;
    usort($lgaSorted, static function (array $a, array $b): int {
        $cmp = (int) $b['total_votes'] <=> (int) $a['total_votes'];
        if ($cmp !== 0) {
            return $cmp;
        }
        return strcmp((string) $a['lga_name'], (string) $b['lga_name']);
    });

    // Recently registered / latest polling units (prioritize valid non-zero date_entered, then uniqueid DESC)
    $recentPuSql = '
        SELECT
            pu.uniqueid,
            pu.polling_unit_number,
            pu.polling_unit_name,
            pu.lga_id,
            l.lga_name,
            w.ward_name,
            pu.entered_by_user,
            pu.date_entered,
            COALESCE(res.result_count, 0) AS result_count,
            COALESCE(res.total_votes, 0) AS total_votes
        FROM polling_unit pu
        LEFT JOIN lga l ON pu.lga_id = l.lga_id
        LEFT JOIN ward w ON pu.uniquewardid = w.uniqueid
        LEFT JOIN (
            SELECT
                CAST(polling_unit_uniqueid AS UNSIGNED) AS pu_uid,
                COUNT(*) AS result_count,
                SUM(party_score) AS total_votes
            FROM announced_pu_results
            WHERE polling_unit_uniqueid REGEXP "^[0-9]+$"
            GROUP BY CAST(polling_unit_uniqueid AS UNSIGNED)
        ) res ON res.pu_uid = pu.uniqueid
        WHERE pu.lga_id > 0
        ORDER BY
            (pu.date_entered IS NOT NULL AND pu.date_entered > "1000-01-01 00:00:00") DESC,
            pu.date_entered DESC,
            pu.uniqueid DESC
        LIMIT 8
    ';
    $recentPUs = $pdo->query($recentPuSql)->fetchAll();

    return [
        'counts'               => $counts,
        'party_overview'       => $partyOverview,
        'lga_overview'         => $lgaSorted,
        'recent_polling_units' => $recentPUs,
    ];
}

/**
 * Run live read-only data integrity & diagnostics checks across `bincomphptest`.
 *
 * @return array<string, mixed>
 */
function fetchDiagnosticsReport(PDO $pdo): array
{
    $tables = [
        'agentname',
        'announced_lga_results',
        'announced_pu_results',
        'announced_state_results',
        'announced_ward_results',
        'lga',
        'party',
        'polling_unit',
        'states',
        'ward',
    ];
    $tableCounts = [];
    foreach ($tables as $tbl) {
        // Table name comes exclusively from the hardcoded allowlist above
        $cnt = (int) $pdo->query("SELECT COUNT(*) FROM `{$tbl}`")->fetchColumn();
        $tableCounts[$tbl] = $cnt;
    }

    $registeredParties = getRegisteredParties($pdo);
    $puPartyCodes = $pdo->query('
        SELECT party_abbreviation, COUNT(*) AS rows_cnt, SUM(party_score) AS votes_sum
        FROM announced_pu_results
        GROUP BY party_abbreviation
        ORDER BY party_abbreviation ASC
    ')->fetchAll();

    $missingLgaUnits = (int) $pdo->query('SELECT COUNT(*) FROM polling_unit WHERE lga_id IS NULL OR lga_id = 0')->fetchColumn();
    $missingWardUnits = (int) $pdo->query('SELECT COUNT(*) FROM polling_unit WHERE ward_id IS NULL OR ward_id = 0')->fetchColumn();
    $missingUniqueWardUnits = (int) $pdo->query('SELECT COUNT(*) FROM polling_unit WHERE uniquewardid IS NULL OR uniquewardid = 0')->fetchColumn();

    $crossLgaWardUnits = $pdo->query('
        SELECT pu.uniqueid, pu.polling_unit_name, pu.lga_id, l1.lga_name AS pu_lga_name,
               pu.uniquewardid, w.ward_name, w.lga_id AS ward_lga_id, l2.lga_name AS ward_lga_name
        FROM polling_unit pu
        INNER JOIN ward w ON pu.uniquewardid = w.uniqueid
        LEFT JOIN lga l1 ON pu.lga_id = l1.lga_id
        LEFT JOIN lga l2 ON w.lga_id = l2.lga_id
        WHERE pu.lga_id > 0 AND w.lga_id <> pu.lga_id
    ')->fetchAll();

    $orphanedPuResults = $pdo->query('
        SELECT apr.result_id, apr.polling_unit_uniqueid, apr.party_abbreviation, apr.party_score
        FROM announced_pu_results apr
        LEFT JOIN polling_unit pu
            ON apr.polling_unit_uniqueid REGEXP "^[0-9]+$"
           AND pu.uniqueid = CAST(apr.polling_unit_uniqueid AS UNSIGNED)
        WHERE pu.uniqueid IS NULL
    ')->fetchAll();

    $orphanedAgents = $pdo->query('
        SELECT a.name_id, a.firstname, a.lastname, a.pollingunit_uniqueid
        FROM agentname a
        LEFT JOIN polling_unit pu ON pu.uniqueid = a.pollingunit_uniqueid
        WHERE pu.uniqueid IS NULL
    ')->fetchAll();

    $duplicateBatches = $pdo->query('
        SELECT
            polling_unit_uniqueid,
            party_abbreviation,
            COUNT(*) AS entry_count,
            GROUP_CONCAT(party_score ORDER BY result_id SEPARATOR ", ") AS scores
        FROM announced_pu_results
        GROUP BY polling_unit_uniqueid, party_abbreviation
        HAVING COUNT(*) > 1
    ')->fetchAll();

    $lgasWithoutPus = $pdo->query('
        SELECT l.lga_id, l.lga_name
        FROM lga l
        LEFT JOIN polling_unit pu ON pu.lga_id = l.lga_id
        WHERE pu.uniqueid IS NULL
        ORDER BY l.lga_name ASC
    ')->fetchAll();

    $namedPusWithoutResults = (int) $pdo->query('
        SELECT COUNT(*)
        FROM polling_unit pu
        LEFT JOIN (
            SELECT DISTINCT CAST(polling_unit_uniqueid AS UNSIGNED) AS pu_uid
            FROM announced_pu_results
            WHERE polling_unit_uniqueid REGEXP "^[0-9]+$"
        ) res ON res.pu_uid = pu.uniqueid
        WHERE pu.lga_id > 0 AND res.pu_uid IS NULL
    ')->fetchColumn();

    $zeroWardIdLgas = $pdo->query('
        SELECT w.lga_id, l.lga_name, COUNT(*) AS ward_count
        FROM ward w
        LEFT JOIN lga l ON l.lga_id = w.lga_id
        WHERE w.ward_id = 0
        GROUP BY w.lga_id, l.lga_name
        ORDER BY w.lga_id ASC
    ')->fetchAll();

    return [
        'table_counts'              => $tableCounts,
        'registered_parties'        => $registeredParties,
        'pu_party_codes'            => $puPartyCodes,
        'missing_lga_units'         => $missingLgaUnits,
        'missing_ward_units'        => $missingWardUnits,
        'missing_uniqueward_units'  => $missingUniqueWardUnits,
        'cross_lga_ward_units'      => $crossLgaWardUnits,
        'orphaned_pu_results'       => $orphanedPuResults,
        'orphaned_agents'           => $orphanedAgents,
        'duplicate_batches'         => $duplicateBatches,
        'lgas_without_pus'          => $lgasWithoutPus,
        'named_pus_without_results' => $namedPusWithoutResults,
        'zero_ward_id_lgas'         => $zeroWardIdLgas,
    ];
}
