<?php
/**
 * Structure & Fail-Closed Web Root Verification Test
 * Run: php tests/structure_test.php [--base-url=http://localhost:8000]
 */

declare(strict_types=1);

$baseUrl = 'http://localhost:8000';
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--base-url=')) {
        $baseUrl = rtrim(substr($arg, strlen('--base-url=')), '/');
    }
}

$rootDir = dirname(__DIR__);
$repoRoot = dirname($rootDir);

$passed = 0;
$failed = 0;

function structCheck(string $label, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: {$label}\n";
    } else {
        $failed++;
        echo "FAIL: {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

// 1. Required files and folders exist
$requiredPaths = [
    'index.php',
    'router.php',
    '.htaccess',
    '.editorconfig',
    '.user.ini',
    'robots.txt',
    'SETUP.md',
    'FEATURE_SUGGESTIONS.md',
    'MOVE_LOG.md',
    'README.md',
    'assets/css/style.css',
    'assets/js/app.js',
    'uploads/.htaccess',
    'uploads/avatars/.htaccess',
    'sql/schema.sql',
    'public/.htaccess',
    '_archive/public/.htaccess',
];
foreach ($requiredPaths as $rel) {
    structCheck("Exists: {$rel}", file_exists($rootDir . '/' . $rel));
}

// 2. Dependency-free check (no composer.json, package.json, vite.config.js)
foreach (['composer.json', 'package.json', 'vite.config.js'] as $forbidden) {
    structCheck("Absent (dependency-free): {$forbidden}", !file_exists($rootDir . '/' . $forbidden));
}

// 3. _archive/ is NOT in .gitignore
$gitignore = (string) @file_get_contents($repoRoot . '/.gitignore');
structCheck('.gitignore does not ignore _archive', !str_contains($gitignore, '_archive'));

// 4. Live HTTP checks (public 200 vs fail-closed 403/404)
function httpStatusAndBody(string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 5,
    ]);
    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'body' => $body];
}

foreach ([
    '/',
    '/tutors',
    '/courses',
    '/login',
    '/assets/css/style.css',
    '/robots.txt',
] as $pubPath) {
    $res = httpStatusAndBody($baseUrl . $pubPath);
    structCheck("Public 200: {$pubPath}", $res['status'] === 200, "got {$res['status']}");
}

foreach ([
    '/_archive/public/.htaccess',
    '/_archive/anything',
    '/_archive/',
    '/.env',
    '/.env.example',
    '/.git/config',
    '/.user.ini',
    '/router.php',
    '/app/Core/Router.php',
    '/app/routes.php',
    '/config/config.php',
    '/sql/schema.sql',
    '/storage/logs/app.log',
    '/storage/videos/x.mp4',
    '/cli/expire_students.php',
    '/cli/ai_ping.php',
    '/tests/run_tests.php',
    '/docs/technical.md',
    '/mcp/server.py',
    '/public/.htaccess',
    '/public/anything',
    '/README.md',
    '/SETUP.md',
    '/MOVE_LOG.md',
    '/AI_LOG.md',
    '/composer.json',
    '/uploads/.htaccess',
    '/uploads/shell.php',
    '/assets/.htaccess',
    '/assets/shell.php',
] as $privPath) {
    $res = httpStatusAndBody($baseUrl . $privPath);
    structCheck(
        "Blocked (403/404): {$privPath}",
        in_array($res['status'], [403, 404], true),
        "got {$res['status']}"
    );
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
