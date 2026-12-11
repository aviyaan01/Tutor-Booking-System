<?php
/**
 * CLI helper script to generate a bcrypt password hash for seed data.
 * Usage: php database/make_hash.php [password]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

$password = $argv[1] ?? 'Password123';
echo password_hash($password, PASSWORD_DEFAULT) . PHP_EOL;
