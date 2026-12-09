<?php
/**
 * Environment, Production Hardening, Sensitive Path Blocking & DEMO_MODE Test Suite (CLI).
 *
 * Usage:
 *   php tutorconnect/tests/security_env_test.php --base-url=http://localhost:8000
 */

declare(strict_types=1);

$baseUrl = 'http://localhost:8000';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--base-url=')) {
        $baseUrl = rtrim(substr($arg, strlen('--base-url=')), '/');
    }
}

$passed = 0;
$failed = 0;

function check(string $label, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function httpGet(string $url, array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdrSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [
        'status' => $status,
        'headers' => substr((string) $raw, 0, $hdrSize),
        'body' => substr((string) $raw, $hdrSize),
    ];
}

echo "=== TutorConnect Production Hardening, Path Blocking & DEMO_MODE Test Suite ===\n";

// 1. Sensitive paths MUST NOT be reachable by URL (403/404, never 200, no leaked secrets)
$blockedPaths = [
    '/.env',
    '/.env.example',
    '/storage/logs/app.log',
    '/storage/logs/mail.log',
    '/storage/logs/otp.log',
    '/database/schema.sql',
    '/database/monthly_plans.sql',
    '/tests/run_tests.php',
    '/tests/monthly_plan_test.php',
    '/cli/expire_subscriptions.php',
    '/cli/send_reminders.php',
];

foreach ($blockedPaths as $path) {
    $res = httpGet($baseUrl . $path);
    $ok = in_array($res['status'], [403, 404], true)
        && !str_contains($res['body'], 'DB_PASS=')
        && !str_contains($res['body'], 'ID_HASH_SALT=')
        && !str_contains($res['body'], 'CREATE TABLE');
    check("Blocked URL {$path} returns 403/404 (got {$res['status']})", $ok);
}

// 2. HSTS header ONLY when HTTPS
$plainRes = httpGet($baseUrl . '/');
check('Plain HTTP response does NOT send Strict-Transport-Security',
    $plainRes['status'] === 200 && stripos($plainRes['headers'], 'Strict-Transport-Security:') === false
);

$httpsRes = httpGet($baseUrl . '/', ['X-Forwarded-Proto: https']);
check('HTTPS (X-Forwarded-Proto: https) response sends Strict-Transport-Security',
    $httpsRes['status'] === 200 && stripos($httpsRes['headers'], 'Strict-Transport-Security: max-age=31536000') !== false
);

// 3. DEMO_MODE banner and /login Demo logins dropdown
check('DEMO_MODE banner renders on / ("Demo project: payments are simulated")',
    str_contains($plainRes['body'], 'id="demoModeBanner"')
    && str_contains($plainRes['body'], 'Demo project: payments are simulated')
);

$loginRes = httpGet($baseUrl . '/login');
check('DEMO_MODE renders "Demo logins" dropdown on /login with admin, tutor, student accounts',
    $loginRes['status'] === 200
    && str_contains($loginRes['body'], 'id="demoLoginDropdown"')
    && str_contains($loginRes['body'], 'admin@tutorconnect.local')
    && str_contains($loginRes['body'], 'maya@tutorconnect.local')
    && str_contains($loginRes['body'], 'noyon@tutorconnect.local')
);

// 4. Production environment invariants (isolated PHP child process with temporary production .env)
$tmpEnv = tempnam(sys_get_temp_dir(), 'tc_prod_env_');
$tmpPhp = tempnam(sys_get_temp_dir(), 'tc_prod_chk_');
file_put_contents($tmpEnv, "APP_ENV=production\nAPP_DEBUG=true\nDEMO_MODE=false\n");
$rootDir = str_replace('\\', '/', dirname(__DIR__));
$tmpEnvEsc = str_replace('\\', '/', $tmpEnv);
file_put_contents($tmpPhp, "<?php\n"
    . "require '{$rootDir}/app/Core/Env.php';\n"
    . "require '{$rootDir}/app/Core/helpers.php';\n"
    . "\\App\\Core\\Env::load('{$tmpEnvEsc}');\n"
    . "require '{$rootDir}/config/config.php';\n"
    . "echo json_encode([\n"
    . "  'app_env' => APP_ENV,\n"
    . "  'app_debug' => APP_DEBUG,\n"
    . "  'demo_mode' => DEMO_MODE,\n"
    . "  'is_dev' => isDev(),\n"
    . "  'is_prod' => isProduction(),\n"
    . "  'display_errors' => ini_get('display_errors'),\n"
    . "  'error_log' => str_replace('\\\\', '/', (string) ini_get('error_log')),\n"
    . "]);\n"
);
$prodOut = [];
$prodCode = 1;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpPhp), $prodOut, $prodCode);
@unlink($tmpEnv);
@unlink($tmpPhp);
$prodJson = json_decode(implode('', $prodOut), true) ?: [];

check('Production mode forces APP_DEBUG=false, isDev()=false, display_errors=0, error_log=storage/logs/app.log',
    $prodCode === 0
    && ($prodJson['app_env'] ?? '') === 'production'
    && ($prodJson['app_debug'] ?? true) === false
    && ($prodJson['demo_mode'] ?? true) === false
    && ($prodJson['is_dev'] ?? true) === false
    && ($prodJson['is_prod'] ?? false) === true
    && (string) ($prodJson['display_errors'] ?? '1') === '0'
    && str_ends_with((string) ($prodJson['error_log'] ?? ''), 'storage/logs/app.log'),
    implode('', $prodOut)
);

// 5. Verify .htaccess contains explicit directory denial rules
$rootHt = (string) @file_get_contents(__DIR__ . '/../.htaccess');
$pubHt = (string) @file_get_contents(__DIR__ . '/../public/.htaccess');
check('.htaccess and public/.htaccess block storage, database, tests, cli, .env',
    str_contains($rootHt, 'storage|database|tests|cli')
    && str_contains($pubHt, 'storage|database|tests|cli')
);

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
