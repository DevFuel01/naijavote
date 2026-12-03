<?php
declare(strict_types=1);

/**
 * Database Connection Factory (PDO / MySQL)
 *
 * Configuration precedence:
 * 1. Optional untracked `config/local.php` (`db` array)
 * 2. Environment variables (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_CHARSET`)
 * 3. Standard local XAMPP defaults (`127.0.0.1`, `bincomphptest`, `root`, empty password)
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Direct access is forbidden.');
}

/**
 * Resolve database configuration without hardcoding production secrets.
 *
 * @return array{host:string, port:string, dbname:string, username:string, password:string, charset:string}
 */
function getDatabaseConfig(): array
{
    $defaults = [
        'host'     => getenv('DB_HOST') ?: '127.0.0.1',
        'port'     => getenv('DB_PORT') ?: '3306',
        'dbname'   => getenv('DB_NAME') ?: 'bincomphptest',
        'username' => getenv('DB_USER') ?: 'root',
        'password' => getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '',
        'charset'  => getenv('DB_CHARSET') ?: 'utf8mb4',
    ];

    $localConfigPath = __DIR__ . '/local.php';
    if (is_file($localConfigPath)) {
        $local = require $localConfigPath;
        if (is_array($local) && isset($local['db']) && is_array($local['db'])) {
            foreach ($defaults as $key => $value) {
                if (array_key_exists($key, $local['db']) && $local['db'][$key] !== null) {
                    $defaults[$key] = (string) $local['db'][$key];
                }
            }
        }
    }

    return $defaults;
}

/**
 * Return a shared PDO instance configured with native prepared statements and exceptions.
 */
function getDbConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = getDatabaseConfig();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['dbname'],
        $cfg['charset']
    );

    try {
        $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        error_log('[NaijaVote DB Error] ' . $e->getMessage());
        throw new RuntimeException('Unable to connect to the election database. Please verify database configuration.');
    }

    return $pdo;
}
