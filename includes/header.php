<?php
declare(strict_types=1);

/**
 * Shared HTML Document Header & Top Navigation Shell
 *
 * Expected variables before include:
 * - $pageTitle (string)
 * - $currentPage (string): dashboard | polling-units | polling-results | lga-results | add-polling-unit | reports | not-found
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Direct access is forbidden.');
}

$pageTitle = $pageTitle ?? APP_SUBTITLE;
$currentPage = $currentPage ?? 'dashboard';
$pageSubtitle = $pageSubtitle ?? APP_TAGLINE;
?>
<!DOCTYPE html>
<html lang="en" data-theme="light" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= e(APP_NAME . ' — ' . APP_SUBTITLE) ?>">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(appUrl('assets/images/naijavote-mark.svg')) ?>">

    <!-- Apply saved theme before first paint to prevent flash -->
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('naijavote_theme');
                if (saved === 'dark' || saved === 'light') {
                    document.documentElement.setAttribute('data-theme', saved);
                    document.documentElement.setAttribute('data-bs-theme', saved);
                }
            } catch (e) {}
        })();
    </script>

    <!-- Bootstrap 5.3 CSS & Bootstrap Icons (CDN) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" crossorigin="anonymous">

    <!-- Application Styles -->
    <link rel="stylesheet" href="<?= e(appUrl('assets/css/style.css')) ?>?v=<?= e(APP_VERSION) ?>">
</head>
<body class="nv-body">
<div class="nv-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>

    <div class="nv-main-wrapper">
        <header class="nv-topbar d-print-none">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <button
                    class="btn btn-outline-secondary btn-sm d-lg-none nv-menu-btn"
                    type="button"
                    data-bs-toggle="offcanvas"
                    data-bs-target="#nvMobileSidebar"
                    aria-controls="nvMobileSidebar"
                    aria-label="Toggle navigation menu"
                >
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="min-w-0">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h1 class="nv-page-title mb-0 text-truncate"><?= e($pageTitle) ?></h1>
                        <span class="nv-dataset-pill d-none d-md-inline-flex">
                            <i class="bi bi-archive me-1"></i>2011 Historical Dataset
                        </span>
                    </div>
                    <p class="nv-page-subtitle mb-0 d-none d-sm-block text-truncate"><?= e($pageSubtitle) ?></p>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <a href="<?= e(appUrl('pages/add-polling-unit.php')) ?>" class="btn btn-sm btn-primary d-none d-md-inline-flex align-items-center gap-1">
                    <i class="bi bi-plus-circle"></i>
                    <span>Register PU</span>
                </a>
                <button
                    type="button"
                    id="nvThemeToggle"
                    class="btn btn-sm nv-icon-btn"
                    aria-label="Toggle color theme"
                    title="Switch light / dark theme"
                >
                    <i class="bi bi-moon-stars" id="nvThemeIcon"></i>
                </button>
            </div>
        </header>

        <main class="nv-content">
            <div class="nv-historical-banner d-print-none mb-4">
                <i class="bi bi-info-circle-fill text-primary flex-shrink-0"></i>
                <span><?= e(APP_DATA_NOTICE) ?></span>
            </div>
