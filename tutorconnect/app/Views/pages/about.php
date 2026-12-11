<?php
$headerEyebrow = 'About us';
$headerTitle = 'About TutorConnect';
$headerSubtitle = 'Verified university tutors, clear monthly plans, and self-paced courses in one place.';
$headerActionLabel = 'Find a tutor';
$headerActionUrl = url('tutors');
$headerActionClass = 'btn btn-primary';
$headerActionIcon = 'bi-search';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<div class="row g-4 mb-4">
    <div class="col-12 col-lg-7">
        <section class="tc-card p-4 p-md-5 h-100">
            <h2 class="tc-section-serif h4 mb-3">Why we built TutorConnect</h2>
            <p class="text-body-secondary">
                Finding a reliable tutor shouldn't mean guessing who is real or chasing schedules over endless chats. TutorConnect brings verified tutors, clear monthly plans, and conflict-free booking into one simple place.
            </p>
            <p class="text-body-secondary mb-0">
                Message a tutor with questions first, pick a 12-class or 15-class monthly plan that fits your week, and learn with recorded video courses anytime.
            </p>
        </section>
    </div>

    <div class="col-12 col-lg-5">
        <section class="tc-card p-4 p-md-5 h-100">
            <h2 class="tc-section-serif h4 mb-3">What makes it reliable</h2>
            <ul class="list-unstyled vstack gap-3 mb-0 small">
                <li class="d-flex align-items-start gap-2">
                    <i class="bi bi-patch-check-fill text-primary mt-1" aria-hidden="true"></i>
                    <span><strong>Verified tutors:</strong> Email, phone, and university ID checked before going live.</span>
                </li>
                <li class="d-flex align-items-start gap-2">
                    <i class="bi bi-calendar-check-fill text-primary mt-1" aria-hidden="true"></i>
                    <span><strong>Reserved class times:</strong> Your monthly schedule is locked so no one else can book it.</span>
                </li>
                <li class="d-flex align-items-start gap-2">
                    <i class="bi bi-chat-dots-fill text-primary mt-1" aria-hidden="true"></i>
                    <span><strong>Direct chat:</strong> Ask questions before subscribing and stay in touch inside the app.</span>
                </li>
                <li class="d-flex align-items-start gap-2">
                    <i class="bi bi-play-circle-fill text-primary mt-1" aria-hidden="true"></i>
                    <span><strong>Recorded courses:</strong> Free preview lessons and completion certificates.</span>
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
