<?php
/** @var array $user */
/** @var string $activeAdminNav */
/** @var array<int, array<string, mixed>> $pendingTutors */
/** @var array<int, array<string, mixed>> $verifiedTutors */

$activeAdminNav = $activeAdminNav ?? 'tutors';
$pendingTutors = $pendingTutors ?? [];
$verifiedTutors = $verifiedTutors ?? [];

$renderTutorCard = static function (array $tutor, bool $isVerified): void {
    $tid = (int) ($tutor['user_id'] ?? 0);
    $name = (string) ($tutor['name'] ?? 'Tutor');
    $email = (string) ($tutor['email'] ?? '');
    $bio = trim((string) ($tutor['bio'] ?? ''));
    $education = trim((string) ($tutor['education'] ?? ''));
    $experience = (int) ($tutor['experience_years'] ?? 0);
    $rate = (float) ($tutor['hourly_rate'] ?? 0);
    $mode = ucfirst((string) ($tutor['mode'] ?? 'online'));
    $subjects = is_array($tutor['subjects'] ?? null) ? $tutor['subjects'] : [];
    ?>
    <div class="col-12" data-tutor-card="<?= $tid ?>" data-tutor-name="<?= e($name) ?>">
        <div class="card border shadow-sm">
            <div class="card-body">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-2 mb-3">
                    <div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <h2 class="h5 fw-bold mb-0"><?= e($name) ?></h2>
                            <?php if ($isVerified): ?>
                                <span class="badge bg-success js-tutor-status-badge">Verified</span>
                            <?php else: ?>
                                <span class="badge bg-warning text-dark js-tutor-status-badge">Pending Verification</span>
                            <?php endif; ?>
                            <span class="badge bg-info-subtle text-info-emphasis"><?= e($mode) ?></span>
                        </div>
                        <div class="small text-body-secondary mt-1">
                            <i class="bi bi-envelope me-1"></i><?= e($email) ?>
                        </div>
                    </div>
                    <div class="text-md-end">
                        <div class="h5 fw-bold text-primary mb-0">&#2547;<?= e(number_format($rate, 2)) ?><span class="small fw-normal text-body-secondary">/hr</span></div>
                    </div>
                </div>

                <div class="row g-2 small mb-3">
                    <div class="col-12 col-md-6">
                        <span class="text-body-secondary fw-medium"><i class="bi bi-mortarboard me-1"></i>Education:</span>
                        <span><?= e($education !== '' ? $education : 'Not specified') ?></span>
                    </div>
                    <div class="col-12 col-md-6">
                        <span class="text-body-secondary fw-medium"><i class="bi bi-briefcase me-1"></i>Experience:</span>
                        <span><?= $experience ?> <?= $experience === 1 ? 'year' : 'years' ?></span>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="small text-body-secondary fw-medium mb-1">Subjects:</div>
                    <div class="d-flex flex-wrap gap-1">
                        <?php if (!empty($subjects)): ?>
                            <?php foreach ($subjects as $sub): ?>
                                <span class="badge text-bg-secondary"><?= e((string) ($sub['name'] ?? '')) ?></span>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span class="small text-body-secondary">No subjects listed</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="small text-body-secondary fw-medium mb-1">Bio:</div>
                    <p class="small mb-0 text-body"><?= e($bio !== '' ? $bio : 'No bio provided yet.') ?></p>
                </div>

                <div class="d-flex justify-content-end align-items-center gap-2 pt-2 border-top js-tutor-actions">
                    <?php if ($isVerified): ?>
                        <button type="button" class="btn btn-outline-warning btn-sm js-unverify-tutor-btn" data-tutor-id="<?= $tid ?>">
                            <i class="bi bi-shield-x me-1"></i>Unverify
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline-danger btn-sm js-reject-tutor-btn" data-tutor-id="<?= $tid ?>">
                            <i class="bi bi-x-lg me-1"></i>Reject
                        </button>
                        <button type="button" class="btn btn-success btn-sm js-approve-tutor-btn" data-tutor-id="<?= $tid ?>">
                            <i class="bi bi-patch-check me-1"></i>Approve
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php
};
?>
<div class="row g-4">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <div class="mb-4">
            <span class="badge bg-dark mb-2">Administrator</span>
            <h1 class="h3 fw-bold mb-1">Tutor Verification</h1>
            <p class="text-body-secondary small mb-0">Review tutor profiles, approve or reject pending applications, and manage verified tutors.</p>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-header bg-transparent pt-3 pb-0">
                <ul class="nav nav-tabs card-header-tabs tc-tabs-scroll" id="adminTutorsTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="pending-tutors-tab" data-bs-toggle="tab" data-bs-target="#pending-tutors-pane" type="button" role="tab" aria-controls="pending-tutors-pane" aria-selected="true">
                            Pending Verification
                            <span class="badge bg-warning text-dark ms-1" id="pendingTutorsBadge"><?= count($pendingTutors) ?></span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="verified-tutors-tab" data-bs-toggle="tab" data-bs-target="#verified-tutors-pane" type="button" role="tab" aria-controls="verified-tutors-pane" aria-selected="false">
                            Verified Tutors
                            <span class="badge bg-success ms-1" id="verifiedTutorsBadge"><?= count($verifiedTutors) ?></span>
                        </button>
                    </li>
                </ul>
            </div>

            <div class="card-body">
                <div class="tab-content" id="adminTutorsTabContent">
                    <!-- Pending Verification Tab -->
                    <div class="tab-pane fade show active" id="pending-tutors-pane" role="tabpanel" aria-labelledby="pending-tutors-tab" tabindex="0">
                        <div id="pendingTutorsEmpty" class="text-center py-5 text-body-secondary <?= empty($pendingTutors) ? '' : 'd-none' ?>">
                            <i class="bi bi-check-circle fs-1 d-block mb-2 text-success" aria-hidden="true"></i>
                            <p class="fw-medium mb-0">All caught up! No tutors pending verification.</p>
                        </div>
                        <div class="row g-3 <?= empty($pendingTutors) ? 'd-none' : '' ?>" id="pendingTutorsList">
                            <?php foreach ($pendingTutors as $tutor): ?>
                                <?php $renderTutorCard($tutor, false); ?>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Verified Tutors Tab -->
                    <div class="tab-pane fade" id="verified-tutors-pane" role="tabpanel" aria-labelledby="verified-tutors-tab" tabindex="0">
                        <div id="verifiedTutorsEmpty" class="text-center py-5 text-body-secondary <?= empty($verifiedTutors) ? '' : 'd-none' ?>">
                            <i class="bi bi-person-badge fs-1 d-block mb-2 text-body-tertiary" aria-hidden="true"></i>
                            <p class="fw-medium mb-0">No verified tutors yet.</p>
                        </div>
                        <div class="row g-3 <?= empty($verifiedTutors) ? 'd-none' : '' ?>" id="verifiedTutorsList">
                            <?php foreach ($verifiedTutors as $tutor): ?>
                                <?php $renderTutorCard($tutor, true); ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Reject Tutor Modal -->
<div class="modal fade" id="rejectTutorModal" tabindex="-1" aria-labelledby="rejectTutorModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="rejectTutorModalLabel">Reject Tutor Application</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small mb-3">
                    Keep <strong id="rejectModalTutorName">Tutor</strong> unverified and send them a notification explaining what to improve.
                </p>
                <div class="mb-1">
                    <label for="rejectReasonInput" class="form-label small fw-medium">Notification message / reason (optional)</label>
                    <textarea
                        id="rejectReasonInput"
                        class="form-control"
                        rows="3"
                        maxlength="200"
                        placeholder="e.g., Please add your education details and select at least one subject."
                    ></textarea>
                    <div class="d-flex justify-content-end mt-1">
                        <span class="small text-body-secondary" id="rejectReasonCount">0 / 200</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger btn-sm" id="confirmRejectTutorBtn">Reject &amp; Notify</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/admin-tutors.js')) ?>"></script>
