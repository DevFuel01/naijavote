<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$pageTitle = 'Dashboard';
$pageSubtitle = 'Real-time analytics aggregated from the Bincom historical election database.';
$currentPage = 'dashboard';

$metrics = null;
$error = null;

try {
    $pdo = getDbConnection();
    $metrics = fetchDashboardMetrics($pdo);
} catch (Throwable $e) {
    error_log('[Page dashboard] ' . $e->getMessage());
    $error = 'Unable to compute dashboard statistics from the database right now.';
}

$counts = $metrics['counts'] ?? [];
$partyOverview = $metrics['party_overview'] ?? [];
$lgaOverview = $metrics['lga_overview'] ?? [];
$recentPus = $metrics['recent_polling_units'] ?? [];

$activeLgas = array_values(array_filter($lgaOverview, static function (array $row): bool {
    return (int) $row['total_votes'] > 0;
}));

require __DIR__ . '/../includes/header.php';
?>

<?php if ($error !== null): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2 mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
        <span><?= e($error) ?></span>
    </div>
<?php else: ?>

<!-- A. Overview KPI Cards (3 per row on desktop/tablet) -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4">
        <div class="nv-kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="nv-kpi-label">Total States</div>
                    <div class="nv-kpi-value nv-tabular"><?= e(formatNumber((int) ($counts['total_states'] ?? 0))) ?></div>
                    <div class="small text-muted"><?= e((string) ($counts['states_with_lgas'] ?? 0)) ?> state with LGAs</div>
                </div>
                <div class="nv-kpi-icon navy"><i class="bi bi-map"></i></div>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-4">
        <div class="nv-kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="nv-kpi-label">Total LGAs</div>
                    <div class="nv-kpi-value nv-tabular"><?= e(formatNumber((int) ($counts['total_lgas'] ?? 0))) ?></div>
                    <div class="small text-muted"><?= e((string) ($counts['lgas_with_results'] ?? 0)) ?> with PU results</div>
                </div>
                <div class="nv-kpi-icon blue"><i class="bi bi-buildings"></i></div>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-4">
        <div class="nv-kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="nv-kpi-label">Total Wards</div>
                    <div class="nv-kpi-value nv-tabular"><?= e(formatNumber((int) ($counts['total_wards'] ?? 0))) ?></div>
                    <div class="small text-muted">Across <?= e((string) ($counts['total_lgas'] ?? 0)) ?> LGAs</div>
                </div>
                <div class="nv-kpi-icon navy"><i class="bi bi-diagram-3"></i></div>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-4">
        <div class="nv-kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="nv-kpi-label">Polling Units</div>
                    <div class="nv-kpi-value nv-tabular"><?= e(formatNumber((int) ($counts['total_polling_units'] ?? 0))) ?></div>
                    <div class="small text-muted">
                        <?= e((string) ($counts['named_polling_units'] ?? 0)) ?> located &bull; <?= e((string) ($counts['stub_polling_units'] ?? 0)) ?> stubs
                    </div>
                </div>
                <div class="nv-kpi-icon blue"><i class="bi bi-geo-alt"></i></div>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-4">
        <div class="nv-kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="nv-kpi-label">PU Result Rows</div>
                    <div class="nv-kpi-value nv-tabular"><?= e(formatNumber((int) ($counts['total_result_records'] ?? 0))) ?></div>
                    <div class="small text-muted"><?= e((string) ($counts['reporting_polling_units'] ?? 0)) ?> reporting PUs</div>
                </div>
                <div class="nv-kpi-icon amber"><i class="bi bi-database"></i></div>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-4">
        <div class="nv-kpi-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="nv-kpi-label">Total Votes</div>
                    <div class="nv-kpi-value nv-tabular text-success"><?= e(formatNumber((int) ($counts['total_votes'] ?? 0))) ?></div>
                    <div class="small text-muted"><?= e((string) ($counts['total_parties'] ?? 0)) ?> registered parties</div>
                </div>
                <div class="nv-kpi-icon green"><i class="bi bi-check2-square"></i></div>
            </div>
        </div>
    </div>
</div>

<!-- F. Quick Action Shortcuts -->
<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
        <a href="<?= e(appUrl('pages/polling-results.php')) ?>" class="nv-action-tile">
            <div class="nv-kpi-icon blue"><i class="bi bi-card-checklist"></i></div>
            <div>
                <div class="fw-bold small">Explore Polling Results</div>
                <div class="small text-muted">State &rarr; LGA &rarr; Ward &rarr; PU lookup</div>
            </div>
        </a>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <a href="<?= e(appUrl('pages/lga-results.php')) ?>" class="nv-action-tile">
            <div class="nv-kpi-icon green"><i class="bi bi-bar-chart-line"></i></div>
            <div>
                <div class="fw-bold small">View LGA Results</div>
                <div class="small text-muted">Aggregated from polling units</div>
            </div>
        </a>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <a href="<?= e(appUrl('pages/add-polling-unit.php')) ?>" class="nv-action-tile">
            <div class="nv-kpi-icon navy"><i class="bi bi-plus-square"></i></div>
            <div>
                <div class="fw-bold small">Register Polling Unit</div>
                <div class="small text-muted">Save PU + all party scores</div>
            </div>
        </a>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <a href="<?= e(appUrl('pages/reports.php')) ?>" class="nv-action-tile">
            <div class="nv-kpi-icon amber"><i class="bi bi-file-earmark-spreadsheet"></i></div>
            <div>
                <div class="fw-bold small">Reports &amp; CSV Export</div>
                <div class="small text-muted">Print &amp; audit data quality</div>
            </div>
        </a>
    </div>
</div>

<!-- B & C. Party Performance Overview & Top Parties -->
<div class="row g-4 mb-4">
    <div class="col-12 col-xl-7">
        <div class="nv-card h-100">
            <div class="nv-card-header">
                <div>
                    <h2 class="nv-card-title">Party Performance Overview</h2>
                    <p class="small text-muted mb-0">Cumulative votes across all announced polling-unit results</p>
                </div>
                <span class="badge bg-primary-subtle text-primary-emphasis border">
                    <?= e(formatNumber((int) ($counts['total_votes'] ?? 0))) ?> votes
                </span>
            </div>
            <div class="nv-card-body">
                <?php if ($partyOverview === []): ?>
                    <div class="nv-empty-state py-4">No party results recorded in <code>announced_pu_results</code>.</div>
                <?php else: ?>
                    <div class="nv-chart-box">
                        <canvas id="nvDashPartyChart" aria-label="Dashboard party vote totals chart"></canvas>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-5">
        <div class="nv-card h-100">
            <div class="nv-card-header">
                <div>
                    <h2 class="nv-card-title">Top Parties by Recorded Votes</h2>
                    <p class="small text-muted mb-0">Includes explicit <code>LABO</code> &rarr; <code>LABOUR</code> mapping</p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Party</th>
                            <th class="text-end">Rows</th>
                            <th class="text-end">Total Votes</th>
                            <th class="text-end">Share</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($partyOverview as $party): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="nv-party-dot" style="background-color: <?= e((string) $party['color']) ?>;"></span>
                                        <div>
                                            <div class="fw-bold small">
                                                <?= e((string) $party['canonical_abbreviation']) ?>
                                                <?php if (!empty($party['is_mapped'])): ?>
                                                    <code class="ms-1 small">(<?= e((string) $party['stored_abbreviation']) ?>)</code>
                                                <?php endif; ?>
                                            </div>
                                            <div class="small text-muted"><?= e((string) $party['party_name']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-end text-muted nv-tabular small"><?= e((string) $party['record_count']) ?></td>
                                <td class="text-end fw-bold nv-tabular"><?= e(formatNumber((int) $party['total_votes'])) ?></td>
                                <td class="text-end text-muted nv-tabular small"><?= e(number_format((float) $party['percentage'], 2)) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- D & E. LGA Results Overview & Latest Polling Units -->
<div class="row g-4">
    <div class="col-12 col-xl-6">
        <div class="nv-card h-100">
            <div class="nv-card-header">
                <div>
                    <h2 class="nv-card-title">LGA Results Overview (from PU Results)</h2>
                    <p class="small text-muted mb-0">
                        <?= e((string) count($activeLgas)) ?> of <?= e((string) count($lgaOverview)) ?> LGAs have announced polling-unit records
                    </p>
                </div>
                <a href="<?= e(appUrl('pages/lga-results.php')) ?>" class="btn btn-sm btn-outline-primary">
                    Explore All LGAs
                </a>
            </div>
            <div class="nv-card-body border-bottom">
                <?php if ($activeLgas === []): ?>
                    <div class="nv-empty-state py-3">No LGA polling-unit vote totals found.</div>
                <?php else: ?>
                    <div class="nv-chart-box-sm">
                        <canvas id="nvDashLgaChart" aria-label="Dashboard LGA vote totals chart"></canvas>
                    </div>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead>
                        <tr>
                            <th>LGA</th>
                            <th class="text-end">PUs</th>
                            <th class="text-end">Reporting</th>
                            <th class="text-end">Summed Votes</th>
                            <th class="text-end">View</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($activeLgas, 0, 8) as $lga): ?>
                            <tr>
                                <td class="fw-semibold"><?= e((string) $lga['lga_name']) ?></td>
                                <td class="text-end nv-tabular"><?= e((string) $lga['pu_count']) ?></td>
                                <td class="text-end nv-tabular"><?= e((string) $lga['reporting_pu_count']) ?></td>
                                <td class="text-end fw-bold nv-tabular"><?= e(formatNumber((int) $lga['total_votes'])) ?></td>
                                <td class="text-end">
                                    <a href="<?= e(appUrl('pages/lga-results.php?lga_id=' . $lga['lga_id'])) ?>" class="btn btn-sm btn-outline-secondary py-0 px-2">
                                        Open
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-6">
        <div class="nv-card h-100">
            <div class="nv-card-header">
                <div>
                    <h2 class="nv-card-title">Latest Polling Units</h2>
                    <p class="small text-muted mb-0">Prioritized by recorded entry timestamp, then descending unique ID</p>
                </div>
                <a href="<?= e(appUrl('pages/polling-units.php')) ?>" class="btn btn-sm btn-outline-primary">
                    Browse Directory
                </a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Polling Unit</th>
                            <th>LGA / Ward</th>
                            <th class="text-end">Votes</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentPus as $pu): ?>
                            <tr>
                                <td class="nv-tabular fw-semibold">#<?= e((string) $pu['uniqueid']) ?></td>
                                <td>
                                    <div class="fw-semibold small">
                                        <?= e(trim((string) $pu['polling_unit_name']) !== '' ? $pu['polling_unit_name'] : 'Polling Unit #' . $pu['uniqueid']) ?>
                                    </div>
                                    <div class="small text-muted">
                                        <?= e(formatDate($pu['date_entered'] !== null ? (string) $pu['date_entered'] : null)) ?>
                                    </div>
                                </td>
                                <td class="small">
                                    <div><?= e($pu['lga_name'] ?? 'Unassigned') ?></div>
                                    <div class="text-muted"><?= e($pu['ward_name'] ?? 'No Ward') ?></div>
                                </td>
                                <td class="text-end nv-tabular fw-semibold">
                                    <?= (int) $pu['result_count'] > 0 ? e(formatNumber((int) $pu['total_votes'])) : '<span class="text-muted fw-normal">—</span>' ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?= e(appUrl('pages/polling-results.php?pu_uniqueid=' . $pu['uniqueid'])) ?>" class="btn btn-sm btn-outline-primary py-0 px-2">
                                        Results
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const Charts = window.NaijaVoteCharts;
    const partyData = <?= json_encode($partyOverview, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const lgaData = <?= json_encode($activeLgas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

    if (partyData.length) {
        Charts.renderBarChart('nvDashPartyChart', {
            horizontal: false,
            datasetLabel: 'Votes',
            labels: partyData.map(function (p) { return p.canonical_abbreviation; }),
            values: partyData.map(function (p) { return Number(p.total_votes || 0); }),
            colors: partyData.map(function (p) { return p.color || '#2563EB'; })
        });
    }

    if (lgaData.length) {
        Charts.renderBarChart('nvDashLgaChart', {
            horizontal: true,
            datasetLabel: 'Summed PU Votes',
            labels: lgaData.map(function (l) { return l.lga_name; }),
            values: lgaData.map(function (l) { return Number(l.total_votes || 0); }),
            colors: '#2563EB'
        });
    }
});
</script>

<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
