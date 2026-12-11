<?php
/**
 * CLI maintenance script: expire stale pending_payment monthly subscriptions older than 15 minutes
 * and release their reserved availability_slots + bookings.
 *
 * Refuses to execute over HTTP (CLI only).
 *
 * Usage:
 *   php tutorconnect/cli/expire_pending_subscriptions.php
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/app/Core/Env.php';
\App\Core\Env::load($rootDir . '/.env');
require_once $rootDir . '/config/config.php';
require_once $rootDir . '/app/Core/helpers.php';

spl_autoload_register(static function (string $class) use ($rootDir): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $file = $rootDir . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use App\Core\Database;
use App\Services\SubscriptionService;

try {
    $service = new SubscriptionService(Database::getConnection());
    $expired = $service->expireStalePending();
    echo "[OK] Expired {$expired} stale pending_payment subscription(s).\n";
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, '[ERROR] ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
