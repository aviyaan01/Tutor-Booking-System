<?php
/**
 * PaymentMethods helper: manages enabled simulated payment methods (card, bkash, rocket, upay),
 * validates Bangladesh mobile wallet accounts, masks hints to the last 3 digits ("***789"),
 * and formats human-readable payment method summaries.
 *
 * Security & privacy:
 * - Full wallet numbers are NEVER stored, logged, or echoed in error messages, emails, or notifications.
 * - No PIN or OTP is ever requested or accepted.
 */

namespace App\Services;

class PaymentMethods
{
    public const ALL_METHODS = ['card', 'bkash', 'rocket', 'upay'];

    private const LABELS = [
        'card' => 'Card',
        'bkash' => 'bKash',
        'rocket' => 'Rocket',
        'upay' => 'Upay',
    ];

    /**
     * Return the ordered list of currently enabled payment method keys from PAYMENT_METHODS.
     *
     * @return string[]
     */
    public static function list(?string $overrideCsv = null): array
    {
        $raw = $overrideCsv !== null
            ? $overrideCsv
            : (defined('PAYMENT_METHODS') ? (string) PAYMENT_METHODS : 'card,bkash,rocket,upay');

        $parts = array_filter(array_map(
            static fn (string $item): string => strtolower(trim($item)),
            explode(',', $raw)
        ), static fn (string $item): bool => $item !== '');

        $enabled = [];
        foreach ($parts as $method) {
            if (in_array($method, self::ALL_METHODS, true) && !in_array($method, $enabled, true)) {
                $enabled[] = $method;
            }
        }

        return $enabled;
    }

    public static function isEnabled(string $method, ?string $overrideCsv = null): bool
    {
        $clean = strtolower(trim($method));
        return $clean !== '' && in_array($clean, self::list($overrideCsv), true);
    }

    public static function label(string $method): string
    {
        $clean = strtolower(trim($method));
        return self::LABELS[$clean] ?? ucfirst($clean);
    }

    /**
     * Validate a payment method and optional wallet account input.
     * Returns ['ok' => bool, 'method' => string, 'account_hint' => ?string, 'error' => ?string].
     *
     * @return array{ok: bool, method: string, account_hint: ?string, error: ?string}
     */
    public static function validateAccount(string $method, ?string $input = null, ?string $overrideCsv = null): array
    {
        $cleanMethod = strtolower(trim($method));
        if ($cleanMethod === '' || !in_array($cleanMethod, self::ALL_METHODS, true)) {
            return [
                'ok' => false,
                'method' => $cleanMethod,
                'account_hint' => null,
                'error' => 'Please choose a valid payment method.',
            ];
        }

        if (!self::isEnabled($cleanMethod, $overrideCsv)) {
            return [
                'ok' => false,
                'method' => $cleanMethod,
                'account_hint' => null,
                'error' => self::label($cleanMethod) . ' is currently unavailable. Please choose another payment method.',
            ];
        }

        if ($cleanMethod === 'card') {
            return [
                'ok' => true,
                'method' => 'card',
                'account_hint' => null,
                'error' => null,
            ];
        }

        // Strip spaces, dashes, and an optional leading +88 country code before validation.
        $normalized = preg_replace('/[\s\-]+/', '', trim((string) $input)) ?? '';
        if (str_starts_with($normalized, '+88')) {
            $normalized = substr($normalized, 3);
        }

        if ($cleanMethod === 'rocket') {
            // Rocket (DBBL) wallet numbers are often 12 digits with an extra trailing check/account digit
            // appended to the 11-digit Bangladesh mobile number; allow 11 or 12 digits only for Rocket.
            $valid = preg_match('/^01[3-9][0-9]{8,9}$/', $normalized) === 1;
            $errMsg = 'Enter a valid 11-digit (or 12-digit) Rocket wallet number starting with 01.';
        } else {
            $valid = preg_match('/^01[3-9][0-9]{8}$/', $normalized) === 1;
            $errMsg = 'Enter a valid 11-digit ' . self::label($cleanMethod) . ' number starting with 01.';
        }

        if (!$valid) {
            return [
                'ok' => false,
                'method' => $cleanMethod,
                'account_hint' => null,
                'error' => $errMsg,
            ];
        }

        $hint = '***' . substr($normalized, -3);
        return [
            'ok' => true,
            'method' => $cleanMethod,
            'account_hint' => $hint,
            'error' => null,
        ];
    }

    /**
     * Format a human-readable summary for receipts, emails, and notifications.
     * Example: "Paid with bKash ***789" or "Paid with card".
     */
    public static function formatSummary(string $method, ?string $accountHint = null): string
    {
        $clean = strtolower(trim($method));
        if ($clean === '' || $clean === 'card') {
            return 'Paid with card';
        }
        $hint = trim((string) $accountHint);
        return 'Paid with ' . self::label($clean) . ($hint !== '' ? ' ' . $hint : '');
    }

    /**
     * Generate a unique payment reference.
     * Wallet methods produce a natural 10-character uppercase alphanumeric transaction ID.
     */
    public static function generateReference(string $method, string $cardPrefix = 'PAY-'): string
    {
        $clean = strtolower(trim($method));
        if ($clean === '' || $clean === 'card') {
            $bytes = $cardPrefix === 'SUB-' ? 6 : 8;
            return $cardPrefix . strtoupper(bin2hex(random_bytes($bytes)));
        }

        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $max = strlen($alphabet) - 1;
        $txId = '';
        $randBytes = random_bytes(10);
        for ($i = 0; $i < 10; $i++) {
            $txId .= $alphabet[ord($randBytes[$i]) % ($max + 1)];
        }
        return $txId;
    }
}
