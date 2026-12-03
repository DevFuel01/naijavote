<?php
declare(strict_types=1);

/**
 * Shared Navigation Sidebar (Desktop Persistent Rail + Mobile Offcanvas Drawer)
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Direct access is forbidden.');
}

$navItems = [
    [
        'slug'  => 'dashboard',
        'label' => 'Dashboard',
        'icon'  => 'bi-speedometer2',
        'url'   => appUrl('index.php'),
    ],
    [
        'slug'  => 'polling-units',
        'label' => 'Polling Units',
        'icon'  => 'bi-geo-alt',
        'url'   => appUrl('pages/polling-units.php'),
    ],
    [
        'slug'  => 'polling-results',
        'label' => 'Polling Results',
        'icon'  => 'bi-card-checklist',
        'url'   => appUrl('pages/polling-results.php'),
    ],
    [
        'slug'  => 'lga-results',
        'label' => 'LGA Results',
        'icon'  => 'bi-bar-chart-line',
        'url'   => appUrl('pages/lga-results.php'),
    ],
    [
        'slug'  => 'add-polling-unit',
        'label' => 'Add Polling Unit',
        'icon'  => 'bi-plus-square',
        'url'   => appUrl('pages/add-polling-unit.php'),
    ],
    [
        'slug'  => 'reports',
        'label' => 'Reports',
        'icon'  => 'bi-file-earmark-spreadsheet',
        'url'   => appUrl('pages/reports.php'),
    ],
];

$renderNavContent = static function (array $items, string $activeSlug): string {
    ob_start();
    ?>
    <a href="<?= e(appUrl('index.php')) ?>" class="nv-brand-link text-decoration-none">
        <div class="nv-brand-mark" aria-hidden="true">
            <svg width="26" height="26" viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                <rect x="2" y="13" width="5" height="12" rx="1.5" fill="#60A5FA"/>
                <rect x="11" y="7" width="5" height="18" rx="1.5" fill="#16A34A"/>
                <rect x="20" y="3" width="5" height="22" rx="1.5" fill="#FFFFFF"/>
            </svg>
        </div>
        <div>
            <div class="nv-brand-name"><?= e(APP_NAME) ?></div>
            <div class="nv-brand-sub"><?= e(APP_SUBTITLE) ?></div>
        </div>
    </a>

    <div class="nv-nav-section-label">Election Analytics</div>
    <nav class="nv-nav" aria-label="Main navigation">
        <?php foreach ($items as $item): ?>
            <?php $isActive = ($item['slug'] === $activeSlug); ?>
            <a
                href="<?= e($item['url']) ?>"
                class="nv-nav-link<?= $isActive ? ' active' : '' ?>"
                <?= $isActive ? 'aria-current="page"' : '' ?>
            >
                <i class="bi <?= e($item['icon']) ?>"></i>
                <span><?= e($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="nv-sidebar-footer">
        <div class="nv-sidebar-card">
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="nv-status-dot"></span>
                <span class="fw-semibold small text-white">Bincom Assessment</span>
            </div>
            <p class="mb-0 small text-white-50">
                Connected via PDO to <code>bincomphptest</code>.
            </p>
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
};
?>

<!-- Desktop Sidebar -->
<aside class="nv-sidebar d-none d-lg-flex flex-column d-print-none">
    <?= $renderNavContent($navItems, $currentPage) ?>
</aside>

<!-- Mobile Offcanvas Sidebar -->
<div class="offcanvas offcanvas-start nv-offcanvas d-lg-none d-print-none" tabindex="-1" id="nvMobileSidebar" aria-labelledby="nvMobileSidebarLabel">
    <div class="offcanvas-header border-bottom border-white border-opacity-10 pb-2">
        <span class="visually-hidden" id="nvMobileSidebarLabel"><?= e(APP_NAME) ?> Navigation</span>
        <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="offcanvas" aria-label="Close navigation"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column p-0">
        <?= $renderNavContent($navItems, $currentPage) ?>
    </div>
</div>
