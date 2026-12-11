<?php
/** @var array<int, array<string, mixed>> $conversations */
/** @var int $currentUserId */
/** @var string $currentUserRole */

$conversations = $conversations ?? [];
$currentUserId = (int) ($currentUserId ?? 0);
$currentUserRole = (string) ($currentUserRole ?? 'student');

$getInitials = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = mb_substr($parts[0] ?? 'U', 0, 1);
    $second = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';
    return mb_strtoupper($first . $second);
};

$formatTimestamp = static function (?string $utcStr): string {
    if (!$utcStr) {
        return '';
    }
    $ts = strtotime($utcStr . ' UTC');
    if ($ts === false) {
        return '';
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'Just now';
    }
    if ($diff < 3600) {
        return (int) floor($diff / 60) . 'm ago';
    }
    if ($diff < 86400) {
        return (int) floor($diff / 3600) . 'h ago';
    }
    return gmdate('M j', $ts);
};

$headerEyebrow = 'Messaging';
$headerTitle = 'Messages';
$headerSubtitle = $currentUserRole === 'tutor'
    ? 'Reply to students who have booked a session with you.'
    : 'Chat directly with tutors you have pending, confirmed, or completed bookings with.';
$headerActionLabel = $currentUserRole === 'tutor' ? 'Tutor dashboard' : 'My bookings';
$headerActionUrl = url($currentUserRole === 'tutor' ? 'tutor/dashboard' : 'student/dashboard');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = $currentUserRole === 'tutor' ? 'bi-grid-1x2' : 'bi-calendar-check';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<section class="tc-inbox-wrap" aria-label="Conversations inbox">
    <?php if (empty($conversations)): ?>
        <div class="card tc-state-card">
            <?php
            $emptyVariant = 'inbox';
            $emptyTitle = 'No messages yet';
            $emptyMessage = $currentUserRole === 'tutor'
                ? 'Students with a booking can start a conversation with you. When they message you, it will appear here.'
                : 'Open any pending, confirmed, or completed booking and click "Message tutor" to start chatting.';
            $emptyActionLabel = $currentUserRole === 'tutor' ? 'Back to dashboard' : 'View my bookings';
            $emptyActionHref = url($currentUserRole === 'tutor' ? 'tutor/dashboard' : 'student/dashboard');
            $emptyActionIcon = $currentUserRole === 'tutor' ? 'bi-grid-1x2' : 'bi-calendar-check';
            require dirname(__DIR__) . '/partials/empty-state.php';
            ?>
        </div>
    <?php else: ?>
        <div class="card tc-inbox-card overflow-hidden">
            <div class="list-group list-group-flush" id="messagesInboxList">
                <?php foreach ($conversations as $conv): ?>
                    <?php
                    $isStudent = ((int) $conv['student_id'] === $currentUserId);
                    $partnerName = $isStudent
                        ? (string) ($conv['tutor_name'] ?? 'Tutor')
                        : (string) ($conv['student_name'] ?? 'Student');
                    $partnerAvatar = $isStudent
                        ? ($conv['tutor_avatar'] ?? null)
                        : ($conv['student_avatar'] ?? null);
                    $partnerRole = $isStudent ? 'Tutor' : 'Student';
                    $partnerStatus = $isStudent
                        ? (string) ($conv['tutor_status'] ?? 'active')
                        : (string) ($conv['student_status'] ?? 'active');
                    $avatarColorClass = $isStudent ? 'tc-avatar-coral' : 'tc-avatar-teal';
                    $unreadCount = (int) ($conv['unread_count'] ?? 0);
                    $hasUnread = $unreadCount > 0;
                    $lastBody = trim((string) ($conv['last_message_body'] ?? ''));
                    $lastSenderId = (int) ($conv['last_message_sender_id'] ?? 0);
                    $lastTimeStr = (string) ($conv['last_message_created_at'] ?? ($conv['last_message_at'] ?? ($conv['created_at'] ?? '')));
                    $previewText = $lastBody !== ''
                        ? (($lastSenderId === $currentUserId ? 'You: ' : '') . mb_substr($lastBody, 0, 90) . (mb_strlen($lastBody) > 90 ? '…' : ''))
                        : 'No messages yet — say hello!';
                    ?>
                    <a
                        href="<?= e(url('messages/' . (int) $conv['id'])) ?>"
                        class="list-group-item list-group-item-action tc-inbox-item<?= $hasUnread ? ' tc-inbox-item-unread' : '' ?>"
                        data-conversation-id="<?= (int) $conv['id'] ?>"
                    >
                        <div class="tc-inbox-avatar-wrap">
                            <?php if (!empty($partnerAvatar)): ?>
                                <img
                                    src="<?= e(upload_url((string) $partnerAvatar)) ?>"
                                    alt="<?= e($partnerName) ?>"
                                    class="tc-inbox-avatar rounded-circle object-fit-cover"
                                >
                            <?php else: ?>
                                <span class="tc-inbox-avatar tc-avatar-placeholder <?= e($avatarColorClass) ?>" aria-hidden="true">
                                    <?= e($getInitials($partnerName)) ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($hasUnread): ?>
                                <span class="tc-msg-unread-dot" aria-label="Unread messages"></span>
                            <?php endif; ?>
                        </div>

                        <div class="tc-inbox-content flex-grow-1 min-w-0">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <span class="tc-inbox-name text-truncate"><?= e($partnerName) ?></span>
                                    <span class="tc-chip tc-inbox-role-chip flex-shrink-0"><?= e($partnerRole) ?></span>
                                    <?php if ($partnerStatus !== 'active'): ?>
                                        <span class="badge text-bg-secondary flex-shrink-0">Suspended</span>
                                    <?php endif; ?>
                                </div>
                                <span class="tc-inbox-time flex-shrink-0"><?= e($formatTimestamp($lastTimeStr)) ?></span>
                            </div>

                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <p class="tc-inbox-preview mb-0 text-truncate"><?= e($previewText) ?></p>
                                <?php if ($hasUnread): ?>
                                    <span class="badge rounded-pill tc-badge-coral flex-shrink-0" aria-label="<?= $unreadCount ?> unread">
                                        <?= $unreadCount > 99 ? '99+' : $unreadCount ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
