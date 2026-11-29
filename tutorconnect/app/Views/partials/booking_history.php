<?php
/** @var array $user */
$historyRole = (string) ($user['role'] ?? 'student');
?>
<div class="card shadow-sm border-0 mt-4" id="bookingHistorySection" data-history-role="<?= e($historyRole) ?>">
    <div class="card-header bg-transparent py-3 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
        <div>
            <h2 class="h5 fw-bold mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Booking History</h2>
            <div class="small text-body-secondary" id="historyCountText">Loading booking history...</div>
        </div>
        <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center gap-2">
            <label for="historyStatusFilter" class="small text-body-secondary mb-0 text-nowrap">Filter:</label>
            <select id="historyStatusFilter" class="form-select form-select-sm" style="min-width: 160px;" aria-label="Filter booking history by status">
                <option value="">All Statuses</option>
                <option value="pending">Pending</option>
                <option value="confirmed">Confirmed</option>
                <option value="completed">Completed</option>
                <option value="rejected">Rejected</option>
                <option value="cancelled">Cancelled</option>
            </select>
        </div>
    </div>
    <div class="card-body">
        <div id="historyContent" aria-live="polite"></div>
        <nav aria-label="Booking history pagination" id="historyPaginationNav" class="mt-3 d-none">
            <ul class="pagination pagination-sm justify-content-center mb-0" id="historyPaginationList"></ul>
        </nav>
    </div>
</div>

<script src="<?= e(url('assets/js/history.js')) ?>"></script>
