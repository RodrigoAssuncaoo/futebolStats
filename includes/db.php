<?php
declare(strict_types=1);

/**
 * Returns the shared PDO instance connected to MySQL/MariaDB.
 * Uses native prepared statements (ATTR_EMULATE_PREPARES => false).
 */
function get_pdo(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $port = defined('DB_PORT') ? (int)DB_PORT : 3306;
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        DB_HOST,
        $port,
        DB_NAME
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        if (defined('APP_DEBUG') && APP_DEBUG) {
            exit('Database connection error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
        exit('Unable to connect to the database. Please try again later.');
    }

    return $pdo;
}
