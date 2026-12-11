<?php
/**
 * AiGuard: enforces per-user & global rate limits, daily request budget,
 * control-character stripping, and input length clamping for AI requests.
 */

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

class AiGuard
{
    public const MAX_INPUT_CHARS = 500;
    public const DEFAULT_USER_PER_MIN = 3;
    public const DEFAULT_USER_PER_HOUR = 10;
    public const DEFAULT_GLOBAL_PER_MIN = 30;
    public const DEFAULT_DAILY_BUDGET_REQUESTS = 200;

    private int $userPerMin;
    private int $userPerHour;
    private int $globalPerMin;
    private int $dailyBudgetRequests;
    private int $maxInputChars;
    private ?PDO $db;
    private ?RateLimiter $rateLimiter;

    public function __construct(
        array $config = [],
        ?PDO $db = null,
        ?RateLimiter $rateLimiter = null
    ) {
        $this->userPerMin = max(1, (int) ($config['rate_per_min'] ?? self::DEFAULT_USER_PER_MIN));
        $this->userPerHour = max(1, (int) ($config['rate_per_hour'] ?? self::DEFAULT_USER_PER_HOUR));
        $this->globalPerMin = max(1, (int) ($config['global_rate_per_min'] ?? self::DEFAULT_GLOBAL_PER_MIN));

        $defaultBudget = defined('AI_DAILY_BUDGET_REQUESTS')
            ? (int) AI_DAILY_BUDGET_REQUESTS
            : self::DEFAULT_DAILY_BUDGET_REQUESTS;
        $this->dailyBudgetRequests = max(1, (int) ($config['daily_budget_requests'] ?? $defaultBudget));
        $this->maxInputChars = max(1, (int) ($config['max_input_chars'] ?? self::MAX_INPUT_CHARS));

        $this->db = $db;
        $this->rateLimiter = $rateLimiter;
    }

    /**
     * Strip ASCII control characters (except newline/tab) and trim.
     */
    public function stripControlChars(string $text): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? $text;
        return trim($clean);
    }

    /**
     * Strip control characters and clamp to $maxChars (UTF-8 safe).
     */
    public function sanitizeInput(string $text, ?int $maxChars = null): string
    {
        $limit = max(1, $maxChars ?? $this->maxInputChars);
        $clean = $this->stripControlChars($text);
        if (mb_strlen($clean, 'UTF-8') > $limit) {
            return mb_substr($clean, 0, $limit, 'UTF-8');
        }
        return $clean;
    }

    /**
     * Check whether cleaned text exceeds the allowed character limit.
     */
    public function exceedsLength(string $text, ?int $maxChars = null): bool
    {
        $limit = max(1, $maxChars ?? $this->maxInputChars);
        return mb_strlen($this->stripControlChars($text), 'UTF-8') > $limit;
    }

    /**
     * Enforce per-user (or per-IP) and global rate limits.
     *
     * @return array{allowed:bool,error_code:?string,retry_after:int}
     */
    public function checkRateLimit(?int $userId, ?string $clientIp = null, bool $consume = true): array
    {
        $limiter = $this->getRateLimiter();
        if ($limiter === null) {
            return ['allowed' => true, 'error_code' => null, 'retry_after' => 0];
        }

        $subject = ($userId !== null && $userId > 0)
            ? 'user:' . $userId
            : 'ip:' . ($clientIp ?: ($_SERVER['REMOTE_ADDR'] ?? 'cli'));

        $userMinKey = 'ai:min:' . $subject;
        $userHourKey = 'ai:hr:' . $subject;
        $globalMinKey = 'ai:global:min';

        try {
            if ($limiter->tooMany($userMinKey, $this->userPerMin, 60)) {
                return [
                    'allowed' => false,
                    'error_code' => 'rate_limited',
                    'retry_after' => $limiter->remainingSeconds($userMinKey, $this->userPerMin, 60),
                ];
            }

            if ($limiter->tooMany($userHourKey, $this->userPerHour, 3600)) {
                return [
                    'allowed' => false,
                    'error_code' => 'rate_limited',
                    'retry_after' => $limiter->remainingSeconds($userHourKey, $this->userPerHour, 3600),
                ];
            }

            if ($limiter->tooMany($globalMinKey, $this->globalPerMin, 60)) {
                return [
                    'allowed' => false,
                    'error_code' => 'global_rate_limited',
                    'retry_after' => $limiter->remainingSeconds($globalMinKey, $this->globalPerMin, 60),
                ];
            }

            if ($consume) {
                $limiter->hit($userMinKey);
                $limiter->hit($userHourKey);
                $limiter->hit($globalMinKey);
            }

            return ['allowed' => true, 'error_code' => null, 'retry_after' => 0];
        } catch (Throwable $e) {
            log_error('AiGuard::checkRateLimit', $e);
            return ['allowed' => true, 'error_code' => null, 'retry_after' => 0];
        }
    }

    /**
     * Check whether global daily successful requests have reached the configured cap.
     *
     * @return array{allowed:bool,used:int,limit:int}
     */
    public function checkDailyBudget(): array
    {
        $db = $this->getDb();
        if ($db === null) {
            return ['allowed' => true, 'used' => 0, 'limit' => $this->dailyBudgetRequests];
        }

        try {
            $todayStartUtc = gmdate('Y-m-d 00:00:00');
            $stmt = $db->prepare(
                "SELECT COUNT(*) FROM ai_requests WHERE status = 'ok' AND created_at >= ?"
            );
            $stmt->execute([$todayStartUtc]);
            $used = (int) $stmt->fetchColumn();

            return [
                'allowed' => $used < $this->dailyBudgetRequests,
                'used' => $used,
                'limit' => $this->dailyBudgetRequests,
            ];
        } catch (Throwable $e) {
            log_error('AiGuard::checkDailyBudget', $e);
            return ['allowed' => true, 'used' => 0, 'limit' => $this->dailyBudgetRequests];
        }
    }

    private function getDb(): ?PDO
    {
        if ($this->db !== null) {
            return $this->db;
        }

        try {
            $this->db = Database::getConnection();
        } catch (Throwable $e) {
            log_error('AiGuard::getDb', $e);
            return null;
        }

        return $this->db;
    }

    private function getRateLimiter(): ?RateLimiter
    {
        if ($this->rateLimiter !== null) {
            return $this->rateLimiter;
        }

        $db = $this->getDb();
        if ($db === null) {
            return null;
        }

        $this->rateLimiter = new RateLimiter($db);
        return $this->rateLimiter;
    }
}
