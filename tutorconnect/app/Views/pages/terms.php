<?php
$headerEyebrow = 'Legal';
$headerTitle = 'Terms of Service';
$headerSubtitle = 'Plain-language terms governing monthly tutoring plans, recorded courses, and verification on TutorConnect.';
$headerActionLabel = 'Privacy policy';
$headerActionUrl = url('privacy');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-shield-check';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<article class="tc-card p-4 p-md-5 vstack gap-4">
    <section>
        <h2 class="tc-section-serif h5 mb-2">1. Accounts &amp; Eligibility</h2>
        <p class="text-body-secondary mb-0">
            Please keep your account details accurate and your login safe. Tutors must be at least 18 years old and verify their email, phone, and university ID before appearing in public search.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">2. Monthly Plans &amp; Rescheduling</h2>
        <p class="text-body-secondary mb-0">
            Monthly plans include 12 or 15 classes scheduled within 42 days. You can reschedule up to <strong>2 classes per plan</strong> at least <strong>12 hours before class starts</strong>, or cancel an active plan anytime to free up remaining slots.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">3. Payments &amp; Recorded Courses</h2>
        <p class="text-body-secondary mb-0">
            Prices are checked on our server at checkout, and unpaid reservation holds expire after 15 minutes. Card numbers are never sent to or stored on our servers. Note: checkout payments currently run in test mode with no real money charged.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">4. Safety &amp; Verification</h2>
        <p class="text-body-secondary mb-0">
            Tutors who upload an ID document consent to admin review for verification. For in-person sessions, we recommend meeting in public places like a campus study hall or library.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">5. Google Sign-In</h2>
        <p class="text-body-secondary mb-0">
            If you choose to continue with Google, TutorConnect receives only your name and verified email address and stores your Google account ID to link your sign-in.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">6. Contact</h2>
        <p class="text-body-secondary mb-0">
            Questions? Reach out via our <a href="<?= e(url('contact')) ?>">Contact page</a>.
        </p>
    </section>
</article>
