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
$districts = $districts ?? [];
$selectedSubject = $filters['subject'] !== null ? (string) $filters['subject'] : '';
$selectedMinRating = $filters['min_rating'] !== null ? rtrim(rtrim(number_format((float) $filters['min_rating'], 2, '.', ''), '0'), '.') : '';
$selectedMaxPrice = ($filters['max_monthly_price'] ?? ($filters['max_price'] ?? null)) !== null
    ? rtrim(rtrim(number_format((float) ($filters['max_monthly_price'] ?? $filters['max_price']), 2, '.', ''), '0'), '.')
    : '';
$selectedMode = (string) ($filters['mode'] ?? '');
$selectedSort = (string) ($filters['sort'] ?? 'rating');
$selectedDistrict = !empty($filters['district']) ? (string) (int) $filters['district'] : '';
$selectedArea = !empty($filters['area']) ? (string) (int) $filters['area'] : '';
$selectedVenue = (string) ($filters['venue'] ?? '');

$headerEyebrow = 'Tutor directory';
$headerTitle = 'Find a verified tutor';
$headerSubtitle = 'Filter by subject, monthly plan price, student rating, and online or in-person availability.';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<!-- AI Smart Tutor Finder ("Describe what you need") -->
<section class="tc-card tc-ai-finder-card mb-4" id="aiTutorFinderCard" aria-labelledby="aiFinderTitle">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="tc-chip-teal" aria-hidden="true"><i class="bi bi-stars me-1"></i>AI assistant</span>
            <h2 id="aiFinderTitle" class="h5 mb-0">Describe what you need</h2>
        </div>
        <button type="button" id="useNormalFiltersBtn" class="btn btn-link btn-sm p-0 tc-touch-link">
            Use normal filters
        </button>
    </div>

    <form id="aiTutorSearchForm" novalidate>
        <label for="aiTutorPrompt" class="visually-hidden">Describe the tutor, subject, schedule, and monthly budget you need</label>
        <textarea
            id="aiTutorPrompt"
            class="form-control mb-2"
            rows="2"
            maxlength="500"
            placeholder="e.g. Calculus help, evenings, under 4000 a month — or write in বাংলা"
            aria-describedby="aiPromptCounter aiPromptHelp"
        ></textarea>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div class="d-flex flex-wrap align-items-center gap-1" id="aiExampleChips" aria-label="Example searches">
                <span class="small text-muted me-1" id="aiPromptHelp">Try:</span>
                <button type="button" class="btn btn-sm tc-chip tc-ai-example-chip" data-ai-example="Calculus help, evenings, under 4000 a month">
                    Calculus help, evenings, under 4000 a month
                </button>
                <button type="button" class="btn btn-sm tc-chip tc-ai-example-chip" data-ai-example="Physics online, 12 classes, Sat & Mon">
                    Physics online, 12 classes, Sat &amp; Mon
                </button>
                <button type="button" class="btn btn-sm tc-chip tc-ai-example-chip" data-ai-example="গণিত এবং পদার্থবিজ্ঞান, অনলাইন, মাসে ৪০০০ টাকার মধ্যে">
                    গণিত, অনলাইন, মাসে ৪০০০ টাকার মধ্যে
                </button>
            </div>
            <span id="aiPromptCounter" class="small text-muted text-nowrap">0 / 500</span>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="submit" id="aiFindTutorsBtn" class="btn btn-primary tc-touch-btn">
                <i class="bi bi-stars me-1" aria-hidden="true"></i>
                <span class="tc-btn-label">Find with AI</span>
            </button>
        </div>
    </form>

    <div id="aiSearchStatusBanner" class="alert tc-alert tc-alert-info d-none mt-3 mb-0" role="status" aria-live="polite"></div>
</section>

<div class="row g-4 align-items-start">
    <!-- Left Filter Sidebar on Desktop / Bootstrap Offcanvas on Mobile -->
    <div class="col-12 col-lg-3">
        <aside
            class="offcanvas-lg offcanvas-start tc-filters-offcanvas"
            tabindex="-1"
            id="tutorFiltersOffcanvas"
            aria-labelledby="tutorFiltersOffcanvasLabel"
        >
            <div class="offcanvas-header border-bottom d-lg-none">
                <h2 class="offcanvas-title h5 mb-0" id="tutorFiltersOffcanvasLabel">Filter tutors</h2>
                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="offcanvas"
                    data-bs-target="#tutorFiltersOffcanvas"
                    aria-label="Close filters"
                ></button>
            </div>

            <div class="offcanvas-body p-0">
                <form id="tutorSearchForm" class="card tc-filter-card w-100" method="GET" action="<?= e(url('tutors')) ?>">
                    <div class="card-body p-4">
                        <div class="d-none d-lg-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                            <h2 class="tc-filter-heading mb-0">Filters</h2>
                            <i class="bi bi-sliders2 text-muted" aria-hidden="true"></i>
                        </div>

                        <div class="mb-3">
                            <label for="filterQuery" class="form-label small fw-semibold">Search</label>
                            <div class="input-group tc-input-group">
                                <span class="input-group-text tc-input-icon" aria-hidden="true">
                                    <i class="bi bi-search"></i>
                                </span>
                                <input
                                    type="search"
                                    class="form-control"
                                    id="filterQuery"
                                    name="q"
                                    maxlength="100"
                                    value="<?= e((string) ($filters['q'] ?? '')) ?>"
                                    placeholder="Name, topic, bio..."
                                >
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="filterSubject" class="form-label small fw-semibold">Subject</label>
                            <select class="form-select" id="filterSubject" name="subject">
                                <option value="">All subjects</option>
                                <?php foreach ($subjects as $subject): ?>
                                    <?php $sid = (string) (int) $subject['id']; ?>
                                    <option value="<?= e($sid) ?>" <?= $selectedSubject === $sid ? 'selected' : '' ?>>
                                        <?= e((string) $subject['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="filterMinRating" class="form-label small fw-semibold">Minimum rating</label>
                            <select class="form-select" id="filterMinRating" name="min_rating">
                                <option value="">Any rating</option>
                                <option value="4.5" <?= $selectedMinRating === '4.5' ? 'selected' : '' ?>>4.5+ stars</option>
                                <option value="4" <?= $selectedMinRating === '4' ? 'selected' : '' ?>>4.0+ stars</option>
                                <option value="3.5" <?= $selectedMinRating === '3.5' ? 'selected' : '' ?>>3.5+ stars</option>
                                <option value="3" <?= $selectedMinRating === '3' ? 'selected' : '' ?>>3.0+ stars</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="filterMaxPrice" class="form-label small fw-semibold">Max monthly price (<?= e(defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : '৳') ?>/mo)</label>
                            <input
                                type="number"
                                class="form-control"
                                id="filterMaxPrice"
                                name="max_monthly_price"
                                min="0"
                                max="100000"
                                step="100"
                                value="<?= e($selectedMaxPrice) ?>"
                                placeholder="e.g. 8000"
                            >
                        </div>

                        <div class="mb-3">
                            <label for="filterMode" class="form-label small fw-semibold">Teaching mode</label>
                            <select class="form-select" id="filterMode" name="mode">
                                <option value="">Any mode</option>
                                <option value="online" <?= $selectedMode === 'online' ? 'selected' : '' ?>>Online</option>
                                <option value="offline" <?= $selectedMode === 'offline' ? 'selected' : '' ?>>In-person</option>
                                <option value="both" <?= $selectedMode === 'both' ? 'selected' : '' ?>>Online &amp; in-person</option>
                            </select>
                        </div>

                        <!-- In-person Area & Venue Filters -->
                        <div class="mb-3 pt-2 border-top" id="filterLocationGroup">
                            <label for="filterAreaSearch" class="form-label small fw-semibold">Area (in-person)</label>
                            <div class="position-relative mb-2">
                                <input
                                    type="search"
                                    class="form-control form-control-sm"
                                    id="filterAreaSearch"
                                    placeholder="Quick search area..."
                                    autocomplete="off"
                                >
                                <div id="filterAreaSearchResults" class="list-group mt-1 shadow-sm d-none" role="listbox" aria-label="Area suggestions"></div>
                            </div>

                            <label for="filterDistrict" class="form-label small text-body-secondary mb-1">District</label>
                            <select class="form-select form-select-sm mb-2" id="filterDistrict" name="district">
                                <option value="">Any district</option>
                                <?php foreach ($districts as $dist): ?>
                                    <?php $did = (string) (int) $dist['id']; ?>
                                    <option value="<?= e($did) ?>" <?= $selectedDistrict === $did ? 'selected' : '' ?>>
                                        <?= e((string) $dist['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <label for="filterArea" class="form-label small text-body-secondary mb-1">Area</label>
                            <select
                                class="form-select form-select-sm"
                                id="filterArea"
                                name="area"
                                data-initial-area="<?= e($selectedArea) ?>"
                                <?= $selectedDistrict === '' ? 'disabled' : '' ?>
                            >
                                <option value="">Any area</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="filterVenue" class="form-label small fw-semibold">Meeting venue</label>
                            <select class="form-select form-select-sm" id="filterVenue" name="venue">
                                <option value="">Any venue</option>
                                <option value="student_home" <?= $selectedVenue === 'student_home' ? 'selected' : '' ?>>Student's home</option>
                                <option value="tutor_place" <?= $selectedVenue === 'tutor_place' ? 'selected' : '' ?>>Tutor's place</option>
                                <option value="public_place" <?= $selectedVenue === 'public_place' ? 'selected' : '' ?>>Public place</option>
                                <option value="campus" <?= $selectedVenue === 'campus' ? 'selected' : '' ?>>Campus</option>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label for="filterSortSidebar" class="form-label small fw-semibold">Sort by</label>
                            <select class="form-select" id="filterSortSidebar" aria-label="Sort tutors">
                                <option value="rating" <?= $selectedSort === 'rating' ? 'selected' : '' ?>>Highest rated</option>
                                <option value="price_asc" <?= $selectedSort === 'price_asc' ? 'selected' : '' ?>>Price: low to high</option>
                                <option value="price_desc" <?= $selectedSort === 'price_desc' ? 'selected' : '' ?>>Price: high to low</option>
                                <option value="newest" <?= $selectedSort === 'newest' ? 'selected' : '' ?>>Newest</option>
                            </select>
                        </div>

                        <div class="d-grid gap-2">
                            <button
                                type="button"
                                class="btn btn-primary d-lg-none"
                                data-bs-dismiss="offcanvas"
                                data-bs-target="#tutorFiltersOffcanvas"
                            >Show results</button>
                            <button type="button" id="resetTutorFiltersBtn" class="btn btn-outline-secondary w-100">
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
        <!-- Results Header: Mobile Filters button + Count + Sort -->
        <div class="tc-results-header mb-3">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <button
                    type="button"
                    id="mobileFiltersBtn"
                    class="btn btn-outline-secondary d-lg-none"
                    data-bs-toggle="offcanvas"
                    data-bs-target="#tutorFiltersOffcanvas"
                    aria-controls="tutorFiltersOffcanvas"
                >
                    <i class="bi bi-sliders2" aria-hidden="true"></i>
                    <span>Filters</span>
                    <span id="activeFilterCountBadge" class="badge tc-badge-coral d-none">0</span>
                </button>

                <span id="tutorCountBadge" class="tc-results-count">Loading tutors...</span>
            </div>

            <div class="d-flex align-items-center gap-2 tc-results-sort">
                <label for="filterSort" class="small text-muted text-nowrap mb-0">Sort by</label>
                <select class="form-select form-select-sm tc-sort-select" id="filterSort" name="sort" form="tutorSearchForm">
                    <option value="rating" <?= $selectedSort === 'rating' ? 'selected' : '' ?>>Highest rated</option>
                    <option value="price_asc" <?= $selectedSort === 'price_asc' ? 'selected' : '' ?>>Price: low to high</option>
                    <option value="price_desc" <?= $selectedSort === 'price_desc' ? 'selected' : '' ?>>Price: high to low</option>
                    <option value="newest" <?= $selectedSort === 'newest' ? 'selected' : '' ?>>Newest</option>
                </select>
            </div>
        </div>

        <!-- Removable Active-Filter Chips -->
        <div id="activeFilterChips" class="tc-active-filters d-none mb-3" aria-label="Active filters"></div>

        <!-- AI-Generated Interpreted Filter Chips -->
        <div id="aiInterpretedFiltersWrap" class="tc-ai-filters-wrap d-none mb-3" aria-live="polite">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="small fw-semibold text-muted"><i class="bi bi-stars me-1" aria-hidden="true"></i>AI-generated filters:</span>
                <div id="aiInterpretedChips" class="d-flex flex-wrap align-items-center gap-2"></div>
            </div>
        </div>

        <!-- Tutor Cards Grid -->
        <div id="tutorResultsGrid" class="row g-4" aria-live="polite">
            <div class="col-12 text-center py-4 text-muted">
                <div class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></div>
                Loading verified tutors...
            </div>
        </div>

        <!-- Rounded Pill Pagination -->
        <nav id="tutorPaginationNav" class="mt-4 pt-2 d-none" aria-label="Tutor search pagination">
            <ul id="tutorPaginationList" class="pagination justify-content-center mb-0 tc-pagination"></ul>
        </nav>
    </div>
</div>

<script src="<?= e(asset('js/tutors.js')) ?>"></script>
