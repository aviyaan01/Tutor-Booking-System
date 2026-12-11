<?php
/** @var array $user */
$historyRole = (string) ($user['role'] ?? 'student');
?>
<section class="card mt-4 tc-history-card" id="bookingHistorySection" data-history-role="<?= e($historyRole) ?>" aria-labelledby="bookingHistoryHeading">
    <div class="card-body p-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-end gap-3 mb-3">
            <div>
                <span class="tc-eyebrow mb-1">Complete record</span>
                <h2 id="bookingHistoryHeading" class="tc-section-serif h4 mb-1">Booking history</h2>
                <div class="small text-muted" id="historyCountText">Loading booking history...</div>
            </div>

            <!-- Status filter as pill buttons (synced with #historyStatusFilter) -->
            <div class="tc-history-pills tc-tabs-scroll" id="historyStatusPills" role="group" aria-label="Filter booking history by status">
                <button type="button" class="tc-history-pill active" data-status="" aria-pressed="true">All</button>
                <button type="button" class="tc-history-pill" data-status="pending" aria-pressed="false">Pending</button>
                <button type="button" class="tc-history-pill" data-status="confirmed" aria-pressed="false">Confirmed</button>
                <button type="button" class="tc-history-pill" data-status="completed" aria-pressed="false">Completed</button>
                <button type="button" class="tc-history-pill" data-status="rejected" aria-pressed="false">Rejected</button>
                <button type="button" class="tc-history-pill" data-status="cancelled" aria-pressed="false">Cancelled</button>
            </div>
            <select id="historyStatusFilter" class="visually-hidden" aria-label="Filter booking history by status" tabindex="-1">
                <option value="">All Statuses</option>
                <option value="pending">Pending</option>
                <option value="confirmed">Confirmed</option>
                <option value="completed">Completed</option>
                <option value="rejected">Rejected</option>
                <option value="cancelled">Cancelled</option>
            </select>
        </div>

        <div id="historyContent" aria-live="polite"></div>

        <nav aria-label="Booking history pagination" id="historyPaginationNav" class="mt-4 d-none">
            <ul class="pagination justify-content-center mb-0 tc-pagination" id="historyPaginationList"></ul>
        </nav>
    </div>
</section>

<script src="<?= e(url('assets/js/history.js')) ?>"></script>
