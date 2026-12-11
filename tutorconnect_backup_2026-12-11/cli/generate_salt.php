<?php
/**
 * CLI helper: generates a cryptographically secure 64-character hex string for ID_HASH_SALT.
 * Refuses to run over HTTP (CLI only).
 *
 * Usage:
 *   php tutorconnect/cli/generate_salt.php
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

echo bin2hex(random_bytes(32)) . PHP_EOL;
