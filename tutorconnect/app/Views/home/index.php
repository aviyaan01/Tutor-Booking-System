<section class="tc-hero p-4 p-md-5 mb-4 rounded-3 shadow-sm border">
    <div class="row align-items-center g-4">
        <div class="col-12 col-lg-7">
            <span class="badge bg-primary-subtle text-primary mb-2">Verified University Tutors</span>
            <h1 class="display-6 fw-bold mb-3">Book 1-on-1 tutoring with real-time slot availability.</h1>
            <p class="lead text-muted mb-4">
                Search verified tutors by subject, hourly rate, rating, and online or offline mode. Book an open time slot with conflict-proof scheduling.
            </p>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= e(url('tutors')) ?>" class="btn btn-primary btn-lg">Browse Tutors</a>
                <?php if (!$currentUser): ?>
                    <a href="<?= e(url('register')) ?>" class="btn btn-outline-primary btn-lg">Signup Free</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="card bg-primary text-white border-0 shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-3">Find a Tutor Now</h2>
                    <form action="<?= e(url('tutors')) ?>" method="GET">
                        <div class="mb-3">
                            <label for="homeQuery" class="form-label small text-white-50">Keyword or Name</label>
                            <input type="text" name="q" id="homeQuery" class="form-control" placeholder="e.g. Calculus, Python, Maya...">
                        </div>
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
                                <option value="offline">Offline</option>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-light text-primary fw-semibold w-100">
                            <i class="bi bi-search me-1"></i>Search Tutors
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="mb-2">
    <div class="text-center mb-4">
        <h2 class="h3 fw-bold mb-1">How It Works</h2>
        <p class="text-muted small mb-0">Book your next tutoring session in three simple steps.</p>
    </div>

    <div class="row g-3">
        <div class="col-12 col-md-4">
            <div class="card h-100 shadow-sm border-0">
                <div class="card-body p-4">
                    <div class="tc-step-circle rounded-circle bg-primary text-white fw-bold d-flex align-items-center justify-content-center mb-3">1</div>
                    <h3 class="h5 fw-bold mb-2">Search Tutors</h3>
                    <p class="small text-muted mb-0">Filter verified tutors by subject, hourly price, student rating, and online or offline availability.</p>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="card h-100 shadow-sm border-0">
                <div class="card-body p-4">
                    <div class="tc-step-circle rounded-circle bg-primary text-white fw-bold d-flex align-items-center justify-content-center mb-3">2</div>
                    <h3 class="h5 fw-bold mb-2">Pick an Open Slot</h3>
                    <p class="small text-muted mb-0">View real open time slots on the tutor's profile and submit your booking with zero double-booking risk.</p>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="card h-100 shadow-sm border-0">
                <div class="card-body p-4">
                    <div class="tc-step-circle rounded-circle bg-primary text-white fw-bold d-flex align-items-center justify-content-center mb-3">3</div>
                    <h3 class="h5 fw-bold mb-2">Learn &amp; Review</h3>
                    <p class="small text-muted mb-0">Attend your confirmed session online or in person, then rate your tutor to help future students.</p>
                </div>
            </div>
        </div>
    </div>
</section>
