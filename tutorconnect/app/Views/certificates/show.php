<?php
/** @var ?array<string, mixed> $certificate */
/** @var string $verifyUrl */
/** @var string $queriedCode */

$certificate = $certificate ?? null;
$verifyUrl = (string) ($verifyUrl ?? '');
$queriedCode = (string) ($queriedCode ?? '');
?>

<?php if (!$certificate): ?>
    <section class="row justify-content-center py-4">
        <div class="col-12 col-md-8 col-lg-6">
            <div class="tc-card p-4 p-md-5 text-center">
                <div class="tc-empty-icon mx-auto mb-3 text-danger" aria-hidden="true">
                    <i class="bi bi-shield-x"></i>
                </div>
                <span class="badge text-bg-danger mb-2">Invalid or Not Found</span>
                <h1 class="tc-serif-title h3 mb-2">Certificate could not be verified</h1>
                <p class="text-body-secondary mb-4">
                    No valid <?= e(APP_NAME) ?> certificate matches code
                    <code class="font-monospace"><?= e($queriedCode !== '' ? $queriedCode : '—') ?></code>.
                    Please double-check the URL or verification code.
                </p>
                <a href="<?= e(url('courses')) ?>" class="btn btn-primary">
                    <i class="bi bi-collection-play me-1" aria-hidden="true"></i>Explore courses
                </a>
            </div>
        </div>
    </section>
<?php else: ?>
    <?php
    $studentName = (string) ($certificate['student_name'] ?? 'Student');
    $courseTitle = (string) ($certificate['course_title'] ?? 'Course');
    $tutorName = (string) ($certificate['tutor_name'] ?? 'Verified Tutor');
    $subjectName = trim((string) ($certificate['subject_name'] ?? ''));
    $certCode = (string) ($certificate['code'] ?? '');
    $issuedRaw = (string) ($certificate['issued_at'] ?? '');
    $issuedTs = $issuedRaw !== '' ? strtotime($issuedRaw . ' UTC') : time();
    $issuedDateFormatted = gmdate('F j, Y', $issuedTs ?: time());
    ?>

    <!-- Screen-only verification toolbar (hidden in @media print) -->
    <div class="tc-cert-toolbar d-print-none mb-4">
        <div class="tc-card p-3 p-md-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <span class="tc-cert-valid-pill">
                    <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                    <span>Valid</span>
                </span>
                <div class="min-w-0">
                    <div class="fw-semibold">Verified <?= e(APP_NAME) ?> Certificate</div>
                    <div class="small text-body-secondary">
                        Code <code class="font-monospace fw-semibold"><?= e($certCode) ?></code> · Issued <?= e($issuedDateFormatted) ?>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <button
                    type="button"
                    id="copyCertLinkBtn"
                    class="btn btn-outline-secondary"
                    data-verify-url="<?= e($verifyUrl) ?>"
                >
                    <i class="bi bi-link-45deg me-1" aria-hidden="true"></i>Copy link
                </button>
                <button
                    type="button"
                    id="printCertificateBtn"
                    class="btn btn-primary"
                >
                    <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Download / Save as PDF
                </button>
            </div>
        </div>
    </div>

    <!-- Print-optimized A4 Landscape Certificate Sheet -->
    <article class="tc-certificate-frame" aria-label="Course completion certificate for <?= e($studentName) ?>">
        <div class="tc-certificate-sheet">
            <div class="tc-certificate-inner">
                <header class="tc-cert-header">
                    <div class="tc-cert-brand">
                        <span class="tc-cert-brand-mark" aria-hidden="true">T</span>
                        <div>
                            <div class="tc-cert-brand-name"><?= e(APP_NAME) ?></div>
                            <div class="tc-cert-brand-sub">Verified Online Learning Platform</div>
                        </div>
                    </div>

                    <div class="tc-cert-seal" aria-label="Valid certificate seal">
                        <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                        <span>VALID CERTIFICATE</span>
                    </div>
                </header>

                <div class="tc-cert-body">
                    <p class="tc-cert-eyebrow">Certificate of Completion</p>
                    <p class="tc-cert-lead">This certifies that</p>
                    <h1 class="tc-cert-student"><?= e($studentName) ?></h1>
                    <p class="tc-cert-lead mb-2">has successfully completed 100% of lessons in the course</p>
                    <h2 class="tc-cert-course"><?= e($courseTitle) ?></h2>
                    <?php if ($subjectName !== ''): ?>
                        <p class="tc-cert-subject"><?= e($subjectName) ?></p>
                    <?php endif; ?>
                </div>

                <footer class="tc-cert-footer">
                    <div class="tc-cert-sig-block">
                        <div class="tc-cert-sig-value"><?= e($tutorName) ?></div>
                        <div class="tc-cert-sig-line"></div>
                        <div class="tc-cert-sig-label">Course Instructor</div>
                    </div>

                    <div class="tc-cert-meta-block">
                        <div class="tc-cert-meta-label">Certificate ID</div>
                        <div class="tc-cert-code font-monospace"><?= e($certCode) ?></div>
                        <?php if ($verifyUrl !== ''): ?>
                            <div class="tc-cert-verify-url"><?= e($verifyUrl) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="tc-cert-sig-block text-sm-end">
                        <div class="tc-cert-sig-value"><?= e($issuedDateFormatted) ?></div>
                        <div class="tc-cert-sig-line"></div>
                        <div class="tc-cert-sig-label">Date of Issue (UTC)</div>
                    </div>
                </footer>
            </div>
        </div>
    </article>

    <script src="<?= e(asset('js/certificate.js')) ?>" defer></script>
<?php endif; ?>

