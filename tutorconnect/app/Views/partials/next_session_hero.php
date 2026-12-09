<?php
/**
 * Prominent "Next session" hero card shared by /student/dashboard and /tutor/dashboard.
 * Uses only the existing $upcoming array from Booking::getDashboardForStudent/Tutor().
 *
 * Expected variables:
 *   - array<int, array<string, mixed>> $upcoming
 *   - string $nextSessionRole ('student' | 'tutor')
 */

$upcomingList = is_array($upcoming ?? null) ? $upcoming : [];
$partyRole = ($nextSessionRole ?? 'student') === 'tutor' ? 'tutor' : 'student';
$nowEpoch = time();

// Pick the earliest confirmed session that has not ended yet (fallback to first upcoming row)
$nextSession = null;
foreach ($upcomingList as $item) {
    $endTsCandidate = strtotime((string) ($item['end_time'] ?? ''));
    if ($endTsCandidate === false || $endTsCandidate > $nowEpoch) {
        $nextSession = $item;
        break;
    }
}
if ($nextSession === null && !empty($upcomingList)) {
    $nextSession = $upcomingList[0];
}

$venueLabelMap = [
    'student_home' => "Student's home",
    'tutor_place' => "Tutor's place",
    'public_place' => 'Public place',
    'campus' => 'Campus',
];
?>
<section class="tc-next-session-wrap mb-4" aria-labelledby="nextSessionHeading">
    <?php if ($nextSession !== null): ?>
        <?php
        $partnerName = $partyRole === 'tutor'
            ? (string) ($nextSession['student_name'] ?? 'Student')
            : (string) ($nextSession['tutor_name'] ?? 'Tutor');
        $partnerAvatar = $partyRole === 'tutor'
            ? (string) ($nextSession['student_avatar'] ?? '')
            : (string) ($nextSession['tutor_avatar'] ?? '');
        $partnerLabel = $partyRole === 'tutor' ? 'Student' : 'Tutor';

        $nameParts = preg_split('/\s+/', trim($partnerName)) ?: [];
        $partnerInitials = mb_strtoupper(
            mb_substr($nameParts[0] ?? 'U', 0, 1)
            . (count($nameParts) > 1 ? mb_substr($nameParts[count($nameParts) - 1], 0, 1) : '')
        );

        $subjectLabel = trim((string) ($nextSession['subject_name'] ?? ''));
        if ($subjectLabel === '') {
            $subjectLabel = '1-on-1 Session';
        }

        $startRaw = (string) ($nextSession['start_time'] ?? '');
        $endRaw = (string) ($nextSession['end_time'] ?? '');
        $startTs = strtotime($startRaw) ?: $nowEpoch;
        $endTs = strtotime($endRaw) ?: ($startTs + 3600);
        $startIso = date('c', $startTs);
        $endIso = date('c', $endTs);
        $serverFallbackTime = date('D, M j · g:i A', $startTs) . ' – ' . date('g:i A', $endTs);

        $meetingLink = trim((string) ($nextSession['meeting_link'] ?? ''));
        $isOnline = $meetingLink !== '';
        $canJoinNow = $isOnline && ($startTs - $nowEpoch <= 600) && ($nowEpoch < $endTs);

        $venueKey = (string) ($nextSession['venue_type'] ?? '');
        $venueDisplay = $venueLabelMap[$venueKey] ?? ($venueKey !== '' ? ucfirst(str_replace('_', ' ', $venueKey)) : 'In-person');
        $areaDisplay = trim((string) ($nextSession['location_breadcrumb'] ?? ($nextSession['area_name'] ?? '')));
        $meetingPlace = trim((string) ($nextSession['meeting_place'] ?? ''));
        ?>
        <article
            class="card tc-next-session-card"
            data-next-session-card
            data-start-iso="<?= e($startIso) ?>"
            data-end-iso="<?= e($endIso) ?>"
            data-is-online="<?= $isOnline ? '1' : '0' ?>"
        >
            <div class="card-body tc-next-session-body">
                <div class="tc-next-session-main">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <span class="tc-eyebrow mb-0" id="nextSessionHeading">Next session</span>
                        <span class="badge tc-badge-confirmed">Confirmed</span>
                        <span class="tc-chip <?= $isOnline ? 'tc-chip-teal' : 'tc-chip-coral' ?>">
                            <i class="bi <?= $isOnline ? 'bi-camera-video' : 'bi-geo-alt' ?> me-1" aria-hidden="true"></i>
                            <?= $isOnline ? 'Online' : 'In-person' ?>
                        </span>
                        <span class="tc-next-session-countdown" data-next-countdown aria-live="polite">
                            <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                            <span data-next-countdown-text>Calculating...</span>
                        </span>
                    </div>

                    <div class="d-flex align-items-center gap-3">
                        <?php if ($partnerAvatar !== ''): ?>
                            <img
                                src="<?= e(upload_url($partnerAvatar)) ?>"
                                alt="<?= e($partnerName) ?>"
                                class="tc-next-session-avatar rounded-circle object-fit-cover flex-shrink-0"
                            >
                        <?php else: ?>
                            <span class="tc-avatar-placeholder <?= $partyRole === 'tutor' ? 'tc-avatar-coral' : 'tc-avatar-teal' ?> tc-next-session-avatar flex-shrink-0" aria-hidden="true">
                                <?= e($partnerInitials) ?>
                            </span>
                        <?php endif; ?>

                        <div class="min-w-0">
                            <div class="small text-muted mb-1">
                                <?= e($partnerLabel) ?> &middot; <span class="fw-medium text-body"><?= e($subjectLabel) ?></span>
                            </div>
                            <h2 class="tc-next-session-partner mb-1 text-truncate"><?= e($partnerName) ?></h2>
                            <div class="tc-next-session-time" data-next-local-time>
                                <i class="bi bi-calendar-event me-1" aria-hidden="true"></i>
                                <span data-next-local-time-text><?= e($serverFallbackTime) ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tc-next-session-action">
                    <?php if ($isOnline): ?>
                        <a
                            href="<?= $canJoinNow ? e($meetingLink) : '#' ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="btn btn-primary tc-join-now-btn<?= $canJoinNow ? '' : ' disabled' ?>"
                            data-join-now
                            data-meeting-link="<?= e($meetingLink) ?>"
                            aria-disabled="<?= $canJoinNow ? 'false' : 'true' ?>"
                            <?= $canJoinNow ? '' : 'tabindex="-1"' ?>
                        >
                            <i class="bi bi-camera-video-fill me-2" aria-hidden="true"></i>
                            <span>Join now</span>
                        </a>
                        <div class="small text-muted tc-join-hint" data-join-hint>
                            <?= $canJoinNow ? 'Meeting room is open' : 'Opens 10 min before start' ?>
                        </div>
                    <?php else: ?>
                        <div class="tc-next-session-venue">
                            <div class="fw-semibold small mb-1">
                                <i class="bi bi-geo-alt-fill me-1 text-primary" aria-hidden="true"></i>
                                <?= e($venueDisplay) ?>
                            </div>
                            <?php if ($areaDisplay !== ''): ?>
                                <div class="small text-muted"><?= e($areaDisplay) ?></div>
                            <?php endif; ?>
                            <?php if ($meetingPlace !== ''): ?>
                                <div class="small text-body mt-1">
                                    <i class="bi bi-pin-map me-1" aria-hidden="true"></i><?= e($meetingPlace) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($nextSession['id'])): ?>
                        <a
                            href="<?= e(url('bookings/' . (int) $nextSession['id'] . '/calendar.ics')) ?>"
                            class="btn btn-outline-secondary btn-sm mt-1 js-add-calendar-btn"
                            aria-label="Add next session to calendar"
                        >
                            <i class="bi bi-calendar-plus me-1" aria-hidden="true"></i>
                            <span>Add to calendar</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </article>
    <?php else: ?>
        <div class="card tc-next-session-card tc-next-session-empty">
            <div class="card-body tc-next-session-body">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    <span class="tc-icon-square flex-shrink-0" aria-hidden="true">
                        <i class="bi bi-calendar2-week"></i>
                    </span>
                    <div class="min-w-0">
                        <span class="tc-eyebrow mb-1 d-block">Next session</span>
                        <h2 id="nextSessionHeading" class="h5 fw-bold mb-1">No upcoming sessions</h2>
                        <p class="small text-muted mb-0">
                            <?= $partyRole === 'tutor'
                                ? 'You have no confirmed upcoming sessions right now. Keep your availability slots updated so students can book you.'
                                : 'Browse verified tutors, pick an open time slot, and lock in your next 1-on-1 lesson.' ?>
                        </p>
                    </div>
                </div>
                <div class="tc-next-session-action">
                    <a href="<?= e(url('tutors')) ?>" class="btn btn-primary tc-join-now-btn">
                        <i class="bi bi-search me-2" aria-hidden="true"></i>
                        <span>Find a tutor</span>
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>
</section>
