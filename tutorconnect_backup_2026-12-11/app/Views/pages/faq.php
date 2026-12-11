<?php
$headerEyebrow = 'Help center';
$headerTitle = 'Frequently asked questions';
$headerSubtitle = 'Everything you need to know about monthly plans, tutor verification, rescheduling, messaging, and recorded courses.';
$headerActionLabel = 'Contact support';
$headerActionUrl = url('contact');
$headerActionClass = 'btn btn-primary';
$headerActionIcon = 'bi-envelope';
require dirname(__DIR__) . '/partials/page-header.php';

$faqs = [
    [
        'q' => 'How do monthly tutoring plans work?',
        'a' => 'Verified tutors offer 12-class and 15-class monthly plans (30, 45, 60, or 90 minutes per class). You pick a plan, choose 2 to 5 weekly days with open GMT+6 start times, select a start date, and review all generated dates (within a 42-day span) before confirming at checkout.',
    ],
    [
        'q' => 'How are tutors verified on TutorConnect?',
        'a' => 'Every tutor verifies their email address, confirms their phone number via a 6-digit OTP, and proves their institution affiliation either through a matching institutional email domain or an admin-reviewed ID document.',
    ],
    [
        'q' => 'How does TutorConnect prevent double booking?',
        'a' => 'When you reserve a monthly plan or trial slot, the server locks the tutor schedule inside a single database transaction with a unique active-slot constraint. If even one date conflicts, the entire reservation rolls back and tells you exactly which dates are unavailable.',
    ],
    [
        'q' => 'Can I message a tutor before subscribing?',
        'a' => 'Yes. Click "Message tutor" on any tutor profile to send up to 3 pre-sales questions about their schedule or teaching style. Once the tutor replies — or once you subscribe — you can message freely.',
    ],
    [
        'q' => 'Can I reschedule or cancel a monthly plan?',
        'a' => 'Yes. Students or tutors can reschedule up to 2 classes per subscription at least 12 hours before class start time, to another open time inside the subscription period. Active subscriptions can also be cancelled with a reason, releasing all remaining slots.',
    ],
    [
        'q' => 'Can I book both online and in-person sessions?',
        'a' => 'Yes. Online sessions automatically generate a private Jitsi meeting link once confirmed, while in-person tutors list the teaching areas and safe venue types (campus, library, or public places) they serve.',
    ],
    [
        'q' => 'How do recorded courses, preview lessons, and certificates work?',
        'a' => 'Verified tutors publish self-paced video courses reviewed by admins. Any lesson marked as a free preview can be watched before enrolling. Once you complete 100% of lessons, TutorConnect automatically issues a verifiable completion certificate.',
    ],
    [
        'q' => 'How is pricing verified and card data protected at checkout?',
        'a' => 'All monthly plan and course prices are read directly from the server database inside an atomic transaction, and card input fields are never transmitted to or stored on TutorConnect servers.',
    ],
];
?>

<div class="accordion tc-faq-accordion mb-4" id="fullFaqAccordion">
    <?php foreach ($faqs as $idx => $item): ?>
        <?php $n = $idx + 1; $isFirst = ($idx === 0); ?>
        <div class="accordion-item tc-faq-item">
            <h2 class="accordion-header" id="fullFaqHead<?= $n ?>">
                <button
                    class="accordion-button tc-faq-btn<?= $isFirst ? '' : ' collapsed' ?>"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#fullFaqBody<?= $n ?>"
                    aria-expanded="<?= $isFirst ? 'true' : 'false' ?>"
                    aria-controls="fullFaqBody<?= $n ?>"
                >
                    <?= e($item['q']) ?>
                </button>
            </h2>
            <div
                id="fullFaqBody<?= $n ?>"
                class="accordion-collapse collapse<?= $isFirst ? ' show' : '' ?>"
                aria-labelledby="fullFaqHead<?= $n ?>"
                data-bs-parent="#fullFaqAccordion"
            >
                <div class="accordion-body tc-faq-body">
                    <?= e($item['a']) ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<section class="tc-card p-4 text-center">
    <p class="mb-2 fw-semibold">Still have questions?</p>
    <p class="small text-muted mb-3">Send us a message and our team will get back to you.</p>
    <a href="<?= e(url('contact')) ?>" class="btn btn-primary tc-touch-btn d-inline-flex align-items-center">
        <i class="bi bi-envelope me-1" aria-hidden="true"></i>Contact us
    </a>
</section>
