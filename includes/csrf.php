<?php
declare(strict_types=1);

/**
 * Secure Session, CSRF Protection, Single-Use Form Submission Nonces & Flash Helpers
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Direct access is forbidden.');
}

/**
 * Initialize a hardened PHP session once per request.
 */
function initSecureSession(): void
{
    if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

    $basePath = getBaseUrl();
    $cookiePath = $basePath !== '' ? $basePath . '/' : '/';

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $cookiePath,
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_name('NAIJAVOTE_SESS');
    session_start();
}

/**
 * Retrieve or generate the session's CSRF token.
 */
function getCsrfToken(): string
{
    initSecureSession();

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Render an HTML hidden input containing the CSRF token.
 */
function csrfInput(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(getCsrfToken()) . '">';
}

/**
 * Constant-time verification of a submitted CSRF token.
 */
function verifyCsrfToken(?string $submittedToken): bool
{
    initSecureSession();

    $sessionToken = $_SESSION['csrf_token'] ?? null;
    if (!is_string($sessionToken) || !is_string($submittedToken) || $submittedToken === '') {
        return false;
    }

    return hash_equals($sessionToken, $submittedToken);
}

/**
 * Generate and store a single-use submission token to prevent duplicate form submissions.
 */
function generateSubmissionToken(string $scope = 'add_pu'): string
{
    initSecureSession();

    $token = bin2hex(random_bytes(24));
    if (!isset($_SESSION['submission_tokens']) || !is_array($_SESSION['submission_tokens'])) {
        $_SESSION['submission_tokens'] = [];
    }

    // Keep at most the 10 most recent tokens per scope to bound session size
    $list = $_SESSION['submission_tokens'][$scope] ?? [];
    if (!is_array($list)) {
        $list = [];
    }
    $list[$token] = time();
    if (count($list) > 10) {
        $list = array_slice($list, -10, null, true);
    }
    $_SESSION['submission_tokens'][$scope] = $list;

    return $token;
}

/**
 * Render an HTML hidden input containing a single-use form submission token.
 */
function submissionTokenInput(string $scope = 'add_pu'): string
{
    return '<input type="hidden" name="submission_token" value="' . e(generateSubmissionToken($scope)) . '">';
}

/**
 * Validate and atomically consume a single-use submission token.
 */
function consumeSubmissionToken(?string $token, string $scope = 'add_pu'): bool
{
    initSecureSession();

    if (!is_string($token) || $token === '') {
        return false;
    }

    $tokens = $_SESSION['submission_tokens'][$scope] ?? null;
    if (!is_array($tokens) || !array_key_exists($token, $tokens)) {
        return false;
    }

    unset($_SESSION['submission_tokens'][$scope][$token]);
    return true;
}

/**
 * Store a one-time flash payload in the session.
 */
function setFlash(string $key, mixed $value): void
{
    initSecureSession();
    $_SESSION['flash'][$key] = $value;
}

/**
 * Retrieve and remove a one-time flash payload from the session.
 */
function getFlash(string $key, mixed $default = null): mixed
{
    initSecureSession();
    if (!isset($_SESSION['flash']) || !array_key_exists($key, $_SESSION['flash'])) {
        return $default;
    }

    $val = $_SESSION['flash'][$key];
    unset($_SESSION['flash'][$key]);
    return $val;
}
