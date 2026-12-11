<?php
$headerEyebrow = 'Legal';
$headerTitle = 'Privacy Policy';
$headerSubtitle = 'How TutorConnect handles account data, payment records, direct messaging, and tutor verification documents.';
$headerActionLabel = 'Terms of service';
$headerActionUrl = url('terms');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-file-text';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<article class="tc-card p-4 p-md-5 vstack gap-4">
    <section>
        <h2 class="tc-section-serif h5 mb-2">1. What We Store</h2>
        <p class="text-body-secondary mb-0">
            We store only what is needed to run your account: your name, email, encrypted password, role, profile photo, class schedules, course progress, and messages.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">2. Payment Privacy</h2>
        <p class="text-body-secondary mb-0">
            Card numbers are never sent to or stored on our servers. We only save your payment receipt (amount, status, reference code, and date).
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">3. Tutor ID Verification</h2>
        <p class="text-body-secondary mb-0">
            Uploaded tutor ID files are kept private for admin review only and automatically deleted 30 days after review.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">4. Messaging &amp; Reports</h2>
        <p class="text-body-secondary mb-0">
            Direct messages are visible only to you and your tutor/student. Reported messages are reviewed by admins for safety.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">5. Google Sign-In Data</h2>
        <p class="text-body-secondary mb-0">
            When you sign in or connect your account with Google, TutorConnect receives only your name and verified email address and stores your Google account ID to recognize your sign-in.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">6. Questions</h2>
        <p class="text-body-secondary mb-0">
            Have a privacy question? Send us a note through our <a href="<?= e(url('contact')) ?>">Contact page</a>.
        </p>
    </section>
</article>
