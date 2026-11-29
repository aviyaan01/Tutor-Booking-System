<?php
/** @var array $user */
/** @var string $activeAdminNav */
$activeAdminNav = $activeAdminNav ?? 'subjects';
?>
<div class="row g-4">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <div class="mb-4">
            <span class="badge bg-dark mb-2">Administrator</span>
            <h1 class="h3 fw-bold mb-1">Subject Management</h1>
            <p class="text-body-secondary small mb-0">Add, rename, enable/disable, or delete subjects available across the platform.</p>
        </div>

        <!-- Add Subject Form Card -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body">
                <form id="addSubjectForm" class="row g-2 align-items-start" novalidate>
                    <div class="col-12 col-sm-8 col-md-9">
                        <label for="newSubjectName" class="form-label small fw-medium mb-1">Add New Subject</label>
                        <input
                            type="text"
                            id="newSubjectName"
                            class="form-control form-control-sm"
                            placeholder="e.g., Data Structures, Organic Chemistry..."
                            maxlength="100"
                            required
                        >
                        <div class="invalid-feedback" id="addSubjectError"></div>
                    </div>
                    <div class="col-12 col-sm-4 col-md-3 d-grid mt-1 mt-sm-4">
                        <button type="submit" id="addSubjectBtn" class="btn btn-primary btn-sm">
                            <i class="bi bi-plus-lg me-1"></i>Add Subject
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Subjects Table Card -->
        <div class="card shadow-sm border-0">
            <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
                <h2 class="h5 fw-bold mb-0"><i class="bi bi-book me-2 text-primary"></i>Subjects Catalog</h2>
                <span class="badge bg-primary-subtle text-primary" id="adminSubjectsCountBadge">0</span>
            </div>
            <div class="card-body">
                <div id="adminSubjectsContent" aria-live="polite"></div>
            </div>
        </div>
    </section>
</div>

<!-- Rename Subject Modal -->
<div class="modal fade" id="renameSubjectModal" tabindex="-1" aria-labelledby="renameSubjectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="renameSubjectModalLabel">Rename Subject</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 px-3 small d-none" id="renameSubjectError" role="alert"></div>
                <label for="renameSubjectInput" class="form-label small fw-medium">Subject Name</label>
                <input
                    type="text"
                    id="renameSubjectInput"
                    class="form-control"
                    maxlength="100"
                    required
                >
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" id="confirmRenameSubjectBtn">Save Changes</button>
            </div>
        </div>
    </div>
</div>

<!-- Delete Subject Modal -->
<div class="modal fade" id="deleteSubjectModal" tabindex="-1" aria-labelledby="deleteSubjectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="deleteSubjectModalLabel">Delete Subject</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Are you sure you want to delete <strong id="deleteSubjectName">this subject</strong>?</p>
                <p class="small text-body-secondary mb-0">Subjects currently assigned to tutors cannot be deleted and should be disabled instead.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger btn-sm" id="confirmDeleteSubjectBtn">Delete Subject</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/admin-subjects.js')) ?>"></script>
