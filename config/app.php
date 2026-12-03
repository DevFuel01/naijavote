<?php
declare(strict_types=1);

/**
 * Application Configuration & Verified Party Mapping Registry
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Direct access is forbidden.');
}

const APP_NAME        = 'NaijaVote';
const APP_SUBTITLE    = 'Election Results Explorer & Analytics';
const APP_TAGLINE     = 'Explore Results. Understand Elections.';
const APP_VERSION     = '1.0.0';
const APP_DATA_NOTICE = 'Historical Assessment Dataset (2011 Bincom Technical Assessment records) — figures are computed directly from stored MySQL tables and do not represent live election results.';

/**
 * Load optional `config/local.php` application overrides.
 *
 * @return array<string, mixed>
 */
function getLocalAppConfig(): array
{
    static $cached = null;
    if (is_array($cached)) {
        return $cached;
    }

    $cached = [];
    $localFile = __DIR__ . '/local.php';
    if (is_file($localFile)) {
        $loaded = require $localFile;
        if (is_array($loaded) && isset($loaded['app']) && is_array($loaded['app'])) {
            $cached = $loaded['app'];
        }
    }

    return $cached;
}

/**
 * Determine application environment ('local' or 'production').
 */
function getAppEnv(): string
{
    $local = getLocalAppConfig();
    if (!empty($local['env'])) {
        return (string) $local['env'];
    }

    $envVar = getenv('APP_ENV');
    if ($envVar !== false && $envVar !== '') {
        return $envVar;
    }

    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    if (str_contains($host, 'localhost') || str_starts_with($host, '127.0.0.1')) {
        return 'local';
    }

    return 'production';
}

/**
 * Auto-detect base URL path relative to web server document root
 * so the application works identically under `/naijavote` (XAMPP) or `/` (cPanel root).
 */
function getBaseUrl(): string
{
    static $baseUrl = null;
    if (is_string($baseUrl)) {
        return $baseUrl;
    }

    $local = getLocalAppConfig();
    if (array_key_exists('base_url', $local) && $local['base_url'] !== null) {
        $baseUrl = rtrim((string) $local['base_url'], '/');
        return $baseUrl;
    }

    $envBase = getenv('APP_BASE_URL');
    if ($envBase !== false && $envBase !== '') {
        $baseUrl = rtrim($envBase, '/');
        return $baseUrl;
    }

    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');

    if ($docRoot !== '' && $appRoot !== '') {
        $docRootNorm = rtrim($docRoot, '/');
        if (stripos($appRoot, $docRootNorm) === 0) {
            $relative = substr($appRoot, strlen($docRootNorm));
            $baseUrl = $relative === '/' ? '' : rtrim((string) $relative, '/');
            return $baseUrl;
        }
    }

    // Fallback when DOCUMENT_ROOT does not align (e.g., symlinked alias): compute relative to script path
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = rtrim(dirname($scriptName), '/');
    foreach (['/pages', '/actions', '/api'] as $subDir) {
        if (str_ends_with($dir, $subDir)) {
            $dir = substr($dir, 0, -strlen($subDir));
            break;
        }
    }
    $baseUrl = $dir === '/' ? '' : $dir;
    return $baseUrl;
}

/**
 * Explicit, verified mapping between canonical `party.partyid` and `CHAR(4)` result storage codes.
 *
 * Verified against `bincomphptest`:
 * - `party` table stores `LABOUR` (6 chars).
 * - `announced_pu_results.party_abbreviation` and `announced_lga_results.party_abbreviation` are `CHAR(4)`
 *   and store `LABO` for all Labour Party records.
 */
const PARTY_CANONICAL_TO_STORAGE = [
    'PDP'    => 'PDP',
    'DPP'    => 'DPP',
    'ACN'    => 'ACN',
    'PPA'    => 'PPA',
    'CDC'    => 'CDC',
    'JP'     => 'JP',
    'ANPP'   => 'ANPP',
    'LABOUR' => 'LABO',
    'CPP'    => 'CPP',
];

const PARTY_STORAGE_TO_CANONICAL = [
    'LABO' => 'LABOUR',
];

/**
 * Verified full names and chart palette colors for parties in the 2011 Nigerian general election dataset.
 */
const PARTY_DISPLAY_META = [
    'PDP' => [
        'name'  => "Peoples Democratic Party",
        'color' => '#16A34A',
    ],
    'DPP' => [
        'name'  => "Democratic People's Party",
        'color' => '#2563EB',
    ],
    'ACN' => [
        'name'  => 'Action Congress of Nigeria',
        'color' => '#0EA5E9',
    ],
    'PPA' => [
        'name'  => 'Progressive Peoples Alliance',
        'color' => '#D97706',
    ],
    'CDC' => [
        'name'  => 'Congress for Democratic Change',
        'color' => '#7C3AED',
    ],
    'JP' => [
        'name'  => 'Justice Party',
        'color' => '#0D9488',
    ],
    'ANPP' => [
        'name'  => 'All Nigeria Peoples Party',
        'color' => '#DC2626',
    ],
    'LABOUR' => [
        'name'  => 'Labour Party',
        'color' => '#EA580C',
    ],
    'CPP' => [
        'name'  => 'Citizens Popular Party',
        'color' => '#475569',
    ],
];

// Production-safe error reporting defaults (raw errors logged, never leaked in HTML output)
ini_set('log_errors', '1');
ini_set('display_errors', '0');
error_reporting(E_ALL);

if (PHP_SAPI !== 'cli') {
    set_exception_handler(static function (Throwable $e): void {
        error_log('[NaijaVote Unhandled Exception] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        if (!headers_sent()) {
            http_response_code(500);
            $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
            $isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
            if ($isAjax || str_contains($accept, 'application/json')) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['success' => false, 'error' => 'An unexpected server error occurred.']);
                exit;
            }
            header('Content-Type: text/html; charset=UTF-8');
        }
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Service Error | NaijaVote</title></head>'
            . '<body style="font-family:system-ui,sans-serif;padding:2rem;background:#f8fafc;color:#0f172a;">'
            . '<h1>Service Temporarily Unavailable</h1>'
            . '<p>An unexpected error occurred while processing your request. Please try again shortly.</p>'
            . '</body></html>';
        exit;
    });
}
