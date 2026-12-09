<?php
$errors = is_array($errors ?? null) ? $errors : [];
$defaultName = (string) ($defaultName ?? '');
$defaultEmail = (string) ($defaultEmail ?? '');

$oldName = old('name', $defaultName);
$oldEmail = old('email', $defaultEmail);
$oldSubject = old('subject', '');
$oldMessage = old('message', '');

$headerEyebrow = 'Get in touch';
$headerTitle = 'Contact us';
$headerSubtitle = 'Questions about monthly plans, tutor verification, or courses? Send our team a message.';
$headerActionLabel = 'Browse FAQ';
$headerActionUrl = url('faq');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-question-circle';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<div class="row g-4 align-items-start">
    <div class="col-12 col-lg-7">
        <section class="tc-card p-4 p-md-5" aria-labelledby="contactFormHeading">
            <h2 id="contactFormHeading" class="tc-section-serif h4 mb-1">Send a message</h2>
            <p class="small text-muted mb-4">We limit submissions to 3 messages per hour to prevent spam.</p>

            <form method="POST" action="<?= e(url('contact')) ?>" id="contactForm" novalidate>
                <?= csrf_field() ?>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-sm-6">
                        <label for="contactName" class="form-label small fw-semibold">
                            Your name <span class="text-danger">*</span>
                        </label>
                        <input
                            type="text"
                            id="contactName"
                            name="name"
                            class="form-control tc-touch-input<?= isset($errors['name']) ? ' is-invalid' : '' ?>"
                            value="<?= e($oldName) ?>"
                            minlength="2"
                            maxlength="100"
                            required
                        >
                        <?php if (isset($errors['name'])): ?>
                            <div class="invalid-feedback"><?= e((string) $errors['name']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-12 col-sm-6">
                        <label for="contactEmail" class="form-label small fw-semibold">
                            Email address <span class="text-danger">*</span>
                        </label>
                        <input
                            type="email"
                            id="contactEmail"
                            name="email"
                            class="form-control tc-touch-input<?= isset($errors['email']) ? ' is-invalid' : '' ?>"
                            value="<?= e($oldEmail) ?>"
                            maxlength="191"
                            required
                        >
                        <?php if (isset($errors['email'])): ?>
                            <div class="invalid-feedback"><?= e((string) $errors['email']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="contactSubject" class="form-label small fw-semibold">
                        Subject <span class="text-danger">*</span>
                    </label>
                    <input
                        type="text"
                        id="contactSubject"
                        name="subject"
                        class="form-control tc-touch-input<?= isset($errors['subject']) ? ' is-invalid' : '' ?>"
                        value="<?= e($oldSubject) ?>"
                        minlength="3"
                        maxlength="150"
                        placeholder="e.g. Question about monthly plans"
                        required
                    >
                    <?php if (isset($errors['subject'])): ?>
                        <div class="invalid-feedback"><?= e((string) $errors['subject']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-4">
                    <label for="contactMessage" class="form-label small fw-semibold">
                        Message <span class="text-danger">*</span>
                    </label>
                    <textarea
                        id="contactMessage"
                        name="message"
                        class="form-control<?= isset($errors['message']) ? ' is-invalid' : '' ?>"
                        rows="5"
                        minlength="10"
                        maxlength="1000"
                        placeholder="Tell us how we can help (10–1000 characters)…"
                        required
                    ><?= e($oldMessage) ?></textarea>
                    <div class="form-text">10 to 1,000 characters.</div>
                    <?php if (isset($errors['message'])): ?>
                        <div class="invalid-feedback"><?= e((string) $errors['message']) ?></div>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn btn-primary tc-touch-btn px-4">
                    <i class="bi bi-send me-1" aria-hidden="true"></i>Send message
                </button>
            </form>
        </section>
    </div>

    <div class="col-12 col-lg-5">
        <aside class="tc-card p-4 p-md-5">
            <h2 class="tc-section-serif h5 mb-3">Support channels</h2>
            <ul class="list-unstyled vstack gap-3 small mb-4">
                <li class="d-flex align-items-start gap-2">
                    <i class="bi bi-envelope text-primary mt-1" aria-hidden="true"></i>
                    <div>
                        <div class="fw-semibold">Email</div>
                        <div class="text-muted">support@tutorconnect.local</div>
                    </div>
                </li>
                <li class="d-flex align-items-start gap-2">
                    <i class="bi bi-clock text-primary mt-1" aria-hidden="true"></i>
                    <div>
                        <div class="fw-semibold">Support hours</div>
                        <div class="text-muted">Sat – Thu, 10:00 – 19:00 GMT+6 (Asia/Dhaka)</div>
                    </div>
                </li>
                <li class="d-flex align-items-start gap-2">
                    <i class="bi bi-geo-alt text-primary mt-1" aria-hidden="true"></i>
                    <div>
                        <div class="fw-semibold">Location</div>
                        <div class="text-muted">Dhaka, Bangladesh (Demo project)</div>
                    </div>
                </li>
            </ul>

            <div class="tc-video-meta-box rounded-3 p-3 small text-body-secondary">
                <strong>Tip:</strong> Want to ask a specific tutor about their weekly schedule? Use the <strong>Message tutor</strong> button on their profile page to send up to 3 pre-sales questions directly.
            </div>
        </aside>
    </div>
</div>
