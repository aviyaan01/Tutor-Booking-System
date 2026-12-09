<?php
$headerEyebrow = 'About us';
$headerTitle = 'About TutorConnect';
$headerSubtitle = 'Connecting students with verified university tutors for structured monthly learning and self-paced recorded courses.';
$headerActionLabel = 'Find a tutor';
$headerActionUrl = url('tutors');
$headerActionClass = 'btn btn-primary';
$headerActionIcon = 'bi-search';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<div class="alert tc-alert tc-alert-info mb-4" role="note">
    <i class="bi bi-info-circle-fill tc-alert-icon" aria-hidden="true"></i>
    <div class="tc-alert-body">
        <strong>Demo project:</strong> TutorConnect is an educational tutoring marketplace prototype built with pure PHP 8, MySQL, and Bootstrap 5. All payments are simulated and no real money is charged.
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-lg-7">
        <section class="tc-card p-4 p-md-5 h-100">
            <h2 class="tc-section-serif h4 mb-3">Why we built TutorConnect</h2>
            <p class="text-body-secondary">
                Finding a dependable tutor in Bangladesh often means sorting through unverified listings, double-booked schedules, and unclear pricing. TutorConnect brings verification, transparent monthly plans, and conflict-free scheduling into one place.
            </p>
            <p class="text-body-secondary mb-0">
                Students can ask up to 3 pre-sales questions before subscribing, choose a structured 12 or 15 class monthly plan across their preferred weekly days, and supplement live lessons with self-paced recorded courses and completion certificates.
            </p>
        </section>
    </div>

    <div class="col-12 col-lg-5">
        <section class="tc-card p-4 p-md-5 h-100">
            <h2 class="tc-section-serif h4 mb-3">Built on real safeguards</h2>
            <ul class="list-unstyled vstack gap-3 mb-0 small">
                <li class="d-flex align-items-start gap-2">
                    <i class="bi bi-patch-check-fill text-primary mt-1" aria-hidden="true"></i>
                    <span><strong>Multi-step tutor verification:</strong> Email, 6-digit phone OTP, and institution email or admin-reviewed ID proof.</span>
                </li>
                <li class="d-flex align-items-start gap-2">
                    <i class="bi bi-calendar-check-fill text-primary mt-1" aria-hidden="true"></i>
                    <span><strong>Conflict-free monthly plans:</strong> All 12 or 15 sessions are reserved atomically in one database transaction.</span>
                </li>
                <li class="d-flex align-items-start gap-2">
                    <i class="bi bi-chat-dots-fill text-primary mt-1" aria-hidden="true"></i>
                    <span><strong>Direct messaging:</strong> Ask pre-sales questions before subscribing and coordinate schedules safely inside the app.</span>
                </li>
                <li class="d-flex align-items-start gap-2">
                    <i class="bi bi-play-circle-fill text-primary mt-1" aria-hidden="true"></i>
                    <span><strong>Recorded courses:</strong> Watch free preview lessons, track completion, and earn verifiable certificates.</span>
                </li>
            </ul>
        </section>
    </div>
</div>

<section class="tc-card p-4 p-md-5 text-center">
    <h2 class="tc-section-serif h4 mb-2">Have a question for our team?</h2>
    <p class="text-body-secondary mb-4">Check our FAQ for quick answers or send us a message directly.</p>
    <div class="d-flex flex-wrap justify-content-center gap-2">
        <a href="<?= e(url('faq')) ?>" class="btn btn-outline-primary tc-touch-btn d-inline-flex align-items-center">Read the FAQ</a>
        <a href="<?= e(url('contact')) ?>" class="btn btn-primary tc-touch-btn d-inline-flex align-items-center">Contact us</a>
    </div>
</section>
