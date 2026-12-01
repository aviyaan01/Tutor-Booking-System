<?php
/**
 * Student Enrolled Courses Page (GET /student/courses).
 * Displays enrolled courses with progress bars, Continue buttons, pagination, and empty state.
 */

$enrollments = $enrollments ?? [];
$page = (int) ($page ?? 1);
$totalPages = (int) ($totalPages ?? 1);
$total = (int) ($total ?? 0);

$headerEyebrow = 'My learning';
$headerTitle = 'My Courses';
$headerSubtitle = 'Pick up right where you left off across your enrolled video courses.';
$headerActionLabel = 'Browse courses';
$headerActionUrl = url('courses');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-collection-play';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<?php if (empty($enrollments)): ?>
    <section class="tc-card tc-empty-state text-center py-5 px-4">
        <div class="tc-empty-icon mx-auto mb-3" aria-hidden="true">
            <i class="bi bi-collection-play"></i>
        </div>
        <h2 class="h4 tc-serif-title mb-2">You have not enrolled in any course yet</h2>
        <p class="text-body-secondary mb-4 mx-auto" style="max-width: 440px;">
            Explore free and paid self-paced video courses created by verified university tutors.
        </p>
        <a href="<?= e(url('courses')) ?>" class="btn btn-primary">
            <i class="bi bi-search me-1" aria-hidden="true"></i>Browse courses
        </a>
    </section>
<?php else: ?>
    <div class="row g-4">
        <?php foreach ($enrollments as $item): ?>
            <?php
            $cid = (int) ($item['course_id'] ?? 0);
            $percent = (int) ($item['progress_percent'] ?? 0);
            $completedLessons = (int) ($item['completed_lessons'] ?? 0);
            $lessonCount = (int) ($item['lesson_count'] ?? 0);
            $thumbUrl = !empty($item['thumbnail']) ? course_thumb_url((string) $item['thumbnail']) : '';
            $isComplete = ($lessonCount > 0 && $percent >= 100);
            ?>
            <div class="col-12 col-md-6 col-xl-4">
                <article class="card tc-card-hover tc-course-card h-100 overflow-hidden d-flex flex-column">
                    <a href="<?= e(url('learn/' . $cid)) ?>" class="tc-course-thumb-wrap position-relative d-block text-decoration-none">
                        <?php if ($thumbUrl !== ''): ?>
                            <img
                                src="<?= e($thumbUrl) ?>"
                                alt="<?= e((string) ($item['title'] ?? 'Course')) ?>"
                                class="tc-course-thumb w-100 h-100 object-fit-cover"
                                loading="lazy"
                            >
                        <?php else: ?>
                            <div class="tc-course-thumb-placeholder d-flex flex-column align-items-center justify-content-center h-100">
                                <i class="bi bi-play-btn fs-1 mb-1" aria-hidden="true"></i>
                                <span class="small">Recorded course</span>
                            </div>
                        <?php endif; ?>
                        <?php if ($isComplete): ?>
                            <span class="tc-badge tc-badge-confirmed tc-course-status-pill position-absolute top-0 end-0 m-3">
                                <i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>Completed
                            </span>
                        <?php endif; ?>
                    </a>

                    <div class="card-body p-4 d-flex flex-column flex-grow-1">
                        <div class="mb-2">
                            <span class="tc-chip tc-chip-teal"><?= e((string) ($item['subject_name'] ?? 'General')) ?></span>
                        </div>

                        <h2 class="h5 fw-bold mb-1 tc-course-card-title">
                            <?= e((string) ($item['title'] ?? '')) ?>
                        </h2>
                        <p class="small text-body-secondary mb-3">
                            <i class="bi bi-person-circle me-1" aria-hidden="true"></i>
                            <?= e((string) ($item['tutor_name'] ?? 'Verified tutor')) ?>
                        </p>

                        <div class="mb-3 mt-auto">
                            <div class="d-flex justify-content-between align-items-center small mb-1">
                                <span class="text-body-secondary">
                                    <?= $completedLessons ?> / <?= $lessonCount ?> <?= $lessonCount === 1 ? 'lesson' : 'lessons' ?>
                                </span>
                                <span class="fw-semibold"><?= $percent ?>%</span>
                            </div>
                            <div class="progress" style="height: 8px;">
                                <div
                                    class="progress-bar"
                                    role="progressbar"
                                    style="width: <?= $percent ?>%;"
                                    aria-valuenow="<?= $percent ?>"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                ></div>
                            </div>
                        </div>

                        <a href="<?= e(url('learn/' . $cid)) ?>" class="btn btn-primary w-100">
                            <i class="bi bi-play-fill me-1" aria-hidden="true"></i>
                            <?= $completedLessons > 0 ? 'Continue' : 'Start course' ?>
                        </a>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="mt-4" aria-label="My courses pagination">
            <ul class="pagination tc-pagination justify-content-center mb-0">
                <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>">
                    <a class="page-link" href="<?= e(url('student/courses?page=' . max(1, $page - 1))) ?>" aria-label="Previous page">
                        <i class="bi bi-chevron-left" aria-hidden="true"></i>
                    </a>
                </li>
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <li class="page-item<?= $p === $page ? ' active' : '' ?>">
                        <a class="page-link" href="<?= e(url('student/courses?page=' . $p)) ?>"><?= $p ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item<?= $page >= $totalPages ? ' disabled' : '' ?>">
                    <a class="page-link" href="<?= e(url('student/courses?page=' . min($totalPages, $page + 1))) ?>" aria-label="Next page">
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
<?php endif; ?>
