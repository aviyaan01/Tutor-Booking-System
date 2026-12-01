<?php
/**
 * PDO singleton database connection manager.
 * Reads DB_HOST, DB_PORT, DB_NAME, DB_USER, and DB_PASS from .env via App\Core\Env.
 */

namespace App\Core;

use PDO;
use RuntimeException;

class Database
{
    private static ?PDO $instance = null;

    private function __construct() {}
    private function __clone() {}

    /**
     * Return shared PDO connection configured for utf8mb4, exceptions,
     * associative fetches, and native prepared statements.
     */
    public static function getConnection(): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        if (!Env::isLoaded()) {
            $envPath = dirname(__DIR__, 2) . '/.env';
            if (!Env::load($envPath)) {
                throw new RuntimeException('Environment configuration missing. Copy .env.example to .env and fill in your database settings.');
            }
        }

        $host = trim((string) Env::get('DB_HOST', '127.0.0.1'));
        $port = trim((string) Env::get('DB_PORT', '3306'));
        $dbName = trim((string) Env::get('DB_NAME', 'tutorconnect'));
        $user = (string) Env::get('DB_USER', 'root');
        $pass = (string) Env::get('DB_PASS', '');

        if ($host === '' || $dbName === '') {
            throw new RuntimeException('Database settings (DB_HOST / DB_NAME) are missing in .env.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $host,
            $port !== '' ? $port : '3306',
            $dbName
        );

        self::$instance = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        return self::$instance;
    }

    /**
     * Allow injecting a PDO connection during automated tests.
     */
    public static function setConnection(?PDO $pdo): void
    {
        self::$instance = $pdo;
    }
}
