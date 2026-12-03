<?php
declare(strict_types=1);

/**
 * Shared HTML Footer & Frontend Script Initialization
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Direct access is forbidden.');
}

$extraScripts = $extraScripts ?? [];
?>
        </main>

        <footer class="nv-footer d-print-none">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
                <div class="small text-muted">
                    <strong><?= e(APP_NAME) ?></strong> &mdash; <?= e(APP_SUBTITLE) ?> &bull; <em><?= e(APP_TAGLINE) ?></em>
                </div>
                <div class="small text-muted">
                    Built for Bincom Dev Center PHP/MySQL Assessment &bull; Historical 2011 Dataset
                </div>
            </div>
        </footer>
    </div>
</div>

<script>
    window.NAIJAVOTE = Object.freeze({
        baseUrl: <?= json_encode(getBaseUrl(), JSON_UNESCAPED_SLASHES) ?>,
        apiBase: <?= json_encode(appUrl('api'), JSON_UNESCAPED_SLASHES) ?>
    });
</script>

<!-- Bootstrap 5.3 Bundle & Chart.js 4 (CDN) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" crossorigin="anonymous"></script>

<script src="<?= e(appUrl('assets/js/app.js')) ?>?v=<?= e(APP_VERSION) ?>"></script>
<script src="<?= e(appUrl('assets/js/charts.js')) ?>?v=<?= e(APP_VERSION) ?>"></script>
<?php foreach ($extraScripts as $scriptPath): ?>
<script src="<?= e(appUrl($scriptPath)) ?>?v=<?= e(APP_VERSION) ?>"></script>
<?php endforeach; ?>
</body>
</html>
