<?php
/**
 * AiTextImproverService: polishes a tutor's bio or course description draft
 * in the same language without inventing qualifications, degrees, experience, or prices.
 */

namespace App\Services;

use App\Models\Course;

class AiTextImproverService
{
    private const FIELD_LIMITS = [
        'bio' => 1800,
        'course_description' => 3000,
    ];

    private AiClient $aiClient;
    private Course $courseModel;

    public function __construct(?AiClient $aiClient = null, ?Course $courseModel = null)
    {
        $this->aiClient = $aiClient ?? new AiClient();
        $this->courseModel = $courseModel ?? new Course();
    }

    /**
     * @return array{ok:bool,status:int,message:string,data:array<string,mixed>}
     */
    public function improve(
        string $field,
        string $rawText,
        int $tutorId,
        ?int $courseId = null,
        ?string $clientIp = null
    ): array {
        if (!isset(self::FIELD_LIMITS[$field])) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Unsupported field.',
                'data' => ['error_code' => 'invalid_field'],
            ];
        }

        if ($field === 'course_description' && $courseId !== null && $courseId > 0) {
            $course = $this->courseModel->findById($courseId);
            if (!$course) {
                return [
                    'ok' => false,
                    'status' => 404,
                    'message' => 'Course not found.',
                    'data' => ['error_code' => 'not_found'],
                ];
            }
            if ((int) ($course['tutor_id'] ?? 0) !== $tutorId) {
                return [
                    'ok' => false,
                    'status' => 403,
                    'message' => 'You can only improve descriptions for your own courses.',
                    'data' => ['error_code' => 'forbidden'],
                ];
            }
        }

        $guard = $this->aiClient->getGuard();
        $cleanText = $guard->stripControlChars($rawText);
        $len = mb_strlen($cleanText, 'UTF-8');

        if ($len < 10) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Please enter at least 10 characters before improving with AI.',
                'data' => ['error_code' => 'text_too_short'],
            ];
        }

        if ($len > AiGuard::MAX_INPUT_CHARS) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Please keep your draft within ' . AiGuard::MAX_INPUT_CHARS . ' characters for AI improvement.',
                'data' => ['error_code' => 'prompt_too_long'],
            ];
        }

        $maxOutputChars = self::FIELD_LIMITS[$field];
        $fieldLabel = $field === 'bio' ? 'tutor teaching bio' : 'course description';

        $instruction = implode("\n", [
            "Improve the tutor's rough notes into a clear, warm, well-structured {$fieldLabel}.",
            'Strict rules:',
            '1. Reply in the EXACT same language as the input text (Bangla if Bangla, English if English).',
            '2. NEVER invent qualifications, degrees, universities, certifications, years of experience, or prices that are not explicitly stated in the input.',
            "3. Keep the result concise and under {$maxOutputChars} characters, plain text only (no HTML or markdown).",
            '4. Return ONLY valid JSON: {"improved_text": "..."}',
        ]);

        $schema = [
            'improved_text' => [
                'type' => 'string',
                'required' => true,
                'max_length' => $maxOutputChars,
                'non_empty' => true,
            ],
        ];

        $res = $this->aiClient->completeJson(
            'improve_text_' . $field,
            $instruction,
            $cleanText,
            [],
            $schema,
            $tutorId,
            $clientIp
        );

        if (!$res['ok']) {
            return [
                'ok' => false,
                'status' => 200,
                'message' => $res['message'] ?: 'AI assistant is not available right now. You can continue editing manually.',
                'data' => [
                    'fallback' => true,
                    'error_code' => $res['error_code'],
                ],
            ];
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'AI-generated draft ready.',
            'data' => [
                'ai_generated' => true,
                'field' => $field,
                'original_text' => $cleanText,
                'improved_text' => (string) $res['data']['improved_text'],
            ],
        ];
    }
}
