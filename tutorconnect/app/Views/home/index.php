<section class="p-4 p-md-5 mb-4 bg-white rounded-3 shadow-sm border">
    <div class="row align-items-center g-4">
        <div class="col-12 col-lg-7">
            <span class="badge bg-primary-subtle text-primary mb-2">Verified University Tutors</span>
            <h1 class="display-6 fw-bold mb-3">Book 1-on-1 tutoring with real-time slot availability.</h1>
            <p class="lead text-muted mb-4">
                Filter tutors by subject, hourly rate, rating, and learning mode. Pick an open slot and confirm without double-booking conflicts.
            </p>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= e(url('tutors')) ?>" class="btn btn-primary btn-lg">Browse Tutors</a>
                <?php if (!$currentUser): ?>
                    <a href="<?= e(url('register')) ?>" class="btn btn-outline-primary btn-lg">Join as Student or Tutor</a>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-12 col-lg-5">
            <div class="card bg-primary text-white border-0">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-3">Quick Search by Subject</h2>
                    <form action="<?= e(url('tutors')) ?>" method="GET">
                        <div class="mb-3">
                            <label for="homeSubject" class="form-label small text-white-50">Subject</label>
                            <select name="subject_id" id="homeSubject" class="form-select">
                                <option value="">All Subjects</option>
                                <?php foreach ($subjects as $subject): ?>
                                    <option value="<?= (int) $subject['id'] ?>"><?= e($subject['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="homeMode" class="form-label small text-white-50">Session Mode</label>
                            <select name="mode" id="homeMode" class="form-select">
                                <option value="">Any Mode</option>
                                <option value="online">Online</option>
                                <option value="in_person">In-Person</option>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-light text-primary fw-semibold w-100">Search Tutors</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h4 fw-bold mb-0">Top-Rated Verified Tutors</h2>
        <a href="<?= e(url('tutors')) ?>" class="btn btn-sm btn-outline-primary">View All</a>
    </div>
    <div class="row g-3">
        <?php if (empty($featuredTutors)): ?>
            <div class="col-12">
                <div class="alert alert-info">No verified tutors available yet.</div>
            </div>
        <?php else: ?>
            <?php foreach ($featuredTutors as $tutor): ?>
                <div class="col-12 col-md-6 col-lg-4">
                    <div class="card h-100 shadow-sm border-0">
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div>
                                    <h3 class="h5 fw-bold mb-1"><?= e($tutor['name']) ?></h3>
                                    <span class="badge bg-success-subtle text-success">
                                        <i class="bi bi-patch-check-fill me-1"></i>Verified
                                    </span>
                                </div>
                                <span class="fw-bold text-primary">$<?= e(number_format((float) $tutor['hourly_rate'], 2)) ?>/hr</span>
                            </div>
                            <p class="small text-muted mb-2"><?= e($tutor['subject_names'] ?: 'General Tutoring') ?></p>
                            <p class="small flex-grow-1"><?= e(mb_strimwidth((string) $tutor['bio'], 0, 110, '...')) ?></p>
                            <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                <span class="small text-warning fw-semibold">
                                    <i class="bi bi-star-fill"></i> <?= e((string) $tutor['avg_rating']) ?>
                                    <span class="text-muted">(<?= (int) $tutor['review_count'] ?>)</span>
                                </span>
                                <a href="<?= e(url('tutors/' . (int) $tutor['user_id'])) ?>" class="btn btn-sm btn-primary">View Availability</a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>
