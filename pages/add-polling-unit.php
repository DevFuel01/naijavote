<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

initSecureSession();

$pageTitle = 'Register Polling Unit';
$pageSubtitle = 'Add a new polling unit and submit complete party results inside an atomic database transaction.';
$currentPage = 'add-polling-unit';
$extraScripts = ['assets/js/polling-units.js'];

$errors = getFlash('pu_errors', []);
$old = getFlash('pu_old', []);
$success = getFlash('pu_success', null);

if (!is_array($errors)) {
    $errors = [];
}
if (!is_array($old)) {
    $old = [];
}

$states = [];
$parties = [];
$dbLoadError = null;
$persistedRegistered = null;

try {
    $pdo = getDbConnection();
    $states = fetchAllStates($pdo);
    $parties = getRegisteredParties($pdo);
    if ($success === null && isset($_GET['registered'])) {
        $regId = parsePositiveInt($_GET['registered']);
        if ($regId !== null) {
            $persistedRegistered = fetchPollingUnitDetailAndResults($pdo, $regId);
        }
    }
} catch (Throwable $e) {
    error_log('[Page add-polling-unit] ' . $e->getMessage());
    $dbLoadError = 'Unable to load registration metadata from the database.';
}

$initStateId = (string) ($old['state_id'] ?? '25');
$initLgaId = (string) ($old['lga_id'] ?? '');
$initWardId = (string) ($old['ward_uniqueid'] ?? '');
$oldScores = is_array($old['scores'] ?? null) ? $old['scores'] : [];

require __DIR__ . '/../includes/header.php';
?>

<?php if ($dbLoadError !== null): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2 mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
        <span><?= e($dbLoadError) ?></span>
    </div>
<?php endif; ?>

<?php if ($persistedRegistered !== null): ?>
    <div class="alert alert-success d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4" role="status">
        <div>
            <i class="bi bi-check-circle-fill me-2"></i>
            Polling Unit <strong>#<?= e((string) $persistedRegistered['polling_unit']['uniqueid']) ?></strong>
            (<?= e((string) $persistedRegistered['polling_unit']['polling_unit_name']) ?>) is saved with
            <strong><?= e(formatNumber((int) $persistedRegistered['summary']['total_votes'])) ?></strong> total votes across
            <?= e((string) $persistedRegistered['summary']['party_count']) ?> party entries.
        </div>
        <a href="<?= e(appUrl('pages/polling-results.php?pu_uniqueid=' . $persistedRegistered['polling_unit']['uniqueid'])) ?>" class="btn btn-sm btn-success">
            View Announced Results
        </a>
    </div>
<?php endif; ?>

<?php if (is_array($success)): ?>
    <div class="nv-card border-success mb-4">
        <div class="nv-card-header bg-success-subtle border-success-subtle">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-check-circle-fill text-success fs-5"></i>
                <div>
                    <h2 class="nv-card-title text-success-emphasis mb-0">
                        Polling Unit #<?= e((string) $success['uniqueid']) ?> Registered Successfully
                    </h2>
                    <div class="small text-success-emphasis">
                        Transaction committed: 1 polling unit and <?= e((string) $success['party_count']) ?> party result rows saved.
                    </div>
                </div>
            </div>
            <a
                href="<?= e(appUrl('pages/polling-results.php?pu_uniqueid=' . $success['uniqueid'])) ?>"
                class="btn btn-sm btn-success d-inline-flex align-items-center gap-1"
            >
                <i class="bi bi-eye"></i>
                <span>View Announced Results</span>
            </a>
        </div>
        <div class="nv-card-body">
            <div class="row g-3 small mb-3">
                <div class="col-6 col-md-3">
                    <div class="text-muted">New Unique ID</div>
                    <div class="fw-bold nv-tabular">#<?= e((string) $success['uniqueid']) ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Polling Unit Name</div>
                    <div class="fw-semibold"><?= e((string) $success['polling_unit_name']) ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">PU Code</div>
                    <div class="fw-semibold"><?= e((string) $success['polling_unit_number']) ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Location</div>
                    <div class="fw-semibold">
                        <?= e($success['ward_name'] . ', ' . $success['lga_name'] . ' (' . $success['state_name'] . ')') ?>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead>
                        <tr>
                            <th>Party</th>
                            <th>Stored Code</th>
                            <th>Full Party Name</th>
                            <th class="text-end">Recorded Votes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($success['scores'] as $row): ?>
                            <tr>
                                <td class="fw-semibold"><?= e((string) $row['partyid']) ?></td>
                                <td><code><?= e((string) $row['storage_code']) ?></code></td>
                                <td><?= e((string) $row['full_name']) ?></td>
                                <td class="text-end nv-tabular fw-semibold"><?= e(formatNumber((int) $row['score'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="fw-bold table-light">
                            <td colspan="3">Total Votes Recorded</td>
                            <td class="text-end nv-tabular"><?= e(formatNumber((int) $success['total_votes'])) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="alert alert-danger mb-4" role="alert">
        <div class="fw-bold mb-1">
            <i class="bi bi-exclamation-octagon-fill me-1"></i>Please fix the following validation errors:
        </div>
        <ul class="mb-0 ps-3 small">
            <?php foreach ($errors as $err): ?>
                <li><?= e((string) $err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form id="nvAddPuForm" method="POST" action="<?= e(appUrl('actions/save-polling-unit.php')) ?>" novalidate>
    <?= csrfInput() ?>
    <?= submissionTokenInput('add_pu') ?>

    <div class="row g-4">
        <!-- Left Column: Location & Polling Unit Metadata -->
        <div class="col-12 col-lg-6">
            <div class="nv-card mb-4">
                <div class="nv-card-header">
                    <div>
                        <h2 class="nv-card-title">1. Location Details</h2>
                        <p class="small text-muted mb-0">Select State, LGA, and Ward using cascading lookups.</p>
                    </div>
                </div>
                <div class="nv-card-body">
                    <div class="mb-3">
                        <label for="nvRegState" class="form-label small fw-semibold">
                            State <span class="text-danger">*</span>
                        </label>
                        <select name="state_id" id="nvRegState" class="form-select" required>
                            <option value="">-- Select State --</option>
                            <?php foreach ($states as $st): ?>
                                <?php $stId = (string) $st['state_id']; ?>
                                <option value="<?= e($stId) ?>"<?= ($initStateId === $stId) ? ' selected' : '' ?>>
                                    <?= e((string) $st['state_name']) ?><?= (int) $st['lga_count'] > 0 ? ' (' . (int) $st['lga_count'] . ' LGAs)' : ' (0 LGAs)' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="nvRegLga" class="form-label small fw-semibold">
                            Local Government Area (LGA) <span class="text-danger">*</span>
                        </label>
                        <select name="lga_id" id="nvRegLga" class="form-select" required disabled>
                            <option value="">-- Select LGA --</option>
                        </select>
                    </div>

                    <div class="mb-1">
                        <label for="nvRegWard" class="form-label small fw-semibold">
                            Ward <span class="text-danger">*</span>
                        </label>
                        <select name="ward_uniqueid" id="nvRegWard" class="form-select" required disabled>
                            <option value="">-- Select Ward --</option>
                        </select>
                    </div>

                    <div id="nvRegCascadeStatus" class="small text-muted mt-2 d-none" aria-live="polite"></div>
                </div>
            </div>

            <div class="nv-card">
                <div class="nv-card-header">
                    <div>
                        <h2 class="nv-card-title">2. Polling Unit Information</h2>
                        <p class="small text-muted mb-0">Provide official identification and optional coordinates.</p>
                    </div>
                </div>
                <div class="nv-card-body">
                    <div class="row g-3">
                        <div class="col-12 col-sm-7">
                            <label for="nvPuName" class="form-label small fw-semibold">
                                Polling Unit Name <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                name="polling_unit_name"
                                id="nvPuName"
                                class="form-control"
                                maxlength="50"
                                required
                                placeholder="e.g. St. Patrick Primary School"
                                value="<?= e((string) ($old['polling_unit_name'] ?? '')) ?>"
                            >
                            <div class="form-text">Max 50 characters.</div>
                        </div>

                        <div class="col-12 col-sm-5">
                            <label for="nvPuNumber" class="form-label small fw-semibold">
                                Polling Unit Number <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                name="polling_unit_number"
                                id="nvPuNumber"
                                class="form-control"
                                maxlength="50"
                                required
                                placeholder="e.g. DT2201099"
                                value="<?= e((string) ($old['polling_unit_number'] ?? '')) ?>"
                            >
                            <div class="form-text">INEC / PU code.</div>
                        </div>

                        <div class="col-12">
                            <label for="nvPuDesc" class="form-label small fw-semibold">
                                Polling Unit Description
                            </label>
                            <textarea
                                name="polling_unit_description"
                                id="nvPuDesc"
                                class="form-control"
                                rows="2"
                                maxlength="1000"
                                placeholder="Street landmark, ward block, or voting center description"
                            ><?= e((string) ($old['polling_unit_description'] ?? '')) ?></textarea>
                        </div>

                        <div class="col-6">
                            <label for="nvPuLat" class="form-label small fw-semibold">Latitude</label>
                            <input
                                type="text"
                                inputmode="decimal"
                                name="lat"
                                id="nvPuLat"
                                class="form-control"
                                maxlength="30"
                                placeholder="e.g. 5.5544"
                                value="<?= e((string) ($old['lat'] ?? '')) ?>"
                            >
                        </div>

                        <div class="col-6">
                            <label for="nvPuLng" class="form-label small fw-semibold">Longitude</label>
                            <input
                                type="text"
                                inputmode="decimal"
                                name="long"
                                id="nvPuLng"
                                class="form-control"
                                maxlength="30"
                                placeholder="e.g. 5.7932"
                                value="<?= e((string) ($old['long'] ?? '')) ?>"
                            >
                        </div>

                        <div class="col-12">
                            <label for="nvEnteredBy" class="form-label small fw-semibold">Recorded By</label>
                            <input
                                type="text"
                                name="entered_by_user"
                                id="nvEnteredBy"
                                class="form-control"
                                maxlength="50"
                                placeholder="Officer / Operator Name (optional)"
                                value="<?= e((string) ($old['entered_by_user'] ?? '')) ?>"
                            >
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Column: All Registered Political Parties -->
        <div class="col-12 col-lg-6">
            <div class="nv-card h-100 d-flex flex-column">
                <div class="nv-card-header">
                    <div>
                        <h2 class="nv-card-title">3. Party Results (All <?= e((string) count($parties)) ?> Parties Required)</h2>
                        <p class="small text-muted mb-0">
                            Enter whole numbers (<code>0</code> or higher) for every party. Zero scores are preserved.
                        </p>
                    </div>
                    <button type="button" id="nvFillZeroBtn" class="btn btn-sm btn-outline-secondary">
                        Fill Blank as 0
                    </button>
                </div>

                <div class="nv-card-body flex-grow-1">
                    <div class="alert alert-info py-2 px-3 small d-flex align-items-start gap-2 mb-3">
                        <i class="bi bi-info-circle-fill mt-1 flex-shrink-0"></i>
                        <span>
                            <strong>Party Code Mapping:</strong> <code>LABOUR</code> (Labour Party) is explicitly mapped to <code>LABO</code> when stored in <code>announced_pu_results.party_abbreviation</code> (<code>CHAR(4)</code>).
                        </span>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Party</th>
                                    <th>Full Party Name</th>
                                    <th style="width: 150px;" class="text-end">Vote Score <span class="text-danger">*</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($parties as $party): ?>
                                    <?php
                                    $pid = (string) $party['partyid'];
                                    $val = array_key_exists($pid, $oldScores) ? (string) $oldScores[$pid] : '';
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="nv-party-badge">
                                                <span class="nv-party-dot" style="background-color: <?= e((string) $party['color']) ?>;"></span>
                                                <?= e($pid) ?>
                                            </span>
                                            <?php if (!empty($party['is_mapped'])): ?>
                                                <div class="small text-muted mt-1">
                                                    Stored: <code><?= e((string) $party['storage_code']) ?></code>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small fw-medium"><?= e((string) $party['full_name']) ?></td>
                                        <td>
                                            <input
                                                type="number"
                                                name="scores[<?= e($pid) ?>]"
                                                id="nvScore_<?= e($pid) ?>"
                                                class="form-control form-control-sm text-end nv-tabular nv-party-score-input"
                                                min="0"
                                                step="1"
                                                inputmode="numeric"
                                                required
                                                placeholder="0"
                                                value="<?= e($val) ?>"
                                                aria-label="Vote score for <?= e((string) $party['full_name']) ?>"
                                            >
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr class="table-light fw-bold">
                                    <td colspan="2">Computed Total Votes</td>
                                    <td class="text-end nv-tabular fs-6 text-primary" id="nvRegTotalPreview">0</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <div class="nv-card-body border-top bg-body-tertiary">
                    <div id="nvRegClientErrors" class="alert alert-warning small py-2 d-none mb-3" role="alert"></div>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span class="small text-muted">
                            <i class="bi bi-lock-fill me-1"></i>Protected by CSRF token &amp; PDO transaction.
                        </span>
                        <button type="submit" id="nvRegSubmitBtn" class="btn btn-primary px-4">
                            <i class="bi bi-save me-1"></i> Save Polling Unit &amp; Results
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const Cascade = window.NaijaVoteCascade;
    const form = document.getElementById('nvAddPuForm');
    const scoreInputs = Array.from(document.querySelectorAll('.nv-party-score-input'));
    const totalPreview = document.getElementById('nvRegTotalPreview');
    const fillZeroBtn = document.getElementById('nvFillZeroBtn');
    const submitBtn = document.getElementById('nvRegSubmitBtn');
    const clientErrBox = document.getElementById('nvRegClientErrors');

    Cascade.init({
        stateSelect: document.getElementById('nvRegState'),
        lgaSelect: document.getElementById('nvRegLga'),
        wardSelect: document.getElementById('nvRegWard'),
        puSelect: null,
        statusEl: document.getElementById('nvRegCascadeStatus'),
        wardMode: 'registration',
        initialStateId: <?= json_encode($initStateId) ?>,
        initialLgaId: <?= json_encode($initLgaId) ?>,
        initialWardId: <?= json_encode($initWardId) ?>
    });

    function updateSum() {
        let sum = 0;
        scoreInputs.forEach(function (inp) {
            const raw = inp.value.trim();
            if (/^(0|[1-9][0-9]*)$/.test(raw)) {
                sum += parseInt(raw, 10);
            }
        });
        if (totalPreview) {
            totalPreview.textContent = sum.toLocaleString('en-US');
        }
    }

    scoreInputs.forEach(function (inp) {
        inp.addEventListener('input', updateSum);
    });
    updateSum();

    if (fillZeroBtn) {
        fillZeroBtn.addEventListener('click', function () {
            scoreInputs.forEach(function (inp) {
                if (inp.value.trim() === '') {
                    inp.value = '0';
                }
            });
            updateSum();
        });
    }

    if (form) {
        form.addEventListener('submit', function (e) {
            const issues = [];
            const stateEl = document.getElementById('nvRegState');
            const lgaEl = document.getElementById('nvRegLga');
            const wardEl = document.getElementById('nvRegWard');
            const nameEl = document.getElementById('nvPuName');
            const numEl = document.getElementById('nvPuNumber');

            if (!stateEl.value || !lgaEl.value || !wardEl.value) {
                issues.push('Please select a valid State, LGA, and Ward.');
            }
            if (!nameEl.value.trim() || !numEl.value.trim()) {
                issues.push('Polling Unit Name and Polling Unit Number are required.');
            }

            let missingScores = 0;
            let invalidScores = 0;
            scoreInputs.forEach(function (inp) {
                const raw = inp.value.trim();
                if (raw === '') {
                    missingScores++;
                } else if (!/^(0|[1-9][0-9]*)$/.test(raw)) {
                    invalidScores++;
                }
            });
            if (missingScores > 0) {
                issues.push(missingScores + ' party score(s) are blank. Enter 0 or a positive integer for every party.');
            }
            if (invalidScores > 0) {
                issues.push(invalidScores + ' party score(s) contain invalid values. Only non-negative integers are allowed.');
            }

            if (issues.length > 0) {
                e.preventDefault();
                clientErrBox.textContent = issues.join(' ');
                clientErrBox.classList.remove('d-none');
                clientErrBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }

            clientErrBox.classList.add('d-none');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Saving Transaction...';
            }
        });
    }
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
