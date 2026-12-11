<?php
/**
 * Admin Course Moderation Page (GET /admin/courses).
 * Tabs: Pending / Published / Rejected, search by title or tutor, pagination, empty states,
 * and Review modal with embedded /video/{id} lesson playback + Approve / Reject / Unpublish actions.
 */

$activeAdminNav = $activeAdminNav ?? 'courses';
?>

<div class="row g-4 align-items-start">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9" id="adminCoursesRoot">
        <header class="tc-page-header">
            <div class="tc-page-header-text">
                <span class="tc-eyebrow mb-1">Administrator</span>
                <h1 class="tc-page-title mb-0">Course moderation</h1>
                <p class="tc-page-subtitle mb-0">Review tutor-submitted video courses, watch lessons, and approve or reject submissions.</p>
            </div>
        </header>

        <!-- Status tabs + Search bar -->
        <div class="d-flex flex-column flex-md-row align-items-stretch align-items-md-center justify-content-between gap-3 mb-3">
            <ul class="nav nav-pills tc-dash-pills tc-tabs-scroll" id="adminCourseTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link active" data-status-tab="pending" role="tab" aria-selected="true">
                        <span>Pending</span>
                        <span class="tc-pill-count" id="tabCountPending">0</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link" data-status-tab="published" role="tab" aria-selected="false">
                        <span>Published</span>
                        <span class="tc-pill-count" id="tabCountPublished">0</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link" data-status-tab="rejected" role="tab" aria-selected="false">
                        <span>Rejected</span>
                        <span class="tc-pill-count" id="tabCountRejected">0</span>
                    </button>
                </li>
            </ul>

            <div class="input-group tc-input-group" style="max-width: 300px;">
                <span class="input-group-text tc-input-icon" aria-hidden="true">
                    <i class="bi bi-search"></i>
                </span>
                <input
                    type="search"
                    id="adminCourseSearch"
                    class="form-control"
                    maxlength="100"
                    placeholder="Search title or tutor..."
                    aria-label="Search courses by title or tutor"
                >
            </div>
        </div>

        <!-- Table Card -->
        <div class="card tc-card overflow-hidden">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 tc-table" id="adminCoursesTable">
                    <thead>
                        <tr>
                            <th scope="col">Course</th>
                            <th scope="col">Tutor</th>
                            <th scope="col">Price</th>
                            <th scope="col">Lessons</th>
                            <th scope="col">Submitted</th>
                            <th scope="col" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="adminCoursesTbody">
                        <!-- Skeleton rows populated by JS -->
                    </tbody>
                </table>
            </div>

            <!-- Designed empty state -->
            <div id="adminCoursesEmpty" class="tc-empty-state text-center py-5 px-4 d-none">
                <div class="tc-empty-icon mx-auto mb-3" aria-hidden="true">
                    <i class="bi bi-collection-play"></i>
                </div>
                <h2 class="h5 tc-serif-title mb-1" id="adminCoursesEmptyTitle">No pending courses</h2>
                <p class="small text-body-secondary mb-0" id="adminCoursesEmptyText">
                    All submitted courses have been reviewed.
                </p>
            </div>
        </div>

        <!-- Pagination -->
        <nav id="adminCoursesPaginationNav" class="mt-4 d-none" aria-label="Courses pagination">
            <ul id="adminCoursesPagination" class="pagination tc-pagination justify-content-center mb-0"></ul>
        </nav>
    </section>
</div>

<!-- Course Review Modal -->
<div class="modal fade" id="adminCourseReviewModal" tabindex="-1" aria-labelledby="adminCourseReviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content tc-modal">
            <div class="modal-header">
                <div class="min-w-0">
                    <span id="reviewStatusBadge" class="tc-badge tc-badge-pending me-2">Pending</span>
                    <h2 class="modal-title h5 tc-serif-title d-inline align-middle" id="adminCourseReviewModalLabel">Review course</h2>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div id="reviewModalLoading" class="text-center py-5">
                    <div class="spinner-border text-primary mb-2" role="status" aria-hidden="true"></div>
                    <div class="small text-body-secondary">Loading course details &amp; lessons...</div>
                </div>

                <div id="reviewModalContent" class="d-none">
                    <!-- Metadata strip -->
                    <div class="d-flex flex-wrap align-items-center gap-3 small text-body-secondary mb-3">
                        <span><i class="bi bi-person-circle me-1" aria-hidden="true"></i><strong id="reviewTutorName"></strong></span>
                        <span><i class="bi bi-tag me-1" aria-hidden="true"></i><span id="reviewPrice"></span></span>
                        <span id="reviewSubjectWrap"><i class="bi bi-book me-1" aria-hidden="true"></i><span id="reviewSubject"></span></span>
                    </div>

                    <!-- Previous rejection reason (when viewing a rejected course) -->
                    <div id="reviewRejectReasonBox" class="alert tc-alert tc-alert-danger py-2 px-3 small mb-3 d-none">
                        <i class="bi bi-x-circle-fill tc-alert-icon" aria-hidden="true"></i>
                        <div class="tc-alert-body">
                            <strong>Rejection reason:</strong> <span id="reviewRejectReasonText"></span>
                        </div>
                    </div>

                    <!-- Description -->
                    <div class="mb-4">
                        <h3 class="h6 fw-bold mb-1">Description</h3>
                        <p id="reviewDescription" class="small text-body-secondary mb-0"></p>
                    </div>

                    <!-- Embedded Lesson Player (shown when admin clicks a lesson) -->
                    <div id="reviewPlayerWrap" class="mb-4 d-none">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="small fw-semibold">
                                <i class="bi bi-play-circle-fill text-primary me-1" aria-hidden="true"></i>
                                Playing: <span id="reviewPlayingTitle"></span>
                            </span>
                        </div>
                        <div class="ratio ratio-16x9 rounded-3 overflow-hidden bg-black">
                            <video id="adminReviewVideo" controls playsinline preload="metadata" class="w-100 h-100">
                                Your browser does not support HTML5 video playback.
                            </video>
                        </div>
                    </div>

                    <!-- Lesson List -->
                    <div class="mb-3">
                        <h3 class="h6 fw-bold mb-2">Lessons (<span id="reviewLessonCount">0</span>)</h3>
                        <div id="reviewLessonsList" class="list-group list-group-flush"></div>
                    </div>

                    <!-- Inline Reject Reason Form (shown when admin clicks Reject) -->
                    <div id="rejectReasonFormWrap" class="tc-video-meta-box rounded-3 p-3 mt-3 d-none">
                        <label for="rejectReasonInput" class="form-label small fw-semibold">
                            Rejection reason <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <textarea
                            id="rejectReasonInput"
                            rows="3"
                            minlength="5"
                            maxlength="255"
                            class="form-control form-control-sm"
                            placeholder="Explain clearly what needs to be fixed (5–255 characters)..."
                        ></textarea>
                        <div class="d-flex justify-content-between align-items-center mt-1">
                            <div id="rejectReasonError" class="invalid-feedback d-block m-0 d-none">
                                Reason must be between 5 and 255 characters.
                            </div>
                            <span id="rejectReasonCount" class="small text-body-secondary ms-auto">0 / 255</span>
                        </div>
                        <div class="d-flex justify-content-end gap-2 mt-2">
                            <button type="button" id="cancelRejectReasonBtn" class="btn btn-sm btn-outline-secondary">Cancel</button>
                            <button type="button" id="confirmRejectCourseBtn" class="btn btn-sm btn-danger">
                                <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Confirm rejection
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer justify-content-between">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" id="modalRejectBtn" class="btn btn-outline-danger d-none">
                        <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Reject
                    </button>
                    <button type="button" id="modalApproveBtn" class="btn btn-primary d-none">
                        <i class="bi bi-check-circle me-1" aria-hidden="true"></i>Approve &amp; publish
                    </button>
                    <button type="button" id="modalUnpublishBtn" class="btn btn-outline-warning d-none">
                        <i class="bi bi-eye-slash me-1" aria-hidden="true"></i>Unpublish
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/admin-courses.js')) ?>" defer></script>
