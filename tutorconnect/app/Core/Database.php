<?php
/**
 * PDO singleton database connection manager.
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

        $configFile = dirname(__DIR__, 2) . '/config/database.php';
        if (!file_exists($configFile)) {
            throw new RuntimeException('Database config missing. Copy config/database.example.php to config/database.php.');
        }

        $cfg = require $configFile;
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $cfg['host'],
            $cfg['port'] ?? '3306',
            $cfg['dbname'],
            $cfg['charset'] ?? 'utf8mb4'
        );

        $user = $cfg['user'] ?? ($cfg['username'] ?? '');
        $pass = $cfg['pass'] ?? ($cfg['password'] ?? '');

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
