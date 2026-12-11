<?php
/**
 * AiTutorSearchService: converts natural-language student requests (English or Bangla)
 * into strictly validated, DB-checked tutor search filters, runs TutorProfile::searchPaginated(),
 * relaxes filters one-by-one on empty results, and optionally generates 1-sentence
 * "Why this tutor" explanations for the top 3 matches.
 */

namespace App\Services;

use App\Models\Availability;
use App\Models\Favorite;
use App\Models\Subject;
use App\Models\TutorProfile;
use Throwable;

class AiTutorSearchService
{
    private const RELAX_ORDER = [
        'max_monthly_price' => 'monthly budget',
        'time_of_day' => 'time of day',
        'weekdays' => 'preferred days',
        'classes_per_month' => 'classes per month',
        'min_rating' => 'minimum rating',
        'mode' => 'teaching mode',
    ];

    private AiClient $aiClient;
    private TutorProfile $tutorProfile;
    private Subject $subjectModel;
    private Availability $availabilityModel;

    public function __construct(
        ?AiClient $aiClient = null,
        ?TutorProfile $tutorProfile = null,
        ?Subject $subjectModel = null,
        ?Availability $availabilityModel = null
    ) {
        $this->aiClient = $aiClient ?? new AiClient();
        $this->tutorProfile = $tutorProfile ?? new TutorProfile();
        $this->subjectModel = $subjectModel ?? new Subject();
        $this->availabilityModel = $availabilityModel ?? new Availability();
    }

    /**
     * @param array<string, mixed>|null $filterOverrides When non-null, re-runs DB search with user-edited filters without calling AI again.
     * @return array<string, mixed>
     */
    public function search(
        string $rawQuery,
        ?int $userId = null,
        ?string $clientIp = null,
        ?array $filterOverrides = null,
        bool $includeWhy = true,
        ?array $viewer = null
    ): array {
        $guard = $this->aiClient->getGuard();
        $cleanQuery = $guard->sanitizeInput($rawQuery, AiGuard::MAX_INPUT_CHARS);

        $activeSubjects = $this->subjectModel->allActive();
        $subjectMap = [];
        $activeSubjectIds = [];
        $subjectPayload = [];
        foreach ($activeSubjects as $sub) {
            $sid = (int) ($sub['id'] ?? 0);
            $sname = trim((string) ($sub['name'] ?? ''));
            if ($sid > 0 && $sname !== '') {
                $subjectMap[$sid] = $sname;
                $activeSubjectIds[] = $sid;
                $subjectPayload[] = ['id' => $sid, 'name' => $sname];
            }
        }

        if ($filterOverrides !== null) {
            $filters = $this->normalizeFilters($filterOverrides, $activeSubjectIds);
            return $this->executeSearchAndFormat($cleanQuery, $filters, $subjectMap, false, null, false, $userId, $clientIp, $viewer);
        }

        if ($cleanQuery === '') {
            return [
                'ai_used' => false,
                'fallback' => true,
                'fallback_message' => 'Please describe what you are looking for.',
                'filters' => $this->emptyFilters(),
                'relaxed_filters' => [],
                'why_by_tutor' => [],
                'items' => [],
                'total' => 0,
                'page' => 1,
                'per_page' => 10,
                'total_pages' => 1,
            ];
        }

        $schema = [
            'subject_ids' => [
                'type' => 'array',
                'max_items' => 5,
                'default' => [],
                'items' => ['type' => 'int', 'allowed_values' => $activeSubjectIds],
            ],
            'max_monthly_price' => [
                'type' => 'int',
                'min' => 500,
                'max' => 50000,
            ],
            'classes_per_month' => [
                'type' => 'int',
                'allowed_values' => [12, 15],
            ],
            'weekdays' => [
                'type' => 'array',
                'max_items' => 7,
                'default' => [],
                'items' => ['type' => 'int', 'allowed_values' => [1, 2, 3, 4, 5, 6, 7]],
            ],
            'time_of_day' => [
                'type' => 'string',
                'enum' => ['morning', 'afternoon', 'evening'],
            ],
            'mode' => [
                'type' => 'string',
                'enum' => ['online', 'offline', 'both'],
            ],
            'min_rating' => [
                'type' => 'float',
                'min' => 0.0,
                'max' => 5.0,
            ],
            'notes_for_ranking' => [
                'type' => 'string',
                'max_length' => 160,
                'default' => '',
            ],
        ];

        $instruction = implode("\n", [
            'Extract tutor search filters from the student request (English or Bangla).',
            'Use ONLY subject IDs from active_subjects in DATA. If no subject matches, return [].',
            'Weekdays use ISO integers: 1=Monday, 2=Tuesday, 3=Wednesday, 4=Thursday, 5=Friday, 6=Saturday, 7=Sunday.',
            'Return JSON object with keys:',
            '{"subject_ids": int[], "max_monthly_price": int|null, "classes_per_month": 12|15|null, "weekdays": int[], "time_of_day": "morning"|"afternoon"|"evening"|null, "mode": "online"|"offline"|"both"|null, "min_rating": float|null, "notes_for_ranking": string}',
        ]);

        $aiRes = $this->aiClient->completeJson(
            'tutor_search',
            $instruction,
            $cleanQuery,
            ['active_subjects' => $subjectPayload],
            $schema,
            $userId,
            $clientIp
        );

        if (!$aiRes['ok']) {
            $errCode = (string) ($aiRes['error_code'] ?? 'ai_disabled');
            $canRetry = in_array($errCode, ['timeout', 'http_5xx'], true);
            $fallbackMsg = match (true) {
                $canRetry => 'AI is busy, showing keyword results',
                in_array($errCode, ['http_429', 'rate_limited', 'global_rate_limited'], true) => 'Too many AI searches, try again in a few minutes',
                default => 'AI search is not available right now, showing keyword results',
            };

            // Graceful fallback: plain keyword search
            $keyword = mb_substr($cleanQuery, 0, 100, 'UTF-8');
            $fallbackFilters = $this->emptyFilters();
            $fallbackFilters['q'] = $keyword;
            $out = $this->executeSearchAndFormat(
                $cleanQuery,
                $fallbackFilters,
                $subjectMap,
                true,
                $fallbackMsg,
                false,
                $userId,
                $clientIp,
                $viewer
            );
            $out['fallback_error_code'] = $errCode;
            $out['can_retry_ai'] = $canRetry;
            return $out;
        }

        $filters = $this->normalizeFilters($aiRes['data'], $activeSubjectIds);
        return $this->executeSearchAndFormat(
            $cleanQuery,
            $filters,
            $subjectMap,
            false,
            null,
            $includeWhy,
            $userId,
            $clientIp,
            $viewer
        );
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<int, string> $subjectMap
     * @return array<string, mixed>
     */
    private function executeSearchAndFormat(
        string $cleanQuery,
        array $filters,
        array $subjectMap,
        bool $isFallback,
        ?string $fallbackMessage,
        bool $includeWhy,
        ?int $userId,
        ?string $clientIp,
        ?array $viewer
    ): array {
        $relaxedLabels = [];
        $workingFilters = $filters;
        $searchResult = $this->tutorProfile->searchPaginated($this->toRepoFilters($workingFilters), 1, 10);

        // If keyword fallback with a long natural sentence yields 0 rows, try individual keywords or show verified tutors
        if ($isFallback && (int) ($searchResult['total'] ?? 0) === 0 && !empty($workingFilters['q'])) {
            $tokens = preg_split('/[\s,.;:!?]+/u', (string) $workingFilters['q']) ?: [];
            $stop = ['help', 'need', 'want', 'tutor', 'tutors', 'under', 'month', 'monthly', 'for', 'with', 'the', 'and', 'classes'];
            $candidates = array_values(array_filter($tokens, static function (string $t) use ($stop): bool {
                $lt = mb_strtolower($t, 'UTF-8');
                return mb_strlen($lt, 'UTF-8') >= 3 && !in_array($lt, $stop, true) && !ctype_digit($lt);
            }));
            usort($candidates, static fn (string $a, string $b): int => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));

            foreach (array_slice($candidates, 0, 3) as $token) {
                $tryFilters = $workingFilters;
                $tryFilters['q'] = $token;
                $tryRes = $this->tutorProfile->searchPaginated($this->toRepoFilters($tryFilters), 1, 10);
                if ((int) ($tryRes['total'] ?? 0) > 0) {
                    $workingFilters = $tryFilters;
                    $searchResult = $tryRes;
                    break;
                }
            }

            if ((int) ($searchResult['total'] ?? 0) === 0) {
                $workingFilters['q'] = '';
                $searchResult = $this->tutorProfile->searchPaginated($this->toRepoFilters($workingFilters), 1, 10);
            }
        }

        if (!$isFallback && (int) ($searchResult['total'] ?? 0) === 0) {
            foreach (self::RELAX_ORDER as $key => $label) {
                $hasValue = is_array($workingFilters[$key] ?? null)
                    ? !empty($workingFilters[$key])
                    : ($workingFilters[$key] !== null && $workingFilters[$key] !== '');
                if (!$hasValue) {
                    continue;
                }

                $workingFilters[$key] = is_array($workingFilters[$key]) ? [] : null;
                $relaxedLabels[] = $label;
                $searchResult = $this->tutorProfile->searchPaginated($this->toRepoFilters($workingFilters), 1, 10);
                if ((int) ($searchResult['total'] ?? 0) > 0) {
                    break;
                }
            }
        }

        $items = is_array($searchResult['items'] ?? null) ? $searchResult['items'] : [];
        $items = $this->attachFavoriteFlags($items, $viewer);

        $whyByTutor = [];
        if ($includeWhy && !$isFallback && !empty($items)) {
            $whyByTutor = $this->generateWhyForTopTutors(
                $cleanQuery,
                array_slice($items, 0, 3),
                $workingFilters,
                $userId,
                $clientIp
            );
            foreach ($items as &$item) {
                $tid = (string) (int) ($item['user_id'] ?? 0);
                if (isset($whyByTutor[$tid])) {
                    $item['why_this_tutor'] = $whyByTutor[$tid];
                }
            }
            unset($item);
        }

        $subjectChips = [];
        foreach ($workingFilters['subject_ids'] as $sid) {
            if (isset($subjectMap[$sid])) {
                $subjectChips[] = ['id' => $sid, 'name' => $subjectMap[$sid]];
            }
        }
        $workingFilters['subjects'] = $subjectChips;

        return [
            'ai_used' => !$isFallback,
            'fallback' => $isFallback,
            'fallback_message' => $fallbackMessage,
            'interpreted_filters' => $filters,
            'filters' => $workingFilters,
            'relaxed_filters' => $relaxedLabels,
            'why_by_tutor' => $whyByTutor,
            'items' => $items,
            'total' => (int) ($searchResult['total'] ?? 0),
            'page' => (int) ($searchResult['page'] ?? 1),
            'per_page' => (int) ($searchResult['per_page'] ?? 10),
            'total_pages' => (int) ($searchResult['total_pages'] ?? 1),
        ];
    }

    /**
     * Optional 1-sentence "Why this tutor" for top 3 results using ONLY public fields we send.
     *
     * @param array<int, array<string, mixed>> $topTutors
     * @param array<string, mixed> $filters
     * @return array<string, string>
     */
    private function generateWhyForTopTutors(
        string $cleanQuery,
        array $topTutors,
        array $filters,
        ?int $userId,
        ?string $clientIp
    ): array {
        if (!$this->aiClient->isEnabled() || empty($topTutors)) {
            return [];
        }

        $tutorSummaries = [];
        $allowedTutorIds = [];
        foreach ($topTutors as $tutor) {
            $tid = (int) ($tutor['user_id'] ?? 0);
            if ($tid <= 0) {
                continue;
            }
            $allowedTutorIds[] = $tid;
            $subNames = array_values(array_filter(array_map(
                static fn (array $s): string => (string) ($s['name'] ?? ''),
                is_array($tutor['subjects'] ?? null) ? $tutor['subjects'] : []
            )));

            $scheduleDays = [];
            try {
                $availRows = $this->availabilityModel->getForTutor($tid, true);
                foreach ($availRows as $ar) {
                    $d = (int) ($ar['day_of_week'] ?? 0);
                    if ($d >= 1 && $d <= 7 && !in_array($d, $scheduleDays, true)) {
                        $scheduleDays[] = $d;
                    }
                }
            } catch (Throwable $e) {
                $scheduleDays = [];
            }

            $tutorSummaries[] = [
                'tutor_id' => $tid,
                'name' => (string) ($tutor['name'] ?? 'Tutor'),
                'subjects' => $subNames,
                'avg_rating' => (float) ($tutor['avg_rating'] ?? 0),
                'review_count' => (int) ($tutor['review_count'] ?? 0),
                'min_monthly_price' => $tutor['min_monthly_price'] !== null ? (float) $tutor['min_monthly_price'] : null,
                'mode' => (string) ($tutor['mode'] ?? 'online'),
                'schedule_weekdays' => $scheduleDays,
            ];
        }

        if (empty($allowedTutorIds)) {
            return [];
        }

        $schema = [
            'reasons' => [
                'type' => 'array',
                'max_items' => 3,
                'default' => [],
                'items' => [
                    'type' => 'object',
                    'fields' => [
                        'tutor_id' => ['type' => 'int', 'required' => true, 'allowed_values' => $allowedTutorIds],
                        'sentence' => ['type' => 'string', 'required' => true, 'max_length' => 180, 'non_empty' => true],
                    ],
                ],
            ],
        ];

        $instruction = 'For each tutor in tutors, write ONE short sentence explaining why they fit the student query, using ONLY facts present in tutors DATA (subjects, avg_rating, review_count, min_monthly_price, mode, schedule_weekdays). Do not invent facts. Return {"reasons":[{"tutor_id":int,"sentence":string}]}.';

        $res = $this->aiClient->completeJson(
            'tutor_why',
            $instruction,
            $cleanQuery,
            ['tutors' => $tutorSummaries, 'requested_weekdays' => $filters['weekdays'] ?? []],
            $schema,
            $userId,
            $clientIp
        );

        if (!$res['ok'] || empty($res['data']['reasons']) || !is_array($res['data']['reasons'])) {
            return [];
        }

        $map = [];
        foreach ($res['data']['reasons'] as $row) {
            $tid = (int) ($row['tutor_id'] ?? 0);
            $sentence = trim((string) ($row['sentence'] ?? ''));
            if ($tid > 0 && $sentence !== '') {
                $map[(string) $tid] = $sentence;
            }
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $raw
     * @param array<int, int> $activeSubjectIds
     * @return array<string, mixed>
     */
    private function normalizeFilters(array $raw, array $activeSubjectIds): array
    {
        $filters = $this->emptyFilters();

        if (!empty($raw['q']) && is_string($raw['q'])) {
            $filters['q'] = mb_substr(trim($raw['q']), 0, 100, 'UTF-8');
        }

        if (!empty($raw['subject_ids']) && is_array($raw['subject_ids'])) {
            foreach ($raw['subject_ids'] as $sid) {
                $sidInt = (int) $sid;
                if (in_array($sidInt, $activeSubjectIds, true) && !in_array($sidInt, $filters['subject_ids'], true)) {
                    $filters['subject_ids'][] = $sidInt;
                }
            }
        }

        if (isset($raw['max_monthly_price']) && $raw['max_monthly_price'] !== null && is_numeric($raw['max_monthly_price'])) {
            $filters['max_monthly_price'] = max(500, min(50000, (int) round((float) $raw['max_monthly_price'])));
        }

        if (isset($raw['classes_per_month']) && in_array((int) $raw['classes_per_month'], [12, 15], true)) {
            $filters['classes_per_month'] = (int) $raw['classes_per_month'];
        }

        if (!empty($raw['weekdays']) && is_array($raw['weekdays'])) {
            foreach ($raw['weekdays'] as $wd) {
                $wdInt = (int) $wd;
                if ($wdInt >= 1 && $wdInt <= 7 && !in_array($wdInt, $filters['weekdays'], true)) {
                    $filters['weekdays'][] = $wdInt;
                }
            }
        }

        if (!empty($raw['time_of_day']) && in_array($raw['time_of_day'], ['morning', 'afternoon', 'evening'], true)) {
            $filters['time_of_day'] = (string) $raw['time_of_day'];
        }

        if (!empty($raw['mode']) && in_array($raw['mode'], ['online', 'offline', 'both'], true)) {
            $filters['mode'] = (string) $raw['mode'];
        }

        if (isset($raw['min_rating']) && $raw['min_rating'] !== null && is_numeric($raw['min_rating'])) {
            $filters['min_rating'] = max(0.0, min(5.0, round((float) $raw['min_rating'], 1)));
        }

        if (!empty($raw['notes_for_ranking']) && is_string($raw['notes_for_ranking'])) {
            $filters['notes_for_ranking'] = mb_substr(trim(strip_tags($raw['notes_for_ranking'])), 0, 160, 'UTF-8');
        }

        return $filters;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function toRepoFilters(array $filters): array
    {
        return [
            'q' => $filters['q'] ?? '',
            'subject_ids' => $filters['subject_ids'] ?? [],
            'max_monthly_price' => $filters['max_monthly_price'] ?? null,
            'classes_per_month' => $filters['classes_per_month'] ?? null,
            'weekdays' => $filters['weekdays'] ?? [],
            'time_of_day' => $filters['time_of_day'] ?? null,
            'mode' => $filters['mode'] ?? '',
            'min_rating' => $filters['min_rating'] ?? null,
            'sort' => 'rating',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyFilters(): array
    {
        return [
            'q' => '',
            'subject_ids' => [],
            'subjects' => [],
            'max_monthly_price' => null,
            'classes_per_month' => null,
            'weekdays' => [],
            'time_of_day' => null,
            'mode' => null,
            'min_rating' => null,
            'notes_for_ranking' => '',
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function attachFavoriteFlags(array $items, ?array $viewer): array
    {
        if (empty($items) || !$viewer || ($viewer['role'] ?? '') !== 'student' || empty($viewer['id'])) {
            return $items;
        }

        try {
            $favMap = (new Favorite())->getTargetMapForUser((int) $viewer['id'], 'tutor');
            foreach ($items as &$item) {
                $item['is_favorited'] = isset($favMap[(int) ($item['user_id'] ?? 0)]);
            }
            unset($item);
        } catch (Throwable $e) {
            return $items;
        }

        return $items;
    }
}
