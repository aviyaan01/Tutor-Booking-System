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
        <p class="small text-body-secondary mb-0">
            Students and tutors must provide accurate registration details and keep their login credentials secure. Tutors must confirm they are at least 18 years old and complete email, phone OTP, and institution verification before appearing in public search results. Accounts that violate platform safety rules may be suspended.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">2. Monthly Plans, Rescheduling &amp; Cancellations</h2>
        <p class="small text-body-secondary mb-0">
            Verified tutors may offer 12-class and 15-class monthly plans (with an optional 1-hour trial session). All sessions in a monthly plan are scheduled within a maximum 42-day span and reserved atomically. Either party may reschedule up to <strong>2 classes per subscription</strong> at least <strong>12 hours before start time</strong> within the subscription period. Active subscriptions may be cancelled with a required reason, releasing all remaining slots and displaying a pro-rated refund calculation.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">3. Payments &amp; Recorded Courses</h2>
        <p class="small text-body-secondary mb-0">
            All monthly plan and paid recorded course prices are verified from the database at checkout, and unpaid monthly plan reservation holds expire automatically after 15 minutes. Card inputs are never transmitted to or stored on the server. Note: checkout payments and pro-rated refund calculations currently operate as simulated transactions with no real money charged or refunded.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">4. ID Document Verification &amp; Safety</h2>
        <p class="small text-body-secondary mb-0">
            Tutors who verify via an uploaded ID document consent to administrator review for identity and institution verification. For in-person sessions, we recommend meeting in public venues (such as a campus study hall or library) for your first class. Abusive messages or unsafe conduct may be reported via the built-in report button.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">5. Google Sign-In</h2>
        <p class="small text-body-secondary mb-0">
            If you choose to continue with Google, TutorConnect receives only your name and verified email address and stores your Google account ID to link your sign-in.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">6. Contact</h2>
        <p class="small text-body-secondary mb-0">
            Questions about these terms? Reach out via our <a href="<?= e(url('contact')) ?>">Contact page</a>.
        </p>
    </section>
</article>
