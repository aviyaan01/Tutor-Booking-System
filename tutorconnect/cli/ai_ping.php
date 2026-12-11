<?php
/**
 * CLI diagnostic tool for TutorConnect AI provider connectivity.
 * Run: php cli/ai_ping.php
 * Never prints AI_API_KEY.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Core/helpers.php';
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Services/RateLimiter.php';
require_once __DIR__ . '/../app/Services/AiGuard.php';
require_once __DIR__ . '/../app/Services/AiClient.php';

use App\Services\AiClient;

$client = new AiClient();
$result = $client->ping();

echo "=== TutorConnect AI Ping ===\n";
echo 'AI_ENABLED      : ' . ($result['ai_enabled'] ? 'yes' : 'no') . "\n";
echo 'Base URL host   : ' . ($result['base_url_host'] !== '' ? $result['base_url_host'] : '(not set)') . "\n";
echo 'Model           : ' . ($result['model'] !== '' ? $result['model'] : '(not set)') . "\n";
echo 'cURL extension  : ' . ($result['curl_loaded'] ? 'loaded' : 'MISSING') . "\n";
echo 'curl.cainfo     : ' . ($result['curl_cainfo'] !== '' ? $result['curl_cainfo'] : '(empty)') . "\n";
echo 'openssl.cafile  : ' . ($result['openssl_cafile'] !== '' ? $result['openssl_cafile'] : '(empty)') . "\n";
echo 'CA bundle valid : ' . ($result['ca_bundle_exists'] ? 'yes' : 'no') . "\n";
echo 'HTTP status     : ' . ($result['http_status'] !== null ? (string) $result['http_status'] : 'n/a') . "\n";
echo 'Latency         : ' . (int) $result['latency_ms'] . " ms\n";
echo 'Error code      : ' . ($result['error_code'] ?? 'none') . "\n";
echo 'Verdict         : ' . $result['verdict'] . ' — ' . $result['message'] . "\n";

if (!empty($result['fix_hint'])) {
    echo 'Fix             : ' . $result['fix_hint'] . "\n";
}

exit($result['ok'] ? 0 : 1);
