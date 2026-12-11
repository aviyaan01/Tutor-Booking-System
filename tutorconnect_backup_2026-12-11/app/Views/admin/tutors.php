<?php
/** @var array $user */
/** @var string $activeAdminNav */
/** @var array<int, array<string, mixed>> $pendingTutors */
/** @var array<int, array<string, mixed>> $verifiedTutors */

$activeAdminNav = $activeAdminNav ?? 'tutors';
$pendingTutors = $pendingTutors ?? [];
$verifiedTutors = $verifiedTutors ?? [];

$avatarPalette = ['tc-avatar-teal', 'tc-avatar-ink', 'tc-avatar-coral'];

$renderTutorCard = static function (array $tutor, bool $isVerified) use ($avatarPalette): void {
    $tid = (int) ($tutor['user_id'] ?? 0);
    $name = (string) ($tutor['name'] ?? 'Tutor');
    $email = (string) ($tutor['email'] ?? '');
    $bio = trim((string) ($tutor['bio'] ?? ''));
    $education = trim((string) ($tutor['education'] ?? ''));
    $experience = (int) ($tutor['experience_years'] ?? 0);
    $rate = (float) ($tutor['hourly_rate'] ?? 0);
    $rateFormatted = fmod($rate, 1.0) === 0.0 ? number_format($rate, 0) : number_format($rate, 2);
    $modeKey = (string) ($tutor['mode'] ?? 'online');
    $modeLabel = match ($modeKey) {
        'offline' => 'In-person',
        'both' => 'Online & in-person',
        default => 'Online',
    };
    $subjects = is_array($tutor['subjects'] ?? null) ? $tutor['subjects'] : [];

    $initials = '';
    foreach (preg_split('/\s+/', trim($name)) ?: [] as $part) {
        if ($part !== '') $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        if (mb_strlen($initials) >= 2) break;
    }
    if ($initials === '') $initials = 'T';
    $avatarClass = $avatarPalette[abs($tid) % count($avatarPalette)];
    ?>
    <div class="col-12" data-tutor-card="<?= $tid ?>" data-tutor-name="<?= e($name) ?>">
        <article class="card tc-admin-review-card">
            <div class="card-body p-4">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-start gap-3 mb-3">
                    <div class="d-flex align-items-start gap-3 min-w-0">
                        <span class="tc-avatar-placeholder <?= e($avatarClass) ?>" aria-hidden="true"><?= e($initials) ?></span>
                        <div class="min-w-0">
                            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                <h2 class="tc-tutor-card-name mb-0"><?= e($name) ?></h2>
                                <?php if ($isVerified): ?>
                                    <span class="badge tc-badge-completed js-tutor-status-badge">Verified</span>
                                <?php else: ?>
                                    <span class="badge tc-badge-pending js-tutor-status-badge">Pending verification</span>
                                <?php endif; ?>
                                <span class="tc-chip-coral"><?= e($modeLabel) ?></span>
                            </div>
                            <div class="small text-muted text-truncate">
                                <i class="bi bi-envelope me-1" aria-hidden="true"></i><?= e($email) ?>
                            </div>
                        </div>
                    </div>

                    <div class="tc-tutor-price flex-shrink-0">
                        <?php $adminMinMonthly = isset($tutor['min_monthly_price']) && $tutor['min_monthly_price'] !== null ? (float) $tutor['min_monthly_price'] : null; ?>
                        <?php if ($adminMinMonthly !== null && $adminMinMonthly > 0): ?>
                            <span class="tc-tutor-price-unit me-1">From</span>
                            <span class="tc-tutor-price-value"><?= money_html($adminMinMonthly) ?></span>
                            <span class="tc-tutor-price-unit">/ month</span>
                        <?php else: ?>
                            <span class="tc-tutor-price-unit fw-semibold">No plan yet</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-12 col-sm-6">
                        <div class="tc-info-tile py-2 px-3">
                            <i class="bi bi-mortarboard text-primary mt-1" aria-hidden="true"></i>
                            <div class="small">
                                <div class="text-muted">Education</div>
                                <div class="fw-semibold"><?= e($education !== '' ? $education : 'Not specified') ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6">
                        <div class="tc-info-tile py-2 px-3">
                            <i class="bi bi-briefcase text-primary mt-1" aria-hidden="true"></i>
                            <div class="small">
                                <div class="text-muted">Experience</div>
                                <div class="fw-semibold"><?= $experience ?> <?= $experience === 1 ? 'year' : 'years' ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="d-flex flex-wrap gap-1">
                        <?php if (!empty($subjects)): ?>
                            <?php foreach ($subjects as $sub): ?>
                                <span class="tc-chip"><?= e((string) ($sub['name'] ?? '')) ?></span>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span class="small text-muted">No subjects listed</span>
                        <?php endif; ?>
                    </div>
                </div>

                <p class="small text-muted mb-3">
                    <?= e($bio !== '' ? $bio : 'No bio provided yet.') ?>
                </p>

                <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 pt-3 border-top js-tutor-actions">
                    <?php if ($isVerified): ?>
                        <button type="button" class="btn btn-outline-secondary btn-sm js-unverify-tutor-btn" data-tutor-id="<?= $tid ?>">
                            <i class="bi bi-shield-x" aria-hidden="true"></i>
                            <span>Unverify</span>
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline-secondary btn-sm tc-btn-danger-outline js-reject-tutor-btn" data-tutor-id="<?= $tid ?>">
                            <i class="bi bi-x-lg" aria-hidden="true"></i>
                            <span>Reject</span>
                        </button>
                        <button type="button" class="btn btn-primary btn-sm js-approve-tutor-btn" data-tutor-id="<?= $tid ?>">
                            <i class="bi bi-patch-check" aria-hidden="true"></i>
                            <span>Approve</span>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </article>
    </div>
    <?php
};
?>
<div class="row g-4 align-items-start">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <header class="tc-page-header">
            <div class="tc-page-header-text">
                <span class="tc-eyebrow mb-1">Administrator</span>
                <h1 class="tc-page-title mb-0">Tutor verification</h1>
                <p class="tc-page-subtitle mb-0">Review tutor applications, approve or reject profiles, and manage verified instructors.</p>
            </div>
        </header>

        <ul class="nav nav-pills tc-dash-pills tc-tabs-scroll mb-3" id="adminTutorsTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="pending-tutors-tab" data-bs-toggle="tab" data-bs-target="#pending-tutors-pane" type="button" role="tab" aria-controls="pending-tutors-pane" aria-selected="true">
                    <span>Pending verification</span>
                    <span class="tc-pill-count" id="pendingTutorsBadge"><?= count($pendingTutors) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="verified-tutors-tab" data-bs-toggle="tab" data-bs-target="#verified-tutors-pane" type="button" role="tab" aria-controls="verified-tutors-pane" aria-selected="false">
                    <span>Verified tutors</span>
                    <span class="tc-pill-count" id="verifiedTutorsBadge"><?= count($verifiedTutors) ?></span>
                </button>
            </li>
        </ul>

        <div class="tab-content" id="adminTutorsTabContent">
            <!-- Pending Verification Tab -->
            <div class="tab-pane fade show active" id="pending-tutors-pane" role="tabpanel" aria-labelledby="pending-tutors-tab" tabindex="0">
                <div id="pendingTutorsEmpty" class="card tc-state-card text-center <?= empty($pendingTutors) ? '' : 'd-none' ?>">
                    <div class="card-body py-5 px-4">
                        <div class="tc-state-icon mx-auto mb-3">
                            <i class="bi bi-check-circle" aria-hidden="true"></i>
                        </div>
                        <h2 class="tc-state-title h4 mb-1">All caught up</h2>
                        <p class="small text-muted mb-0">No tutors are currently awaiting verification.</p>
                    </div>
                </div>
                <div class="row g-3 <?= empty($pendingTutors) ? 'd-none' : '' ?>" id="pendingTutorsList">
                    <?php foreach ($pendingTutors as $tutor): ?>
                        <?php $renderTutorCard($tutor, false); ?>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Verified Tutors Tab -->
            <div class="tab-pane fade" id="verified-tutors-pane" role="tabpanel" aria-labelledby="verified-tutors-tab" tabindex="0">
                <div id="verifiedTutorsEmpty" class="card tc-state-card text-center <?= empty($verifiedTutors) ? '' : 'd-none' ?>">
                    <div class="card-body py-5 px-4">
                        <div class="tc-state-icon mx-auto mb-3">
                            <i class="bi bi-person-badge" aria-hidden="true"></i>
                        </div>
                        <h2 class="tc-state-title h4 mb-1">No verified tutors yet</h2>
                        <p class="small text-muted mb-0">Approved tutor profiles will appear in this list.</p>
                    </div>
                </div>
                <div class="row g-3 <?= empty($verifiedTutors) ? 'd-none' : '' ?>" id="verifiedTutorsList">
                    <?php foreach ($verifiedTutors as $tutor): ?>
                        <?php $renderTutorCard($tutor, true); ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Approve / Unverify Confirmation Modal -->
<div class="modal fade" id="verifyTutorConfirmModal" tabindex="-1" aria-labelledby="verifyTutorConfirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="verifyTutorConfirmTitle">Confirm verification</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2" id="verifyTutorConfirmBody">Are you sure you want to update this tutor's verification status?</p>
                <p class="small text-muted mb-0" id="verifyTutorConfirmNote"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmVerifyTutorBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>

<!-- Reject Tutor Modal -->
<div class="modal fade" id="rejectTutorModal" tabindex="-1" aria-labelledby="rejectTutorModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="rejectTutorModalLabel">Reject tutor application</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Keep <strong class="text-body" id="rejectModalTutorName">Tutor</strong> unverified and send a notification explaining what to improve.
                </p>
                <div class="mb-1">
                    <label for="rejectReasonInput" class="form-label small fw-semibold">Notification message / reason (optional)</label>
                    <textarea
                        id="rejectReasonInput"
                        class="form-control"
                        rows="3"
                        maxlength="200"
                        placeholder="e.g., Please add your education details and select at least one subject."
                    ></textarea>
                    <div class="d-flex justify-content-end mt-1">
                        <span class="small text-muted" id="rejectReasonCount">0 / 200</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-accent" id="confirmRejectTutorBtn">Reject &amp; notify</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/admin-tutors.js')) ?>"></script>
