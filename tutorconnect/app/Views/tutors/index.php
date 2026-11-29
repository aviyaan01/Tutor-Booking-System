<?php
/** @var array<int, array<string, mixed>> $subjects */
/** @var array{q:string,subject:?int,min_rating:?float,max_price:?float,mode:string,sort:string,page:int} $filters */
$filters = $filters ?? [
    'q' => '',
    'subject' => null,
    'min_rating' => null,
    'max_price' => null,
    'mode' => '',
    'sort' => 'rating',
    'page' => 1,
];
$selectedSubject = $filters['subject'] !== null ? (string) $filters['subject'] : '';
$selectedMinRating = $filters['min_rating'] !== null ? rtrim(rtrim(number_format((float) $filters['min_rating'], 2, '.', ''), '0'), '.') : '';
$selectedMaxPrice = $filters['max_price'] !== null ? rtrim(rtrim(number_format((float) $filters['max_price'], 2, '.', ''), '0'), '.') : '';
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-3 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Find Verified Tutors</h1>
        <p class="text-body-secondary small mb-0">Filter by keyword, subject, rating, hourly price, and teaching mode.</p>
    </div>
    <span class="badge bg-secondary-subtle text-secondary align-self-start align-self-md-center" id="tutorCountBadge">
        Loading tutors...
    </span>
</div>

<form id="tutorSearchForm" class="card shadow-sm border-0 mb-4" method="GET" action="<?= e(url('tutors')) ?>">
    <div class="card-body">
        <div class="row g-2 g-md-3">
            <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                <label for="filterQuery" class="form-label small fw-semibold">Search</label>
                <input
                    type="search"
                    class="form-control"
                    id="filterQuery"
                    name="q"
                    maxlength="100"
                    value="<?= e((string) ($filters['q'] ?? '')) ?>"
                    placeholder="Name or bio..."
                >
            </div>

            <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                <label for="filterSubject" class="form-label small fw-semibold">Subject</label>
                <select class="form-select" id="filterSubject" name="subject">
                    <option value="">All Subjects</option>
                    <?php foreach ($subjects as $subject): ?>
                        <?php $sid = (string) (int) $subject['id']; ?>
                        <option value="<?= e($sid) ?>" <?= $selectedSubject === $sid ? 'selected' : '' ?>>
                            <?= e((string) $subject['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                <label for="filterMinRating" class="form-label small fw-semibold">Min Rating</label>
                <select class="form-select" id="filterMinRating" name="min_rating">
                    <option value="">Any Rating</option>
                    <option value="4.5" <?= $selectedMinRating === '4.5' ? 'selected' : '' ?>>4.5+ Stars</option>
                    <option value="4" <?= $selectedMinRating === '4' ? 'selected' : '' ?>>4.0+ Stars</option>
                    <option value="3.5" <?= $selectedMinRating === '3.5' ? 'selected' : '' ?>>3.5+ Stars</option>
                    <option value="3" <?= $selectedMinRating === '3' ? 'selected' : '' ?>>3.0+ Stars</option>
                </select>
            </div>

            <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                <label for="filterMaxPrice" class="form-label small fw-semibold">Max Price (&#2547;/hr)</label>
                <input
                    type="number"
                    class="form-control"
                    id="filterMaxPrice"
                    name="max_price"
                    min="0"
                    max="100000"
                    step="1"
                    value="<?= e($selectedMaxPrice) ?>"
                    placeholder="e.g. 500"
                >
            </div>

            <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                <label for="filterMode" class="form-label small fw-semibold">Mode</label>
                <select class="form-select" id="filterMode" name="mode">
                    <option value="">Any Mode</option>
                    <option value="online" <?= ($filters['mode'] ?? '') === 'online' ? 'selected' : '' ?>>Online</option>
                    <option value="offline" <?= ($filters['mode'] ?? '') === 'offline' ? 'selected' : '' ?>>In-Person</option>
                    <option value="both" <?= ($filters['mode'] ?? '') === 'both' ? 'selected' : '' ?>>Online &amp; In-Person</option>
                </select>
            </div>

            <div class="col-12 col-sm-6 col-md-4 col-lg-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">Search</button>
            </div>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 pt-2 border-top gap-2">
            <div class="d-flex align-items-center gap-2">
                <label for="filterSort" class="small text-body-secondary mb-0">Sort by:</label>
                <select class="form-select form-select-sm w-auto" id="filterSort" name="sort">
                    <option value="rating" <?= ($filters['sort'] ?? 'rating') === 'rating' ? 'selected' : '' ?>>Highest Rated</option>
                    <option value="price_asc" <?= ($filters['sort'] ?? '') === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
                    <option value="price_desc" <?= ($filters['sort'] ?? '') === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
                    <option value="newest" <?= ($filters['sort'] ?? '') === 'newest' ? 'selected' : '' ?>>Newest</option>
                </select>
            </div>
            <button type="button" id="resetTutorFiltersBtn" class="btn btn-link btn-sm text-decoration-none p-0">Reset Filters</button>
        </div>
    </div>
</form>

<div id="tutorResultsGrid" class="row g-3" aria-live="polite">
    <div class="col-12 text-center py-4 text-body-secondary">
        <div class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></div>
        Loading verified tutors...
    </div>
</div>

<nav id="tutorPaginationNav" class="mt-4 d-none" aria-label="Tutor search pagination">
    <ul id="tutorPaginationList" class="pagination justify-content-center mb-0"></ul>
</nav>

<script src="<?= e(asset('js/tutors.js')) ?>"></script>
