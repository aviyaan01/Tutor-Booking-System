<?php
/**
 * Public Recorded Courses Catalog (GET /courses).
 * Matches the Paper & Ink tc-* filter sidebar/offcanvas + results grid pattern.
 */

$subjects = $subjects ?? [];
$filters = $filters ?? [
    'q' => '',
    'subject' => null,
    'price_type' => '',
    'min_price' => null,
    'max_price' => null,
    'sort' => 'newest',
    'page' => 1,
];

$selectedSubject = $filters['subject'] !== null ? (string) $filters['subject'] : '';
$selectedPriceType = (string) ($filters['price_type'] ?? '');
$selectedMaxPrice = $filters['max_price'] !== null
    ? rtrim(rtrim(number_format((float) $filters['max_price'], 2, '.', ''), '0'), '.')
    : '';
$selectedSort = (string) ($filters['sort'] ?? 'newest');
$initialPage = max(1, (int) ($filters['page'] ?? 1));

$headerEyebrow = 'Recorded courses';
$headerTitle = 'Learn at your own pace';
$headerSubtitle = 'Explore curated video courses created by verified university tutors—free and paid.';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<div
    id="coursesCatalogRoot"
    class="row g-4 align-items-start"
    data-initial-page="<?= $initialPage ?>"
>
    <!-- Left Filter Sidebar on Desktop / Bootstrap Offcanvas on Mobile -->
    <div class="col-12 col-lg-3">
        <aside
            class="offcanvas-lg offcanvas-start tc-filters-offcanvas"
            tabindex="-1"
            id="courseFiltersOffcanvas"
            aria-labelledby="courseFiltersOffcanvasLabel"
        >
            <div class="offcanvas-header border-bottom d-lg-none">
                <h2 class="offcanvas-title h5 mb-0" id="courseFiltersOffcanvasLabel">Filter courses</h2>
                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="offcanvas"
                    data-bs-target="#courseFiltersOffcanvas"
                    aria-label="Close filters"
                ></button>
            </div>

            <div class="offcanvas-body p-0">
                <form id="courseSearchForm" class="card tc-filter-card w-100" method="GET" action="<?= e(url('courses')) ?>">
                    <div class="card-body p-4">
                        <div class="d-none d-lg-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                            <h2 class="tc-filter-heading mb-0">Filters</h2>
                            <i class="bi bi-sliders2 text-muted" aria-hidden="true"></i>
                        </div>

                        <div class="mb-3">
                            <label for="courseFilterQuery" class="form-label small fw-semibold">Search</label>
                            <div class="input-group tc-input-group">
                                <span class="input-group-text tc-input-icon" aria-hidden="true">
                                    <i class="bi bi-search"></i>
                                </span>
                                <input
                                    type="search"
                                    class="form-control"
                                    id="courseFilterQuery"
                                    name="q"
                                    maxlength="100"
                                    value="<?= e((string) ($filters['q'] ?? '')) ?>"
                                    placeholder="Course, topic, tutor..."
                                >
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="courseFilterSubject" class="form-label small fw-semibold">Subject</label>
                            <select class="form-select" id="courseFilterSubject" name="subject">
                                <option value="">All subjects</option>
                                <?php foreach ($subjects as $subject): ?>
                                    <?php $sid = (string) (int) $subject['id']; ?>
                                    <option value="<?= e($sid) ?>"<?= $selectedSubject === $sid ? ' selected' : '' ?>>
                                        <?= e((string) $subject['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <span class="form-label small fw-semibold d-block">Price</span>
                            <div class="btn-group w-100" role="group" aria-label="Filter by price type">
                                <input
                                    type="radio"
                                    class="btn-check"
                                    name="price_type"
                                    id="priceTypeAll"
                                    value=""
                                    autocomplete="off"
                                    <?= $selectedPriceType === '' ? 'checked' : '' ?>
                                >
                                <label class="btn btn-sm btn-outline-primary" for="priceTypeAll">All</label>

                                <input
                                    type="radio"
                                    class="btn-check"
                                    name="price_type"
                                    id="priceTypeFree"
                                    value="free"
                                    autocomplete="off"
                                    <?= $selectedPriceType === 'free' ? 'checked' : '' ?>
                                >
                                <label class="btn btn-sm btn-outline-primary" for="priceTypeFree">Free</label>

                                <input
                                    type="radio"
                                    class="btn-check"
                                    name="price_type"
                                    id="priceTypePaid"
                                    value="paid"
                                    autocomplete="off"
                                    <?= $selectedPriceType === 'paid' ? 'checked' : '' ?>
                                >
                                <label class="btn btn-sm btn-outline-primary" for="priceTypePaid">Paid</label>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="courseFilterMaxPrice" class="form-label small fw-semibold">Max price (<?= e(defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : '৳') ?>)</label>
                            <input
                                type="number"
                                class="form-control"
                                id="courseFilterMaxPrice"
                                name="max_price"
                                min="0"
                                max="<?= (int) (defined('MAX_COURSE_PRICE') ? MAX_COURSE_PRICE : 5000) ?>"
                                step="50"
                                value="<?= e($selectedMaxPrice) ?>"
                                placeholder="e.g. 1500"
                                <?= $selectedPriceType === 'free' ? 'disabled' : '' ?>
                            >
                        </div>

                        <div class="mb-4">
                            <label for="courseFilterSortSidebar" class="form-label small fw-semibold">Sort by</label>
                            <select class="form-select" id="courseFilterSortSidebar" aria-label="Sort courses">
                                <option value="newest"<?= $selectedSort === 'newest' ? ' selected' : '' ?>>Newest</option>
                                <option value="popular"<?= $selectedSort === 'popular' ? ' selected' : '' ?>>Most popular</option>
                                <option value="top_rated"<?= $selectedSort === 'top_rated' ? ' selected' : '' ?>>Top rated</option>
                                <option value="price_asc"<?= $selectedSort === 'price_asc' ? ' selected' : '' ?>>Price: low to high</option>
                                <option value="price_desc"<?= $selectedSort === 'price_desc' ? ' selected' : '' ?>>Price: high to low</option>
                            </select>
                        </div>

                        <div class="d-grid gap-2">
                            <button
                                type="button"
                                class="btn btn-primary d-lg-none"
                                data-bs-dismiss="offcanvas"
                                data-bs-target="#courseFiltersOffcanvas"
                            >Show results</button>
                            <button type="button" id="resetCourseFiltersBtn" class="btn btn-outline-secondary w-100">
                                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                                <span>Clear filters</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </aside>
    </div>

    <!-- Right Results Area -->
    <div class="col-12 col-lg-9">
        <div class="tc-results-header d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <button
                    type="button"
                    class="btn btn-outline-secondary d-lg-none"
                    data-bs-toggle="offcanvas"
                    data-bs-target="#courseFiltersOffcanvas"
                    aria-controls="courseFiltersOffcanvas"
                >
                    <i class="bi bi-sliders2 me-1" aria-hidden="true"></i>Filters
                </button>
                <p id="courseResultsSummary" class="mb-0 small text-body-secondary" aria-live="polite">
                    Loading courses...
                </p>
            </div>

            <div class="d-none d-lg-flex align-items-center gap-2">
                <label for="courseFilterSort" class="small text-body-secondary text-nowrap mb-0">Sort by</label>
                <select class="form-select form-select-sm" id="courseFilterSort" name="sort" style="width: auto;">
                    <option value="newest"<?= $selectedSort === 'newest' ? ' selected' : '' ?>>Newest</option>
                    <option value="popular"<?= $selectedSort === 'popular' ? ' selected' : '' ?>>Most popular</option>
                    <option value="top_rated"<?= $selectedSort === 'top_rated' ? ' selected' : '' ?>>Top rated</option>
                    <option value="price_asc"<?= $selectedSort === 'price_asc' ? ' selected' : '' ?>>Price: low to high</option>
                    <option value="price_desc"<?= $selectedSort === 'price_desc' ? ' selected' : '' ?>>Price: high to low</option>
                </select>
            </div>
        </div>

        <!-- Skeleton loading grid -->
        <div id="coursesSkeletonGrid" class="row g-4" aria-hidden="true">
            <?php for ($s = 0; $s < 6; $s++): ?>
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="card tc-card h-100 overflow-hidden placeholder-glow">
                        <div class="tc-course-thumb-wrap placeholder w-100"></div>
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between mb-2">
                                <span class="placeholder col-4 rounded-pill"></span>
                                <span class="placeholder col-3 rounded-pill"></span>
                            </div>
                            <h3 class="h6 mb-2"><span class="placeholder col-10"></span></h3>
                            <p class="small mb-3"><span class="placeholder col-7"></span></p>
                            <div class="d-flex gap-3 mb-3">
                                <span class="placeholder col-4"></span>
                                <span class="placeholder col-4"></span>
                            </div>
                            <span class="placeholder col-12 btn btn-outline-primary disabled"></span>
                        </div>
                    </div>
                </div>
            <?php endfor; ?>
        </div>

        <!-- Results grid -->
        <div id="coursesResultsGrid" class="row g-4 d-none"></div>

        <!-- Empty state -->
        <?php
        $emptyId = 'coursesEmptyState';
        $emptyClass = 'tc-card d-none';
        $emptyVariant = 'courses';
        $emptyTitle = 'No courses match your filters';
        $emptyMessage = 'Try broadening your search keyword, switching between Free and Paid, or clearing your filters.';
        $emptyActionLabel = 'Clear all filters';
        $emptyActionId = 'emptyClearCoursesBtn';
        $emptyActionIcon = 'bi-arrow-counterclockwise';
        require dirname(__DIR__) . '/partials/empty-state.php';
        ?>

        <!-- Error state with Retry -->
        <div id="coursesErrorState" class="tc-card tc-empty-state text-center py-5 px-4 d-none" role="alert">
            <div class="tc-empty-icon mx-auto mb-3" aria-hidden="true">
                <i class="bi bi-wifi-off"></i>
            </div>
            <h2 class="h4 tc-serif-title mb-2">Could not load courses</h2>
            <p id="coursesErrorText" class="text-body-secondary mb-4 mx-auto" style="max-width: 420px;">
                Something went wrong while fetching the course catalog. Please try again.
            </p>
            <button type="button" id="retryCoursesBtn" class="btn btn-primary">
                <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Retry
            </button>
        </div>

        <!-- Pagination -->
        <nav id="coursesPaginationNav" class="mt-4 d-none" aria-label="Courses pagination">
            <ul id="coursesPagination" class="pagination tc-pagination justify-content-center mb-0"></ul>
        </nav>
    </div>
</div>

<script src="<?= e(asset('js/courses.js')) ?>" defer></script>
