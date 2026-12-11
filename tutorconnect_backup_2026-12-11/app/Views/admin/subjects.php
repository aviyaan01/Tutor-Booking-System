<?php
/** @var array $user */
/** @var string $activeAdminNav */
$activeAdminNav = $activeAdminNav ?? 'subjects';
?>
<div class="row g-4 align-items-start">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <header class="tc-page-header">
            <div class="tc-page-header-text">
                <span class="tc-eyebrow mb-1">Administrator</span>
                <h1 class="tc-page-title mb-0">Subject catalog</h1>
                <p class="tc-page-subtitle mb-0">Add new subjects, toggle availability, rename entries, or delete unused subjects.</p>
            </div>
        </header>

        <!-- 5. Inline Add Subject Form Card -->
        <div class="card mb-4">
            <div class="card-body p-4">
                <form id="addSubjectForm" class="row g-2 align-items-start" novalidate>
                    <div class="col-12 col-sm-8 col-md-9">
                        <label for="newSubjectName" class="form-label small fw-semibold mb-1">Add a new subject</label>
                        <div class="input-group tc-input-group">
                            <span class="input-group-text tc-input-icon" aria-hidden="true">
                                <i class="bi bi-book"></i>
                            </span>
                            <input
                                type="text"
                                id="newSubjectName"
                                class="form-control"
                                placeholder="e.g., Data Structures, Organic Chemistry..."
                                maxlength="100"
                                required
                            >
                        </div>
                        <div class="invalid-feedback tc-field-error" id="addSubjectError"></div>
                    </div>
                    <div class="col-12 col-sm-4 col-md-3 d-grid tc-inline-add-btn">
                        <button type="submit" id="addSubjectBtn" class="btn btn-primary">
                            <i class="bi bi-plus-lg" aria-hidden="true"></i>
                            <span>Add subject</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Subjects Tabs Card (All subjects / Requests) -->
        <div class="card">
            <div class="card-body p-4">
                <ul class="nav nav-pills tc-dash-pills mb-3" id="adminSubjectsTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button
                            class="nav-link active d-inline-flex align-items-center gap-2"
                            id="tabAllSubjectsBtn"
                            data-bs-toggle="pill"
                            data-bs-target="#tabAllSubjectsPane"
                            type="button"
                            role="tab"
                            aria-controls="tabAllSubjectsPane"
                            aria-selected="true"
                        >
                            <span>All subjects</span>
                            <span class="tc-chip-teal" id="adminSubjectsCountBadge">0</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button
                            class="nav-link d-inline-flex align-items-center gap-2"
                            id="tabSubjectRequestsBtn"
                            data-bs-toggle="pill"
                            data-bs-target="#tabSubjectRequestsPane"
                            type="button"
                            role="tab"
                            aria-controls="tabSubjectRequestsPane"
                            aria-selected="false"
                        >
                            <span>Requests</span>
                            <span class="badge rounded-pill tc-badge-coral d-none" id="adminSubjectRequestsTabBadge">0</span>
                        </button>
                    </li>
                </ul>

                <div class="tab-content" id="adminSubjectsTabContent">
                    <div
                        class="tab-pane fade show active"
                        id="tabAllSubjectsPane"
                        role="tabpanel"
                        aria-labelledby="tabAllSubjectsBtn"
                    >
                        <div id="adminSubjectsContent" aria-live="polite"></div>
                    </div>
                    <div
                        class="tab-pane fade"
                        id="tabSubjectRequestsPane"
                        role="tabpanel"
                        aria-labelledby="tabSubjectRequestsBtn"
                    >
                        <div id="adminSubjectRequestsContent" aria-live="polite"></div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Rename & Approve Request Modal -->
<div class="modal fade" id="renameApproveSubjectModal" tabindex="-1" aria-labelledby="renameApproveSubjectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="renameApproveSubjectModalLabel">Rename &amp; approve subject</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Edit the subject name if needed before approving it into the public catalog. The requesting tutor will be notified.
                </p>
                <div class="alert tc-alert tc-alert-danger small d-none mb-3" id="renameApproveError" role="alert"></div>
                <label for="renameApproveInput" class="form-label small fw-semibold">Approved subject name</label>
                <input
                    type="text"
                    id="renameApproveInput"
                    class="form-control"
                    maxlength="100"
                    required
                >
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmRenameApproveBtn">Approve subject</button>
            </div>
        </div>
    </div>
</div>

<!-- Rename Subject Modal -->
<div class="modal fade" id="renameSubjectModal" tabindex="-1" aria-labelledby="renameSubjectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="renameSubjectModalLabel">Rename subject</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert tc-alert tc-alert-danger small d-none mb-3" id="renameSubjectError" role="alert"></div>
                <label for="renameSubjectInput" class="form-label small fw-semibold">Subject name</label>
                <input
                    type="text"
                    id="renameSubjectInput"
                    class="form-control"
                    maxlength="100"
                    required
                >
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmRenameSubjectBtn">Save changes</button>
            </div>
        </div>
    </div>
</div>

<!-- Delete Subject Modal -->
<div class="modal fade" id="deleteSubjectModal" tabindex="-1" aria-labelledby="deleteSubjectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="deleteSubjectModalLabel">Delete subject</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Are you sure you want to delete <strong id="deleteSubjectName">this subject</strong>?</p>
                <p class="small text-muted mb-0">Subjects currently assigned to tutors cannot be deleted — disable them instead.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-accent" id="confirmDeleteSubjectBtn">Delete subject</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/admin-subjects.js')) ?>"></script>
