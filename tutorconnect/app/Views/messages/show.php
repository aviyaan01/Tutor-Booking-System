<?php
/** @var array<string, mixed> $conversation */
/** @var array<int, array<string, mixed>> $messages */
/** @var array<string, mixed> $partner */
/** @var bool $partnerActive */
/** @var bool $canSend */
/** @var int $currentUserId */
/** @var int $latestReadOwnId */

$conversation = $conversation ?? [];
$messages = $messages ?? [];
$partner = $partner ?? ['name' => 'User', 'role' => 'tutor', 'avatar' => null, 'status' => 'active'];
$partnerActive = (bool) ($partnerActive ?? true);
$canSend = (bool) ($canSend ?? true);
$currentUserId = (int) ($currentUserId ?? 0);
$latestReadOwnId = (int) ($latestReadOwnId ?? 0);
$convId = (int) ($conversation['id'] ?? 0);

$lastMessageId = 0;
foreach ($messages as $m) {
    $mid = (int) ($m['id'] ?? 0);
    if ($mid > $lastMessageId) {
        $lastMessageId = $mid;
    }
}

$partnerName = (string) ($partner['name'] ?? 'User');
$partnerRole = ucfirst((string) ($partner['role'] ?? 'tutor'));
$partnerAvatar = $partner['avatar'] ?? null;
$avatarColorClass = ($partner['role'] ?? '') === 'tutor' ? 'tc-avatar-coral' : 'tc-avatar-teal';

$parts = preg_split('/\s+/', trim($partnerName)) ?: [];
$partnerInitials = mb_strtoupper(mb_substr($parts[0] ?? 'U', 0, 1) . (count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : ''));

$formatMsgTime = static function (?string $utcStr): string {
    if (!$utcStr) {
        return '';
    }
    $ts = strtotime($utcStr . ' UTC');
    if ($ts === false) {
        return '';
    }
    return gmdate('M j, H:i', $ts) . ' UTC';
};
?>

<section class="tc-chat-shell card overflow-hidden" aria-label="Conversation with <?= e($partnerName) ?>">
    <!-- Chat header -->
    <header class="tc-chat-header">
        <div class="d-flex align-items-center gap-2 gap-sm-3 min-w-0">
            <a
                href="<?= e(url('messages')) ?>"
                class="btn btn-outline-secondary tc-chat-back-btn flex-shrink-0"
                aria-label="Back to messages inbox"
                title="Back to inbox"
            >
                <i class="bi bi-arrow-left" aria-hidden="true"></i>
            </a>

            <?php if (!empty($partnerAvatar)): ?>
                <img
                    src="<?= e(upload_url((string) $partnerAvatar)) ?>"
                    alt="<?= e($partnerName) ?>"
                    class="tc-chat-avatar rounded-circle object-fit-cover flex-shrink-0"
                >
            <?php else: ?>
                <span class="tc-chat-avatar tc-avatar-placeholder <?= e($avatarColorClass) ?> flex-shrink-0" aria-hidden="true">
                    <?= e($partnerInitials) ?>
                </span>
            <?php endif; ?>

            <div class="min-w-0">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h1 class="h5 mb-0 tc-chat-partner-name text-truncate"><?= e($partnerName) ?></h1>
                    <span class="tc-chip tc-inbox-role-chip"><?= e($partnerRole) ?></span>
                    <?php if (!$partnerActive): ?>
                        <span class="badge text-bg-secondary">Suspended</span>
                    <?php endif; ?>
                </div>
                <div class="small text-body-secondary">
                    <?= !empty($preSales['is_pre_sales']) ? 'Pre-sales inquiry' : 'Student–tutor conversation' ?>
                </div>
            </div>
        </div>
    </header>

    <!-- Scrollable message thread -->
    <div
        id="chatMessagesList"
        class="tc-chat-messages"
        role="log"
        aria-live="polite"
        aria-relevant="additions"
        data-conversation-id="<?= $convId ?>"
        data-current-user-id="<?= $currentUserId ?>"
        data-last-id="<?= $lastMessageId ?>"
        data-poll-url="<?= e(url('api/messages/' . $convId)) ?>"
        data-send-url="<?= e(url('api/messages/' . $convId)) ?>"
        data-report-base-url="<?= e(url('api/messages')) ?>"
    >
        <?php if (empty($messages)): ?>
            <div class="tc-chat-empty text-center text-body-secondary py-5" id="chatEmptyNotice">
                <i class="bi bi-chat-dots fs-2 d-block mb-2 opacity-50" aria-hidden="true"></i>
                <p class="mb-0">No messages yet. Send a message below to coordinate your session.</p>
            </div>
        <?php else: ?>
            <?php foreach ($messages as $msg): ?>
                <?php
                $msgId = (int) ($msg['id'] ?? 0);
                $isMine = ((int) ($msg['sender_id'] ?? 0) === $currentUserId);
                $isRead = $isMine && (!empty($msg['read_at']) || ($latestReadOwnId > 0 && $msgId <= $latestReadOwnId));
                ?>
                <div
                    class="tc-chat-row <?= $isMine ? 'tc-chat-row-mine' : 'tc-chat-row-theirs' ?>"
                    data-message-id="<?= $msgId ?>"
                >
                    <div class="tc-chat-bubble <?= $isMine ? 'tc-chat-bubble-mine' : 'tc-chat-bubble-theirs' ?>">
                        <div class="tc-chat-body"><?= e((string) ($msg['body'] ?? '')) ?></div>
                        <div class="tc-chat-meta">
                            <span><?= e($formatMsgTime((string) ($msg['created_at'] ?? ''))) ?></span>
                            <?php if ($isMine): ?>
                                <span class="tc-chat-receipt js-chat-receipt" data-receipt-id="<?= $msgId ?>"><?= $isRead ? 'Seen' : 'Sent' ?></span>
                            <?php else: ?>
                                <button
                                    type="button"
                                    class="btn btn-link tc-chat-report-btn js-report-message-btn"
                                    data-message-id="<?= $msgId ?>"
                                    aria-label="Report message"
                                    title="Report message"
                                >
                                    <i class="bi bi-flag" aria-hidden="true"></i>
                                    <span>Report</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Compose form -->
    <footer class="tc-chat-footer">
        <?php
        $preSales = is_array($preSales ?? null) ? $preSales : ['is_pre_sales' => false, 'tutor_replied' => true, 'remaining' => null, 'can_student_send' => true];
        $isStudentViewer = (bool) ($isStudentViewer ?? false);
        ?>
        <?php if ($canSend && $isStudentViewer && !empty($preSales['is_pre_sales']) && empty($preSales['tutor_replied']) && $preSales['remaining'] !== null): ?>
            <div class="alert tc-alert tc-alert-info mb-2 py-2 px-3 small" role="status" id="preSalesBanner">
                <i class="bi bi-chat-left-text tc-alert-icon" aria-hidden="true"></i>
                <div class="tc-alert-body">
                    <strong>Pre-sales question:</strong> You can send up to <strong><?= (int) $preSales['remaining'] ?></strong> more <?= (int) $preSales['remaining'] === 1 ? 'message' : 'messages' ?> until <?= e($partnerName) ?> replies.
                </div>
            </div>
        <?php endif; ?>
        <?php if (!$canSend): ?>
            <div class="alert tc-alert tc-alert-warning mb-0 small" role="note" id="chatDisabledBanner">
                <i class="bi bi-shield-exclamation tc-alert-icon" aria-hidden="true"></i>
                <div class="tc-alert-body">
                    <?php if (!$partnerActive): ?>
                        This user account is suspended. Sending new messages is disabled.
                    <?php elseif ($isStudentViewer && !empty($preSales['is_pre_sales']) && empty($preSales['tutor_replied'])): ?>
                        You have sent all 3 pre-sales messages. Please wait for <?= e($partnerName) ?> to reply or
                        <a href="<?= e(url('tutors/' . (int) ($conversation['tutor_id'] ?? 0) . '#monthlyPlanCard')) ?>" class="fw-semibold">choose a monthly plan</a>.
                    <?php else: ?>
                        Messaging is currently unavailable for this conversation.
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="alert tc-alert tc-alert-warning mb-2 small d-none" role="note" id="chatDisabledBanner">
                <i class="bi bi-shield-exclamation tc-alert-icon" aria-hidden="true"></i>
                <div class="tc-alert-body">This user account is suspended. Sending new messages is disabled.</div>
            </div>
            <form id="chatComposeForm" class="tc-chat-compose" novalidate>
                <div class="tc-chat-input-wrap flex-grow-1">
                    <label for="chatMessageInput" class="visually-hidden">Write a message</label>
                    <textarea
                        id="chatMessageInput"
                        name="body"
                        class="form-control tc-chat-textarea"
                        rows="2"
                        maxlength="1000"
                        placeholder="Write a plain-text message... (Enter to send, Shift+Enter for new line)"
                        required
                    ></textarea>
                    <div class="d-flex justify-content-between align-items-center mt-1 px-1 small text-body-secondary">
                        <span>Plain text only · Max 20 messages/min</span>
                        <span id="chatCharCount">0 / 1000</span>
                    </div>
                </div>
                <button
                    type="submit"
                    id="chatSendBtn"
                    class="btn btn-primary tc-chat-send-btn flex-shrink-0"
                    aria-label="Send message"
                >
                    <i class="bi bi-send-fill" aria-hidden="true"></i>
                    <span>Send</span>
                </button>
            </form>
        <?php endif; ?>
    </footer>
</section>

<!-- Report Message Modal (reuses reports table pattern) -->
<div class="modal fade" id="reportMessageModal" tabindex="-1" aria-labelledby="reportMessageModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content tc-modal">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="reportMessageModalLabel">Report message</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="reportMessageForm" novalidate>
                <div class="modal-body">
                    <p class="small text-body-secondary mb-2">
                        Report harassment, spam, or policy violations. Administrators will be notified immediately.
                    </p>
                    <blockquote id="reportMessagePreview" class="tc-chat-report-preview small mb-3"></blockquote>
                    <div id="reportMessageError" class="alert tc-alert tc-alert-danger small d-none mb-3" role="alert"></div>

                    <div class="mb-3">
                        <label for="reportMessageReasonSelect" class="form-label small fw-semibold">Reason <span class="text-danger">*</span></label>
                        <select id="reportMessageReasonSelect" class="form-select" required>
                            <option value="">Select a reason...</option>
                            <option value="Harassment or abusive language">Harassment or abusive language</option>
                            <option value="Safety concern">Safety concern</option>
                            <option value="Spam or solicitation">Spam or solicitation</option>
                            <option value="Inappropriate behavior">Inappropriate behavior</option>
                            <option value="Other issue">Other issue</option>
                        </select>
                    </div>

                    <div class="mb-0">
                        <label for="reportMessageDetailsInput" class="form-label small fw-semibold">
                            Details <span class="text-body-secondary fw-normal">(optional, up to 1000 characters)</span>
                        </label>
                        <textarea
                            id="reportMessageDetailsInput"
                            class="form-control"
                            rows="3"
                            maxlength="1000"
                            placeholder="Add any helpful context for administrators..."
                        ></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="submitReportMessageBtn" class="btn btn-danger">
                        <i class="bi bi-flag me-1" aria-hidden="true"></i>Submit report
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/messages.js')) ?>" defer></script>
