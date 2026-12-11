<?php
/**
 * Environment, Production Hardening, Sensitive Path Blocking & Zero-Demo-Branding Test Suite (CLI).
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

echo "=== TutorConnect Production Hardening, Path Blocking & Zero-Demo-Branding Test Suite ===\n";

// 1. Sensitive paths MUST NOT be reachable by URL (403/404, never 200, no leaked secrets)
$blockedPaths = [
    '/.env',
    '/.env.example',
    '/storage/logs/app.log',
    '/storage/logs/mail.log',
    '/storage/logs/otp.log',
    '/sql/schema.sql',
    '/sql/monthly_plans.sql',
    '/_archive/public/.htaccess',
    '/app/routes.php',
    '/config/config.php',
    '/mcp/server.py',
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

// 3. Zero user-facing demo branding on /, /login, /about, /contact, /privacy, /faq, /terms
check('Home & footer have NO demo banner, Demo project chip, or "simulated payments" branding',
    !str_contains($plainRes['body'], 'id="demoModeBanner"')
    && stripos($plainRes['body'], 'Demo project') === false
    && stripos($plainRes['body'], 'Secure payments simulation') === false
    && stripos($plainRes['body'], 'simulated payments only') === false
);

$loginRes = httpGet($baseUrl . '/login');
check('/login has NO "Demo logins" dropdown, tc-demo-box, seeded credentials, or example.com placeholder',
    $loginRes['status'] === 200
    && !str_contains($loginRes['body'], 'id="demoLoginDropdown"')
    && stripos($loginRes['body'], 'Demo logins') === false
    && stripos($loginRes['body'], 'Seeded demo accounts') === false
    && !str_contains($loginRes['body'], 'tc-demo-box')
    && !str_contains($loginRes['body'], 'admin@tutorconnect.local')
    && !str_contains($loginRes['body'], 'example.com')
);

foreach (['/about', '/contact', '/privacy', '/faq'] as $publicPage) {
    $pRes = httpGet($baseUrl . $publicPage);
    check("Public page {$publicPage} contains no 'Demo project' or 'demonstration' text",
        $pRes['status'] === 200
        && stripos($pRes['body'], 'demo project') === false
        && stripos($pRes['body'], 'demonstration') === false
    );
}

$termsRes = httpGet($baseUrl . '/terms');
check('/terms has no "Demo project" banner while retaining the simulated transaction disclosure',
    $termsRes['status'] === 200
    && stripos($termsRes['body'], 'demo project') === false
    && stripos($termsRes['body'], 'simulated transactions') !== false
);

// 4. Production environment invariants (isolated PHP child process with temporary production .env)
$tmpEnv = tempnam(sys_get_temp_dir(), 'tc_prod_env_');
$tmpPhp = tempnam(sys_get_temp_dir(), 'tc_prod_chk_');
file_put_contents($tmpEnv, "APP_ENV=production\nAPP_DEBUG=true\nPAYMENT_TEST_NOTICE=false\n");
$rootDir = str_replace('\\', '/', dirname(__DIR__));
$tmpEnvEsc = str_replace('\\', '/', $tmpEnv);
file_put_contents($tmpPhp, "<?php\n"
    . "require '{$rootDir}/app/Core/Env.php';\n"
    . "require '{$rootDir}/app/Core/helpers.php';\n"
    . "\\App\\Core\\Env::load('{$tmpEnvEsc}');\n"
    . "require '{$rootDir}/config/config.php';\n"
    . "\$verifTpl = file_get_contents('{$rootDir}/app/Views/tutor/verification.php');\n"
    . "ob_start();\n"
    . "\$user = ['id' => 2, 'name' => 'Tutor', 'email' => 'maya@cou.ac.bd', 'phone' => ''];\n"
    . "\$details = ['tutor_type' => 'teacher', 'institution_id' => 1, 'institution_name' => 'Comilla University', 'verification_status' => 'unverified'];\n"
    . "\$registeredDomains = ['cou.ac.bd'];\n"
    . "\$steps = ['email' => 'todo', 'phone' => 'todo', 'proof' => 'todo', 'profile' => 'done'];\n"
    . "\$documents = [];\n"
    . "include '{$rootDir}/app/Views/tutor/verification.php';\n"
    . "\$renderedVerif = ob_get_clean();\n"
    . "echo json_encode([\n"
    . "  'app_env' => APP_ENV,\n"
    . "  'app_debug' => APP_DEBUG,\n"
    . "  'demo_mode_defined' => defined('DEMO_MODE'),\n"
    . "  'payment_test_notice' => showPaymentTestNotice(),\n"
    . "  'is_dev' => isDev(),\n"
    . "  'is_prod' => isProduction(),\n"
    . "  'otp_api_returns_dev_code' => (isDev() && !isProduction()),\n"
    . "  'verif_ui_has_dev_otp_box' => str_contains((string) \$renderedVerif, 'id=\"devOtpBox\"'),\n"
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

check('Production mode suppresses APP_DEBUG, DEMO_MODE, OTP dev_code in API & UI, and respects PAYMENT_TEST_NOTICE=false',
    $prodCode === 0
    && ($prodJson['app_env'] ?? '') === 'production'
    && ($prodJson['app_debug'] ?? true) === false
    && ($prodJson['demo_mode_defined'] ?? true) === false
    && ($prodJson['payment_test_notice'] ?? true) === false
    && ($prodJson['is_dev'] ?? true) === false
    && ($prodJson['is_prod'] ?? false) === true
    && ($prodJson['otp_api_returns_dev_code'] ?? true) === false
    && ($prodJson['verif_ui_has_dev_otp_box'] ?? true) === false
    && (string) ($prodJson['display_errors'] ?? '1') === '0'
    && str_ends_with((string) ($prodJson['error_log'] ?? ''), 'storage/logs/app.log'),
    implode('', $prodOut)
);

// 5. Verify .htaccess and router.php contain explicit directory denial rules
$rootHt = (string) @file_get_contents(__DIR__ . '/../.htaccess');
$pubHt = (string) @file_get_contents(__DIR__ . '/../public/.htaccess');
check('.htaccess blocks app, config, sql, storage, cli, tests, docs, mcp, public, _archive, .env and public/.htaccess denies all',
    str_contains($rootHt, 'app|config|sql|storage|cli|tests|docs|mcp|public|_archive')
    && str_contains($pubHt, 'Require all denied')
);

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
