<?php
/**
 * Admin Locations Tree CRUD (GET /admin/locations).
 * Hierarchical Division > District > Area tree with add, rename, and safe delete.
 */

$activeAdminNav = $activeAdminNav ?? 'locations';
?>
<div class="row g-4 align-items-start">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section class="col-12 col-lg-9">
        <header class="tc-page-header">
            <div class="tc-page-header-text">
                <span class="tc-eyebrow mb-1">Administrator</span>
                <h1 class="tc-page-title mb-0">Locations hierarchy</h1>
                <p class="tc-page-subtitle mb-0">Manage Bangladesh divisions, districts, and teaching areas used for tutor coverage and in-person bookings.</p>
            </div>
            <div class="tc-page-actions">
                <button type="button" id="addDivisionBtn" class="btn btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add division
                </button>
            </div>
        </header>

        <!-- Summary Counts -->
        <div class="d-flex flex-wrap gap-2 mb-3">
            <span class="tc-chip tc-chip-teal"><strong id="locCountDivisions">0</strong>&nbsp;divisions</span>
            <span class="tc-chip"><strong id="locCountDistricts">0</strong>&nbsp;districts</span>
            <span class="tc-chip"><strong id="locCountAreas">0</strong>&nbsp;areas</span>
        </div>

        <!-- Locations Tree Card -->
        <div class="card tc-card">
            <div class="card-body p-4">
                <div id="locLoading" class="text-center py-4 text-body-secondary small">
                    <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                    Loading locations tree...
                </div>

                <div id="locEmptyState" class="tc-empty-state p-5 text-center d-none">
                    <div class="tc-state-icon mx-auto mb-3">
                        <i class="bi bi-geo-alt" aria-hidden="true"></i>
                    </div>
                    <h2 class="tc-section-serif h5 mb-1">No locations configured</h2>
                    <p class="small text-body-secondary mb-3">Start by adding a Division, then add Districts and Areas underneath it.</p>
                    <button type="button" id="emptyAddDivisionBtn" class="btn btn-primary btn-sm">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add first division
                    </button>
                </div>

                <div id="locTreeContainer" class="vstack gap-3 d-none"></div>
            </div>
        </div>
    </section>
</div>

<!-- Add / Rename Location Modal -->
<div class="modal fade" id="locFormModal" tabindex="-1" aria-labelledby="locFormModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content tc-modal">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="locFormModalLabel">Add location</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="locModalForm" novalidate>
                <div class="modal-body">
                    <div id="locModalError" class="alert tc-alert tc-alert-danger small d-none mb-3" role="alert"></div>
                    <p id="locModalContext" class="small text-body-secondary mb-3 d-none"></p>
                    <label for="locNameInput" class="form-label small fw-semibold">Name <span class="text-danger">*</span></label>
                    <input
                        type="text"
                        id="locNameInput"
                        class="form-control"
                        maxlength="100"
                        placeholder="e.g. Dhanmondi"
                        required
                    >
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="locModalSubmitBtn" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Location Modal -->
<div class="modal fade" id="locDeleteModal" tabindex="-1" aria-labelledby="locDeleteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content tc-modal">
            <div class="modal-header">
                <h2 class="modal-title tc-section-serif h5 mb-0" id="locDeleteModalLabel">Delete location</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Delete <strong id="locDeleteName">this location</strong>?</p>
                <p id="locDeleteHint" class="small text-body-secondary mb-0"></p>
                <div id="locDeleteError" class="alert tc-alert tc-alert-warning small mt-3 mb-0 d-none" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="locConfirmDeleteBtn" class="btn btn-danger">Delete</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('js/admin-locations.js')) ?>" defer></script>
