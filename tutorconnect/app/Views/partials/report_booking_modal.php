<?php
/**
 * Shared Booking Safety / Issue Report Modal.
 * Included on student and tutor dashboards; handled by public/assets/js/booking-report.js.
 */
?>
<div class="modal fade" id="reportBookingModal" tabindex="-1" aria-labelledby="reportBookingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content tc-modal">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="reportBookingModalLabel">Report booking</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="reportBookingForm" novalidate>
                <div class="modal-body">
                    <p class="small text-body-secondary mb-3">
                        Report a safety concern, no-show, or policy issue for booking <strong id="reportBookingLabel">#</strong>. Administrators will be notified immediately.
                    </p>
                    <div id="reportBookingError" class="alert tc-alert tc-alert-danger small d-none mb-3" role="alert"></div>

                    <div class="mb-3">
                        <label for="reportReasonSelect" class="form-label small fw-semibold">Reason <span class="text-danger">*</span></label>
                        <select id="reportReasonSelect" class="form-select" required>
                            <option value="">Select a reason...</option>
                            <option value="Safety concern">Safety concern</option>
                            <option value="No-show">No-show</option>
                            <option value="Inappropriate behavior">Inappropriate behavior</option>
                            <option value="Misleading profile or identity">Misleading profile or identity</option>
                            <option value="Other issue">Other issue</option>
                        </select>
                    </div>

                    <div class="mb-0">
                        <label for="reportDetailsInput" class="form-label small fw-semibold">
                            Details <span class="text-body-secondary fw-normal">(optional, up to 1000 characters)</span>
                        </label>
                        <textarea
                            id="reportDetailsInput"
                            class="form-control"
                            rows="3"
                            maxlength="1000"
                            placeholder="Share any helpful context for administrators..."
                        ></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="submitReportBookingBtn" class="btn btn-danger">
                        <i class="bi bi-flag me-1" aria-hidden="true"></i>Submit report
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
