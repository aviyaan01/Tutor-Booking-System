<?php
/** @var array $user */
/** @var string $activeAdminNav */
$activeAdminNav = $activeAdminNav ?? 'users';
?>
<div class="row g-4">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <div class="mb-4">
            <span class="badge bg-dark mb-2">Administrator</span>
            <h1 class="h3 fw-bold mb-1">User Management</h1>
            <p class="text-body-secondary small mb-0">Search user accounts, filter by role or status, and suspend or reactivate accounts.</p>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-header bg-transparent py-3">
                <form id="adminUsersFilterForm" class="row g-2 align-items-center" onsubmit="return false;">
                    <div class="col-12 col-md-5">
                        <label for="adminUsersSearch" class="visually-hidden">Search by name or email</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input
                                type="search"
                                id="adminUsersSearch"
                                class="form-control"
                                placeholder="Search by name or email..."
                                autocomplete="off"
                            >
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="adminUsersRoleFilter" class="visually-hidden">Filter by role</label>
                        <select id="adminUsersRoleFilter" class="form-select form-select-sm" aria-label="Filter by role">
                            <option value="">All Roles</option>
                            <option value="student">Student</option>
                            <option value="tutor">Tutor</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="adminUsersStatusFilter" class="visually-hidden">Filter by status</label>
                        <select id="adminUsersStatusFilter" class="form-select form-select-sm" aria-label="Filter by status">
                            <option value="">All Statuses</option>
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-2 d-grid">
                        <button type="button" id="adminUsersClearBtn" class="btn btn-outline-secondary btn-sm">Clear</button>
                    </div>
                </form>
                <div class="small text-body-secondary mt-2" id="adminUsersCountText">Loading users...</div>
            </div>

            <div class="card-body">
                <div id="adminUsersContent" aria-live="polite"></div>

                <nav aria-label="Users pagination" id="adminUsersPaginationNav" class="mt-3 d-none">
                    <ul class="pagination pagination-sm justify-content-center mb-0" id="adminUsersPaginationList"></ul>
                </nav>
            </div>
        </div>
    </section>
</div>

<!-- Suspend / Reactivate Confirm Modal -->
<div class="modal fade" id="userStatusConfirmModal" tabindex="-1" aria-labelledby="userStatusConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="userStatusConfirmModalLabel">Confirm Action</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2" id="userStatusConfirmBody">Are you sure?</p>
                <p class="small text-body-secondary mb-0" id="userStatusConfirmNote"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger btn-sm" id="confirmUserStatusBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/admin-users.js')) ?>"></script>
