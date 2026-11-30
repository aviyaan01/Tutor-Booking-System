<?php
/** @var array $user */
/** @var string $activeAdminNav */
$activeAdminNav = $activeAdminNav ?? 'users';
?>
<div class="row g-4 align-items-start">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <header class="tc-page-header">
            <div class="tc-page-header-text">
                <span class="tc-eyebrow mb-1">Administrator</span>
                <h1 class="tc-page-title mb-0">User management</h1>
                <p class="tc-page-subtitle mb-0">Search accounts, filter by role or status, and suspend or reactivate users.</p>
            </div>
        </header>

        <div class="card">
            <div class="card-body p-4">
                <form id="adminUsersFilterForm" class="row g-2 align-items-center mb-3">
                    <div class="col-12 col-md-5">
                        <label for="adminUsersSearch" class="visually-hidden">Search by name or email</label>
                        <div class="input-group tc-input-group">
                            <span class="input-group-text tc-input-icon" aria-hidden="true">
                                <i class="bi bi-search"></i>
                            </span>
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
                        <select id="adminUsersRoleFilter" class="form-select" aria-label="Filter by role">
                            <option value="">All roles</option>
                            <option value="student">Student</option>
                            <option value="tutor">Tutor</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="adminUsersStatusFilter" class="visually-hidden">Filter by status</label>
                        <select id="adminUsersStatusFilter" class="form-select" aria-label="Filter by status">
                            <option value="">All statuses</option>
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-2 d-grid">
                        <button type="button" id="adminUsersClearBtn" class="btn btn-outline-secondary">Clear</button>
                    </div>
                </form>

                <div class="small text-muted mb-3" id="adminUsersCountText">Loading users...</div>

                <div id="adminUsersContent" aria-live="polite"></div>

                <nav aria-label="Users pagination" id="adminUsersPaginationNav" class="mt-4 d-none">
                    <ul class="pagination justify-content-center mb-0 tc-pagination" id="adminUsersPaginationList"></ul>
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
                <h2 class="modal-title tc-section-serif h5 mb-0" id="userStatusConfirmModalLabel">Confirm action</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2" id="userStatusConfirmBody">Are you sure?</p>
                <p class="small text-muted mb-0" id="userStatusConfirmNote"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-accent" id="confirmUserStatusBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/admin-users.js')) ?>"></script>
