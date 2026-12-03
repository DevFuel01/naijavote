<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$pageTitle = 'Polling Unit Results';
$pageSubtitle = 'Explore announced party scores for any polling unit using cascading location filters.';
$currentPage = 'polling-results';
$extraScripts = ['assets/js/polling-units.js'];

$states = [];
$initialDetail = null;
$initialError = null;
$rawRequestedId = $_GET['pu_uniqueid'] ?? $_GET['polling_unit_id'] ?? $_GET['id'] ?? null;

try {
    $pdo = getDbConnection();
    $states = fetchAllStates($pdo);

    if ($rawRequestedId !== null && trim((string) $rawRequestedId) !== '') {
        $puId = parsePositiveInt($rawRequestedId);
        if ($puId === null) {
            $initialError = 'Invalid polling unit ID provided. Please enter a positive numeric polling unit unique ID.';
        } else {
            $initialDetail = fetchPollingUnitDetailAndResults($pdo, $puId);
            if ($initialDetail === null) {
                $initialError = 'No polling unit exists with unique ID #' . $puId . '.';
            }
        }
    }
} catch (Throwable $e) {
    error_log('[Page polling-results] ' . $e->getMessage());
    $initialError = 'Unable to retrieve election records from the database right now.';
}

$initStateId = $initialDetail['polling_unit']['state_id'] ?? '25';
$initLgaId = $initialDetail['polling_unit']['lga_id'] ?? '';
$initWardId = '';
if ($initialDetail !== null) {
    $puMeta = $initialDetail['polling_unit'];
    if (!empty($puMeta['ward_uniqueid']) && (int) ($initialDetail['polling_unit']['lga_id'] ?? 0) > 0) {
        // Check if resolved ward belongs to the same LGA; otherwise select 'unmapped'
        $initWardId = (string) $puMeta['ward_uniqueid'];
    }
}
$initPuId = $initialDetail['polling_unit']['uniqueid'] ?? '';

require __DIR__ . '/../includes/header.php';
?>

<!-- Filter & Lookup Panel -->
<div class="nv-card mb-4">
    <div class="nv-card-header">
        <div>
            <h2 class="nv-card-title">
                <i class="bi bi-funnel me-2 text-primary"></i>Select Polling Unit
            </h2>
            <p class="small text-muted mb-0">Filter sequentially by State &rarr; LGA &rarr; Ward &rarr; Polling Unit, or look up directly by Unique ID.</p>
        </div>
        <form id="nvDirectLookupForm" class="d-flex align-items-center gap-2" novalidate>
            <div class="input-group input-group-sm" style="max-width: 240px;">
                <span class="input-group-text">ID #</span>
                <input
                    type="text"
                    inputmode="numeric"
                    class="form-control"
                    id="nvQuickPuId"
                    placeholder="e.g. 8, 10, 18"
                    value="<?= e($rawRequestedId !== null ? (string) $rawRequestedId : '') ?>"
                    aria-label="Lookup polling unit by unique ID"
                >
                <button class="btn btn-outline-primary" type="submit" id="nvQuickLookupBtn">
                    Lookup
                </button>
            </div>
        </form>
    </div>

    <div class="nv-card-body">
        <div class="row g-3">
            <div class="col-12 col-md-6 col-xl-3">
                <label for="nvStateSelect" class="form-label small fw-semibold">1. State</label>
                <select id="nvStateSelect" class="form-select">
                    <option value="">-- Select State --</option>
                    <?php foreach ($states as $st): ?>
                        <?php
                        $stId = (string) $st['state_id'];
                        $lgaCnt = (int) $st['lga_count'];
                        $selected = ((string) $initStateId === $stId) ? ' selected' : '';
                        ?>
                        <option value="<?= e($stId) ?>"<?= $selected ?>>
                            <?= e((string) $st['state_name']) ?><?= $lgaCnt > 0 ? ' (' . $lgaCnt . ' LGAs)' : ' (0 LGAs)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-md-6 col-xl-3">
                <label for="nvLgaSelect" class="form-label small fw-semibold">2. Local Government Area (LGA)</label>
                <select id="nvLgaSelect" class="form-select" disabled>
                    <option value="">-- Select LGA --</option>
                </select>
            </div>

            <div class="col-12 col-md-6 col-xl-3">
                <label for="nvWardSelect" class="form-label small fw-semibold">3. Ward</label>
                <select id="nvWardSelect" class="form-select" disabled>
                    <option value="">-- Select Ward --</option>
                </select>
            </div>

            <div class="col-12 col-md-6 col-xl-3">
                <label for="nvPuSelect" class="form-label small fw-semibold">4. Polling Unit</label>
                <select id="nvPuSelect" class="form-select" disabled>
                    <option value="">-- Select Polling Unit --</option>
                </select>
            </div>
        </div>

        <div id="nvCascadeStatus" class="small text-muted mt-2 d-none" aria-live="polite"></div>
    </div>
</div>

<!-- Loading Indicator -->
<div id="nvResultsLoading" class="nv-card mb-4 d-none">
    <div class="nv-card-body py-5 text-center">
        <div class="spinner-border text-primary mb-2" role="status" aria-hidden="true"></div>
        <div class="small text-muted fw-medium">Fetching announced polling unit results...</div>
    </div>
</div>

<!-- Error Alert -->
<div id="nvResultsError" class="alert alert-danger d-flex align-items-center gap-2 <?= $initialError ? '' : 'd-none' ?>" role="alert">
    <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
    <span id="nvResultsErrorText"><?= e($initialError ?? '') ?></span>
</div>

<!-- Empty Prompt State (before selecting a polling unit) -->
<div id="nvResultsEmptyPrompt" class="nv-card <?= ($initialDetail === null && $initialError === null) ? '' : 'd-none' ?>">
    <div class="nv-card-body">
        <div class="nv-empty-state">
            <div class="nv-empty-icon mx-auto">
                <i class="bi bi-card-checklist"></i>
            </div>
            <h2 class="h5 fw-bold mb-2">Choose a Polling Unit to Inspect Results</h2>
            <p class="small text-muted mx-auto mb-3" style="max-width: 520px;">
                Use the cascading location filters above (State &rarr; LGA &rarr; Ward &rarr; Polling Unit) or enter a polling unit unique ID such as <strong>8</strong>, <strong>10</strong>, or <strong>18</strong> to view announced party scores and charts.
            </p>
            <div class="d-flex justify-content-center gap-2 flex-wrap">
                <button type="button" class="btn btn-sm btn-outline-primary nv-sample-pu" data-pu-id="8">
                    Load PU #8 (Sapele Ward 8)
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary nv-sample-pu" data-pu-id="18">
                    Load PU #18 (Customary Court, Uvwie)
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary nv-sample-pu" data-pu-id="10">
                    Load PU #10 (Multi-batch example)
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Results Workspace -->
<div id="nvResultsContainer" class="<?= $initialDetail !== null ? '' : 'd-none' ?>">
    <!-- Polling Unit Metadata + Totals Header -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-xl-8">
            <div class="nv-card h-100">
                <div class="nv-card-body">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                        <div>
                            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                <span class="badge bg-primary" id="nvResPuBadge">
                                    Unique ID #<?= e($initialDetail['polling_unit']['uniqueid'] ?? '') ?>
                                </span>
                                <span class="badge bg-secondary-subtle text-secondary-emphasis border" id="nvResPuNumber">
                                    <?= e(!empty($initialDetail['polling_unit']['polling_unit_number']) ? $initialDetail['polling_unit']['polling_unit_number'] : 'No PU Code') ?>
                                </span>
                            </div>
                            <h2 class="h4 fw-bold mb-0" id="nvResPuName">
                                <?= e($initialDetail['polling_unit']['polling_unit_name'] ?? '') ?>
                            </h2>
                        </div>
                        <a
                            id="nvExportReportLink"
                            href="<?= e(appUrl('pages/reports.php?report_type=pu&pu_uniqueid=' . ($initialDetail['polling_unit']['uniqueid'] ?? ''))) ?>"
                            class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                        >
                            <i class="bi bi-file-earmark-arrow-down"></i>
                            <span>Report / CSV</span>
                        </a>
                    </div>

                    <div class="row g-3 small">
                        <div class="col-6 col-md-4">
                            <div class="text-muted">State</div>
                            <div class="fw-semibold" id="nvResState">
                                <?= e($initialDetail['polling_unit']['state_name'] ?? 'Unassigned') ?>
                            </div>
                        </div>
                        <div class="col-6 col-md-4">
                            <div class="text-muted">LGA</div>
                            <div class="fw-semibold" id="nvResLga">
                                <?= e($initialDetail['polling_unit']['lga_name'] ?? 'Unassigned') ?>
                            </div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="text-muted">Ward</div>
                            <div class="fw-semibold" id="nvResWard">
                                <?= e($initialDetail['polling_unit']['ward_name'] ?? 'Unassigned / Missing Ward') ?>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="text-muted">Description</div>
                            <div class="fw-medium" id="nvResDesc">
                                <?= e(!empty($initialDetail['polling_unit']['polling_unit_description']) ? $initialDetail['polling_unit']['polling_unit_description'] : 'No description recorded') ?>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="text-muted">Coordinates / Recorded Date</div>
                            <div class="fw-medium nv-tabular" id="nvResCoords">
                                <?php
                                $lat = $initialDetail['polling_unit']['lat'] ?? '';
                                $lng = $initialDetail['polling_unit']['long'] ?? '';
                                $coordsText = ($lat !== '' && $lng !== '') ? ($lat . ', ' . $lng) : 'N/A';
                                $dateText = $initialDetail['polling_unit']['date_entered_formatted'] ?? 'Legacy / Unrecorded';
                                echo e($coordsText . ' • ' . $dateText);
                                ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="row g-3 h-100">
                <div class="col-6 col-xl-12">
                    <div class="nv-kpi-card">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="nv-kpi-label">Total Announced Votes</div>
                                <div class="nv-kpi-value nv-tabular text-primary" id="nvResTotalVotes">
                                    <?= e(formatNumber($initialDetail['summary']['total_votes'] ?? 0)) ?>
                                </div>
                                <div class="small text-muted" id="nvResPartiesSummary">
                                    <?= e((string) ($initialDetail['summary']['party_count'] ?? 0)) ?> parties recorded
                                </div>
                            </div>
                            <div class="nv-kpi-icon green">
                                <i class="bi bi-check2-circle"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-xl-12">
                    <div class="nv-kpi-card">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="nv-kpi-label">Leading Party</div>
                                <div class="nv-kpi-value fs-4" id="nvResLeadingParty">
                                    <?php
                                    $leader = $initialDetail['summary']['leading_party'] ?? null;
                                    echo e($leader ? ($leader['canonical_abbreviation'] . ' (' . formatNumber($leader['votes']) . ')') : 'N/A');
                                    ?>
                                </div>
                                <div class="small text-muted" id="nvResLeadingShare">
                                    <?= e($leader ? ($leader['party_name'] . ' — ' . $leader['percentage'] . '%') : 'No results announced') ?>
                                </div>
                            </div>
                            <div class="nv-kpi-icon navy">
                                <i class="bi bi-trophy"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Anomaly Notices -->
    <div id="nvResAnomalies" class="mb-4 <?= !empty($initialDetail['anomalies']) ? '' : 'd-none' ?>">
        <?php if (!empty($initialDetail['anomalies'])): ?>
            <?php foreach ($initialDetail['anomalies'] as $note): ?>
                <div class="alert alert-warning d-flex align-items-start gap-2 mb-2" role="status">
                    <i class="bi bi-exclamation-circle-fill mt-1 flex-shrink-0"></i>
                    <span><?= e((string) $note) ?></span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Results Table + Horizontal Bar Chart -->
    <div id="nvResNoScoresBox" class="nv-card mb-4 <?= ($initialDetail !== null && empty($initialDetail['results'])) ? '' : 'd-none' ?>">
        <div class="nv-card-body">
            <div class="nv-empty-state py-4">
                <div class="nv-empty-icon mx-auto">
                    <i class="bi bi-inbox"></i>
                </div>
                <h3 class="h5 fw-bold mb-1">No Announced Results Found</h3>
                <p class="small text-muted mb-0">
                    This polling unit exists in <code>polling_unit</code>, but has no entries in <code>announced_pu_results</code>.
                </p>
            </div>
        </div>
    </div>

    <div id="nvResDataGrid" class="row g-4 mb-4 <?= ($initialDetail !== null && !empty($initialDetail['results'])) ? '' : 'd-none' ?>">
        <div class="col-12 col-lg-6">
            <div class="nv-card h-100">
                <div class="nv-card-header">
                    <h3 class="nv-card-title">Announced Party Results</h3>
                    <span class="small text-muted">Sorted by votes</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Party</th>
                                <th>Party Name</th>
                                <th class="text-end">Votes</th>
                                <th class="text-end">Share</th>
                            </tr>
                        </thead>
                        <tbody id="nvResTableBody">
                            <?php if (!empty($initialDetail['results'])): ?>
                                <?php foreach ($initialDetail['results'] as $row): ?>
                                    <tr>
                                        <td>
                                            <span class="nv-party-badge">
                                                <span class="nv-party-dot" style="background-color: <?= e((string) $row['color']) ?>;"></span>
                                                <?= e((string) $row['canonical_abbreviation']) ?>
                                            </span>
                                            <?php if (!empty($row['is_mapped'])): ?>
                                                <div class="small text-muted mt-1">DB: <code><?= e((string) $row['stored_abbreviation']) ?></code></div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= e((string) $row['party_name']) ?></td>
                                        <td class="text-end fw-semibold nv-tabular"><?= e(formatNumber((int) $row['votes'])) ?></td>
                                        <td class="text-end text-muted nv-tabular"><?= e(number_format((float) $row['percentage'], 2)) ?>%</td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr class="table-light fw-bold">
                                <td colspan="2">Total Votes</td>
                                <td class="text-end nv-tabular" id="nvResFooterTotal">
                                    <?= e(formatNumber($initialDetail['summary']['total_votes'] ?? 0)) ?>
                                </td>
                                <td class="text-end nv-tabular">100.00%</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="nv-card h-100">
                <div class="nv-card-header">
                    <h3 class="nv-card-title">Vote Distribution (Horizontal Bar)</h3>
                    <span class="small text-muted">Chart.js live SQL data</span>
                </div>
                <div class="nv-card-body">
                    <div class="nv-chart-box" style="min-height: 340px;">
                        <canvas id="nvPuResultsChart" aria-label="Polling unit party vote distribution chart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Raw Submission Log (helpful for multi-batch polling units like PU #10) -->
    <div id="nvRawSubmissionsCard" class="nv-card <?= !empty($initialDetail['raw_submissions']) ? '' : 'd-none' ?>">
        <div class="nv-card-header">
            <div>
                <h3 class="nv-card-title">Raw Announced Result Records (<span id="nvRawRecordCount"><?= e((string) count($initialDetail['raw_submissions'] ?? [])) ?></span>)</h3>
                <p class="small text-muted mb-0">Individual database rows from <code>announced_pu_results</code> showing historical entry users and timestamps.</p>
            </div>
            <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#nvRawCollapse" aria-expanded="false">
                Toggle Audit Log
            </button>
        </div>
        <div class="collapse" id="nvRawCollapse">
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Result ID</th>
                            <th>Stored Code</th>
                            <th>Party</th>
                            <th class="text-end">Score</th>
                            <th>Entered By</th>
                            <th>Date Entered</th>
                        </tr>
                    </thead>
                    <tbody id="nvRawTableBody">
                        <?php if (!empty($initialDetail['raw_submissions'])): ?>
                            <?php foreach ($initialDetail['raw_submissions'] as $sub): ?>
                                <tr>
                                    <td class="nv-tabular">#<?= e((string) $sub['result_id']) ?></td>
                                    <td><code><?= e((string) $sub['party_abbreviation']) ?></code></td>
                                    <td><?= e((string) $sub['party_name']) ?></td>
                                    <td class="text-end nv-tabular"><?= e(formatNumber((int) $sub['party_score'])) ?></td>
                                    <td><?= e((string) $sub['entered_by_user']) ?></td>
                                    <td class="small text-muted"><?= e((string) $sub['date_entered']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const App = window.NaijaVoteApp;
    const Charts = window.NaijaVoteCharts;
    const Cascade = window.NaijaVoteCascade;

    const initialPayload = <?= json_encode($initialDetail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

    const loadingBox = document.getElementById('nvResultsLoading');
    const errorBox = document.getElementById('nvResultsError');
    const errorText = document.getElementById('nvResultsErrorText');
    const emptyBox = document.getElementById('nvResultsEmptyPrompt');
    const container = document.getElementById('nvResultsContainer');
    const noScoresBox = document.getElementById('nvResNoScoresBox');
    const dataGrid = document.getElementById('nvResDataGrid');
    const anomaliesBox = document.getElementById('nvResAnomalies');
    const rawCard = document.getElementById('nvRawSubmissionsCard');
    const quickInput = document.getElementById('nvQuickPuId');

    function renderPuChart(results) {
        if (!results || !results.length) {
            Charts.destroyChart('nvPuResultsChart');
            return;
        }
        Charts.renderBarChart('nvPuResultsChart', {
            horizontal: true,
            datasetLabel: 'Votes',
            labels: results.map(function (r) {
                return r.canonical_abbreviation;
            }),
            values: results.map(function (r) {
                return Number(r.votes || 0);
            }),
            colors: results.map(function (r) {
                return r.color || '#2563EB';
            })
        });
    }

    function showError(message) {
        loadingBox.classList.add('d-none');
        emptyBox.classList.add('d-none');
        container.classList.add('d-none');
        errorText.textContent = message;
        errorBox.classList.remove('d-none');
    }

    function renderPayload(data) {
        errorBox.classList.add('d-none');
        emptyBox.classList.add('d-none');
        loadingBox.classList.add('d-none');
        container.classList.remove('d-none');

        const pu = data.polling_unit;
        const summary = data.summary;
        const results = data.results || [];
        const anomalies = data.anomalies || [];
        const rawSubmissions = data.raw_submissions || [];

        document.getElementById('nvResPuBadge').textContent = 'Unique ID #' + pu.uniqueid;
        document.getElementById('nvResPuNumber').textContent = pu.polling_unit_number || 'No PU Code';
        document.getElementById('nvResPuName').textContent = pu.polling_unit_name;
        document.getElementById('nvResState').textContent = pu.state_name || 'Unassigned';
        document.getElementById('nvResLga').textContent = pu.lga_name || 'Unassigned';
        document.getElementById('nvResWard').textContent = pu.ward_name || 'Unassigned / Missing Ward';
        document.getElementById('nvResDesc').textContent = pu.polling_unit_description || 'No description recorded';

        const coords = (pu.lat && pu.long) ? (pu.lat + ', ' + pu.long) : 'N/A';
        document.getElementById('nvResCoords').textContent = coords + ' • ' + (pu.date_entered_formatted || 'Legacy / Unrecorded');

        document.getElementById('nvResTotalVotes').textContent = App.formatNumber(summary.total_votes);
        document.getElementById('nvResPartiesSummary').textContent = summary.party_count + ' parties recorded';

        if (summary.leading_party) {
            document.getElementById('nvResLeadingParty').textContent =
                summary.leading_party.canonical_abbreviation + ' (' + App.formatNumber(summary.leading_party.votes) + ')';
            document.getElementById('nvResLeadingShare').textContent =
                summary.leading_party.party_name + ' — ' + summary.leading_party.percentage + '%';
        } else {
            document.getElementById('nvResLeadingParty').textContent = 'N/A';
            document.getElementById('nvResLeadingShare').textContent = 'No results announced';
        }

        document.getElementById('nvExportReportLink').href = App.pageUrl('pages/reports.php', {
            report_type: 'pu',
            pu_uniqueid: pu.uniqueid
        });

        // Anomalies
        anomaliesBox.innerHTML = '';
        if (anomalies.length) {
            anomalies.forEach(function (note) {
                const div = document.createElement('div');
                div.className = 'alert alert-warning d-flex align-items-start gap-2 mb-2';
                div.setAttribute('role', 'status');
                div.innerHTML = '<i class="bi bi-exclamation-circle-fill mt-1 flex-shrink-0"></i><span>' + App.escapeHtml(note) + '</span>';
                anomaliesBox.appendChild(div);
            });
            anomaliesBox.classList.remove('d-none');
        } else {
            anomaliesBox.classList.add('d-none');
        }

        // Results table & chart
        if (results.length === 0) {
            noScoresBox.classList.remove('d-none');
            dataGrid.classList.add('d-none');
            Charts.destroyChart('nvPuResultsChart');
        } else {
            noScoresBox.classList.add('d-none');
            dataGrid.classList.remove('d-none');

            const tbody = document.getElementById('nvResTableBody');
            tbody.innerHTML = results.map(function (row) {
                const mappedHtml = row.is_mapped
                    ? '<div class="small text-muted mt-1">DB: <code>' + App.escapeHtml(row.stored_abbreviation) + '</code></div>'
                    : '';
                return '<tr>' +
                    '<td><span class="nv-party-badge">' +
                    '<span class="nv-party-dot" style="background-color:' + App.escapeHtml(row.color) + ';"></span>' +
                    App.escapeHtml(row.canonical_abbreviation) + '</span>' + mappedHtml + '</td>' +
                    '<td>' + App.escapeHtml(row.party_name) + '</td>' +
                    '<td class="text-end fw-semibold nv-tabular">' + App.formatNumber(row.votes) + '</td>' +
                    '<td class="text-end text-muted nv-tabular">' + Number(row.percentage || 0).toFixed(2) + '%</td>' +
                    '</tr>';
            }).join('');

            document.getElementById('nvResFooterTotal').textContent = App.formatNumber(summary.total_votes);
            renderPuChart(results);
        }

        // Raw submissions log
        document.getElementById('nvRawRecordCount').textContent = String(rawSubmissions.length);
        const rawBody = document.getElementById('nvRawTableBody');
        if (rawSubmissions.length) {
            rawBody.innerHTML = rawSubmissions.map(function (sub) {
                return '<tr>' +
                    '<td class="nv-tabular">#' + App.escapeHtml(sub.result_id) + '</td>' +
                    '<td><code>' + App.escapeHtml(sub.party_abbreviation) + '</code></td>' +
                    '<td>' + App.escapeHtml(sub.party_name) + '</td>' +
                    '<td class="text-end nv-tabular">' + App.formatNumber(sub.party_score) + '</td>' +
                    '<td>' + App.escapeHtml(sub.entered_by_user) + '</td>' +
                    '<td class="small text-muted">' + App.escapeHtml(sub.date_entered) + '</td>' +
                    '</tr>';
            }).join('');
            rawCard.classList.remove('d-none');
        } else {
            rawBody.innerHTML = '';
            rawCard.classList.add('d-none');
        }
    }

    async function loadPollingUnitResults(puUniqueId, syncUrl, syncDropdowns) {
        const trimmed = String(puUniqueId || '').trim();
        if (!trimmed) {
            return;
        }
        if (quickInput) {
            quickInput.value = trimmed;
        }

        errorBox.classList.add('d-none');
        emptyBox.classList.add('d-none');
        container.classList.add('d-none');
        loadingBox.classList.remove('d-none');

        if (syncUrl !== false && window.history && window.history.replaceState) {
            const nextUrl = new URL(window.location.href);
            nextUrl.searchParams.set('pu_uniqueid', trimmed);
            window.history.replaceState({}, '', nextUrl.toString());
        }

        try {
            const response = await App.fetchJson(App.apiUrl('get-polling-results.php', { pu_uniqueid: trimmed }));
            renderPayload(response.data);
            if (syncDropdowns && cascadeCtrl && response.data && response.data.polling_unit) {
                const pu = response.data.polling_unit;
                const wardVal = (pu.ward_lga_id !== null && Number(pu.lga_id) > 0 && Number(pu.ward_lga_id) !== Number(pu.lga_id))
                    ? 'unmapped'
                    : (pu.ward_uniqueid || '');
                cascadeCtrl.syncTo(pu.state_id || '', pu.lga_id || '', wardVal, pu.uniqueid || '');
            }
        } catch (err) {
            showError(err.message || 'Failed to fetch polling unit results.');
        }
    }

    if (initialPayload && initialPayload.results && initialPayload.results.length) {
        renderPuChart(initialPayload.results);
    }

    <?php
    $cascadeWardId = $initWardId;
    if ($initialDetail !== null && (int) ($initialDetail['polling_unit']['lga_id'] ?? 0) > 0) {
        $puMeta = $initialDetail['polling_unit'];
        if (($puMeta['ward_lga_id'] ?? null) !== null && (int) $puMeta['ward_lga_id'] !== (int) $puMeta['lga_id']) {
            $cascadeWardId = 'unmapped';
        }
    }
    ?>

    const cascadeCtrl = Cascade.init({
        stateSelect: document.getElementById('nvStateSelect'),
        lgaSelect: document.getElementById('nvLgaSelect'),
        wardSelect: document.getElementById('nvWardSelect'),
        puSelect: document.getElementById('nvPuSelect'),
        statusEl: document.getElementById('nvCascadeStatus'),
        wardMode: 'explorer',
        initialStateId: <?= json_encode((string) $initStateId) ?>,
        initialLgaId: <?= json_encode((string) $initLgaId) ?>,
        initialWardId: <?= json_encode((string) $cascadeWardId) ?>,
        initialPuId: <?= json_encode((string) $initPuId) ?>,
        onPollingUnitSelected: function (puId) {
            if (puId) {
                loadPollingUnitResults(puId, true, false);
            }
        }
    });

    const lookupForm = document.getElementById('nvDirectLookupForm');
    if (lookupForm) {
        lookupForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const val = quickInput ? quickInput.value.trim() : '';
            if (!val) {
                showError('Please enter a polling unit unique ID to look up.');
                return;
            }
            loadPollingUnitResults(val, true, true);
        });
    }

    document.querySelectorAll('.nv-sample-pu').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const puId = btn.getAttribute('data-pu-id');
            if (puId) {
                loadPollingUnitResults(puId, true, true);
            }
        });
    });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
