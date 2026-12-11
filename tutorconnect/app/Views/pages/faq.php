<?php
$headerEyebrow = 'Help center';
$headerTitle = 'Frequently asked questions';
$headerSubtitle = 'Quick, plain answers about monthly plans, verification, and courses.';
$headerActionLabel = 'Contact support';
$headerActionUrl = url('contact');
$headerActionClass = 'btn btn-primary';
$headerActionIcon = 'bi-envelope';
require dirname(__DIR__) . '/partials/page-header.php';

$faqs = [
    [
        'q' => 'How do monthly tutoring plans work?',
        'a' => 'Tutors offer 12-class and 15-class monthly plans (30, 45, 60, or 90 minutes per class). Pick a plan, choose 2–5 weekly days and open times, review your class dates (within 42 days), and confirm at checkout.',
    ],
    [
        'q' => 'How are tutors verified?',
        'a' => 'Every tutor confirms their email, phone number, and university ID before appearing in public search.',
    ],
    [
        'q' => 'How do you prevent double booking?',
        'a' => 'When you book a monthly plan, all of your class times are reserved together. If any date is already taken, we show you right away so you can pick another time.',
    ],
    [
        'q' => 'Can I message a tutor before subscribing?',
        'a' => 'Yes. Click "Message tutor" on any tutor profile to send up to 3 questions about their schedule or teaching style. Once they reply—or once you subscribe—you can chat freely.',
    ],
    [
        'q' => 'Can I reschedule or cancel a monthly plan?',
        'a' => 'Yes. You can reschedule up to 2 classes per subscription at least 12 hours before class starts, to another open time within your plan dates. You can also cancel an active plan anytime and reopen the remaining slots.',
    ],
    [
        'q' => 'Can I book both online and in-person sessions?',
        'a' => 'Yes. Online classes include a private Jitsi video link after confirmation, while in-person tutors list the areas and public venues (like a campus or library) they teach in.',
    ],
    [
        'q' => 'How do recorded courses and certificates work?',
        'a' => 'Watch any free preview lesson before enrolling. When you finish all lessons in a course, you automatically get a verifiable completion certificate.',
    ],
    [
        'q' => 'Is my payment and card information safe?',
        'a' => 'Prices are always checked on our server at checkout, and your card details are never stored.',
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
