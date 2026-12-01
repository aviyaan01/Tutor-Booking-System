<?php
/**
 * Mailer service with a pluggable driver architecture.
 * Uses the 'log' driver by default (writes emails to storage/logs/mail.log)
 * so a real SMTP/API driver can be plugged in later without changing callers.
 */

namespace App\Services;

use InvalidArgumentException;

class Mailer
{
    private string $driver;
    private string $logPath;

    public function __construct(?string $driver = null, ?string $logPath = null)
    {
        $this->driver = strtolower(trim($driver ?? (string) app_config('mail_driver', 'log')));
        $this->logPath = $logPath ?? (dirname(__DIR__, 2) . '/storage/logs/mail.log');
    }

    /**
     * Send an email using the configured driver.
     */
    public function send(string $to, string $subject, string $body): bool
    {
        $cleanTo = trim($to);
        $cleanSubject = trim($subject);
        if ($cleanTo === '' || $cleanSubject === '') {
            return false;
        }

        return match ($this->driver) {
            'log' => $this->sendViaLog($cleanTo, $cleanSubject, $body),
            default => throw new InvalidArgumentException("Unsupported mail driver '{$this->driver}'."),
        };
    }

    /**
     * Simulated 'log' driver: appends formatted message details to storage/logs/mail.log.
     */
    private function sendViaLog(string $to, string $subject, string $body): bool
    {
        $dir = dirname($this->logPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $entry = sprintf(
            "[%s UTC] TO: %s | SUBJECT: %s%s%s%s%s%s",
            gmdate('Y-m-d H:i:s'),
            $to,
            $subject,
            PHP_EOL,
            trim($body),
            PHP_EOL,
            str_repeat('-', 60),
            PHP_EOL
        );

        return @file_put_contents($this->logPath, $entry, FILE_APPEND | LOCK_EX) !== false;
    }
}
