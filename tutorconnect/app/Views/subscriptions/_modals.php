<?php
/**
 * Shared Reschedule & Cancel Subscription Modals for /student/subscriptions and /tutor/subscriptions.
 */
?>
<!-- Reschedule Single Class Modal -->
<div class="modal fade" id="subRescheduleModal" tabindex="-1" aria-labelledby="subRescheduleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="subRescheduleModalLabel">Reschedule class</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="subRescheduleForm" novalidate>
                <div class="modal-body">
                    <p class="small text-muted mb-3" id="subRescheduleContext">
                        Pick a new date inside the subscription period and choose an open start time (GMT+6).
                    </p>
                    <div id="subRescheduleError" class="alert alert-danger py-2 px-3 small mb-3 d-none" role="alert" aria-live="polite"></div>

                    <div class="mb-3">
                        <label for="rescheduleDateInput" class="form-label small fw-semibold">New date (GMT+6)</label>
                        <input type="date" id="rescheduleDateInput" class="form-control tc-touch-input" required>
                        <div class="form-text" id="reschedulePeriodHint">Must be within the subscription period.</div>
                    </div>

                    <div class="mb-2">
                        <label for="rescheduleTimeSelect" class="form-label small fw-semibold">Open start time (GMT+6)</label>
                        <select id="rescheduleTimeSelect" class="form-select tc-touch-input" required disabled>
                            <option value="">Pick a date first…</option>
                        </select>
                        <div class="form-text" id="rescheduleTimesStatus"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" id="subRescheduleSubmitBtn" class="btn btn-primary tc-touch-btn" disabled>Confirm reschedule</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Cancel Whole Subscription Modal -->
<div class="modal fade" id="subCancelModal" tabindex="-1" aria-labelledby="subCancelModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="subCancelModalLabel">Cancel monthly subscription</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="subCancelForm" novalidate>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        All remaining uncompleted classes will be cancelled and their time slots reopened.
                    </p>
                    <div class="tc-video-meta-box rounded-3 p-3 mb-3 small">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-body-secondary">Remaining classes</span>
                            <strong id="cancelRemainingClasses">0</strong>
                        </div>
                        <div class="d-flex justify-content-between align-items-baseline">
                            <span class="text-body-secondary">Simulated refund (display only)</span>
                            <strong class="fs-5 tc-currency" id="cancelSimulatedRefund">৳0</strong>
                        </div>
                        <div class="text-muted mt-1" style="font-size: 0.75rem;">
                            Formula: (plan price / total classes) &times; remaining classes. No real refund is processed.
                        </div>
                    </div>

                    <div id="subCancelError" class="alert alert-danger py-2 px-3 small mb-3 d-none" role="alert" aria-live="polite"></div>

                    <div class="mb-2">
                        <label for="cancelReasonInput" class="form-label small fw-semibold">
                            Cancellation reason <span class="text-danger">*</span>
                        </label>
                        <textarea
                            id="cancelReasonInput"
                            class="form-control"
                            rows="3"
                            minlength="5"
                            maxlength="255"
                            placeholder="Briefly explain why you are cancelling this monthly plan…"
                            required
                        ></textarea>
                        <div class="form-text">Required (5–255 characters).</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep plan</button>
                    <button type="submit" id="subCancelSubmitBtn" class="btn btn-accent tc-touch-btn">Cancel subscription</button>
                </div>
            </form>
        </div>
    </div>
</div>


<!-- Review Completed Subscription Modal -->
<div class="modal fade" id="subReviewModal" tabindex="-1" aria-labelledby="subReviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="subReviewModalLabel">Review your tutor</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="subReviewForm" novalidate>
                <div class="modal-body">
                    <p class="small text-muted mb-3" id="subReviewContext">Share your experience with this completed monthly plan.</p>
                    <div id="subReviewError" class="alert alert-danger py-2 px-3 small mb-3 d-none" role="alert" aria-live="polite"></div>

                    <div class="mb-3">
                        <label for="subReviewRating" class="form-label small fw-semibold">Rating (1–5 stars)</label>
                        <select id="subReviewRating" class="form-select tc-touch-input" required>
                            <option value="5">5 — Excellent</option>
                            <option value="4">4 — Very good</option>
                            <option value="3">3 — Good</option>
                            <option value="2">2 — Fair</option>
                            <option value="1">1 — Needs improvement</option>
                        </select>
                    </div>

                    <div class="mb-2">
                        <label for="subReviewComment" class="form-label small fw-semibold">Comment (optional)</label>
                        <textarea id="subReviewComment" class="form-control" rows="3" maxlength="500" placeholder="How were the monthly classes?"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" id="subReviewSubmitBtn" class="btn btn-primary tc-touch-btn">Submit review</button>
                </div>
            </form>
        </div>
    </div>
</div>
