<?php
/**
 * TutorPlanController: tutor monthly plan management (GET/POST /tutor/plans).
 * Verified tutors publish 12 and/or 15 class monthly plans + optional 1-hour trial session rate.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\TutorPlan;
use App\Models\TutorProfile;

class TutorPlanController extends Controller
{
    /**
     * GET /tutor/plans — display the 12-class and 15-class monthly plan editor cards.
     */
    public function index(): void
    {
        $tutor = $this->requireRole(['tutor'], false);
        $tutorId = (int) $tutor['id'];

        try {
            $profile = (new TutorProfile())->findByUserId($tutorId) ?? [];
            $isVerified = ((int) ($profile['verified'] ?? 0) === 1);
            $plansByCount = (new TutorPlan())->getKeyedForTutor($tutorId);
            $trialEnabledFlag = defined('TRIAL_ENABLED') ? (bool) TRIAL_ENABLED : true;
            $trialRate = round((float) ($profile['hourly_rate'] ?? 0), 2);

            $this->render('tutor/plans', [
                'pageTitle' => 'Monthly Plans',
                'profile' => $profile,
                'isVerified' => $isVerified,
                'plansByCount' => $plansByCount,
                'trialEnabledFlag' => $trialEnabledFlag,
                'trialRate' => $trialRate,
                'errors' => [],
            ]);
        } catch (\Throwable $e) {
            log_error('TutorPlanController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * POST /tutor/plans — validate and save the tutor's 12 & 15 class monthly plans (verified tutors only).
     */
    public function save(): void
    {
        $this->requireCsrf(false);
        $tutor = $this->requireRole(['tutor'], false);
        $tutorId = (int) $tutor['id'];

        try {
            $profile = (new TutorProfile())->findByUserId($tutorId) ?? [];
            $isVerified = ((int) ($profile['verified'] ?? 0) === 1);

            if (!$isVerified) {
                http_response_code(403);
                flash('error', 'Only verified tutors can publish monthly plans. Complete verification first.');
                $this->redirect('tutor/plans');
            }

            $plansToSave = [];
            $errors = [];
            $activeCount = 0;
            $existingKeyed = (new TutorPlan())->getKeyedForTutor($tutorId);

            foreach (TutorPlan::ALLOWED_CLASSES as $cpm) {
                $prefix = 'plan_' . $cpm;
                $enabled = !empty($_POST[$prefix . '_active']);
                $rawPrice = trim((string) ($_POST[$prefix . '_price'] ?? ''));
                $rawMinutes = trim((string) ($_POST[$prefix . '_minutes'] ?? '60'));

                $minutes = ctype_digit($rawMinutes) ? (int) $rawMinutes : 0;
                if (!in_array($minutes, TutorPlan::ALLOWED_MINUTES, true)) {
                    $errors[$prefix . '_minutes'] = "Select a valid session length (30, 45, 60, or 90 min) for the {$cpm}-class plan.";
                }

                // If enabled, price is strictly required within [500, 50000].
                // If disabled, update existing plan to inactive (or keep valid price if entered).
                $priceVal = null;
                if ($rawPrice !== '') {
                    if (!is_numeric($rawPrice)) {
                        $errors[$prefix . '_price'] = "Enter a valid numeric BDT price for the {$cpm}-class plan.";
                    } else {
                        $priceVal = round((float) $rawPrice, 2);
                        if ($priceVal < TutorPlan::MIN_PRICE || $priceVal > TutorPlan::MAX_PRICE) {
                            $errors[$prefix . '_price'] = sprintf(
                                '%d-class monthly price must be between %s and %s.',
                                $cpm,
                                money(TutorPlan::MIN_PRICE),
                                money(TutorPlan::MAX_PRICE)
                            );
                        }
                    }
                } elseif ($enabled) {
                    $errors[$prefix . '_price'] = "Monthly price is required when the {$cpm}-class plan is enabled.";
                } elseif ($existingKeyed[$cpm] !== null) {
                    $priceVal = (float) $existingKeyed[$cpm]['price'];
                }

                if ($enabled) {
                    $activeCount++;
                }

                if ($priceVal !== null && in_array($minutes, TutorPlan::ALLOWED_MINUTES, true)) {
                    $plansToSave[] = [
                        'classes_per_month' => $cpm,
                        'session_minutes' => $minutes,
                        'price' => $priceVal,
                        'active' => $enabled,
                    ];
                }
            }

            if ($activeCount < 1) {
                $errors['general'] = 'At least one monthly plan (12 or 15 classes/month) must be enabled so students can book with you.';
            }

            $trialEnabledFlag = defined('TRIAL_ENABLED') ? (bool) TRIAL_ENABLED : true;
            $trialHourlyRate = null;
            if ($trialEnabledFlag) {
                $trialActive = !empty($_POST['trial_active']);
                if (!$trialActive) {
                    $trialHourlyRate = 0.00;
                } else {
                    $rawTrial = trim((string) ($_POST['trial_price'] ?? ''));
                    $minTrial = defined('MIN_HOURLY_RATE') ? (float) MIN_HOURLY_RATE : 100.0;
                    $maxTrial = defined('MAX_HOURLY_RATE') ? (float) MAX_HOURLY_RATE : 20000.0;
                    if ($rawTrial === '' || !is_numeric($rawTrial)) {
                        $errors['trial_price'] = 'Enter a valid trial session price when trial sessions are enabled.';
                    } else {
                        $trialVal = round((float) $rawTrial, 2);
                        if ($trialVal < $minTrial || $trialVal > $maxTrial) {
                            $errors['trial_price'] = 'Trial session price must be between ' . money($minTrial) . ' and ' . money($maxTrial) . '.';
                        } else {
                            $trialHourlyRate = $trialVal;
                        }
                    }
                }
            }

            if (!empty($errors)) {
                http_response_code(422);
                $this->render('tutor/plans', [
                    'pageTitle' => 'Monthly Plans',
                    'profile' => $profile,
                    'isVerified' => $isVerified,
                    'plansByCount' => $existingKeyed,
                    'trialEnabledFlag' => $trialEnabledFlag,
                    'trialRate' => $trialHourlyRate !== null ? $trialHourlyRate : (float) ($profile['hourly_rate'] ?? 0),
                    'errors' => $errors,
                    'submittedPost' => $_POST,
                ]);
                return;
            }

            (new TutorPlan())->saveAllForTutor($tutorId, $plansToSave, $trialHourlyRate);
            flash('success', 'Your monthly tutoring plans have been saved.');
            $this->redirect('tutor/plans');
        } catch (\Throwable $e) {
            log_error('TutorPlanController::save failed', $e);
            flash('error', 'Could not save monthly plans. Please try again.');
            $this->redirect('tutor/plans');
        }
    }
}
