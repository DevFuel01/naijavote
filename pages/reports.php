<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$reportType = trim((string) ($_GET['report_type'] ?? 'lga'));
if (!in_array($reportType, ['pu', 'lga', 'diagnostics'], true)) {
    $reportType = 'lga';
}

$rawPuParam = trim((string) ($_GET['pu_uniqueid'] ?? ''));
$rawLgaParam = trim((string) ($_GET['lga_id'] ?? ''));
$puUniqueId = $rawPuParam !== '' ? parsePositiveInt($rawPuParam) : null;
$lgaId = $rawLgaParam !== '' ? parsePositiveInt($rawLgaParam) : null;
$exportCsv = ($_GET['export'] ?? '') === 'csv';

$error = null;
$puReport = null;
$lgaReport = null;
$allLgasSummary = [];
$diagnostics = null;
$pollingUnitsList = [];
$lgasList = [];

try {
    $pdo = getDbConnection();

    // Load selector options for report tabs
    $lgasList = fetchAllLgas($pdo);
    $puListStmt = $pdo->query('
        SELECT
            pu.uniqueid,
            pu.polling_unit_name,
            pu.polling_unit_number,
            l.lga_name,
            COALESCE(res.result_count, 0) AS result_count
        FROM polling_unit pu
        LEFT JOIN lga l ON pu.lga_id = l.lga_id
        LEFT JOIN (
            SELECT CAST(polling_unit_uniqueid AS UNSIGNED) AS pu_uid, COUNT(*) AS result_count
            FROM announced_pu_results
            WHERE polling_unit_uniqueid REGEXP "^[0-9]+$"
            GROUP BY CAST(polling_unit_uniqueid AS UNSIGNED)
        ) res ON res.pu_uid = pu.uniqueid
        WHERE pu.lga_id > 0
        ORDER BY (COALESCE(res.result_count, 0) > 0) DESC, pu.uniqueid ASC
    ');
    $pollingUnitsList = $puListStmt->fetchAll();

    if ($reportType === 'pu') {
        if ($rawPuParam !== '' && $puUniqueId === null) {
            $error = 'Invalid polling unit ID provided.';
        } else {
            $targetPu = $puUniqueId ?? (isset($pollingUnitsList[0]['uniqueid']) ? (int) $pollingUnitsList[0]['uniqueid'] : null);
            if ($targetPu !== null) {
                $puUniqueId = $targetPu;
                $puReport = fetchPollingUnitDetailAndResults($pdo, $targetPu);
                if ($puReport === null) {
                    $error = 'Polling unit #' . $targetPu . ' was not found.';
                }
            }
        }
    } elseif ($reportType === 'lga') {
        if ($rawLgaParam !== '' && $lgaId === null) {
            $error = 'Invalid LGA ID provided.';
        } elseif ($lgaId !== null) {
            $lgaReport = fetchLgaAggregatedResults($pdo, $lgaId);
            if ($lgaReport === null) {
                $error = 'LGA #' . $lgaId . ' was not found.';
            }
        } else {
            $allLgasSummary = $lgasList;
        }
    } else {
        $diagnostics = fetchDiagnosticsReport($pdo);
    }

    // Handle CSV Export before emitting HTML
    if ($exportCsv && $error === null) {
        $generatedAt = date('Y-m-d H:i:s');

        $streamCsv = static function (string $filename, array $headerRows, array $columns, array $dataRows): never {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, max-age=0');

            $out = fopen('php://output', 'wb');
            if ($out === false) {
                exit;
            }
            // UTF-8 BOM for Excel compatibility
            fwrite($out, "\xEF\xBB\xBF");

            foreach ($headerRows as $metaRow) {
                fputcsv($out, array_map('sanitizeCsvCell', $metaRow));
            }
            fputcsv($out, []);
            fputcsv($out, array_map('sanitizeCsvCell', $columns));

            foreach ($dataRows as $row) {
                fputcsv($out, array_map('sanitizeCsvCell', $row));
            }
            fclose($out);
            exit;
        };

        if ($reportType === 'pu' && $puReport !== null) {
            $pu = $puReport['polling_unit'];
            $rows = [];
            foreach ($puReport['results'] as $r) {
                $rows[] = [
                    $r['canonical_abbreviation'],
                    $r['stored_abbreviation'],
                    $r['party_name'],
                    $r['votes'],
                    number_format((float) $r['percentage'], 2) . '%',
                ];
            }
            $rows[] = ['TOTAL', '', 'All Parties Combined', $puReport['summary']['total_votes'], '100.00%'];

            $streamCsv(
                'naijavote-pu-' . $pu['uniqueid'] . '-results.csv',
                [
                    ['Application', APP_NAME . ' — ' . APP_SUBTITLE],
                    ['Report Type', 'Polling Unit Announced Results'],
                    ['Location', ($pu['state_name'] ?? 'Unassigned') . ' / ' . ($pu['lga_name'] ?? 'Unassigned') . ' / ' . ($pu['ward_name'] ?? 'Unassigned')],
                    ['Polling Unit', $pu['polling_unit_name'] . ' (ID #' . $pu['uniqueid'] . ')'],
                    ['Generated At', $generatedAt],
                    ['Disclaimer', APP_DATA_NOTICE],
                ],
                ['Party', 'Stored Code', 'Full Party Name', 'Votes', 'Vote Share'],
                $rows
            );
        } elseif ($reportType === 'lga' && $lgaReport !== null) {
            $lga = $lgaReport['lga'];
            $rows = [];
            foreach ($lgaReport['parties'] as $p) {
                $rows[] = [
                    $p['rank'],
                    $p['canonical_abbreviation'],
                    $p['stored_abbreviation'],
                    $p['party_name'],
                    $p['record_count'],
                    $p['total_votes'],
                    number_format((float) $p['percentage'], 2) . '%',
                ];
            }
            $rows[] = ['', 'TOTAL', '', 'All Parties Combined', $lgaReport['summary']['result_record_count'], $lgaReport['summary']['total_votes'], '100.00%'];

            $streamCsv(
                'naijavote-lga-' . $lga['lga_id'] . '-totals.csv',
                [
                    ['Application', APP_NAME . ' — ' . APP_SUBTITLE],
                    ['Report Type', 'LGA Summed Party Results (from announced_pu_results)'],
                    ['Location', $lga['state_name'] . ' State / ' . $lga['lga_name'] . ' LGA (lga_id #' . $lga['lga_id'] . ')'],
                    ['Associated PUs', $lgaReport['summary']['associated_pu_count']],
                    ['Reporting PUs', $lgaReport['summary']['reporting_pu_count']],
                    ['Generated At', $generatedAt],
                    ['Disclaimer', APP_DATA_NOTICE],
                ],
                ['Rank', 'Party', 'Stored Code', 'Full Party Name', 'Result Rows', 'Total Votes', 'Vote Share'],
                $rows
            );
        } elseif ($reportType === 'lga' && $lgaReport === null) {
            $rows = [];
            foreach ($allLgasSummary as $row) {
                $rows[] = [
                    $row['lga_id'],
                    $row['lga_name'],
                    $row['state_name'] ?? 'Delta',
                    $row['pu_count'],
                    $row['reporting_pu_count'],
                    $row['total_votes'],
                ];
            }
            $streamCsv(
                'naijavote-all-lgas-summary.csv',
                [
                    ['Application', APP_NAME . ' — ' . APP_SUBTITLE],
                    ['Report Type', 'All LGAs Polling-Unit Aggregation Summary'],
                    ['Location', 'All Recorded LGAs'],
                    ['Generated At', $generatedAt],
                    ['Disclaimer', APP_DATA_NOTICE],
                ],
                ['LGA ID', 'LGA Name', 'State', 'Associated PUs', 'Reporting PUs', 'Summed PU Votes'],
                $rows
            );
        } elseif ($reportType === 'diagnostics' && $diagnostics !== null) {
            $rows = [];
            foreach ($diagnostics['table_counts'] as $tbl => $cnt) {
                $rows[] = ['Table Row Count', $tbl, $cnt, 'Verified live count'];
            }
            $rows[] = ['Data Quality', 'Polling units missing LGA ID (lga_id = 0)', $diagnostics['missing_lga_units'], 'Coordinate-only stubs'];
            $rows[] = ['Data Quality', 'Polling units missing ward_id (ward_id = 0)', $diagnostics['missing_ward_units'], 'Uses uniquewardid when available'];
            $rows[] = ['Data Quality', 'Cross-LGA uniquewardid references', count($diagnostics['cross_lga_ward_units']), 'Preserves pu.lga_id as authoritative'];
            $rows[] = ['Data Quality', 'Orphaned announced_pu_results rows', count($diagnostics['orphaned_pu_results']), 'PU reference check'];
            $rows[] = ['Data Quality', 'Orphaned agentname rows', count($diagnostics['orphaned_agents']), 'Legacy agent stubs'];
            $rows[] = ['Data Quality', 'LGAs without polling units', count($diagnostics['lgas_without_pus']), 'Empty in historical dump'];
            $rows[] = ['Data Quality', 'Located PUs without announced results', $diagnostics['named_pus_without_results'], 'No entries in announced_pu_results'];

            $streamCsv(
                'naijavote-database-diagnostics.csv',
                [
                    ['Application', APP_NAME . ' — ' . APP_SUBTITLE],
                    ['Report Type', 'Database Integrity & Diagnostics Audit'],
                    ['Generated At', $generatedAt],
                    ['Disclaimer', APP_DATA_NOTICE],
                ],
                ['Category', 'Metric', 'Value', 'Notes'],
                $rows
            );
        }
    }
} catch (Throwable $e) {
    error_log('[Page reports] ' . $e->getMessage());
    $error = 'Unable to generate report data at this time.';
}

$pageTitle = 'Reports & Diagnostics';
$pageSubtitle = 'Generate print-ready election reports, export sanitized CSV files, and audit database quality.';
$currentPage = 'reports';
$generatedAtDisplay = date('M j, Y g:i A');

require __DIR__ . '/../includes/header.php';
?>

<!-- Print-Only Header -->
<div class="nv-print-header">
    <div class="d-flex justify-content-between align-items-end">
        <div>
            <h1 class="h3 fw-bold mb-1"><?= e(APP_NAME) ?> &mdash; <?= e(APP_SUBTITLE) ?></h1>
            <div class="small text-muted">
                <?php if ($reportType === 'pu' && $puReport !== null): ?>
                    Report: Polling Unit Results &bull; Location: <?= e(($puReport['polling_unit']['state_name'] ?? 'Unassigned') . ' / ' . ($puReport['polling_unit']['lga_name'] ?? 'Unassigned') . ' / ' . $puReport['polling_unit']['polling_unit_name']) ?>
                <?php elseif ($reportType === 'lga' && $lgaReport !== null): ?>
                    Report: LGA Party Totals &bull; Location: <?= e($lgaReport['lga']['state_name'] . ' / ' . $lgaReport['lga']['lga_name'] . ' LGA') ?>
                <?php elseif ($reportType === 'lga'): ?>
                    Report: All LGAs Summary (Aggregated from Polling Unit Results)
                <?php else: ?>
                    Report: Database Integrity &amp; Data Quality Audit
                <?php endif; ?>
            </div>
        </div>
        <div class="text-end small">
            <div><strong>Generated:</strong> <?= e($generatedAtDisplay) ?></div>
            <div class="text-muted">Historical 2011 Assessment Dataset</div>
        </div>
    </div>
    <p class="small text-muted mt-2 mb-0"><?= e(APP_DATA_NOTICE) ?></p>
</div>

<!-- Report Mode Switcher & Actions -->
<div class="nv-card mb-4 d-print-none">
    <div class="nv-card-header">
        <ul class="nav nav-pills gap-1" role="tablist">
            <li class="nav-item">
                <a class="nav-link<?= $reportType === 'lga' ? ' active' : '' ?>" href="<?= e(appUrl('pages/reports.php?report_type=lga')) ?>">
                    <i class="bi bi-bar-chart me-1"></i> LGA Totals Report
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link<?= $reportType === 'pu' ? ' active' : '' ?>" href="<?= e(appUrl('pages/reports.php?report_type=pu')) ?>">
                    <i class="bi bi-card-checklist me-1"></i> Polling-Unit Report
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link<?= $reportType === 'diagnostics' ? ' active' : '' ?>" href="<?= e(appUrl('pages/reports.php?report_type=diagnostics')) ?>">
                    <i class="bi bi-shield-check me-1"></i> Database Diagnostics
                </a>
            </li>
        </ul>

        <div class="d-flex align-items-center gap-2">
            <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-printer me-1"></i> Print Report
            </button>
            <?php
            $csvParams = ['report_type' => $reportType, 'export' => 'csv'];
            if ($reportType === 'pu' && $puUniqueId !== null) {
                $csvParams['pu_uniqueid'] = $puUniqueId;
            } elseif ($reportType === 'lga' && $lgaId !== null) {
                $csvParams['lga_id'] = $lgaId;
            }
            $csvUrl = appUrl('pages/reports.php?' . http_build_query($csvParams));
            ?>
            <a href="<?= e($csvUrl) ?>" class="btn btn-sm btn-success">
                <i class="bi bi-download me-1"></i> Export CSV
            </a>
        </div>
    </div>

    <?php if ($reportType === 'pu'): ?>
        <div class="nv-card-body">
            <form method="GET" action="<?= e(appUrl('pages/reports.php')) ?>" class="row g-3 align-items-end">
                <input type="hidden" name="report_type" value="pu">
                <div class="col-12 col-md-9">
                    <label for="nvReportPu" class="form-label small fw-semibold">Select Polling Unit</label>
                    <select name="pu_uniqueid" id="nvReportPu" class="form-select">
                        <?php foreach ($pollingUnitsList as $item): ?>
                            <option value="<?= e((string) $item['uniqueid']) ?>"<?= ($puUniqueId === (int) $item['uniqueid']) ? ' selected' : '' ?>>
                                #<?= e((string) $item['uniqueid']) ?> &mdash; <?= e(trim((string) $item['polling_unit_name']) ?: 'Unnamed PU') ?>
                                (<?= e($item['lga_name'] ?? 'Unknown LGA') ?>, <?= e((string) $item['result_count']) ?> result rows)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <button type="submit" class="btn btn-primary w-100">Generate Report</button>
                </div>
            </form>
        </div>
    <?php elseif ($reportType === 'lga'): ?>
        <div class="nv-card-body">
            <form method="GET" action="<?= e(appUrl('pages/reports.php')) ?>" class="row g-3 align-items-end">
                <input type="hidden" name="report_type" value="lga">
                <div class="col-12 col-md-9">
                    <label for="nvReportLga" class="form-label small fw-semibold">Select LGA Scope</label>
                    <select name="lga_id" id="nvReportLga" class="form-select">
                        <option value="">All LGAs Comparative Summary (<?= e((string) count($lgasList)) ?> LGAs)</option>
                        <?php foreach ($lgasList as $item): ?>
                            <option value="<?= e((string) $item['lga_id']) ?>"<?= ($lgaId === (int) $item['lga_id']) ? ' selected' : '' ?>>
                                <?= e((string) $item['lga_name']) ?> &mdash; <?= e((string) $item['reporting_pu_count']) ?> reporting PUs (<?= e(formatNumber((int) $item['total_votes'])) ?> votes)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <button type="submit" class="btn btn-primary w-100">Generate Report</button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php if ($error !== null): ?>
    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
<?php elseif ($reportType === 'pu' && $puReport !== null): ?>
    <?php $pu = $puReport['polling_unit']; ?>
    <div class="nv-card">
        <div class="nv-card-header">
            <div>
                <h2 class="nv-card-title"><?= e($pu['polling_unit_name']) ?> (ID #<?= e((string) $pu['uniqueid']) ?>)</h2>
                <div class="small text-muted">
                    <?= e($pu['state_name'] ?? 'Unassigned') ?> State &bull; <?= e($pu['lga_name'] ?? 'Unassigned') ?> LGA &bull; <?= e($pu['ward_name'] ?? 'Unassigned Ward') ?>
                </div>
            </div>
            <div class="text-end small text-muted">Generated: <?= e($generatedAtDisplay) ?></div>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered mb-0">
                <thead>
                    <tr>
                        <th>Party</th>
                        <th>Stored DB Code</th>
                        <th>Full Party Name</th>
                        <th class="text-end">Votes</th>
                        <th class="text-end">Percentage</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($puReport['results'])): ?>
                        <tr><td colspan="5" class="text-center py-4 text-muted">No announced results recorded for this polling unit.</td></tr>
                    <?php else: ?>
                        <?php foreach ($puReport['results'] as $r): ?>
                            <tr>
                                <td class="fw-bold"><?= e((string) $r['canonical_abbreviation']) ?></td>
                                <td><code><?= e((string) $r['stored_abbreviation']) ?></code></td>
                                <td><?= e((string) $r['party_name']) ?></td>
                                <td class="text-end nv-tabular"><?= e(formatNumber((int) $r['votes'])) ?></td>
                                <td class="text-end nv-tabular"><?= e(number_format((float) $r['percentage'], 2)) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td colspan="3">Total Votes</td>
                        <td class="text-end nv-tabular"><?= e(formatNumber((int) $puReport['summary']['total_votes'])) ?></td>
                        <td class="text-end nv-tabular"><?= !empty($puReport['results']) ? '100.00%' : '0.00%' ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

<?php elseif ($reportType === 'lga' && $lgaReport !== null): ?>
    <?php $lga = $lgaReport['lga']; ?>
    <div class="nv-card">
        <div class="nv-card-header">
            <div>
                <h2 class="nv-card-title"><?= e($lga['lga_name']) ?> LGA &mdash; Summed Polling-Unit Report</h2>
                <div class="small text-muted">
                    <?= e($lga['state_name']) ?> State &bull;
                    <?= e((string) $lgaReport['summary']['associated_pu_count']) ?> associated PUs &bull;
                    <?= e((string) $lgaReport['summary']['reporting_pu_count']) ?> reporting PUs &bull;
                    Source: <code>announced_pu_results</code>
                </div>
            </div>
            <div class="text-end small text-muted">Generated: <?= e($generatedAtDisplay) ?></div>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered mb-0">
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Party</th>
                        <th>Stored DB Code</th>
                        <th>Full Party Name</th>
                        <th class="text-end">Records</th>
                        <th class="text-end">Total Votes</th>
                        <th class="text-end">Share</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($lgaReport['parties'])): ?>
                        <tr><td colspan="7" class="text-center py-4 text-muted">No polling-unit result records exist for this LGA.</td></tr>
                    <?php else: ?>
                        <?php foreach ($lgaReport['parties'] as $p): ?>
                            <tr>
                                <td class="nv-tabular">#<?= e((string) $p['rank']) ?></td>
                                <td class="fw-bold"><?= e((string) $p['canonical_abbreviation']) ?></td>
                                <td><code><?= e((string) $p['stored_abbreviation']) ?></code></td>
                                <td><?= e((string) $p['party_name']) ?></td>
                                <td class="text-end nv-tabular"><?= e((string) $p['record_count']) ?></td>
                                <td class="text-end nv-tabular fw-semibold"><?= e(formatNumber((int) $p['total_votes'])) ?></td>
                                <td class="text-end nv-tabular"><?= e(number_format((float) $p['percentage'], 2)) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td colspan="4">Grand Total</td>
                        <td class="text-end nv-tabular"><?= e(formatNumber((int) $lgaReport['summary']['result_record_count'])) ?></td>
                        <td class="text-end nv-tabular"><?= e(formatNumber((int) $lgaReport['summary']['total_votes'])) ?></td>
                        <td class="text-end nv-tabular"><?= !empty($lgaReport['parties']) ? '100.00%' : '0.00%' ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

<?php elseif ($reportType === 'lga'): ?>
    <div class="nv-card">
        <div class="nv-card-header">
            <div>
                <h2 class="nv-card-title">All LGAs Polling-Unit Aggregation Report</h2>
                <div class="small text-muted">Each LGA summed strictly from <code>announced_pu_results</code></div>
            </div>
            <div class="text-end small text-muted">Generated: <?= e($generatedAtDisplay) ?></div>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-hover mb-0">
                <thead>
                    <tr>
                        <th>LGA ID</th>
                        <th>LGA Name</th>
                        <th>State</th>
                        <th class="text-end">Associated PUs</th>
                        <th class="text-end">Reporting PUs</th>
                        <th class="text-end">Summed PU Votes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $grandTotal = 0;
                    foreach ($allLgasSummary as $row):
                        $grandTotal += (int) $row['total_votes'];
                        ?>
                        <tr>
                            <td class="nv-tabular">#<?= e((string) $row['lga_id']) ?></td>
                            <td class="fw-semibold">
                                <a href="<?= e(appUrl('pages/reports.php?report_type=lga&lga_id=' . $row['lga_id'])) ?>" class="text-decoration-none">
                                    <?= e((string) $row['lga_name']) ?>
                                </a>
                            </td>
                            <td><?= e($row['state_name'] ?? 'Delta') ?></td>
                            <td class="text-end nv-tabular"><?= e((string) $row['pu_count']) ?></td>
                            <td class="text-end nv-tabular"><?= e((string) $row['reporting_pu_count']) ?></td>
                            <td class="text-end nv-tabular fw-semibold"><?= e(formatNumber((int) $row['total_votes'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td colspan="5">Total Recorded Votes Across All Reporting Polling Units</td>
                        <td class="text-end nv-tabular"><?= e(formatNumber($grandTotal)) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

<?php elseif ($reportType === 'diagnostics' && $diagnostics !== null): ?>
    <div class="row g-4">
        <div class="col-12 col-lg-5">
            <div class="nv-card h-100">
                <div class="nv-card-header">
                    <h2 class="nv-card-title">Table Row Counts (Live MySQL)</h2>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>Table Name</th>
                                <th class="text-end">Records</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($diagnostics['table_counts'] as $tbl => $cnt): ?>
                                <tr>
                                    <td><code><?= e($tbl) ?></code></td>
                                    <td class="text-end nv-tabular fw-semibold"><?= e(formatNumber($cnt)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="nv-card h-100">
                <div class="nv-card-header">
                    <h2 class="nv-card-title">Party Abbreviation Mapping Verification</h2>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>DB <code>partyid</code></th>
                                <th>Mapped Result Code</th>
                                <th>Verified Full Name</th>
                                <th class="text-end">Historical Rows</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $puCodeCounts = [];
                            foreach ($diagnostics['pu_party_codes'] as $c) {
                                $puCodeCounts[strtoupper((string) $c['party_abbreviation'])] = (int) $c['rows_cnt'];
                            }
                            foreach ($diagnostics['registered_parties'] as $p):
                                $rowsCnt = $puCodeCounts[$p['storage_code']] ?? 0;
                                ?>
                                <tr>
                                    <td class="fw-bold"><?= e((string) $p['partyid']) ?></td>
                                    <td>
                                        <code><?= e((string) $p['storage_code']) ?></code>
                                        <?php if ($p['is_mapped']): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border ms-1">CHAR(4) mapped</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e((string) $p['full_name']) ?></td>
                                    <td class="text-end nv-tabular"><?= e((string) $rowsCnt) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="nv-card">
                <div class="nv-card-header">
                    <div>
                        <h2 class="nv-card-title">Historical Data Quality &amp; Anomaly Checks</h2>
                        <p class="small text-muted mb-0">Read-only diagnostic findings; original assessment rows are never modified or deleted.</p>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th>Diagnostic Check</th>
                                <th class="text-end">Observed Count</th>
                                <th>Details &amp; Application Handling</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="fw-semibold">Polling units missing LGA ID (<code>lga_id = 0</code>)</td>
                                <td class="text-end nv-tabular fw-bold"><?= e(formatNumber((int) $diagnostics['missing_lga_units'])) ?></td>
                                <td class="small text-muted">IDs #110&ndash;#279 contain GPS coordinates only; excluded from LGA vote totals and labeled as Legacy Coordinate Stubs.</td>
                            </tr>
                            <tr>
                                <td class="fw-semibold">Polling units with <code>ward_id = 0</code> / missing <code>uniquewardid</code></td>
                                <td class="text-end nv-tabular fw-bold"><?= e((string) $diagnostics['missing_ward_units']) ?> / <?= e((string) $diagnostics['missing_uniqueward_units']) ?></td>
                                <td class="small text-muted">Wards in 5 LGAs store <code>ward_id = 0</code>; application resolves wards 1:1 via <code>polling_unit.uniquewardid = ward.uniqueid</code>.</td>
                            </tr>
                            <tr>
                                <td class="fw-semibold">Cross-LGA ward references</td>
                                <td class="text-end nv-tabular fw-bold"><?= e((string) count($diagnostics['cross_lga_ward_units'])) ?></td>
                                <td class="small text-muted">
                                    <?php if (!empty($diagnostics['cross_lga_ward_units'])): ?>
                                        <?php $u = $diagnostics['cross_lga_ward_units'][0]; ?>
                                        PU #<?= e((string) $u['uniqueid']) ?> (<?= e((string) $u['polling_unit_name']) ?>) assigns <code>lga_id=<?= e((string) $u['lga_id']) ?></code> while <code>uniquewardid</code> points to <?= e((string) $u['ward_name']) ?> (LGA #<?= e((string) $u['ward_lga_id']) ?>).
                                    <?php else: ?>
                                        None detected.
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr>
                                <td class="fw-semibold">Multi-batch duplicate PU party rows</td>
                                <td class="text-end nv-tabular fw-bold"><?= e((string) count($diagnostics['duplicate_batches'])) ?></td>
                                <td class="small text-muted">PU #10 has 2 submission batches; votes are summed per party consistently across PU &amp; LGA reports with raw audit log visible.</td>
                            </tr>
                            <tr>
                                <td class="fw-semibold">Orphaned <code>announced_pu_results</code> rows</td>
                                <td class="text-end nv-tabular fw-bold"><?= e((string) count($diagnostics['orphaned_pu_results'])) ?></td>
                                <td class="small text-muted">All <code>announced_pu_results</code> rows map cleanly to valid numeric <code>polling_unit.uniqueid</code> entries.</td>
                            </tr>
                            <tr>
                                <td class="fw-semibold">Orphaned <code>agentname</code> rows</td>
                                <td class="text-end nv-tabular fw-bold"><?= e((string) count($diagnostics['orphaned_agents'])) ?></td>
                                <td class="small text-muted">Historical agent records reference <code>pollingunit_uniqueid</code> 1 &amp; 2, which do not exist in <code>polling_unit</code>.</td>
                            </tr>
                            <tr>
                                <td class="fw-semibold">LGAs without polling units</td>
                                <td class="text-end nv-tabular fw-bold"><?= e((string) count($diagnostics['lgas_without_pus'])) ?></td>
                                <td class="small text-muted">
                                    <?= e(implode(', ', array_map(static fn (array $r): string => (string) $r['lga_name'], $diagnostics['lgas_without_pus']))) ?>
                                </td>
                            </tr>
                            <tr>
                                <td class="fw-semibold">Located polling units without announced results</td>
                                <td class="text-end nv-tabular fw-bold"><?= e(formatNumber((int) $diagnostics['named_pus_without_results'])) ?></td>
                                <td class="small text-muted">Handled gracefully with explicit empty-state messages.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
