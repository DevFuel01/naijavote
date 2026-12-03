<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (http_response_code() === 200) {
    http_response_code(404);
}

$pageTitle = 'Page Not Found';
$pageSubtitle = 'The requested resource could not be located.';
$currentPage = 'not-found';

require __DIR__ . '/../includes/header.php';
?>

<div class="nv-card">
    <div class="nv-card-body">
        <div class="nv-empty-state py-5">
            <div class="nv-empty-icon mx-auto">
                <i class="bi bi-compass"></i>
            </div>
            <h2 class="h4 fw-bold mb-2">404 &mdash; Page Not Found</h2>
            <p class="text-muted mx-auto mb-4" style="max-width: 460px;">
                The page or election view you requested does not exist or has moved.
                Use the navigation menu or return to the dashboard.
            </p>
            <div class="d-flex justify-content-center gap-2 flex-wrap">
                <a href="<?= e(appUrl('index.php')) ?>" class="btn btn-primary">
                    <i class="bi bi-speedometer2 me-1"></i> Return to Dashboard
                </a>
                <a href="<?= e(appUrl('pages/polling-results.php')) ?>" class="btn btn-outline-secondary">
                    <i class="bi bi-card-checklist me-1"></i> Explore Polling Results
                </a>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
