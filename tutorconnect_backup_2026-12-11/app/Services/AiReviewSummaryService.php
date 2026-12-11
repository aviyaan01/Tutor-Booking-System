<?php
/**
 * AiReviewSummaryService: generates & caches "What students say" 2-3 sentence
 * summaries and up to 3 "most mentioned" tags from the latest 20 public review texts
 * (never names/emails). Hidden when fewer than 3 reviews exist; regenerated only when
 * review count changes by 3 or more.
 */

namespace App\Services;

use App\Core\Database;
use App\Models\Review;
use PDO;
use Throwable;

class AiReviewSummaryService
{
    public const MIN_REVIEWS_FOR_SUMMARY = 3;
    public const REGENERATE_DELTA = 3;
    public const MAX_SOURCE_REVIEWS = 20;

    private AiClient $aiClient;
    private PDO $db;

    public function __construct(?AiClient $aiClient = null, ?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->aiClient = $aiClient ?? new AiClient([], $this->db);
    }

    /**
     * @param array<int, array<string, mixed>>|null $preloadedReviews
     * @return array{summary:string,tags:array<int,string>,review_count:int,cached:bool}|null
     */
    public function getForTutor(int $tutorId, int $totalReviewCount, ?array $preloadedReviews = null): ?array
    {
        if ($totalReviewCount < self::MIN_REVIEWS_FOR_SUMMARY) {
            return null;
        }

        $reviews = $preloadedReviews ?? (new Review())->getForTutor($tutorId);
        $texts = [];
        foreach (array_slice($reviews, 0, self::MAX_SOURCE_REVIEWS) as $rev) {
            $comment = trim((string) ($rev['comment'] ?? ''));
            if ($comment !== '') {
                $texts[] = $comment;
            }
        }

        return $this->getSummary('tutor', $tutorId, $totalReviewCount, $texts);
    }

    /**
     * @return array{summary:string,tags:array<int,string>,review_count:int,cached:bool}|null
     */
    public function getForCourse(int $courseId, int $totalReviewCount): ?array
    {
        if ($totalReviewCount < self::MIN_REVIEWS_FOR_SUMMARY) {
            return null;
        }

        $stmt = $this->db->prepare(
            "SELECT comment
             FROM course_reviews
             WHERE course_id = ? AND comment IS NOT NULL AND TRIM(comment) <> ''
             ORDER BY created_at DESC, id DESC
             LIMIT 20"
        );
        $stmt->execute([$courseId]);
        $rows = $stmt->fetchAll();

        $texts = [];
        foreach ($rows as $row) {
            $comment = trim((string) ($row['comment'] ?? ''));
            if ($comment !== '') {
                $texts[] = $comment;
            }
        }

        return $this->getSummary('course', $courseId, $totalReviewCount, $texts);
    }

    /**
     * Core summary lookup + cache-delta check + regeneration.
     *
     * @param array<int, string> $reviewTexts Public review comment strings only (no names)
     * @return array{summary:string,tags:array<int,string>,review_count:int,cached:bool}|null
     */
    public function getSummary(
        string $targetType,
        int $targetId,
        int $totalReviewCount,
        array $reviewTexts,
        ?string $clientIp = null
    ): ?array {
        if (!in_array($targetType, ['tutor', 'course'], true) || $targetId <= 0) {
            return null;
        }
        if ($totalReviewCount < self::MIN_REVIEWS_FOR_SUMMARY) {
            return null;
        }

        $cached = $this->findCached($targetType, $targetId);
        if ($cached !== null && abs($totalReviewCount - $cached['review_count']) < self::REGENERATE_DELTA) {
            return [
                'summary' => $cached['summary'],
                'tags' => $cached['tags'],
                'review_count' => $cached['review_count'],
                'cached' => true,
            ];
        }

        $guard = $this->aiClient->getGuard();
        $cleanComments = [];
        foreach (array_slice($reviewTexts, 0, self::MAX_SOURCE_REVIEWS) as $txt) {
            $clean = $guard->stripControlChars(strip_tags((string) $txt));
            if ($clean !== '') {
                $cleanComments[] = mb_substr($clean, 0, 250, 'UTF-8');
            }
        }

        if (empty($cleanComments)) {
            return $cached !== null ? [
                'summary' => $cached['summary'],
                'tags' => $cached['tags'],
                'review_count' => $cached['review_count'],
                'cached' => true,
            ] : null;
        }

        $instruction = implode("\n", [
            'Summarize what students say across the provided anonymous review texts.',
            'Strict rules:',
            '1. Write 2 to 3 concise sentences summarizing recurring themes in the reviews (no student names).',
            '2. Provide up to 3 short "most mentioned" topic tags (2-4 words each).',
            '3. Reply in the dominant language of the reviews (English or Bangla).',
            '4. Return ONLY valid JSON: {"summary": "...", "tags": ["...", "..."]}',
        ]);

        $schema = [
            'summary' => ['type' => 'string', 'required' => true, 'max_length' => 580, 'non_empty' => true],
            'tags' => [
                'type' => 'array',
                'max_items' => 3,
                'default' => [],
                'items' => ['type' => 'string', 'max_length' => 32, 'non_empty' => true],
            ],
        ];

        $res = $this->aiClient->completeJson(
            'review_summary',
            $instruction,
            '',
            ['review_texts' => $cleanComments],
            $schema,
            null,
            $clientIp
        );

        if (!$res['ok']) {
            return $cached !== null ? [
                'summary' => $cached['summary'],
                'tags' => $cached['tags'],
                'review_count' => $cached['review_count'],
                'cached' => true,
            ] : null;
        }

        $summary = (string) $res['data']['summary'];
        $tags = array_slice(is_array($res['data']['tags'] ?? null) ? $res['data']['tags'] : [], 0, 3);

        $this->saveCache($targetType, $targetId, $totalReviewCount, $summary, $tags);

        return [
            'summary' => $summary,
            'tags' => $tags,
            'review_count' => $totalReviewCount,
            'cached' => false,
        ];
    }

    /**
     * @return array{summary:string,tags:array<int,string>,review_count:int}|null
     */
    private function findCached(string $targetType, int $targetId): ?array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT review_count, summary, tags
                 FROM ai_review_summaries
                 WHERE target_type = ? AND target_id = ?
                 LIMIT 1'
            );
            $stmt->execute([$targetType, $targetId]);
            $row = $stmt->fetch();
            if (!$row) {
                return null;
            }

            $decodedTags = json_decode((string) ($row['tags'] ?? '[]'), true);
            $tags = is_array($decodedTags) ? array_values(array_filter(array_map('strval', $decodedTags))) : [];

            return [
                'review_count' => (int) ($row['review_count'] ?? 0),
                'summary' => (string) ($row['summary'] ?? ''),
                'tags' => array_slice($tags, 0, 3),
            ];
        } catch (Throwable $e) {
            log_error('AiReviewSummaryService::findCached', $e);
            return null;
        }
    }

    /**
     * @param array<int, string> $tags
     */
    private function saveCache(string $targetType, int $targetId, int $reviewCount, string $summary, array $tags): void
    {
        try {
            $tagsJson = (string) json_encode(array_values(array_slice($tags, 0, 3)), JSON_UNESCAPED_UNICODE);
            if (mb_strlen($tagsJson, 'UTF-8') > 255) {
                $tagsJson = '[]';
            }

            $stmt = $this->db->prepare(
                'INSERT INTO ai_review_summaries (target_type, target_id, review_count, summary, tags)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    review_count = VALUES(review_count),
                    summary = VALUES(summary),
                    tags = VALUES(tags),
                    created_at = CURRENT_TIMESTAMP'
            );
            $stmt->execute([
                $targetType,
                $targetId,
                max(0, $reviewCount),
                mb_substr($summary, 0, 600, 'UTF-8'),
                $tagsJson,
            ]);
        } catch (Throwable $e) {
            log_error('AiReviewSummaryService::saveCache', $e);
        }
    }
}
