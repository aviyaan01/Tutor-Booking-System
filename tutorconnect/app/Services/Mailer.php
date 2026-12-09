<?php
/**
 * Mailer service using built-in PHP sockets for SMTP (zero Composer dependencies)
 * with automatic fallback to storage/logs/mail.log so user flows never break.
 *
 * Supports:
 * - SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, SMTP_FROM, SMTP_SECURE (tls|ssl)
 * - Multipart/alternative MIME messages (shared HTML template + plain-text alternative)
 * - Safe fallback to storage/logs/mail.log when SMTP is unconfigured or unreachable
 */

namespace App\Services;

use RuntimeException;

class Mailer
{
    private string $driver;
    private string $logPath;
    private string $smtpHost;
    private int $smtpPort;
    private string $smtpUser;
    private string $smtpPass;
    private string $smtpFrom;
    private string $smtpSecure;
    private int $timeoutSeconds;

    /** @var array{transport: string, error: ?string} */
    private array $lastResult = ['transport' => 'log', 'error' => null];

    public function __construct(?string $driver = null, ?string $logPath = null, ?array $smtpOverrides = null)
    {
        $this->driver = strtolower(trim($driver ?? (string) (defined('MAIL_DRIVER') ? MAIL_DRIVER : env('MAIL_DRIVER', 'log'))));
        $this->logPath = $logPath ?? (dirname(__DIR__, 2) . '/storage/logs/mail.log');

        $this->smtpHost = trim((string) ($smtpOverrides['host'] ?? (defined('SMTP_HOST') ? SMTP_HOST : env('SMTP_HOST', ''))));
        $this->smtpPort = (int) ($smtpOverrides['port'] ?? (defined('SMTP_PORT') ? SMTP_PORT : env('SMTP_PORT', 587)));
        $this->smtpUser = trim((string) ($smtpOverrides['user'] ?? (defined('SMTP_USER') ? SMTP_USER : env('SMTP_USER', ''))));
        $this->smtpPass = (string) ($smtpOverrides['pass'] ?? (defined('SMTP_PASS') ? SMTP_PASS : env('SMTP_PASS', '')));
        $this->smtpFrom = trim((string) ($smtpOverrides['from'] ?? (defined('SMTP_FROM') ? SMTP_FROM : env('SMTP_FROM', 'no-reply@tutorconnect.local'))));
        $this->smtpSecure = strtolower(trim((string) ($smtpOverrides['secure'] ?? (defined('SMTP_SECURE') ? SMTP_SECURE : env('SMTP_SECURE', 'tls')))));
        $this->timeoutSeconds = max(3, (int) ($smtpOverrides['timeout'] ?? 10));
    }

    /**
     * Return transport outcome of the most recent send attempt.
     *
     * @return array{transport: string, error: ?string}
     */
    public function getLastResult(): array
    {
        return $this->lastResult;
    }

    /**
     * True when SMTP host is configured and driver is not forced to 'log'.
     */
    public function isSmtpConfigured(): bool
    {
        return $this->smtpHost !== '' && $this->smtpPort > 0 && $this->driver !== 'log_only';
    }

    /**
     * Render the shared TutorConnect HTML email template.
     */
    public function renderTemplate(
        string $heading,
        string $bodyText,
        ?string $ctaLabel = null,
        ?string $ctaUrl = null
    ): string {
        $templateFile = dirname(__DIR__) . '/Views/emails/base.php';
        $appName = defined('APP_NAME') ? (string) APP_NAME : 'TutorConnect';
        $year = date('Y');

        ob_start();
        require $templateFile;
        return (string) ob_get_clean();
    }

    /**
     * Send a branded multipart (HTML + plain-text) email using the shared template.
     */
    public function sendTemplate(
        string $to,
        string $subject,
        string $heading,
        string $bodyText,
        ?string $ctaLabel = null,
        ?string $ctaUrl = null
    ): bool {
        $plain = trim($bodyText);
        if ($ctaLabel !== null && $ctaUrl !== null && !str_contains($plain, $ctaUrl)) {
            $plain .= "\n\n{$ctaLabel}: {$ctaUrl}";
        }
        $html = $this->renderTemplate($heading, $bodyText, $ctaLabel, $ctaUrl);
        return $this->deliver($to, $subject, $plain, $html);
    }

    /**
     * Backward-compatible send() method: wraps plain-text body in the shared HTML template
     * and delivers via SMTP if configured, falling back safely to storage/logs/mail.log.
     *
     * @param array{heading?: string, cta_label?: ?string, cta_url?: ?string} $options
     */
    public function send(string $to, string $subject, string $body, array $options = []): bool
    {
        $heading = trim((string) ($options['heading'] ?? $subject));
        $ctaLabel = isset($options['cta_label']) ? (string) $options['cta_label'] : null;
        $ctaUrl = isset($options['cta_url']) ? (string) $options['cta_url'] : null;
        return $this->sendTemplate($to, $subject, $heading, $body, $ctaLabel, $ctaUrl);
    }

    /**
     * Deliver multipart/alternative message via SMTP if configured; otherwise fall back to mail.log.
     */
    private function deliver(string $to, string $subject, string $plainText, string $htmlBody): bool
    {
        $cleanTo = $this->sanitizeHeader($to);
        $cleanSubject = $this->sanitizeHeader($subject);
        if ($cleanTo === '' || $cleanSubject === '' || !filter_var($cleanTo, FILTER_VALIDATE_EMAIL)) {
            $this->lastResult = ['transport' => 'none', 'error' => 'Invalid recipient or subject.'];
            return false;
        }

        // Attempt real SMTP whenever SMTP_HOST is configured; fall back safely to mail.log on error
        $shouldTrySmtp = $this->isSmtpConfigured();
        if ($shouldTrySmtp) {
            try {
                $this->sendViaSmtp($cleanTo, $cleanSubject, $plainText, $htmlBody);
                $this->lastResult = ['transport' => 'smtp', 'error' => null];
                return true;
            } catch (\Throwable $e) {
                if (function_exists('log_error')) {
                    log_error('Mailer SMTP failed; falling back to mail.log', $e);
                }
                $this->lastResult = ['transport' => 'log_fallback', 'error' => $e->getMessage()];
                return $this->sendViaLog($cleanTo, $cleanSubject, $plainText, 'SMTP_FALLBACK: ' . $e->getMessage());
            }
        }

        $this->lastResult = ['transport' => 'log', 'error' => null];
        return $this->sendViaLog($cleanTo, $cleanSubject, $plainText, null);
    }

    /**
     * Send multipart/alternative MIME message over raw PHP TCP/SSL/TLS socket (RFC 5321 / 3207 / 4954).
     */
    private function sendViaSmtp(string $to, string $subject, string $plainText, string $htmlBody): void
    {
        $fromEmail = $this->sanitizeHeader($this->smtpFrom !== '' ? $this->smtpFrom : 'no-reply@tutorconnect.local');
        if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $fromEmail = 'no-reply@tutorconnect.local';
        }
        $appName = $this->sanitizeHeader(defined('APP_NAME') ? (string) APP_NAME : 'TutorConnect');

        $remote = ($this->smtpSecure === 'ssl' ? 'ssl://' : 'tcp://') . $this->smtpHost . ':' . $this->smtpPort;
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            $remote,
            $errno,
            $errstr,
            $this->timeoutSeconds,
            STREAM_CLIENT_CONNECT,
            $context
        );
        if (!is_resource($socket)) {
            throw new RuntimeException("SMTP connect failed ({$remote}): [{$errno}] {$errstr}");
        }

        stream_set_timeout($socket, $this->timeoutSeconds);

        try {
            $this->expectCode($socket, [220], 'Greeting');

            $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
            $this->writeCmd($socket, "EHLO {$ehloHost}");
            $this->expectCode($socket, [250], 'EHLO');

            if ($this->smtpSecure === 'tls') {
                $this->writeCmd($socket, 'STARTTLS');
                $this->expectCode($socket, [220], 'STARTTLS');

                $cryptoOk = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if ($cryptoOk !== true) {
                    throw new RuntimeException('SMTP STARTTLS handshake failed.');
                }

                $this->writeCmd($socket, "EHLO {$ehloHost}");
                $this->expectCode($socket, [250], 'EHLO after STARTTLS');
            }

            if ($this->smtpUser !== '') {
                $this->writeCmd($socket, 'AUTH LOGIN');
                $this->expectCode($socket, [334], 'AUTH LOGIN');
                $this->writeCmd($socket, base64_encode($this->smtpUser));
                $this->expectCode($socket, [334], 'AUTH USER');
                $this->writeCmd($socket, base64_encode($this->smtpPass));
                $this->expectCode($socket, [235], 'AUTH PASS');
            }

            $this->writeCmd($socket, "MAIL FROM:<{$fromEmail}>");
            $this->expectCode($socket, [250], 'MAIL FROM');

            $this->writeCmd($socket, "RCPT TO:<{$to}>");
            $this->expectCode($socket, [250, 251], 'RCPT TO');

            $this->writeCmd($socket, 'DATA');
            $this->expectCode($socket, [354], 'DATA');

            $mime = $this->buildMimeMessage($fromEmail, $appName, $to, $subject, $plainText, $htmlBody);
            // RFC 5321 transparency: escape leading dots on any line
            $stuffed = preg_replace('/^\./m', '..', $mime);
            if (@fwrite($socket, $stuffed . "\r\n.\r\n") === false) {
                throw new RuntimeException('Failed writing SMTP DATA payload.');
            }
            $this->expectCode($socket, [250], 'DATA end');

            $this->writeCmd($socket, 'QUIT');
            $this->expectCode($socket, [221, 250], 'QUIT');
        } finally {
            @fclose($socket);
        }
    }

    /**
     * Build a standards-compliant multipart/alternative MIME payload (plain-text + HTML).
     */
    public function buildMimeMessage(
        string $fromEmail,
        string $fromName,
        string $to,
        string $subject,
        string $plainText,
        string $htmlBody
    ): string {
        $boundary = 'tc_' . bin2hex(random_bytes(12));
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $dateHeader = gmdate('D, d M Y H:i:s') . ' +0000';
        $messageId = '<' . bin2hex(random_bytes(10)) . '@' . (explode('@', $fromEmail)[1] ?? 'tutorconnect.local') . '>';

        $headers = [
            "Date: {$dateHeader}",
            "Message-ID: {$messageId}",
            "From: {$encodedFromName} <{$fromEmail}>",
            "To: <{$to}>",
            "Subject: {$encodedSubject}",
            'MIME-Version: 1.0',
            "Content-Type: multipart/alternative; boundary=\"{$boundary}\"",
        ];

        $parts = [
            "--{$boundary}",
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            rtrim(chunk_split(base64_encode($plainText))),
            "--{$boundary}",
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            rtrim(chunk_split(base64_encode($htmlBody))),
            "--{$boundary}--",
        ];

        return implode("\r\n", $headers) . "\r\n\r\n" . implode("\r\n", $parts);
    }

    /**
     * @param resource $socket
     */
    private function writeCmd($socket, string $cmd): void
    {
        if (@fwrite($socket, $cmd . "\r\n") === false) {
            throw new RuntimeException("Failed sending SMTP command: {$cmd}");
        }
    }

    /**
     * @param resource $socket
     * @param int[]    $expectedCodes
     */
    private function expectCode($socket, array $expectedCodes, string $step): void
    {
        $response = '';
        $code = 0;
        while (($line = @fgets($socket, 515)) !== false) {
            $response .= $line;
            if (preg_match('/^(\d{3})([\s-])/', $line, $m)) {
                $code = (int) $m[1];
                if ($m[2] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }

        if (!in_array($code, $expectedCodes, true)) {
            throw new RuntimeException("SMTP {$step} failed (HTTP/SMTP code {$code}): " . trim($response));
        }
    }

    private function sanitizeHeader(string $value): string
    {
        return trim(str_replace(["\r", "\n"], '', $value));
    }

    /**
     * Fallback/local log driver: appends formatted message details to storage/logs/mail.log.
     */
    private function sendViaLog(string $to, string $subject, string $body, ?string $note): bool
    {
        $dir = dirname($this->logPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $headerNote = $note !== null ? " | NOTE: {$note}" : '';
        $entry = sprintf(
            "[%s UTC] TO: %s | SUBJECT: %s%s%s%s%s%s%s",
            gmdate('Y-m-d H:i:s'),
            $to,
            $subject,
            $headerNote,
            PHP_EOL,
            trim($body),
            PHP_EOL,
            str_repeat('-', 60),
            PHP_EOL
        );

        return @file_put_contents($this->logPath, $entry, FILE_APPEND | LOCK_EX) !== false;
    }
}
