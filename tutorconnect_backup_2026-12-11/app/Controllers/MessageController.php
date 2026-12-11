<?php
/**
 * MessageController: booking-based student-tutor inbox, chat thread, polling/sending APIs,
 * and message reporting (reusing the reports table pattern).
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Notifier;
use App\Services\RateLimiter;

class MessageController extends Controller
{
    private const RATE_LIMIT_MAX = 20;
    private const RATE_LIMIT_WINDOW = 60; // 20 messages per minute

    /**
     * GET /messages — Inbox listing all conversations for the logged-in active student or tutor.
     */
    public function index(): void
    {
        $user = $this->requireRole(['student', 'tutor'], false);
        $userId = (int) $user['id'];

        try {
            $conversations = (new Conversation())->listForUser($userId);
            $this->render('messages/index', [
                'pageTitle' => 'Messages',
                'conversations' => $conversations,
                'currentUserId' => $userId,
                'currentUserRole' => (string) $user['role'],
            ]);
        } catch (\Throwable $e) {
            log_error('MessageController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * POST /messages/start — Start or open a conversation:
     * - Active student -> any active verified tutor (supports pre-sales questions, max 3 msgs until tutor replies)
     * - Active tutor -> active student who has an existing conversation, booking, or subscription with this tutor
     */
    public function start(): void
    {
        $this->requireCsrf(false);
        $user = $this->requireLogin(false);
        $role = (string) ($user['role'] ?? '');

        if ($role === 'tutor') {
            $studentId = $this->parsePositiveInt($this->input('student_id'));
            if ($studentId === null) {
                http_response_code(403);
                $this->render('errors/403', ['pageTitle' => 'Forbidden']);
                return;
            }
            try {
                $student = (new User())->findById($studentId);
                if (!$student || ($student['role'] ?? '') !== 'student' || ($student['status'] ?? '') !== 'active') {
                    http_response_code(404);
                    $this->render('errors/404', ['pageTitle' => 'Not Found']);
                    return;
                }
                $convModel = new Conversation();
                $existing = $convModel->findByPair($studentId, (int) $user['id']);
                if (!$existing && !$convModel->hasBookingOrSubscription($studentId, (int) $user['id'])) {
                    http_response_code(403);
                    $this->render('errors/403', ['pageTitle' => 'Forbidden']);
                    return;
                }
                $conv = $existing ?? $convModel->findOrCreateForStudent($studentId, (int) $user['id']);
                $this->redirect('messages/' . (int) $conv['id']);
            } catch (\Throwable $e) {
                log_error('MessageController::start (tutor) failed', $e);
                $this->render('errors/500', ['pageTitle' => 'Error']);
            }
            return;
        }

        if ($role !== 'student') {
            http_response_code(403);
            $this->render('errors/403', ['pageTitle' => 'Forbidden']);
            return;
        }

        $tutorId = $this->parsePositiveInt($this->input('tutor_id'));
        if ($tutorId === null) {
            http_response_code(422);
            flash('error', 'Invalid tutor selected.');
            $this->redirect('messages');
        }

        try {
            $tutor = (new User())->findById($tutorId);
            if (!$tutor || ($tutor['role'] ?? '') !== 'tutor') {
                http_response_code(404);
                $this->render('errors/404', ['pageTitle' => 'Not Found']);
                return;
            }

            if (($tutor['status'] ?? '') !== 'active') {
                http_response_code(403);
                $this->render('errors/403', ['pageTitle' => 'Forbidden']);
                return;
            }

            $convModel = new Conversation();
            $conv = $convModel->findOrCreateForStudent((int) $user['id'], $tutorId);
            $this->redirect('messages/' . (int) $conv['id']);
        } catch (\Throwable $e) {
            log_error('MessageController::start failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * GET /messages/{id} — Conversation thread view with bubbles, auto-scroll, polling, and report modal.
     */
    public function show(string $id): void
    {
        $user = $this->requireRole(['student', 'tutor'], false);
        $userId = (int) $user['id'];

        $convId = $this->parsePositiveInt($id);
        if ($convId === null) {
            http_response_code(404);
            $this->render('errors/404', ['pageTitle' => 'Not Found']);
            return;
        }

        try {
            $convModel = new Conversation();
            $conv = $convModel->findById($convId);
            if (!$conv) {
                http_response_code(404);
                $this->render('errors/404', ['pageTitle' => 'Not Found']);
                return;
            }

            if (!$this->isParticipant($conv, $userId)) {
                http_response_code(403);
                $this->render('errors/403', ['pageTitle' => 'Forbidden']);
                return;
            }

            $msgModel = new Message();
            $msgModel->markIncomingRead($convId, $userId);
            $messages = $msgModel->getRecent($convId, 100);
            $latestReadOwnId = $msgModel->latestReadIdBySender($convId, $userId);

            $isStudent = ((int) $conv['student_id'] === $userId);
            $partner = [
                'id' => $isStudent ? (int) $conv['tutor_id'] : (int) $conv['student_id'],
                'name' => $isStudent ? (string) $conv['tutor_name'] : (string) $conv['student_name'],
                'avatar' => $isStudent ? ($conv['tutor_avatar'] ?? null) : ($conv['student_avatar'] ?? null),
                'role' => $isStudent ? 'tutor' : 'student',
                'status' => $isStudent ? (string) $conv['tutor_status'] : (string) $conv['student_status'],
            ];
            $partnerActive = ($partner['status'] === 'active');
            $preSales = $convModel->preSalesStatus($convId, (int) $conv['student_id'], (int) $conv['tutor_id']);
            $canSend = $partnerActive && (!$isStudent || $preSales['can_student_send']);

            $this->render('messages/show', [
                'pageTitle' => 'Chat with ' . $partner['name'],
                'conversation' => $conv,
                'messages' => $messages,
                'partner' => $partner,
                'partnerActive' => $partnerActive,
                'canSend' => $canSend,
                'preSales' => $preSales,
                'isStudentViewer' => $isStudent,
                'currentUserId' => $userId,
                'latestReadOwnId' => $latestReadOwnId,
            ]);
        } catch (\Throwable $e) {
            log_error('MessageController::show failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * GET /api/messages/{id}?after=<lastId> — Poll new messages for a conversation.
     */
    public function apiPoll(string $id): void
    {
        $user = $this->requireRole(['student', 'tutor'], true);
        $userId = (int) $user['id'];

        $convId = $this->parsePositiveInt($id);
        if ($convId === null) {
            $this->json(false, 'Conversation not found.', null, 404);
        }

        $rawAfter = $_GET['after'] ?? '0';
        $afterId = (is_string($rawAfter) && ctype_digit(trim($rawAfter))) ? (int) trim($rawAfter) : 0;

        try {
            $convModel = new Conversation();
            $conv = $convModel->findById($convId);
            if (!$conv) {
                $this->json(false, 'Conversation not found.', null, 404);
            }
            if (!$this->isParticipant($conv, $userId)) {
                $this->json(false, 'You do not have access to this conversation.', null, 403);
            }

            $msgModel = new Message();
            $newMessages = $msgModel->listAfter($convId, $afterId, 100);
            $msgModel->markIncomingRead($convId, $userId);
            $unreadTotal = $msgModel->countUnreadForUser($userId);
            $latestReadOwnId = $msgModel->latestReadIdBySender($convId, $userId);

            $isStudent = ((int) $conv['student_id'] === $userId);
            $partnerStatus = $isStudent ? (string) $conv['tutor_status'] : (string) $conv['student_status'];
            $partnerActive = ($partnerStatus === 'active');

            $this->json(true, 'Messages loaded.', [
                'messages' => array_map([$this, 'formatMessage'], $newMessages),
                'unread_total' => $unreadTotal,
                'partner_active' => $partnerActive,
                'latest_read_own_id' => $latestReadOwnId,
            ], 200);
        } catch (\Throwable $e) {
            log_error('MessageController::apiPoll failed', $e);
            $this->json(false, 'Unable to load new messages.', null, 500);
        }
    }

    /**
     * POST /api/messages/{id} — Send a plain-text message in a conversation (20/min rate limit).
     */
    public function apiSend(string $id): void
    {
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);
        $user = $this->requireRole(['student', 'tutor'], true);
        $userId = (int) $user['id'];

        $convId = $this->parsePositiveInt($id);
        if ($convId === null) {
            $this->json(false, 'Conversation not found.', null, 404);
        }

        try {
            $convModel = new Conversation();
            $conv = $convModel->findById($convId);
            if (!$conv) {
                $this->json(false, 'Conversation not found.', null, 404);
            }
            if (!$this->isParticipant($conv, $userId)) {
                $this->json(false, 'You do not have access to this conversation.', null, 403);
            }

            $isStudent = ((int) $conv['student_id'] === $userId);
            $partnerStatus = $isStudent ? (string) $conv['tutor_status'] : (string) $conv['student_status'];
            if ($partnerStatus !== 'active') {
                $this->json(false, 'This user account is suspended. Messaging is disabled.', null, 403);
            }

            $preSales = $convModel->preSalesStatus($convId, (int) $conv['student_id'], (int) $conv['tutor_id']);
            if ($isStudent && !$preSales['can_student_send']) {
                $this->json(
                    false,
                    'You have reached the 3-message pre-sales limit. Wait for the tutor to reply or subscribe to continue.',
                    ['pre_sales' => $preSales],
                    403
                );
            }

            $rawText = (string) ($body['body'] ?? ($_POST['body'] ?? ''));
            $cleanText = Message::sanitizeBody($rawText);
            $len = mb_strlen($cleanText);
            if ($len < 1) {
                $this->json(false, 'Please enter a message.', null, 422);
            }
            if ($len > Message::MAX_BODY_LENGTH) {
                $this->json(false, 'Message must be 1000 characters or fewer.', null, 422);
            }

            $limiter = new RateLimiter();
            $rateKey = 'chat:msg:' . $userId;
            if ($limiter->tooMany($rateKey, self::RATE_LIMIT_MAX, self::RATE_LIMIT_WINDOW)) {
                $wait = $limiter->remainingSeconds($rateKey, self::RATE_LIMIT_MAX, self::RATE_LIMIT_WINDOW);
                $this->json(
                    false,
                    "You are sending messages too quickly. Please wait {$wait} second(s).",
                    ['retry_after' => $wait],
                    429
                );
            }

            $limiter->hit($rateKey);
            $message = (new Message())->create($convId, $userId, $cleanText);

            $this->json(true, 'Message sent.', [
                'message' => $this->formatMessage($message),
            ], 201);
        } catch (\Throwable $e) {
            log_error('MessageController::apiSend failed', $e);
            $this->json(false, 'Could not send message. Please try again.', null, 500);
        }
    }

    /**
     * POST /api/messages/{messageId}/report — Report a chat message reusing the reports table pattern.
     */
    public function apiReport(string $messageId): void
    {
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);
        $user = $this->requireRole(['student', 'tutor'], true);
        $reporterId = (int) $user['id'];

        $msgId = $this->parsePositiveInt($messageId);
        if ($msgId === null) {
            $this->json(false, 'Invalid message ID.', null, 422);
        }

        $reason = trim((string) ($body['reason'] ?? ($_POST['reason'] ?? '')));
        $details = trim((string) ($body['details'] ?? ($_POST['details'] ?? '')));
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 100) {
            $this->json(false, 'Please choose or enter a report reason (3 to 100 characters).', null, 422);
        }
        if (mb_strlen($details) > 1000) {
            $this->json(false, 'Report details must not exceed 1000 characters.', null, 422);
        }

        try {
            $pdo = Database::getConnection();
            $msg = (new Message($pdo))->findById($msgId);
            if (!$msg) {
                $this->json(false, 'Message not found.', null, 404);
            }

            $studentId = (int) $msg['student_id'];
            $tutorId = (int) $msg['tutor_id'];
            if ($reporterId !== $studentId && $reporterId !== $tutorId) {
                $this->json(false, 'You are not authorized to report this message.', null, 403);
            }

            $senderId = (int) $msg['sender_id'];
            if ($senderId === $reporterId) {
                $this->json(false, 'You cannot report your own message.', null, 422);
            }

            $bookingId = (new Conversation($pdo))->latestBookingIdForPair($studentId, $tutorId);
            if ($bookingId === null) {
                $this->json(false, 'No associated booking found for this conversation.', null, 422);
            }

            $excerpt = mb_substr((string) $msg['body'], 0, 240);
            $combinedDetails = "[Message #{$msgId}]: {$excerpt}" . ($details !== '' ? "\n\nReporter note: {$details}" : '');

            $stmt = $pdo->prepare(
                'INSERT INTO reports (reporter_id, booking_id, message_id, target_user_id, reason, details, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $reporterId,
                $bookingId,
                $msgId,
                $senderId,
                $reason,
                $combinedDetails,
                'open',
            ]);
            $reportId = (int) $pdo->lastInsertId();

            (new Notifier($pdo))->notifyAdmins(
                "New message report #{$reportId} filed on message #{$msgId} in conversation #" . (int) $msg['conversation_id'] . " ({$reason})."
            );

            $this->json(true, 'Message reported. Our administrators have been notified.', [
                'report_id' => $reportId,
                'message_id' => $msgId,
                'booking_id' => $bookingId,
            ], 201);
        } catch (\Throwable $e) {
            log_error('MessageController::apiReport failed', $e);
            $this->json(false, 'Could not submit report. Please try again.', null, 500);
        }
    }

    /**
     * GET /api/messages/unread-count — Return unread chat message count for the logged-in user.
     */
    public function apiUnreadCount(): void
    {
        $user = $this->requireRole(['student', 'tutor'], true);
        try {
            $count = (new Message())->countUnreadForUser((int) $user['id']);
            $this->json(true, 'Unread count loaded.', ['unread_count' => $count], 200);
        } catch (\Throwable $e) {
            log_error('MessageController::apiUnreadCount failed', $e);
            $this->json(false, 'Unable to load unread count.', null, 500);
        }
    }

    private function isParticipant(array $conv, int $userId): bool
    {
        return ((int) ($conv['student_id'] ?? 0) === $userId)
            || ((int) ($conv['tutor_id'] ?? 0) === $userId);
    }

    private function formatMessage(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'conversation_id' => (int) ($row['conversation_id'] ?? 0),
            'sender_id' => (int) ($row['sender_id'] ?? 0),
            'sender_name' => (string) ($row['sender_name'] ?? 'User'),
            'body' => (string) ($row['body'] ?? ''),
            'read_at' => $row['read_at'] ?? null,
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }

    private function parsePositiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && ctype_digit(trim($value))) {
            $intVal = (int) trim($value);
            return $intVal > 0 ? $intVal : null;
        }
        return null;
    }
}
