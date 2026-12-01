<?php
/**
 * Tutor Setup Stepper: Profile > Verification > Teaching areas > Submit
 *
 * Expected variables:
 *   $stepperCurrent string ('profile' | 'verification' | 'areas' | 'submit')
 *   $stepperDone array{profile?: bool, verification?: bool, areas?: bool, submit?: bool}
 */

$stepperCurrent = (string) ($stepperCurrent ?? 'profile');
$stepperDone = is_array($stepperDone ?? null) ? $stepperDone : [];

$stepperItems = [
    [
        'key' => 'profile',
        'label' => 'Profile',
        'href' => url('tutor/profile'),
        'done' => !empty($stepperDone['profile']),
    ],
    [
        'key' => 'verification',
        'label' => 'Verification',
        'href' => url('tutor/verification') . '#emailVerifyCard',
        'done' => !empty($stepperDone['verification']),
    ],
    [
        'key' => 'areas',
        'label' => 'Teaching areas',
        'href' => url('tutor/verification') . '#stepAreasCard',
        'done' => !empty($stepperDone['areas']),
    ],
    [
        'key' => 'submit',
        'label' => 'Submit',
        'href' => url('tutor/verification') . '#verifySubmitCard',
        'done' => !empty($stepperDone['submit']),
    ],
];
?>
<nav class="tc-setup-stepper mb-4" aria-label="Tutor setup progress">
    <ol class="tc-setup-stepper-list">
        <?php foreach ($stepperItems as $idx => $step): ?>
            <?php
            $isCurrent = $stepperCurrent === $step['key'];
            $isDone = (bool) $step['done'];
            $itemClass = 'tc-setup-step';
            if ($isCurrent) {
                $itemClass .= ' is-current';
            }
            if ($isDone) {
                $itemClass .= ' is-done';
            }
            ?>
            <li class="<?= e($itemClass) ?>" <?= $isCurrent ? 'aria-current="step"' : '' ?>>
                <a href="<?= e($step['href']) ?>" class="tc-setup-step-link">
                    <span class="tc-setup-step-num" aria-hidden="true">
                        <?php if ($isDone): ?>
                            <i class="bi bi-check-lg"></i>
                        <?php else: ?>
                            <?= $idx + 1 ?>
                        <?php endif; ?>
                    </span>
                    <span class="tc-setup-step-label"><?= e($step['label']) ?></span>
                </a>
            </li>
            <?php if ($idx < count($stepperItems) - 1): ?>
                <li class="tc-setup-step-sep" aria-hidden="true">
                    <i class="bi bi-chevron-right"></i>
                </li>
            <?php endif; ?>
        <?php endforeach; ?>
    </ol>
</nav>
