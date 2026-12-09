<?php
$headerEyebrow = 'Legal';
$headerTitle = 'Privacy Policy';
$headerSubtitle = 'How this TutorConnect demo handles account data, simulated payments, messaging, and tutor verification documents.';
$headerActionLabel = 'Terms of service';
$headerActionUrl = url('terms');
$headerActionClass = 'btn btn-outline-primary';
$headerActionIcon = 'bi-file-text';
require dirname(__DIR__) . '/partials/page-header.php';
?>

<div class="alert tc-alert tc-alert-warning mb-4" role="note">
    <i class="bi bi-exclamation-triangle-fill tc-alert-icon" aria-hidden="true"></i>
    <div class="tc-alert-body">
        <strong>Demo project notice:</strong> TutorConnect is a demonstration project running in a local/test environment. Please do not upload real sensitive personal documents or real financial credentials.
    </div>
</div>

<article class="tc-card p-4 p-md-5 vstack gap-4">
    <section>
        <h2 class="tc-section-serif h5 mb-2">1. Information Stored</h2>
        <p class="small text-body-secondary mb-0">
            We store only the information needed to operate the tutoring marketplace: your name, email address, bcrypt-hashed password, role (student/tutor/admin), optional profile photo, tutor subjects/areas, monthly plan schedules, course progress, plain-text chat messages, and contact form inquiries.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">2. Simulated Payments (Zero Card Data Stored)</h2>
        <p class="small text-body-secondary mb-0">
            Demo card fields on checkout pages have no HTML <code>name</code> attributes and are never submitted to the server. Only simulated payment receipts (amount, status, unique reference code, and timestamp) are recorded in the database.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">3. Tutor ID Verification Document Handling</h2>
        <p class="small text-body-secondary mb-0">
            Verification documents uploaded by tutors are stored outside the public web root, streamed strictly to authenticated administrators with audit logging, and hashed using a salted hash to detect duplicate submissions. Reviewed verification files are automatically deleted after the configured retention window (default 30 days) by our maintenance cleanup script while keeping the audit record.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">4. Messaging &amp; Safety Reports</h2>
        <p class="small text-body-secondary mb-0">
            Direct messages between students and tutors are stored as plain text (HTML and control characters stripped) and are accessible only to conversation participants. Reported messages are reviewed by administrators for safety enforcement.
        </p>
    </section>

    <section>
        <h2 class="tc-section-serif h5 mb-2">5. Questions</h2>
        <p class="small text-body-secondary mb-0">
            Have a privacy question about this demo project? Send us a note through the <a href="<?= e(url('contact')) ?>">Contact page</a>.
        </p>
    </section>
</article>
