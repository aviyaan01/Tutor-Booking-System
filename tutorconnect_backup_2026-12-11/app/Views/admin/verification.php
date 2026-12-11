<?php
/**
 * Admin Verification Queue (GET /admin/verification).
 * Tabs: Pending / Verified / Rejected / Expired, search by name/email/institution,
 * 10-per-page pagination, designed empty states, and Review Modal with secure document viewer.
 */

$activeAdminNav = $activeAdminNav ?? 'verification';
?>
<div class="row g-4 align-items-start">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <header class="tc-page-header">
            <div class="tc-page-header-text">
                <span class="tc-eyebrow mb-1">Administrator</span>
                <h1 class="tc-page-title mb-0">Tutor verification queue</h1>
                <p class="tc-page-subtitle mb-0">Review tutor identity proofs, inspect duplicate ID warnings, and approve, reject, or revoke accounts.</p>
            </div>
            <div class="tc-page-actions">
                <a href="<?= e(url('admin/audit-log')) ?>" class="btn btn-outline-secondary">
                    <i class="bi bi-journal-text me-1" aria-hidden="true"></i>Audit log
                </a>
            </div>
        </header>

        <!-- Tabs + Search Bar -->
        <div class="card tc-card mb-4">
            <div class="card-body p-3 p-md-4">
                <div class="d-flex flex-column flex-md-row align-items-stretch align-items-md-center justify-content-between gap-3">
                    <ul class="nav nav-pills tc-dash-pills tc-tabs-scroll mb-0" id="verifyQueueTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link active" data-queue-status="pending" role="tab" aria-selected="true">
                                <span>Pending</span>
                                <span class="tc-pill-count" id="tabCountPending">0</span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link" data-queue-status="unverified" role="tab" aria-selected="false">
                                <span>Unverified</span>
                                <span class="tc-pill-count" id="tabCountUnverified">0</span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link" data-queue-status="verified" role="tab" aria-selected="false">
                                <span>Verified</span>
                                <span class="tc-pill-count" id="tabCountVerified">0</span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link" data-queue-status="rejected" role="tab" aria-selected="false">
                                <span>Rejected</span>
                                <span class="tc-pill-count" id="tabCountRejected">0</span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link" data-queue-status="expired" role="tab" aria-selected="false">
                                <span>Expired</span>
                                <span class="tc-pill-count" id="tabCountExpired">0</span>
                            </button>
                        </li>
                    </ul>

                    <div class="input-group tc-input-group" style="max-width: 300px;">
                        <span class="input-group-text tc-input-icon" aria-hidden="true"><i class="bi bi-search"></i></span>
                        <label for="verifyQueueSearch" class="visually-hidden">Search tutors by name, email, or institution</label>
                        <input
                            type="search"
                            id="verifyQueueSearch"
                            class="form-control"
                            placeholder="Name, email, institution..."
                            autocomplete="off"
                        >
                    </div>
                </div>
            </div>
        </div>

        <!-- Queue Table / Rows Container -->
        <div class="card tc-card">
            <div class="card-body p-0">
                <div id="verifyQueueLoading" class="p-4 text-center text-body-secondary small">
                    <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                    Loading verification queue...
                </div>

                <div id="verifyQueueEmpty" class="tc-empty-state p-5 text-center d-none">
                    <div class="tc-state-icon mx-auto mb-3">
                        <i class="bi bi-patch-check" aria-hidden="true"></i>
                    </div>
                    <h2 id="verifyEmptyTitle" class="tc-section-serif h5 mb-1">No pending verifications</h2>
                    <p id="verifyEmptyDesc" class="small text-body-secondary mb-0">
                        You are all caught up! New tutor submissions will appear here for review.
                    </p>
                </div>

                <div id="verifyQueueTableWrap" class="table-responsive d-none">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col" class="ps-4">Tutor</th>
                                <th scope="col">Type</th>
                                <th scope="col">Institution</th>
                                <th scope="col">Path</th>
                                <th scope="col">Submitted</th>
                                <th scope="col" class="text-end pe-4">Action</th>
                            </tr>
                        </thead>
                        <tbody id="verifyQueueTbody"></tbody>
                    </table>
                </div>
            </div>

            <!-- Pagination Footer -->
            <div id="verifyQueuePaginationWrap" class="card-footer bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2 px-4 py-3 d-none">
                <div id="verifyQueuePageMeta" class="small text-body-secondary"></div>
                <nav aria-label="Verification queue pagination">
                    <ul id="verifyQueuePagination" class="pagination pagination-sm mb-0"></ul>
                </nav>
            </div>
        </div>
    </section>
</div>

<!-- Review Modal -->
<div class="modal fade" id="adminVerifyReviewModal" tabindex="-1" aria-labelledby="adminVerifyReviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content tc-modal">
            <div class="modal-header">
                <div>
                    <span class="tc-eyebrow mb-1">Verification review</span>
                    <h2 class="modal-title h5 tc-serif-title mb-0" id="adminVerifyReviewModalLabel">Review tutor</h2>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-4">
                <div id="reviewModalLoading" class="text-center py-5 text-body-secondary">
                    <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                    Loading tutor details...
                </div>

                <div id="reviewModalError" class="alert tc-alert tc-alert-danger d-none" role="alert"></div>

                <div id="reviewModalContent" class="d-none">
                    <!-- Red Duplicate ID Hash Warning -->
                    <div id="reviewDuplicateAlert" class="alert tc-alert tc-alert-danger mb-4 d-none" role="alert">
                        <i class="bi bi-exclamation-octagon-fill tc-alert-icon" aria-hidden="true"></i>
                        <div class="tc-alert-body">
                            <strong>Duplicate ID number detected!</strong>
                            <div id="reviewDuplicateList" class="small mt-1"></div>
                        </div>
                    </div>

                    <div class="row g-4">
                        <!-- Left Column: Profile Summary & Badges -->
                        <div class="col-12 col-lg-5">
                            <div class="card tc-card p-3 mb-3">
                                <div class="d-flex align-items-center gap-3 mb-3">
                                    <div id="reviewAvatarWrap"></div>
                                    <div class="min-w-0">
                                        <h3 id="reviewTutorName" class="h5 mb-0 text-truncate"></h3>
                                        <div id="reviewTutorEmail" class="small text-body-secondary text-truncate"></div>
                                        <div id="reviewTutorPhone" class="small text-body-secondary"></div>
                                    </div>
                                </div>

                                <div id="reviewBadgesWrap" class="d-flex flex-wrap gap-1 mb-3"></div>

                                <dl class="row small mb-0 g-2">
                                    <dt class="col-5 text-body-secondary">Status</dt>
                                    <dd class="col-7 mb-0 fw-semibold" id="reviewStatusText"></dd>

                                    <dt class="col-5 text-body-secondary">Tutor type</dt>
                                    <dd class="col-7 mb-0" id="reviewTypeText"></dd>

                                    <dt class="col-5 text-body-secondary">Institution</dt>
                                    <dd class="col-7 mb-0" id="reviewInstText"></dd>

                                    <dt class="col-5 text-body-secondary">Inst. email</dt>
                                    <dd class="col-7 mb-0 text-break" id="reviewInstEmailText"></dd>

                                    <dt class="col-5 text-body-secondary">Student valid</dt>
                                    <dd class="col-7 mb-0" id="reviewStudentValidText"></dd>

                                    <dt class="col-5 text-body-secondary">18+ confirmed</dt>
                                    <dd class="col-7 mb-0" id="reviewAdultText"></dd>

                                    <dt class="col-5 text-body-secondary">Rate &amp; mode</dt>
                                    <dd class="col-7 mb-0" id="reviewRateModeText"></dd>

                                    <dt class="col-5 text-body-secondary">Subjects</dt>
                                    <dd class="col-7 mb-0" id="reviewSubjectsText"></dd>
                                </dl>

                                <hr class="my-3">
                                <div class="small">
                                    <div class="text-body-secondary fw-semibold mb-1">Bio</div>
                                    <p id="reviewBioText" class="mb-0"></p>
                                </div>
                            </div>

                            <!-- Moderation Action Box -->
                            <div class="card tc-card p-3" id="reviewActionCard">
                                <h3 class="h6 fw-semibold mb-2">Moderation decision</h3>

                                <!-- Pending actions: Approve or Reject -->
                                <div id="reviewPendingActions" class="d-none">
                                    <div class="d-grid mb-3">
                                        <button type="button" id="reviewApproveBtn" class="btn btn-success">
                                            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>Approve verification
                                        </button>
                                    </div>

                                    <label for="reviewRejectReason" class="form-label small fw-semibold">
                                        Reject reason <span class="text-body-secondary fw-normal">(5–255 characters)</span>
                                    </label>
                                    <textarea
                                        id="reviewRejectReason"
                                        class="form-control form-control-sm mb-2"
                                        rows="2"
                                        minlength="5"
                                        maxlength="255"
                                        placeholder="Explain clearly what needs to be fixed..."
                                    ></textarea>
                                    <div id="reviewRejectError" class="small text-danger mb-2 d-none" role="alert"></div>
                                    <button type="button" id="reviewRejectBtn" class="btn btn-outline-danger btn-sm w-100">
                                        <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Reject verification
                                    </button>
                                </div>

                                <!-- Verified action: Revoke -->
                                <div id="reviewVerifiedActions" class="d-none">
                                    <p class="small text-body-secondary mb-2">
                                        Revoking a verified tutor moves them to <strong>Rejected</strong> and hides them from public search immediately.
                                    </p>
                                    <label for="reviewRevokeReason" class="form-label small fw-semibold">
                                        Revocation reason <span class="text-body-secondary fw-normal">(5–255 characters)</span>
                                    </label>
                                    <textarea
                                        id="reviewRevokeReason"
                                        class="form-control form-control-sm mb-2"
                                        rows="2"
                                        minlength="5"
                                        maxlength="255"
                                        placeholder="State the policy or abuse reason..."
                                    ></textarea>
                                    <div id="reviewRevokeError" class="small text-danger mb-2 d-none" role="alert"></div>
                                    <button type="button" id="reviewRevokeBtn" class="btn btn-danger btn-sm w-100">
                                        <i class="bi bi-shield-x me-1" aria-hidden="true"></i>Revoke verification
                                    </button>
                                </div>

                                <div id="reviewNoActionsNote" class="small text-body-secondary d-none">
                                    No moderation actions available for this status. Waiting for the tutor to resubmit.
                                </div>
                            </div>
                        </div>

                        <!-- Right Column: Uploaded Documents & Secure Viewer -->
                        <div class="col-12 col-lg-7">
                            <h3 class="h6 fw-semibold mb-2">Uploaded identity documents</h3>
                            <div id="reviewDocsList" class="vstack gap-2 mb-3"></div>

                            <div id="reviewDocViewerBox" class="card tc-card p-3 d-none">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                    <span id="reviewDocViewerTitle" class="small fw-semibold">Document preview</span>
                                    <a id="reviewDocViewerOpenLink" href="#" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Open in new tab
                                    </a>
                                </div>
                                <div id="reviewDocViewerBody" class="text-center bg-body-tertiary rounded p-2"></div>
                                <div class="small text-body-secondary mt-2">
                                    <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>
                                    Streamed via admin-only route. Every document view is recorded in the audit log.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/admin-verification.js')) ?>" defer></script>
