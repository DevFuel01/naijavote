<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$pageTitle = 'Polling Units Directory';
$pageSubtitle = 'Search, filter, and paginate through all polling units in the database.';
$currentPage = 'polling-units';

$searchQuery = trim((string) ($_GET['q'] ?? ''));
$stateFilter = parsePositiveInt($_GET['state_id'] ?? null);
$lgaFilter = parsePositiveInt($_GET['lga_id'] ?? null);
$statusFilter = trim((string) ($_GET['status'] ?? 'all'));
if (!in_array($statusFilter, ['all', 'with_results', 'without_results', 'named_only'], true)) {
    $statusFilter = 'all';
}

$perPage = 20;
$page = parsePositiveInt($_GET['p'] ?? null) ?? 1;

$states = [];
$lgas = [];
$pollingUnits = [];
$totalRows = 0;
$totalPages = 1;
$error = null;

try {
    $pdo = getDbConnection();
    $states = fetchAllStates($pdo);
    $lgas = $stateFilter !== null ? fetchLgasByState($pdo, $stateFilter) : fetchAllLgas($pdo);

    $whereParts = [];
    $params = [];

    if ($searchQuery !== '') {
        $escapedLike = '%' . addcslashes($searchQuery, '%_\\') . '%';
        if (ctype_digit($searchQuery)) {
            $whereParts[] = '(pu.uniqueid = :exact_uid OR pu.polling_unit_name LIKE :q_like ESCAPE "\\\\" OR pu.polling_unit_number LIKE :q_like_code ESCAPE "\\\\")';
            $params[':exact_uid'] = (int) $searchQuery;
            $params[':q_like'] = $escapedLike;
            $params[':q_like_code'] = $escapedLike;
        } else {
            $whereParts[] = '(pu.polling_unit_name LIKE :q_like ESCAPE "\\\\" OR pu.polling_unit_number LIKE :q_like_code ESCAPE "\\\\")';
            $params[':q_like'] = $escapedLike;
            $params[':q_like_code'] = $escapedLike;
        }
    }

    if ($stateFilter !== null) {
        $whereParts[] = 'l.state_id = :state_id';
        $params[':state_id'] = $stateFilter;
    }

    if ($lgaFilter !== null) {
        $whereParts[] = 'pu.lga_id = :lga_id';
        $params[':lga_id'] = $lgaFilter;
    }

    if ($statusFilter === 'with_results') {
        $whereParts[] = 'COALESCE(res.result_count, 0) > 0';
    } elseif ($statusFilter === 'without_results') {
        $whereParts[] = 'COALESCE(res.result_count, 0) = 0';
    } elseif ($statusFilter === 'named_only') {
        $whereParts[] = 'pu.lga_id > 0';
    }

    $whereSql = $whereParts !== [] ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

    $fromAndJoin = '
        FROM polling_unit pu
        LEFT JOIN lga l ON pu.lga_id = l.lga_id
        LEFT JOIN states s ON l.state_id = s.state_id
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
    ';

    $countSql = 'SELECT COUNT(*) ' . $fromAndJoin . ' ' . $whereSql;
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalRows = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $listSql = '
        SELECT
            pu.uniqueid,
            pu.polling_unit_id,
            pu.polling_unit_number,
            pu.polling_unit_name,
            pu.lga_id,
            s.state_name,
            l.lga_name,
            w.ward_name,
            COALESCE(res.result_count, 0) AS result_count,
            COALESCE(res.total_votes, 0) AS total_votes
        ' . $fromAndJoin . '
        ' . $whereSql . '
        ORDER BY (pu.lga_id > 0) DESC, (COALESCE(res.result_count, 0) > 0) DESC, pu.uniqueid ASC
        LIMIT :limit_rows OFFSET :offset_rows
    ';
    $listStmt = $pdo->prepare($listSql);
    foreach ($params as $key => $val) {
        $listStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $listStmt->bindValue(':limit_rows', $perPage, PDO::PARAM_INT);
    $listStmt->bindValue(':offset_rows', $offset, PDO::PARAM_INT);
    $listStmt->execute();
    $pollingUnits = $listStmt->fetchAll();
} catch (Throwable $e) {
    error_log('[Page polling-units] ' . $e->getMessage());
    $error = 'Unable to load the polling unit directory.';
}

$buildPageUrl = static function (int $targetPage) use ($searchQuery, $stateFilter, $lgaFilter, $statusFilter): string {
    $query = array_filter([
        'q'        => $searchQuery !== '' ? $searchQuery : null,
        'state_id' => $stateFilter,
        'lga_id'   => $lgaFilter,
        'status'   => $statusFilter !== 'all' ? $statusFilter : null,
        'p'        => $targetPage > 1 ? $targetPage : null,
    ], static fn ($v) => $v !== null);

    $qs = http_build_query($query);
    return appUrl('pages/polling-units.php' . ($qs !== '' ? '?' . $qs : ''));
};

require __DIR__ . '/../includes/header.php';
?>

<!-- Filter Bar -->
<div class="nv-card mb-4">
    <div class="nv-card-header">
        <div>
            <h2 class="nv-card-title">Search &amp; Filter Polling Units</h2>
            <p class="small text-muted mb-0">
                Showing <?= e(formatNumber($totalRows)) ?> matching records (Page <?= e((string) $page) ?> of <?= e((string) $totalPages) ?>)
            </p>
        </div>
        <a href="<?= e(appUrl('pages/add-polling-unit.php')) ?>" class="btn btn-sm btn-primary">
            <i class="bi bi-plus-circle me-1"></i> Register New PU
        </a>
    </div>
    <div class="nv-card-body">
        <form method="GET" action="<?= e(appUrl('pages/polling-units.php')) ?>" class="row g-3 align-items-end">
            <div class="col-12 col-md-4 col-xl-3">
                <label for="nvDirSearch" class="form-label small fw-semibold">Search Name, Code, or Unique ID</label>
                <input
                    type="text"
                    name="q"
                    id="nvDirSearch"
                    class="form-control"
                    placeholder="e.g. Effurun, DT1708, or 18"
                    value="<?= e($searchQuery) ?>"
                >
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <label for="nvDirState" class="form-label small fw-semibold">State</label>
                <select name="state_id" id="nvDirState" class="form-select">
                    <option value="">All States</option>
                    <?php foreach ($states as $st): ?>
                        <option value="<?= e((string) $st['state_id']) ?>"<?= ($stateFilter === (int) $st['state_id']) ? ' selected' : '' ?>>
                            <?= e((string) $st['state_name']) ?><?= (int) $st['lga_count'] > 0 ? ' (' . (int) $st['lga_count'] . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-4 col-xl-3">
                <label for="nvDirLga" class="form-label small fw-semibold">LGA</label>
                <select name="lga_id" id="nvDirLga" class="form-select">
                    <option value="">All LGAs</option>
                    <?php foreach ($lgas as $lga): ?>
                        <option value="<?= e((string) $lga['lga_id']) ?>"<?= ($lgaFilter === (int) $lga['lga_id']) ? ' selected' : '' ?>>
                            <?= e((string) $lga['lga_name']) ?> (<?= e((string) $lga['pu_count']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <label for="nvDirStatus" class="form-label small fw-semibold">Record Scope</label>
                <select name="status" id="nvDirStatus" class="form-select">
                    <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>>All Records</option>
                    <option value="with_results"<?= $statusFilter === 'with_results' ? ' selected' : '' ?>>With Results Only</option>
                    <option value="named_only"<?= $statusFilter === 'named_only' ? ' selected' : '' ?>>Located PUs Only</option>
                    <option value="without_results"<?= $statusFilter === 'without_results' ? ' selected' : '' ?>>Without Results</option>
                </select>
            </div>

            <div class="col-6 col-md-8 col-xl-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1">
                    <i class="bi bi-search me-1"></i> Filter
                </button>
                <a href="<?= e(appUrl('pages/polling-units.php')) ?>" class="btn btn-outline-secondary" title="Reset filters">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<?php if ($error !== null): ?>
    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
<?php else: ?>
<div class="nv-card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Unique ID</th>
                    <th>Polling Unit</th>
                    <th>State</th>
                    <th>LGA</th>
                    <th>Ward</th>
                    <th class="text-end">Result Rows</th>
                    <th class="text-end">Total Votes</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($pollingUnits === []): ?>
                    <tr>
                        <td colspan="8" class="text-center py-5 text-muted">
                            <i class="bi bi-search fs-4 d-block mb-2"></i>
                            No polling units matched your search or filter criteria.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($pollingUnits as $pu): ?>
                        <?php
                        $isStub = ((int) $pu['lga_id'] <= 0);
                        $name = trim((string) ($pu['polling_unit_name'] ?? ''));
                        $code = trim((string) ($pu['polling_unit_number'] ?? ''));
                        ?>
                        <tr>
                            <td class="nv-tabular fw-bold">#<?= e((string) $pu['uniqueid']) ?></td>
                            <td>
                                <div class="fw-semibold">
                                    <?= e($name !== '' ? $name : ($isStub ? 'Unattributed Coordinate Stub #' . $pu['uniqueid'] : 'Polling Unit #' . $pu['uniqueid'])) ?>
                                </div>
                                <?php if ($code !== ''): ?>
                                    <div class="small text-muted"><?= e($code) ?></div>
                                <?php elseif ($isStub): ?>
                                    <span class="badge bg-secondary-subtle text-secondary-emphasis border">Legacy Coordinate Stub</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($pu['state_name'] ?? '—') ?></td>
                            <td><?= e($pu['lga_name'] ?? '—') ?></td>
                            <td><?= e($pu['ward_name'] ?? '—') ?></td>
                            <td class="text-end nv-tabular">
                                <?php if ((int) $pu['result_count'] > 0): ?>
                                    <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">
                                        <?= e((string) $pu['result_count']) ?> rows
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted small">0</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end nv-tabular fw-semibold">
                                <?= (int) $pu['result_count'] > 0 ? e(formatNumber((int) $pu['total_votes'])) : '<span class="text-muted fw-normal">—</span>' ?>
                            </td>
                            <td class="text-end">
                                <a href="<?= e(appUrl('pages/polling-results.php?pu_uniqueid=' . $pu['uniqueid'])) ?>" class="btn btn-sm btn-outline-primary">
                                    View Results
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="nv-card-body border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="small text-muted">
                Page <strong><?= e((string) $page) ?></strong> of <strong><?= e((string) $totalPages) ?></strong> &bull;
                <?= e(formatNumber($totalRows)) ?> total matching units
            </div>
            <nav aria-label="Polling units pagination">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>">
                        <a class="page-link" href="<?= e($buildPageUrl(max(1, $page - 1))) ?>">Previous</a>
                    </li>
                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    if ($startPage > 1):
                        ?>
                        <li class="page-item"><a class="page-link" href="<?= e($buildPageUrl(1)) ?>">1</a></li>
                        <?php if ($startPage > 2): ?><li class="page-item disabled"><span class="page-link">&hellip;</span></li><?php endif; ?>
                    <?php endif; ?>
                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                        <li class="page-item<?= $i === $page ? ' active' : '' ?>">
                            <a class="page-link" href="<?= e($buildPageUrl($i)) ?>"><?= e((string) $i) ?></a>
                        </li>
                    <?php endfor; ?>
                    <?php if ($endPage < $totalPages): ?>
                        <?php if ($endPage < $totalPages - 1): ?><li class="page-item disabled"><span class="page-link">&hellip;</span></li><?php endif; ?>
                        <li class="page-item"><a class="page-link" href="<?= e($buildPageUrl($totalPages)) ?>"><?= e((string) $totalPages) ?></a></li>
                    <?php endif; ?>
                    <li class="page-item<?= $page >= $totalPages ? ' disabled' : '' ?>">
                        <a class="page-link" href="<?= e($buildPageUrl(min($totalPages, $page + 1))) ?>">Next</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const App = window.NaijaVoteApp;
    const stateEl = document.getElementById('nvDirState');
    const lgaEl = document.getElementById('nvDirLga');

    if (stateEl && lgaEl && App) {
        const initialLgaOptionsHtml = lgaEl.innerHTML;
        stateEl.addEventListener('change', async function () {
            const stId = stateEl.value;
            if (!stId) {
                lgaEl.innerHTML = initialLgaOptionsHtml;
                lgaEl.value = '';
                return;
            }
            lgaEl.innerHTML = '<option value="">All LGAs</option>';
            try {
                const res = await App.fetchJson(App.apiUrl('get-lgas.php', { state_id: stId }));
                const items = res.data || [];
                items.forEach(function (item) {
                    const opt = document.createElement('option');
                    opt.value = String(item.lga_id);
                    opt.textContent = item.lga_name + ' (' + (item.pu_count || 0) + ')';
                    lgaEl.appendChild(opt);
                });
            } catch (err) {}
        });
    }
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
