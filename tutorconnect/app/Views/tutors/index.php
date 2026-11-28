<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-3 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Find Verified Tutors</h1>
        <p class="text-muted small mb-0">Filter by subject, hourly price, minimum rating, and teaching mode.</p>
    </div>
    <span class="badge bg-secondary-subtle text-secondary align-self-start align-self-md-center" id="tutorCountBadge">
        <?= count($tutors) ?> tutor(s) found
    </span>
</div>

<form id="tutorSearchForm" class="card shadow-sm border-0 mb-4" method="GET" action="<?= e(url('tutors')) ?>">
    <div class="card-body">
        <div class="row g-2 g-md-3">
            <div class="col-12 col-md-4 col-lg-3">
                <label for="filterQuery" class="form-label small fw-semibold">Keyword</label>
                <input type="text" class="form-control" id="filterQuery" name="q" value="<?= e($filters['q']) ?>" placeholder="Name, topic, location...">
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="filterSubject" class="form-label small fw-semibold">Subject</label>
                <select class="form-select" id="filterSubject" name="subject_id">
                    <option value="">All Subjects</option>
                    <?php foreach ($subjects as $subject): ?>
                        <option value="<?= (int) $subject['id'] ?>" <?= ((string) $filters['subject_id'] === (string) $subject['id']) ? 'selected' : '' ?>>
                            <?= e($subject['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="filterMaxPrice" class="form-label small fw-semibold">Max Price ($/hr)</label>
                <input type="number" class="form-control" id="filterMaxPrice" name="max_price" min="1" max="500" step="1" value="<?= e($filters['max_price']) ?>" placeholder="e.g. 50">
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="filterMinRating" class="form-label small fw-semibold">Min Rating</label>
                <select class="form-select" id="filterMinRating" name="min_rating">
                    <option value="">Any Rating</option>
                    <option value="4.5" <?= $filters['min_rating'] === '4.5' ? 'selected' : '' ?>>4.5+ Stars</option>
                    <option value="4" <?= $filters['min_rating'] === '4' ? 'selected' : '' ?>>4.0+ Stars</option>
                    <option value="3" <?= $filters['min_rating'] === '3' ? 'selected' : '' ?>>3.0+ Stars</option>
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="filterMode" class="form-label small fw-semibold">Mode</label>
                <select class="form-select" id="filterMode" name="mode">
                    <option value="">Any Mode</option>
                    <option value="online" <?= $filters['mode'] === 'online' ? 'selected' : '' ?>>Online</option>
                    <option value="in_person" <?= $filters['mode'] === 'in_person' ? 'selected' : '' ?>>In-Person</option>
                    <option value="both" <?= $filters['mode'] === 'both' ? 'selected' : '' ?>>Both</option>
                </select>
            </div>
            <div class="col-12 col-md-4 col-lg-1 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">Filter</button>
            </div>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 pt-2 border-top gap-2">
            <div class="d-flex align-items-center gap-2">
                <label for="filterSort" class="small text-muted mb-0">Sort by:</label>
                <select class="form-select form-select-sm w-auto" id="filterSort" name="sort">
                    <option value="rating" <?= $filters['sort'] === 'rating' ? 'selected' : '' ?>>Highest Rated</option>
                    <option value="price_asc" <?= $filters['sort'] === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
                    <option value="price_desc" <?= $filters['sort'] === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
                </select>
            </div>
            <button type="button" id="resetTutorFiltersBtn" class="btn btn-link btn-sm text-decoration-none p-0">Reset Filters</button>
        </div>
    </div>
</form>

<div id="tutorResultsGrid" class="row g-3">
    <?php if (empty($tutors)): ?>
        <div class="col-12">
            <div class="alert alert-info mb-0">No verified tutors match your filters. Try widening your search.</div>
        </div>
    <?php else: ?>
        <?php foreach ($tutors as $tutor): ?>
            <div class="col-12 col-md-6 col-lg-4">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <?php if (!empty($tutor['avatar_path'])): ?>
                                <img src="<?= e(upload_url($tutor['avatar_path'])) ?>" alt="<?= e($tutor['name']) ?>" class="tc-avatar rounded-circle object-fit-cover">
                            <?php else: ?>
                                <div class="tc-avatar-placeholder rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center">
                                    <?= e(strtoupper(mb_substr($tutor['name'], 0, 1))) ?>
                                </div>
                            <?php endif; ?>
                            <div class="flex-grow-1 min-w-0">
                                <h2 class="h5 fw-bold mb-0 text-truncate"><?= e($tutor['name']) ?></h2>
                                <div class="small text-warning">
                                    <i class="bi bi-star-fill"></i> <?= e((string) $tutor['avg_rating']) ?>
                                    <span class="text-muted">(<?= (int) $tutor['review_count'] ?> reviews)</span>
                                </div>
                            </div>
                            <span class="fw-bold text-primary text-nowrap">$<?= e(number_format((float) $tutor['hourly_rate'], 2)) ?>/hr</span>
                        </div>

                        <div class="mb-2 d-flex flex-wrap gap-1">
                            <span class="badge bg-info-subtle text-info-emphasis text-capitalize">
                                <?= e(str_replace('_', '-', $tutor['teaching_mode'])) ?>
                            </span>
                            <?php if (!empty($tutor['location'])): ?>
                                <span class="badge bg-body-secondary text-body border"><?= e($tutor['location']) ?></span>
                            <?php endif; ?>
                        </div>

                        <p class="small fw-semibold text-secondary mb-1"><?= e($tutor['subject_names'] ?: 'No subjects listed') ?></p>
                        <p class="small text-muted flex-grow-1 mb-3"><?= e(mb_strimwidth((string) $tutor['bio'], 0, 125, '...')) ?></p>

                        <a href="<?= e(url('tutors/' . (int) $tutor['user_id'])) ?>" class="btn btn-primary btn-sm w-100 mt-auto">
                            View Availability &amp; Book
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
