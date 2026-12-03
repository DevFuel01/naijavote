<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$pageTitle = 'LGA Summed Results';
$pageSubtitle = 'Total votes per political party aggregated directly from announced polling-unit results.';
$currentPage = 'lga-results';

$states = [];
$lgas = [];
$initialData = null;
$initialError = null;
$requestedLgaId = $_GET['lga_id'] ?? null;

try {
    $pdo = getDbConnection();
    $states = fetchAllStates($pdo);
    $lgas = fetchAllLgas($pdo);

    if ($requestedLgaId !== null && trim((string) $requestedLgaId) !== '') {
        $lgaId = parsePositiveInt($requestedLgaId);
        if ($lgaId === null) {
            $initialError = 'Invalid LGA ID provided. Please choose a valid Local Government Area.';
        } else {
            $initialData = fetchLgaAggregatedResults($pdo, $lgaId);
            if ($initialData === null) {
                $initialError = 'No Local Government Area found with lga_id #' . $lgaId . '.';
            }
        }
    }
} catch (Throwable $e) {
    error_log('[Page lga-results] ' . $e->getMessage());
    $initialError = 'Unable to retrieve LGA aggregation data at this time.';
}

$initStateId = $initialData['lga']['state_id'] ?? '25';
$initLgaId = $initialData['lga']['lga_id'] ?? '';

require __DIR__ . '/../includes/header.php';
?>

<!-- LGA Selector Card -->
<div class="nv-card mb-4">
    <div class="nv-card-header">
        <div>
            <h2 class="nv-card-title">
                <i class="bi bi-bar-chart-line me-2 text-primary"></i>Calculate Summed Party Totals by LGA
            </h2>
            <p class="small text-muted mb-0">
                Totals are computed dynamically from <code>announced_pu_results</code> joined to <code>polling_unit.lga_id</code> (never copied from <code>announced_lga_results</code>).
            </p>
        </div>
        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">
            <i class="bi bi-shield-check me-1"></i>Source: announced_pu_results
        </span>
    </div>

    <div class="nv-card-body">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-md-4">
                <label for="nvLgaPageState" class="form-label small fw-semibold">State</label>
                <select id="nvLgaPageState" class="form-select">
                    <option value="">-- Select State --</option>
                    <?php foreach ($states as $st): ?>
                        <?php
                        $stId = (string) $st['state_id'];
                        $lgaCnt = (int) $st['lga_count'];
                        ?>
                        <option value="<?= e($stId) ?>"<?= ((string) $initStateId === $stId) ? ' selected' : '' ?>>
                            <?= e((string) $st['state_name']) ?><?= $lgaCnt > 0 ? ' (' . $lgaCnt . ' LGAs)' : ' (0 LGAs)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-md-6">
                <label for="nvLgaPageSelect" class="form-label small fw-semibold">Local Government Area (LGA)</label>
                <select id="nvLgaPageSelect" class="form-select">
                    <option value="">-- Select LGA to Aggregate --</option>
                    <?php foreach ($lgas as $lga): ?>
                        <?php
                        $idStr = (string) $lga['lga_id'];
                        $puCnt = (int) $lga['pu_count'];
                        $repCnt = (int) $lga['reporting_pu_count'];
                        $label = $lga['lga_name'] . ' — ' . $puCnt . ' PUs (' . $repCnt . ' with results)';
                        ?>
                        <option value="<?= e($idStr) ?>"<?= ((string) $initLgaId === $idStr) ? ' selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-md-2">
                <button type="button" id="nvLgaLoadBtn" class="btn btn-primary w-100">
                    <i class="bi bi-calculator me-1"></i> Compute
                </button>
            </div>
        </div>
        <div id="nvLgaSelectNote" class="small text-muted mt-2 d-none"></div>
    </div>
</div>

<!-- Loading State -->
<div id="nvLgaLoading" class="nv-card mb-4 d-none">
    <div class="nv-card-body py-5 text-center">
        <div class="spinner-border text-primary mb-2" role="status" aria-hidden="true"></div>
        <div class="small text-muted fw-medium">Aggregating polling-unit results for selected LGA...</div>
    </div>
</div>

<!-- Error State -->
<div id="nvLgaError" class="alert alert-danger d-flex align-items-center gap-2 <?= $initialError ? '' : 'd-none' ?>" role="alert">
    <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
    <span id="nvLgaErrorText"><?= e($initialError ?? '') ?></span>
</div>

<!-- Initial Empty Prompt -->
<div id="nvLgaEmptyPrompt" class="nv-card <?= ($initialData === null && $initialError === null) ? '' : 'd-none' ?>">
    <div class="nv-card-body">
        <div class="nv-empty-state">
            <div class="nv-empty-icon mx-auto">
                <i class="bi bi-pie-chart"></i>
            </div>
            <h2 class="h5 fw-bold mb-2">Select an LGA to View Summed Polling-Unit Results</h2>
            <p class="small text-muted mx-auto mb-3" style="max-width: 560px;">
                Choose any Local Government Area above to compute total votes received by every party across its polling units. Quick examples with announced polling-unit results:
            </p>
            <div class="d-flex justify-content-center gap-2 flex-wrap">
                <button type="button" class="btn btn-sm btn-outline-primary nv-sample-lga" data-lga-id="6">
                    Ethiope West (4 PUs)
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary nv-sample-lga" data-lga-id="22">
                    Uvwie (5 PUs)
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary nv-sample-lga" data-lga-id="35">
                    Warri South West (3 PUs)
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary nv-sample-lga" data-lga-id="19">
                    Ughelli North (2 PUs)
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Aggregation Workspace -->
<div id="nvLgaContainer" class="<?= $initialData !== null ? '' : 'd-none' ?>">
    <!-- LGA Title & Export Strip -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h2 class="h4 fw-bold mb-0" id="nvLgaTitle">
                    <?= e($initialData['lga']['lga_name'] ?? '') ?> LGA
                </h2>
                <span class="badge bg-primary-subtle text-primary-emphasis border" id="nvLgaBadge">
                    <?= e(($initialData['lga']['state_name'] ?? '') . ' State • lga_id #' . ($initialData['lga']['lga_id'] ?? '')) ?>
                </span>
            </div>
            <p class="small text-muted mb-0 mt-1">
                Aggregated strictly from <code>announced_pu_results</code> &rarr; <code>polling_unit</code> for this LGA.
            </p>
        </div>
        <a
            id="nvLgaReportLink"
            href="<?= e(appUrl('pages/reports.php?report_type=lga&lga_id=' . ($initialData['lga']['lga_id'] ?? ''))) ?>"
            class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
        >
            <i class="bi bi-file-earmark-spreadsheet"></i>
            <span>Print / Export CSV</span>
        </a>
    </div>

    <!-- Summary KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="nv-kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="nv-kpi-label">Total Summed Votes</div>
                        <div class="nv-kpi-value nv-tabular text-primary" id="nvLgaTotalVotes">
                            <?= e(formatNumber($initialData['summary']['total_votes'] ?? 0)) ?>
                        </div>
                        <div class="small text-muted">Across all parties</div>
                    </div>
                    <div class="nv-kpi-icon green">
                        <i class="bi bi-check2-all"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="nv-kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="nv-kpi-label">Associated Polling Units</div>
                        <div class="nv-kpi-value nv-tabular" id="nvLgaAssocPus">
                            <?= e(formatNumber($initialData['summary']['associated_pu_count'] ?? 0)) ?>
                        </div>
                        <div class="small text-muted" id="nvLgaReportingPus">
                            <?= e((string) ($initialData['summary']['reporting_pu_count'] ?? 0)) ?> with announced results
                        </div>
                    </div>
                    <div class="nv-kpi-icon navy">
                        <i class="bi bi-geo-alt"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="nv-kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="nv-kpi-label">Result Records Included</div>
                        <div class="nv-kpi-value nv-tabular" id="nvLgaRecordCount">
                            <?= e(formatNumber($initialData['summary']['result_record_count'] ?? 0)) ?>
                        </div>
                        <div class="small text-muted">From <code>announced_pu_results</code></div>
                    </div>
                    <div class="nv-kpi-icon blue">
                        <i class="bi bi-database-check"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="nv-kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="nv-kpi-label">Leading Party</div>
                        <div class="nv-kpi-value fs-4" id="nvLgaLeader">
                            <?php
                            $leader = $initialData['summary']['leading_party'] ?? null;
                            echo e($leader ? ($leader['canonical_abbreviation'] . ' (' . $leader['percentage'] . '%)') : 'N/A');
                            ?>
                        </div>
                        <div class="small text-muted" id="nvLgaLeaderSub">
                            <?= e($leader ? ($leader['party_name'] . ' — ' . formatNumber($leader['total_votes']) . ' votes') : 'No votes recorded') ?>
                        </div>
                    </div>
                    <div class="nv-kpi-icon amber">
                        <i class="bi bi-trophy"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Empty LGA Results Alert -->
    <div id="nvLgaNoResultsBox" class="nv-card mb-4 <?= ($initialData !== null && empty($initialData['parties'])) ? '' : 'd-none' ?>">
        <div class="nv-card-body">
            <div class="nv-empty-state py-4">
                <div class="nv-empty-icon mx-auto">
                    <i class="bi bi-bar-chart"></i>
                </div>
                <h3 class="h5 fw-bold mb-1">No Polling-Unit Results Recorded for This LGA</h3>
                <p class="small text-muted mx-auto mb-0" style="max-width: 520px;">
                    Although summary placeholders may exist elsewhere in the legacy database, there are currently <strong>0</strong> records in <code>announced_pu_results</code> belonging to polling units in this LGA.
                </p>
            </div>
        </div>
    </div>

    <!-- Party Table + Charts -->
    <div id="nvLgaAnalyticsGrid" class="<?= ($initialData !== null && !empty($initialData['parties'])) ? '' : 'd-none' ?>">
        <div class="row g-4 mb-4">
            <div class="col-12 col-xl-7">
                <div class="nv-card h-100">
                    <div class="nv-card-header">
                        <h3 class="nv-card-title">Ranked Party Totals</h3>
                        <span class="small text-muted">Summed across all polling units in LGA</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Rank</th>
                                    <th>Party</th>
                                    <th>Full Party Name</th>
                                    <th class="text-end">Records</th>
                                    <th class="text-end">Total Votes</th>
                                    <th class="text-end">Vote Share</th>
                                </tr>
                            </thead>
                            <tbody id="nvLgaPartiesBody">
                                <?php if (!empty($initialData['parties'])): ?>
                                    <?php foreach ($initialData['parties'] as $party): ?>
                                        <tr>
                                            <td class="fw-bold text-muted nv-tabular">#<?= e((string) $party['rank']) ?></td>
                                            <td>
                                                <span class="nv-party-badge">
                                                    <span class="nv-party-dot" style="background-color: <?= e((string) $party['color']) ?>;"></span>
                                                    <?= e((string) $party['canonical_abbreviation']) ?>
                                                </span>
                                                <?php if (!empty($party['is_mapped'])): ?>
                                                    <div class="small text-muted mt-1">DB: <code><?= e((string) $party['stored_abbreviation']) ?></code></div>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= e((string) $party['party_name']) ?></td>
                                            <td class="text-end text-muted nv-tabular"><?= e((string) $party['record_count']) ?></td>
                                            <td class="text-end fw-bold nv-tabular"><?= e(formatNumber((int) $party['total_votes'])) ?></td>
                                            <td class="text-end nv-tabular" style="min-width: 110px;">
                                                <div class="fw-semibold"><?= e(number_format((float) $party['percentage'], 2)) ?>%</div>
                                                <div class="progress mt-1" style="height: 4px;">
                                                    <div class="progress-bar" style="width: <?= e((string) min(100, (float) $party['percentage'])) ?>%; background-color: <?= e((string) $party['color']) ?>;"></div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                            <tfoot>
                                <tr class="table-light fw-bold">
                                    <td colspan="3">Grand Total</td>
                                    <td class="text-end nv-tabular" id="nvLgaFooterRecords">
                                        <?= e(formatNumber($initialData['summary']['result_record_count'] ?? 0)) ?>
                                    </td>
                                    <td class="text-end nv-tabular" id="nvLgaFooterVotes">
                                        <?= e(formatNumber($initialData['summary']['total_votes'] ?? 0)) ?>
                                    </td>
                                    <td class="text-end nv-tabular">100.00%</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-5">
                <div class="nv-card mb-4">
                    <div class="nv-card-header">
                        <h3 class="nv-card-title">Vote Totals by Party</h3>
                    </div>
                    <div class="nv-card-body">
                        <div class="nv-chart-box-sm">
                            <canvas id="nvLgaBarChart" aria-label="LGA party total votes bar chart"></canvas>
                        </div>
                    </div>
                </div>

                <div class="nv-card">
                    <div class="nv-card-header">
                        <h3 class="nv-card-title">Party Vote Share</h3>
                    </div>
                    <div class="nv-card-body">
                        <div class="nv-chart-box-sm" style="min-height: 280px;">
                            <canvas id="nvLgaShareChart" aria-label="LGA party vote share doughnut chart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Contributing Polling Units Table -->
    <div id="nvLgaPusCard" class="nv-card <?= !empty($initialData['polling_units']) ? '' : 'd-none' ?>">
        <div class="nv-card-header">
            <div>
                <h3 class="nv-card-title">Polling Units in This LGA (<span id="nvLgaPuListCount"><?= e((string) count($initialData['polling_units'] ?? [])) ?></span>)</h3>
                <p class="small text-muted mb-0">Verify individual polling-unit vote totals that sum to the LGA total.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Unique ID</th>
                        <th>Polling Unit</th>
                        <th>Ward</th>
                        <th class="text-end">Result Rows</th>
                        <th class="text-end">Total Votes</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody id="nvLgaPusBody">
                    <?php if (!empty($initialData['polling_units'])): ?>
                        <?php foreach ($initialData['polling_units'] as $pu): ?>
                            <tr>
                                <td class="nv-tabular fw-semibold">#<?= e((string) $pu['uniqueid']) ?></td>
                                <td>
                                    <div class="fw-semibold">
                                        <?= e(trim((string) $pu['polling_unit_name']) !== '' ? $pu['polling_unit_name'] : 'Polling Unit #' . $pu['uniqueid']) ?>
                                    </div>
                                    <?php if (!empty($pu['polling_unit_number'])): ?>
                                        <div class="small text-muted"><?= e((string) $pu['polling_unit_number']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($pu['ward_name'] ?? 'Unmapped Ward') ?></td>
                                <td class="text-end nv-tabular"><?= e((string) $pu['record_count']) ?></td>
                                <td class="text-end fw-semibold nv-tabular"><?= e(formatNumber((int) $pu['total_votes'])) ?></td>
                                <td class="text-end">
                                    <a href="<?= e(appUrl('pages/polling-results.php?pu_uniqueid=' . $pu['uniqueid'])) ?>" class="btn btn-sm btn-outline-primary">
                                        Inspect
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const App = window.NaijaVoteApp;
    const Charts = window.NaijaVoteCharts;
    const initialData = <?= json_encode($initialData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

    const stateEl = document.getElementById('nvLgaPageState');
    const lgaEl = document.getElementById('nvLgaPageSelect');
    const loadBtn = document.getElementById('nvLgaLoadBtn');
    const stateNote = document.getElementById('nvLgaSelectNote');

    const loadingBox = document.getElementById('nvLgaLoading');
    const errorBox = document.getElementById('nvLgaError');
    const errorText = document.getElementById('nvLgaErrorText');
    const emptyBox = document.getElementById('nvLgaEmptyPrompt');
    const container = document.getElementById('nvLgaContainer');
    const noResultsBox = document.getElementById('nvLgaNoResultsBox');
    const analyticsGrid = document.getElementById('nvLgaAnalyticsGrid');
    const pusCard = document.getElementById('nvLgaPusCard');

    function renderCharts(parties) {
        if (!parties || !parties.length) {
            Charts.destroyChart('nvLgaBarChart');
            Charts.destroyChart('nvLgaShareChart');
            return;
        }

        const labels = parties.map(function (p) {
            return p.canonical_abbreviation;
        });
        const values = parties.map(function (p) {
            return Number(p.total_votes || 0);
        });
        const colors = parties.map(function (p) {
            return p.color || '#2563EB';
        });

        Charts.renderBarChart('nvLgaBarChart', {
            horizontal: false,
            datasetLabel: 'LGA Votes',
            labels: labels,
            values: values,
            colors: colors
        });

        Charts.renderDoughnutChart('nvLgaShareChart', {
            labels: labels,
            values: values,
            colors: colors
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

        const lga = data.lga;
        const summary = data.summary;
        const parties = data.parties || [];
        const units = data.polling_units || [];

        document.getElementById('nvLgaTitle').textContent = lga.lga_name + ' LGA';
        document.getElementById('nvLgaBadge').textContent = (lga.state_name || 'Unknown') + ' State • lga_id #' + lga.lga_id;
        document.getElementById('nvLgaReportLink').href = App.pageUrl('pages/reports.php', {
            report_type: 'lga',
            lga_id: lga.lga_id
        });

        document.getElementById('nvLgaTotalVotes').textContent = App.formatNumber(summary.total_votes);
        document.getElementById('nvLgaAssocPus').textContent = App.formatNumber(summary.associated_pu_count);
        document.getElementById('nvLgaReportingPus').textContent = summary.reporting_pu_count + ' with announced results';
        document.getElementById('nvLgaRecordCount').textContent = App.formatNumber(summary.result_record_count);

        if (summary.leading_party) {
            document.getElementById('nvLgaLeader').textContent =
                summary.leading_party.canonical_abbreviation + ' (' + summary.leading_party.percentage + '%)';
            document.getElementById('nvLgaLeaderSub').textContent =
                summary.leading_party.party_name + ' — ' + App.formatNumber(summary.leading_party.total_votes) + ' votes';
        } else {
            document.getElementById('nvLgaLeader').textContent = 'N/A';
            document.getElementById('nvLgaLeaderSub').textContent = 'No votes recorded';
        }

        if (parties.length === 0) {
            noResultsBox.classList.remove('d-none');
            analyticsGrid.classList.add('d-none');
            renderCharts([]);
        } else {
            noResultsBox.classList.add('d-none');
            analyticsGrid.classList.remove('d-none');

            const tbody = document.getElementById('nvLgaPartiesBody');
            tbody.innerHTML = parties.map(function (party) {
                const mappedHtml = party.is_mapped
                    ? '<div class="small text-muted mt-1">DB: <code>' + App.escapeHtml(party.stored_abbreviation) + '</code></div>'
                    : '';
                const pct = Number(party.percentage || 0);
                return '<tr>' +
                    '<td class="fw-bold text-muted nv-tabular">#' + App.escapeHtml(party.rank) + '</td>' +
                    '<td><span class="nv-party-badge">' +
                    '<span class="nv-party-dot" style="background-color:' + App.escapeHtml(party.color) + ';"></span>' +
                    App.escapeHtml(party.canonical_abbreviation) + '</span>' + mappedHtml + '</td>' +
                    '<td>' + App.escapeHtml(party.party_name) + '</td>' +
                    '<td class="text-end text-muted nv-tabular">' + App.escapeHtml(party.record_count) + '</td>' +
                    '<td class="text-end fw-bold nv-tabular">' + App.formatNumber(party.total_votes) + '</td>' +
                    '<td class="text-end nv-tabular" style="min-width:110px;">' +
                    '<div class="fw-semibold">' + pct.toFixed(2) + '%</div>' +
                    '<div class="progress mt-1" style="height:4px;">' +
                    '<div class="progress-bar" style="width:' + Math.min(100, pct) + '%; background-color:' + App.escapeHtml(party.color) + ';"></div>' +
                    '</div></td>' +
                    '</tr>';
            }).join('');

            document.getElementById('nvLgaFooterRecords').textContent = App.formatNumber(summary.result_record_count);
            document.getElementById('nvLgaFooterVotes').textContent = App.formatNumber(summary.total_votes);
            renderCharts(parties);
        }

        document.getElementById('nvLgaPuListCount').textContent = String(units.length);
        const pusBody = document.getElementById('nvLgaPusBody');
        if (units.length) {
            pusCard.classList.remove('d-none');
            pusBody.innerHTML = units.map(function (pu) {
                const puName = (pu.polling_unit_name && pu.polling_unit_name.trim() !== '')
                    ? pu.polling_unit_name.trim()
                    : ('Polling Unit #' + pu.uniqueid);
                const puCode = pu.polling_unit_number
                    ? '<div class="small text-muted">' + App.escapeHtml(pu.polling_unit_number) + '</div>'
                    : '';
                const inspectUrl = App.pageUrl('pages/polling-results.php', { pu_uniqueid: pu.uniqueid });
                return '<tr>' +
                    '<td class="nv-tabular fw-semibold">#' + App.escapeHtml(pu.uniqueid) + '</td>' +
                    '<td><div class="fw-semibold">' + App.escapeHtml(puName) + '</div>' + puCode + '</td>' +
                    '<td>' + App.escapeHtml(pu.ward_name || 'Unmapped Ward') + '</td>' +
                    '<td class="text-end nv-tabular">' + App.escapeHtml(pu.record_count) + '</td>' +
                    '<td class="text-end fw-semibold nv-tabular">' + App.formatNumber(pu.total_votes) + '</td>' +
                    '<td class="text-end"><a href="' + App.escapeHtml(inspectUrl) + '" class="btn btn-sm btn-outline-primary">Inspect</a></td>' +
                    '</tr>';
            }).join('');
        } else {
            pusCard.classList.add('d-none');
            pusBody.innerHTML = '';
        }
    }

    async function loadLgaResults(lgaId, syncUrl) {
        const trimmed = String(lgaId || '').trim();
        if (!trimmed) {
            return;
        }
        if (lgaEl.value !== trimmed) {
            lgaEl.value = trimmed;
        }

        errorBox.classList.add('d-none');
        emptyBox.classList.add('d-none');
        container.classList.add('d-none');
        loadingBox.classList.remove('d-none');

        if (syncUrl !== false && window.history && window.history.replaceState) {
            const nextUrl = new URL(window.location.href);
            nextUrl.searchParams.set('lga_id', trimmed);
            window.history.replaceState({}, '', nextUrl.toString());
        }

        try {
            const response = await App.fetchJson(App.apiUrl('get-lga-results.php', { lga_id: trimmed }));
            renderPayload(response.data);
        } catch (err) {
            showError(err.message || 'Unable to compute LGA results.');
        }
    }

    if (initialData && initialData.parties && initialData.parties.length) {
        renderCharts(initialData.parties);
    }

    async function loadLgasForState(stId) {
        lgaEl.innerHTML = '<option value="">Loading LGAs...</option>';
        lgaEl.disabled = true;
        stateNote.classList.add('d-none');

        if (!stId) {
            lgaEl.innerHTML = '<option value="">-- Select LGA --</option>';
            return;
        }

        try {
            const res = await App.fetchJson(App.apiUrl('get-lgas.php', { state_id: stId }));
            const lgas = res.data || [];
            lgaEl.innerHTML = '';
            const first = document.createElement('option');
            first.value = '';
            first.textContent = lgas.length ? '-- Select LGA to Aggregate --' : '-- No LGAs recorded for this state --';
            lgaEl.appendChild(first);
            lgaEl.disabled = lgas.length === 0;

            lgas.forEach(function (item) {
                const opt = document.createElement('option');
                opt.value = String(item.lga_id);
                opt.textContent = item.lga_name + ' — ' + (item.pu_count || 0) + ' PUs (' + (item.reporting_pu_count || 0) + ' with results)';
                lgaEl.appendChild(opt);
            });

            if (lgas.length === 0) {
                stateNote.textContent = 'No LGAs exist for the selected state in bincomphptest. Select Delta State (25 LGAs) to compute LGA totals.';
                stateNote.classList.remove('d-none');
            }
        } catch (err) {
            lgaEl.innerHTML = '<option value="">-- Error loading LGAs --</option>';
            stateNote.textContent = err.message || 'Unable to load LGAs.';
            stateNote.classList.remove('d-none');
        }
    }

    stateEl.addEventListener('change', function () {
        loadLgasForState(stateEl.value);
    });

    lgaEl.addEventListener('change', function () {
        if (lgaEl.value) {
            loadLgaResults(lgaEl.value, true);
        }
    });

    loadBtn.addEventListener('click', function () {
        if (!lgaEl.value) {
            showError('Please select a Local Government Area first.');
            return;
        }
        loadLgaResults(lgaEl.value, true);
    });

    document.querySelectorAll('.nv-sample-lga').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            const id = btn.getAttribute('data-lga-id');
            if (!id) return;
            if (stateEl.value !== '25') {
                stateEl.value = '25';
                await loadLgasForState('25');
            }
            loadLgaResults(id, true);
        });
    });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
