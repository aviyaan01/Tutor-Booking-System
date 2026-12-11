<?php
/**
 * Api\AiController: tutor-only text improvement endpoint.
 */

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Services\AiTextImproverService;

class AiController extends Controller
{
    /**
     * POST /api/ai/improve-text (tutor only, own content only, CSRF + AiGuard).
     */
    public function improveText(): void
    {
        $this->enableJsonFatalHandler('AI assistant is not available right now.');
        $tutor = $this->requireRole(['tutor'], true);
        $body = $this->jsonBody();

        $field = trim((string) ($body['field'] ?? ''));
        $text = (string) ($body['text'] ?? '');
        $courseId = isset($body['course_id']) && is_numeric($body['course_id'])
            ? (int) $body['course_id']
            : null;

        try {
            $service = new AiTextImproverService();
            $result = $service->improve(
                $field,
                $text,
                (int) $tutor['id'],
                $courseId,
                (string) ($_SERVER['REMOTE_ADDR'] ?? '')
            );

            $this->json($result['ok'], $result['message'], $result['data'], $result['status']);
        } catch (\Throwable $e) {
            log_error('Api\AiController::improveText failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }
}
