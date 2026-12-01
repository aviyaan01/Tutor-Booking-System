<?php
/**
 * Admin Institutions CRUD (GET /admin/institutions).
 * Search, add, edit (name, type, email_domain), enable/disable, and delete (blocked if used by tutors, offering disable).
 */

$activeAdminNav = $activeAdminNav ?? 'institutions';
?>
<div class="row g-4 align-items-start">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <header class="tc-page-header">
            <div class="tc-page-header-text">
                <span class="tc-eyebrow mb-1">Administrator</span>
                <h1 class="tc-page-title mb-0">Institutions directory</h1>
                <p class="tc-page-subtitle mb-0">Manage schools, colleges, universities, and institutional email domains used for Path A verification.</p>
            </div>
        </header>

        <!-- Inline Add Institution Form -->
        <div class="card tc-card mb-4">
            <div class="card-body p-4">
                <h2 class="tc-section-serif h5 mb-3">Add institution</h2>
                <form id="addInstitutionForm" class="row g-3 align-items-start" novalidate>
                    <div class="col-12 col-md-5">
                        <label for="newInstName" class="form-label small fw-semibold mb-1">Institution name <span class="text-danger">*</span></label>
                        <input
                            type="text"
                            id="newInstName"
                            class="form-control"
                            maxlength="150"
                            placeholder="e.g. Comilla University"
                            required
                        >
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label for="newInstType" class="form-label small fw-semibold mb-1">Type <span class="text-danger">*</span></label>
                        <select id="newInstType" class="form-select" required>
                            <option value="university">University</option>
                            <option value="college">College</option>
                            <option value="school">School</option>
                            <option value="coaching">Coaching</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6 col-md-4">
                        <label for="newInstDomain" class="form-label small fw-semibold mb-1">Email domains <span class="text-body-secondary fw-normal">(comma separated, optional)</span></label>
                        <input
                            type="text"
                            id="newInstDomain"
                            class="form-control"
                            maxlength="300"
                            placeholder="e.g. cou.ac.bd, student.cou.ac.bd"
                        >
                    </div>
                    <div class="col-12 d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div id="addInstError" class="small text-danger d-none" role="alert"></div>
                        <button type="submit" id="addInstBtn" class="btn btn-primary ms-auto">
                            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add institution
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Institutions Table Card -->
        <div class="card tc-card">
            <div class="card-body p-4">
                <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center justify-content-between gap-3 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <h2 class="tc-section-serif h4 mb-0">All institutions</h2>
                        <span class="tc-chip-teal" id="instCountBadge">0</span>
                    </div>
                    <div class="input-group tc-input-group" style="max-width: 280px;">
                        <span class="input-group-text tc-input-icon" aria-hidden="true"><i class="bi bi-search"></i></span>
                        <label for="instSearchInput" class="visually-hidden">Search institutions</label>
                        <input
                            type="search"
                            id="instSearchInput"
                            class="form-control"
                            placeholder="Search name, type, domain..."
                            autocomplete="off"
                        >
                    </div>
                </div>

                <div id="instLoading" class="text-center py-4 text-body-secondary small">
                    <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                    Loading institutions...
                </div>

                <div id="instEmptyState" class="tc-empty-state p-5 text-center d-none">
                    <div class="tc-state-icon mx-auto mb-3">
                        <i class="bi bi-building" aria-hidden="true"></i>
                    </div>
                    <h3 id="instEmptyTitle" class="tc-section-serif h5 mb-1">No institutions found</h3>
                    <p id="instEmptyDesc" class="small text-body-secondary mb-0">Add an institution above or adjust your search query.</p>
                </div>

                <div id="instTableWrap" class="table-responsive d-none">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead>
                            <tr>
                                <th scope="col">Name</th>
                                <th scope="col">Type</th>
                                <th scope="col">Email domains</th>
                                <th scope="col">Tutors</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="instTbody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Edit Institution Modal -->
<div class="modal fade" id="editInstModal" tabindex="-1" aria-labelledby="editInstModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content tc-modal">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="editInstModalLabel">Edit institution</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="editInstForm" novalidate>
                <div class="modal-body">
                    <div id="editInstError" class="alert tc-alert tc-alert-danger small d-none mb-3" role="alert"></div>
                    <div class="mb-3">
                        <label for="editInstName" class="form-label small fw-semibold">Institution name <span class="text-danger">*</span></label>
                        <input type="text" id="editInstName" class="form-control" maxlength="150" required>
                    </div>
                    <div class="mb-3">
                        <label for="editInstType" class="form-label small fw-semibold">Type <span class="text-danger">*</span></label>
                        <select id="editInstType" class="form-select" required>
                            <option value="university">University</option>
                            <option value="college">College</option>
                            <option value="school">School</option>
                            <option value="coaching">Coaching</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label for="editInstDomainAdd" class="form-label small fw-semibold">Email domains <span class="text-body-secondary fw-normal">(optional)</span></label>
                        <div class="d-flex flex-wrap gap-1 mb-2" id="editInstDomainsChips"></div>
                        <div class="input-group input-group-sm">
                            <input type="text" id="editInstDomainAdd" class="form-control" maxlength="100" placeholder="e.g. student.cou.ac.bd">
                            <button type="button" id="editInstDomainAddBtn" class="btn btn-outline-primary">
                                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add domain
                            </button>
                        </div>
                        <div class="form-text">Add one or more domains (e.g. <code>cou.ac.bd</code>, <code>student.cou.ac.bd</code>) for Path A institutional verification.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="saveEditInstBtn" class="btn btn-primary">Save changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Institution Modal -->
<div class="modal fade" id="deleteInstModal" tabindex="-1" aria-labelledby="deleteInstModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content tc-modal">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="deleteInstModalLabel">Delete institution</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Are you sure you want to delete <strong id="deleteInstName">this institution</strong>?</p>
                <p id="deleteInstUsageNote" class="small text-body-secondary mb-0">
                    Institutions currently used by any tutor cannot be deleted — disable them instead.
                </p>
                <div id="deleteInstError" class="alert tc-alert tc-alert-warning small mt-3 mb-0 d-none" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="disableInsteadInstBtn" class="btn btn-warning d-none">Disable instead</button>
                <button type="button" id="confirmDeleteInstBtn" class="btn btn-danger">Delete</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/admin-institutions.js')) ?>" defer></script>
