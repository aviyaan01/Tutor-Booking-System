<?php
/**
 * SubscriptionService: atomic monthly subscription reservation, 15-minute pending auto-expiry,
 * and idempotent payment confirmation.
 *
 * Locking guarantees:
 * - Acquires FOR UPDATE lock on the tutor's tutor_profiles row to serialize concurrent
 *   subscription attempts for the same tutor without InnoDB gap-lock deadlocks.
 * - Acquires FOR UPDATE locks on overlapping availability_slots rows and enforces
 *   bookings.active_slot_id UNIQUE constraint across all reserved sessions in ONE transaction.
 */

namespace App\Services;

use App\Core\Database;
use App\Exceptions\SubscriptionActionException;
use App\Exceptions\SubscriptionConflictException;
use App\Models\Availability;
use App\Models\TutorPlan;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;

class SubscriptionService
{
    public const PENDING_TTL_MINUTES = 15;
    public const MAX_SPAN_DAYS = 42;
    public const MAX_RESCHEDULES = 2;
    public const RESCHEDULE_MIN_HOURS = 12;
    public const RENEWAL_WINDOW_DAYS = 3;

    private PDO $db;
    private Notifier $notifier;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->notifier = new Notifier($this->db);
    }

    /**
     * Atomically create a pending_payment subscription and reserve ALL session slots + bookings
     * in ONE database transaction. Rolls back completely and throws SubscriptionConflictException (409)
     * with exact conflicting dates if any single date is unavailable.
     *
     * @param int[]    $days      2..5 unique ISO weekdays (1=Mon .. 7=Sun)
     * @param string[] $times     Matching HH:MM start times in GMT+6 (Asia/Dhaka)
     * @return array<string, mixed> Created subscription summary with sessions
     *
     * @throws InvalidArgumentException
     * @throws SubscriptionConflictException
     * @throws RuntimeException
     */
    public function createPendingSubscription(
        int $studentId,
        int $tutorId,
        int $planId,
        array $days,
        array $times,
        string $startDate
    ): array {
        if ($studentId <= 0) {
            throw new SubscriptionActionException('not_logged_in', 'Please log in as a student to continue.', 401);
        }
        if ($tutorId <= 0) {
            throw new SubscriptionActionException('tutor_not_bookable', 'This tutor is not accepting new students right now.', 404);
        }
        if ($planId <= 0) {
            throw new SubscriptionActionException('plan_not_found', 'Please choose an active monthly plan to continue.', 422, ['focus_field' => 'plan']);
        }
        if ($studentId === $tutorId) {
            throw new SubscriptionActionException('own_profile', 'You cannot subscribe to your own tutor profile.', 403);
        }

        // Validate 2..5 unique weekdays + HH:MM start times
        if (count($days) < 2 || count($days) > 5) {
            throw new SubscriptionActionException('validation_error', 'Please select between 2 and 5 weekly days.', 422, ['focus_field' => 'days']);
        }
        if (count($times) !== count($days)) {
            throw new SubscriptionActionException('validation_error', 'Please choose a start time for every selected weekday.', 422, ['focus_field' => 'days']);
        }

        $dayTimeMap = [];
        foreach (array_values($days) as $idx => $dVal) {
            $dow = (int) $dVal;
            if ($dow < 1 || $dow > 7) {
                throw new SubscriptionActionException('validation_error', 'Please pick valid weekdays from Saturday to Friday.', 422, ['focus_field' => 'days']);
            }
            if (isset($dayTimeMap[$dow])) {
                throw new SubscriptionActionException('validation_error', 'Each weekday can only be selected once.', 422, ['focus_field' => 'days']);
            }
            $tStr = trim((string) (array_values($times)[$idx] ?? ''));
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $tStr)) {
                throw new SubscriptionActionException('validation_error', 'Please pick a valid start time for each day.', 422, ['focus_field' => 'days']);
            }
            $dayTimeMap[$dow] = $tStr;
        }

        // Validate start date in GMT+6 (tomorrow .. +30 days)
        $tzLocal = new DateTimeZone(Availability::SCHEDULE_TIMEZONE);
        $tzUtc = new DateTimeZone('UTC');
        $todayLocal = new DateTimeImmutable('today', $tzLocal);
        $minStart = $todayLocal->modify('+1 day');
        $maxStart = $todayLocal->modify('+30 days');

        $startObj = DateTimeImmutable::createFromFormat('!Y-m-d', trim($startDate), $tzLocal);
        if (!$startObj || $startObj->format('Y-m-d') !== trim($startDate)) {
            throw new SubscriptionActionException('validation_error', 'Please choose a valid start date.', 422, ['focus_field' => 'start_date']);
        }
        if ($startObj < $minStart || $startObj > $maxStart) {
            throw new SubscriptionActionException(
                'validation_error',
                'Start date must be between ' . $minStart->format('Y-m-d') . ' and ' . $maxStart->format('Y-m-d') . '.',
                422,
                ['focus_field' => 'start_date']
            );
        }

        $driver = (string) $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $forUpdate = $driver === 'sqlite' ? '' : ' FOR UPDATE';

        try {
            $this->db->beginTransaction();

            // 1. Serialize concurrent reservations for this tutor on an existing PK row (prevents gap-lock deadlocks)
            $tutorStmt = $this->db->prepare(
                "SELECT tp.user_id, tp.verified, tp.mode, u.status AS tutor_status, u.role AS tutor_role, u.name AS tutor_name
                 FROM tutor_profiles tp
                 INNER JOIN users u ON u.id = tp.user_id
                 WHERE tp.user_id = ?
                 LIMIT 1{$forUpdate}"
            );
            $tutorStmt->execute([$tutorId]);
            $tutorRow = $tutorStmt->fetch();

            if (
                !$tutorRow
                || (int) ($tutorRow['verified'] ?? 0) !== 1
                || ($tutorRow['tutor_status'] ?? '') !== 'active'
                || ($tutorRow['tutor_role'] ?? '') !== 'tutor'
            ) {
                throw new SubscriptionActionException(
                    'tutor_not_bookable',
                    'This tutor is not accepting new students right now.',
                    404
                );
            }

            // 2. Release any stale (>15 min) pending_payment subscriptions for this tutor inside the lock
            $this->expireStalePendingInternal($tutorId, null);

            // 3. Enforce "no duplicate active (or live pending_payment) subscription with the same tutor"
            $dupStmt = $this->db->prepare(
                "SELECT id, status
                 FROM subscriptions
                 WHERE student_id = ? AND tutor_id = ? AND status IN ('active', 'pending_payment')
                 LIMIT 1{$forUpdate}"
            );
            $dupStmt->execute([$studentId, $tutorId]);
            $dupRow = $dupStmt->fetch();
            if ($dupRow) {
                if (($dupRow['status'] ?? '') === 'pending_payment') {
                    throw new SubscriptionActionException(
                        'pending_payment_exists',
                        'You already have an unpaid checkout hold with this tutor.',
                        409,
                        ['subscription_id' => (int) $dupRow['id']]
                    );
                }
                throw new SubscriptionActionException(
                    'already_subscribed',
                    'You already have an active monthly subscription with this tutor.',
                    409,
                    ['subscription_id' => (int) $dupRow['id']]
                );
            }

            // 4. Load plan strictly from DB (never trust client price)
            $planStmt = $this->db->prepare(
                "SELECT id, tutor_id, classes_per_month, session_minutes, price, active
                 FROM tutor_plans
                 WHERE id = ? AND tutor_id = ?
                 LIMIT 1"
            );
            $planStmt->execute([$planId, $tutorId]);
            $plan = $planStmt->fetch();
            if (!$plan) {
                throw new SubscriptionActionException(
                    'plan_not_found',
                    'This plan is no longer available. Please choose another plan.',
                    404
                );
            }
            if (empty($plan['active'])) {
                throw new SubscriptionActionException(
                    'plan_disabled',
                    'This plan is no longer available. Please choose another plan.',
                    409
                );
            }

            $classesTotal = (int) $plan['classes_per_month'];
            $sessionMinutes = (int) $plan['session_minutes'];
            $totalPrice = round((float) $plan['price'], 2);
            $perClassPrice = round($totalPrice / max(1, $classesTotal), 2);

            // 5. Load tutor's active weekly windows grouped by day_of_week
            $availModel = new Availability($this->db);
            $windowsByDay = [];
            foreach ($availModel->getForTutor($tutorId, true) as $w) {
                $windowsByDay[(int) $w['day_of_week']][] = [
                    'start' => substr((string) $w['start_time'], 0, 5),
                    'end' => substr((string) $w['end_time'], 0, 5),
                ];
            }
            if (empty($windowsByDay)) {
                throw new SubscriptionActionException(
                    'tutor_not_bookable',
                    'This tutor has not set a weekly schedule yet and is not accepting new monthly plans.',
                    409
                );
            }

            // 6. Generate exact chronological session dates (max span 42 days)
            $plannedSessions = [];
            $nowTs = time();
            for ($offset = 0; $offset < self::MAX_SPAN_DAYS && count($plannedSessions) < $classesTotal; $offset++) {
                $curDate = $startObj->modify("+{$offset} days");
                $dow = (int) $curDate->format('N');
                if (!isset($dayTimeMap[$dow])) {
                    continue;
                }

                $dateStr = $curDate->format('Y-m-d');
                $startTimeLocal = $dayTimeMap[$dow];
                $startDtLocal = DateTimeImmutable::createFromFormat('Y-m-d H:i', $dateStr . ' ' . $startTimeLocal, $tzLocal);
                if (!$startDtLocal) {
                    continue;
                }
                $endDtLocal = $startDtLocal->modify("+{$sessionMinutes} minutes");

                $plannedSessions[] = [
                    'index' => count($plannedSessions) + 1,
                    'date' => $dateStr,
                    'day_of_week' => $dow,
                    'day_short' => $curDate->format('D'),
                    'day_label' => $curDate->format('D, M j, Y'),
                    'start_time' => $startTimeLocal,
                    'end_time' => $endDtLocal->format('H:i'),
                    'start_ts' => $startDtLocal->getTimestamp(),
                    'start_utc' => $startDtLocal->setTimezone($tzUtc)->format('Y-m-d H:i:s'),
                    'end_utc' => $endDtLocal->setTimezone($tzUtc)->format('Y-m-d H:i:s'),
                ];
            }

            if (count($plannedSessions) < $classesTotal) {
                throw new SubscriptionActionException(
                    'validation_error',
                    'Only ' . count($plannedSessions) . " of {$classesTotal} classes fit within " . self::MAX_SPAN_DAYS . ' days. Please select more weekly days.',
                    422,
                    ['focus_field' => 'days']
                );
            }

            // 7. Lock & verify EVERY planned session against weekly windows, availability_slots, and active bookings
            $conflicts = [];
            $reusableSlotIds = [];

            $slotOverlapStmt = $this->db->prepare(
                "SELECT id, start_time, end_time, status
                 FROM availability_slots
                 WHERE tutor_id = ? AND start_time < ? AND end_time > ?{$forUpdate}"
            );
            $bookingOverlapStmt = $this->db->prepare(
                "SELECT b.id
                 FROM bookings b
                 INNER JOIN availability_slots s ON s.id = b.slot_id
                 WHERE b.tutor_id = ?
                   AND b.status IN ('pending', 'confirmed')
                   AND s.start_time < ?
                   AND s.end_time > ?
                 LIMIT 1{$forUpdate}"
            );

            foreach ($plannedSessions as $sess) {
                $reason = null;

                if ($sess['start_ts'] <= $nowTs) {
                    $reason = 'Session time is in the past.';
                } elseif (!$this->isCoveredByWeeklyWindow($windowsByDay[$sess['day_of_week']] ?? [], $sess['start_time'], $sess['end_time'])) {
                    $reason = 'Outside the tutor\'s weekly recurring availability.';
                } else {
                    $slotOverlapStmt->execute([$tutorId, $sess['end_utc'], $sess['start_utc']]);
                    $overlappingSlots = $slotOverlapStmt->fetchAll();

                    $exactOpenId = null;
                    foreach ($overlappingSlots as $os) {
                        $osStatus = (string) ($os['status'] ?? '');
                        if ($osStatus === 'booked' || $osStatus === 'blocked') {
                            $reason = 'Already booked or blocked.';
                            break;
                        }
                        if (
                            $osStatus === 'open'
                            && (string) $os['start_time'] === $sess['start_utc']
                            && (string) $os['end_time'] === $sess['end_utc']
                        ) {
                            $exactOpenId = (int) $os['id'];
                        }
                    }

                    if ($reason === null) {
                        $bookingOverlapStmt->execute([$tutorId, $sess['end_utc'], $sess['start_utc']]);
                        if ($bookingOverlapStmt->fetchColumn()) {
                            $reason = 'Already reserved by another booking.';
                        }
                    }

                    if ($reason === null && $exactOpenId !== null) {
                        $reusableSlotIds[$sess['index']] = $exactOpenId;
                    }
                }

                if ($reason !== null) {
                    $conflicts[] = [
                        'index' => $sess['index'],
                        'date' => $sess['date'],
                        'day_short' => $sess['day_short'],
                        'day_label' => $sess['day_label'],
                        'start_time' => $sess['start_time'],
                        'end_time' => $sess['end_time'],
                        'reason' => $reason,
                    ];
                }
            }

            if (!empty($conflicts)) {
                $dateList = implode(', ', array_map(
                    static fn (array $c): string => $c['day_short'] . ' ' . $c['date'] . ' (' . $c['start_time'] . ')',
                    $conflicts
                ));
                throw new SubscriptionConflictException(
                    "One or more dates are unavailable: {$dateList}. Please change your days, times, or start date.",
                    $conflicts,
                    409
                );
            }

            // 8. Insert pending_payment subscription row
            $endDateStr = $plannedSessions[count($plannedSessions) - 1]['date'];
            $subStmt = $this->db->prepare(
                "INSERT INTO subscriptions
                    (student_id, tutor_id, plan_id, classes_total, classes_completed, price, session_minutes, start_date, end_date, status)
                 VALUES (?, ?, ?, ?, 0, ?, ?, ?, ?, 'pending_payment')"
            );
            $subStmt->execute([
                $studentId,
                $tutorId,
                $planId,
                $classesTotal,
                $totalPrice,
                $sessionMinutes,
                $startObj->format('Y-m-d'),
                $endDateStr,
            ]);
            $subscriptionId = (int) $this->db->lastInsertId();

            // 9. Reserve EVERY slot + insert EVERY booking atomically (enforcing UNIQUE active_slot_id)
            $insertSlotStmt = $this->db->prepare(
                "INSERT INTO availability_slots (tutor_id, start_time, end_time, status)
                 VALUES (?, ?, ?, 'booked')"
            );
            $claimSlotStmt = $this->db->prepare(
                "UPDATE availability_slots
                 SET status = 'booked'
                 WHERE id = ? AND status = 'open'"
            );
            $insertBookingStmt = $this->db->prepare(
                "INSERT INTO bookings
                    (student_id, tutor_id, slot_id, active_slot_id, subscription_id, status, price)
                 VALUES (?, ?, ?, ?, ?, 'pending', ?)"
            );

            foreach ($plannedSessions as $sess) {
                $slotId = $reusableSlotIds[$sess['index']] ?? null;
                if ($slotId !== null) {
                    $claimSlotStmt->execute([$slotId]);
                    if ($claimSlotStmt->rowCount() === 0) {
                        throw new SubscriptionConflictException(
                            "Slot on {$sess['day_label']} ({$sess['start_time']}) was just taken.",
                            [[
                                'index' => $sess['index'],
                                'date' => $sess['date'],
                                'day_short' => $sess['day_short'],
                                'day_label' => $sess['day_label'],
                                'start_time' => $sess['start_time'],
                                'end_time' => $sess['end_time'],
                                'reason' => 'Just reserved by another student.',
                            ]],
                            409
                        );
                    }
                } else {
                    $insertSlotStmt->execute([$tutorId, $sess['start_utc'], $sess['end_utc']]);
                    $slotId = (int) $this->db->lastInsertId();
                }

                try {
                    $insertBookingStmt->execute([
                        $studentId,
                        $tutorId,
                        $slotId,
                        $slotId,
                        $subscriptionId,
                        $perClassPrice,
                    ]);
                } catch (PDOException $e) {
                    if ((string) $e->getCode() === '23000') {
                        throw new SubscriptionConflictException(
                            "Slot on {$sess['day_label']} ({$sess['start_time']}) was just booked by someone else.",
                            [[
                                'index' => $sess['index'],
                                'date' => $sess['date'],
                                'day_short' => $sess['day_short'],
                                'day_label' => $sess['day_label'],
                                'start_time' => $sess['start_time'],
                                'end_time' => $sess['end_time'],
                                'reason' => 'Just reserved by another student.',
                            ]],
                            409,
                            $e
                        );
                    }
                    throw $e;
                }
            }

            $this->db->commit();

            return $this->findWithDetails($subscriptionId) ?? [
                'id' => $subscriptionId,
                'status' => 'pending_payment',
                'price' => $totalPrice,
            ];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Complete payment for a pending_payment subscription.
     * - Idempotent: repeating pay() on an already-active subscription returns the existing receipt.
     * - Auto-confirms all reserved subscription bookings (and generates Jitsi meeting links for online/both tutors)
     *   in the same transaction.
     * - Notifies both tutor and student on initial activation.
     *
     * @return array{subscription: array<string,mixed>, payment: array<string,mixed>, already_paid: bool}
     */
    public function pay(int $subscriptionId, int $studentId, string $method = 'card', ?string $walletNumber = null): array
    {
        if ($subscriptionId <= 0 || $studentId <= 0) {
            throw new InvalidArgumentException('Invalid subscription ID.', 422);
        }

        $methodCheck = PaymentMethods::validateAccount($method, $walletNumber);
        if (!$methodCheck['ok']) {
            throw new InvalidArgumentException((string) ($methodCheck['error'] ?? 'Invalid payment method.'), 422);
        }
        $paymentMethod = $methodCheck['method'];
        $paymentHint = $methodCheck['account_hint'];

        $driver = (string) $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $forUpdate = $driver === 'sqlite' ? '' : ' FOR UPDATE';
        $activatedNow = false;
        $paymentRow = null;

        try {
            $this->db->beginTransaction();

            $subStmt = $this->db->prepare(
                "SELECT s.*,
                        tu.name AS tutor_name,
                        su.name AS student_name,
                        tp.mode AS tutor_mode
                 FROM subscriptions s
                 INNER JOIN users tu ON tu.id = s.tutor_id
                 INNER JOIN users su ON su.id = s.student_id
                 LEFT JOIN tutor_profiles tp ON tp.user_id = s.tutor_id
                 WHERE s.id = ?
                 LIMIT 1{$forUpdate}"
            );
            $subStmt->execute([$subscriptionId]);
            $sub = $subStmt->fetch();

            if (!$sub) {
                throw new RuntimeException('Subscription not found.', 404);
            }
            if ((int) $sub['student_id'] !== $studentId) {
                throw new RuntimeException('You are not authorized to pay for this subscription.', 403);
            }

            $status = (string) ($sub['status'] ?? '');

            // Idempotent repeat check
            if ($status === 'active') {
                $payStmt = $this->db->prepare(
                    "SELECT id, subscription_id, student_id, amount, status, method, account_hint, reference, created_at
                     FROM subscription_payments
                     WHERE subscription_id = ? AND status = 'paid'
                     ORDER BY id DESC
                     LIMIT 1"
                );
                $payStmt->execute([$subscriptionId]);
                $paymentRow = $payStmt->fetch() ?: null;
                $this->db->commit();

                return [
                    'subscription' => $this->findWithDetails($subscriptionId) ?? $sub,
                    'payment' => $paymentRow ?? [
                        'reference' => 'SUB-' . $subscriptionId,
                        'amount' => (float) $sub['price'],
                        'status' => 'paid',
                        'method' => 'card',
                        'account_hint' => null,
                    ],
                    'already_paid' => true,
                ];
            }

            if ($status !== 'pending_payment') {
                throw new RuntimeException(
                    "This subscription cannot be paid because its status is '{$status}'.",
                    409
                );
            }

            // Check 15-minute expiry inside the lock
            $expCheckStmt = $this->db->prepare(
                "SELECT 1
                 FROM subscriptions
                 WHERE id = ? AND created_at <= (NOW() - INTERVAL ? MINUTE)
                 LIMIT 1"
            );
            $expCheckStmt->execute([$subscriptionId, self::PENDING_TTL_MINUTES]);
            if ($expCheckStmt->fetchColumn()) {
                $this->releasePendingSubscriptionLocked($subscriptionId);
                $this->db->commit();
                throw new RuntimeException(
                    'This checkout hold expired after 15 minutes and the slots were released. Please choose your schedule again.',
                    410
                );
            }

            // Price is read strictly from DB subscription record
            $amount = round((float) $sub['price'], 2);
            $reference = PaymentMethods::generateReference($paymentMethod, 'SUB-');

            $insPayStmt = $this->db->prepare(
                "INSERT INTO subscription_payments (subscription_id, student_id, amount, status, method, account_hint, reference)
                 VALUES (?, ?, ?, 'paid', ?, ?, ?)"
            );
            $insPayStmt->execute([$subscriptionId, $studentId, $amount, $paymentMethod, $paymentHint, $reference]);
            $paymentId = (int) $this->db->lastInsertId();

            $updSubStmt = $this->db->prepare(
                "UPDATE subscriptions
                 SET status = 'active'
                 WHERE id = ? AND status = 'pending_payment'"
            );
            $updSubStmt->execute([$subscriptionId]);

            // Auto-confirm all reserved bookings for this subscription (generate Jitsi links for online/both)
            $tutorMode = strtolower(trim((string) ($sub['tutor_mode'] ?? 'online')));
            $needsJitsi = in_array($tutorMode, ['online', 'both'], true);

            $bookIdsStmt = $this->db->prepare(
                "SELECT id FROM bookings WHERE subscription_id = ? AND status = 'pending'{$forUpdate}"
            );
            $bookIdsStmt->execute([$subscriptionId]);
            $bookingIds = $bookIdsStmt->fetchAll(PDO::FETCH_COLUMN);

            $confirmWithLinkStmt = $this->db->prepare(
                "UPDATE bookings SET status = 'confirmed', meeting_link = ? WHERE id = ?"
            );
            $confirmNoLinkStmt = $this->db->prepare(
                "UPDATE bookings SET status = 'confirmed' WHERE id = ?"
            );

            foreach ($bookingIds as $bid) {
                if ($needsJitsi) {
                    $link = $this->generateJitsiLink();
                    $confirmWithLinkStmt->execute([$link, (int) $bid]);
                } else {
                    $confirmNoLinkStmt->execute([(int) $bid]);
                }
            }

            $payFetchStmt = $this->db->prepare(
                "SELECT id, subscription_id, student_id, amount, status, method, account_hint, reference, created_at
                 FROM subscription_payments
                 WHERE id = ?
                 LIMIT 1"
            );
            $payFetchStmt->execute([$paymentId]);
            $paymentRow = $payFetchStmt->fetch() ?: [
                'id' => $paymentId,
                'subscription_id' => $subscriptionId,
                'student_id' => $studentId,
                'amount' => $amount,
                'status' => 'paid',
                'method' => $paymentMethod,
                'account_hint' => $paymentHint,
                'reference' => $reference,
            ];

            $this->db->commit();
            $activatedNow = true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $details = $this->findWithDetails($subscriptionId) ?? [];

        if ($activatedNow && !empty($details)) {
            $studentName = trim((string) ($details['student_name'] ?? 'A student'));
            $tutorName = trim((string) ($details['tutor_name'] ?? 'Your tutor'));
            $classesTotal = (int) ($details['classes_total'] ?? 0);
            $priceLabel = function_exists('money') ? money((float) ($details['price'] ?? 0)) : ('৳' . ($details['price'] ?? 0));
            $refStr = (string) ($paymentRow['reference'] ?? '');
            $paySummary = PaymentMethods::formatSummary(
                (string) ($paymentRow['method'] ?? $paymentMethod),
                $paymentRow['account_hint'] ?? $paymentHint
            );

            $this->safeNotify(fn () => $this->notifier->notify(
                (int) $details['tutor_id'],
                "New monthly subscription from {$studentName} ({$classesTotal} classes, {$priceLabel}, {$paySummary})."
            ));
            $this->safeNotify(fn () => $this->notifier->notify(
                (int) $details['student_id'],
                "Your monthly subscription with {$tutorName} ({$classesTotal} classes) is now active! {$paySummary}. Receipt: {$refStr}."
            ));

            try {
                $emailStmt = $this->db->prepare('SELECT email FROM users WHERE id = ? LIMIT 1');
                $emailStmt->execute([(int) $details['student_id']]);
                $studentEmail = trim((string) $emailStmt->fetchColumn());
                if ($studentEmail !== '') {
                    $baseUrl = rtrim((string) (defined('BASE_URL') ? BASE_URL : 'http://localhost:8000'), '/');
                    (new Mailer())->sendTemplate(
                        $studentEmail,
                        'Monthly plan active — ' . $tutorName,
                        'Your monthly plan is active!',
                        "Hi {$studentName},\n\nAll {$classesTotal} classes with {$tutorName} ({$priceLabel}) are confirmed.\nPayment method: {$paySummary}.\nReceipt reference: {$refStr}.",
                        'View my monthly plan',
                        "{$baseUrl}/student/subscriptions"
                    );
                }
            } catch (\Throwable $me) {
                if (function_exists('log_error')) {
                    log_error('SubscriptionService::pay confirmation mail failed', $me);
                }
            }
        }

        return [
            'subscription' => $details,
            'payment' => $paymentRow,
            'already_paid' => false,
        ];
    }

    /**
     * Expire all stale pending_payment subscriptions older than 15 minutes and release their slots.
     * Safe to invoke at read time or from cli/expire_pending_subscriptions.php.
     */
    public function expireStalePending(?int $tutorId = null, ?int $subscriptionId = null): int
    {
        try {
            $this->db->beginTransaction();
            $count = $this->expireStalePendingInternal($tutorId, $subscriptionId);
            $this->db->commit();
            return $count;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * List subscriptions for a student with full class schedules, progress, next class, and renewal state.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForStudent(int $studentId): array
    {
        return $this->listByParty('student_id', $studentId);
    }

    /**
     * List subscriptions for a tutor with full class schedules, progress, next class, and renewal state.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForTutor(int $tutorId): array
    {
        return $this->listByParty('tutor_id', $tutorId);
    }

    /**
     * Mark a single subscription class completed (tutor only, only after start_time).
     * Increments classes_completed; when classes_completed >= classes_total, marks the
     * subscription completed and notifies the student with a review prompt.
     *
     * @return array<string, mixed>
     */
    public function completeSession(
        int $subscriptionId,
        int $bookingId,
        int $tutorId,
        ?string $nowStr = null
    ): array {
        if ($subscriptionId <= 0 || $bookingId <= 0 || $tutorId <= 0) {
            throw new InvalidArgumentException('Invalid subscription or booking ID.', 422);
        }

        $nowTs = $nowStr !== null ? strtotime($nowStr) : time();
        $driver = (string) $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $forUpdate = $driver === 'sqlite' ? '' : ' FOR UPDATE';
        $subCompletedNow = false;
        $studentId = 0;
        $tutorName = 'Your tutor';
        $classesTotal = 0;
        $classesCompleted = 0;

        try {
            $this->db->beginTransaction();

            $subStmt = $this->db->prepare(
                "SELECT s.*, tu.name AS tutor_name
                 FROM subscriptions s
                 INNER JOIN users tu ON tu.id = s.tutor_id
                 WHERE s.id = ?
                 LIMIT 1{$forUpdate}"
            );
            $subStmt->execute([$subscriptionId]);
            $sub = $subStmt->fetch();
            if (!$sub) {
                throw new RuntimeException('Subscription not found.', 404);
            }
            if ((int) $sub['tutor_id'] !== $tutorId) {
                throw new RuntimeException('Only the assigned tutor can mark this class completed.', 403);
            }
            if (!in_array((string) $sub['status'], ['active', 'completed'], true)) {
                throw new RuntimeException('Cannot complete a class for a non-active subscription.', 409);
            }

            $bookStmt = $this->db->prepare(
                "SELECT b.id, b.status, b.subscription_id, sl.start_time, sl.end_time
                 FROM bookings b
                 INNER JOIN availability_slots sl ON sl.id = b.slot_id
                 WHERE b.id = ? AND b.subscription_id = ?
                 LIMIT 1{$forUpdate}"
            );
            $bookStmt->execute([$bookingId, $subscriptionId]);
            $booking = $bookStmt->fetch();
            if (!$booking) {
                throw new RuntimeException('Class session not found in this subscription.', 404);
            }

            if ((string) $booking['status'] === 'completed') {
                $this->db->commit();
                return [
                    'subscription' => $this->findWithDetails($subscriptionId),
                    'subscription_completed' => (string) $sub['status'] === 'completed',
                    'already_completed' => true,
                ];
            }

            if (!in_array((string) $booking['status'], ['confirmed', 'pending'], true)) {
                throw new RuntimeException('Only scheduled classes can be marked completed.', 422);
            }

            $startTs = strtotime((string) $booking['start_time'] . ' UTC');
            if ($startTs === false || $startTs > $nowTs) {
                throw new InvalidArgumentException('You can only mark a class completed after its start time has passed.', 422);
            }

            $this->db->prepare(
                "UPDATE bookings SET status = 'completed' WHERE id = ?"
            )->execute([$bookingId]);

            $cntStmt = $this->db->prepare(
                "SELECT COUNT(*) FROM bookings WHERE subscription_id = ? AND status = 'completed'"
            );
            $cntStmt->execute([$subscriptionId]);
            $classesCompleted = (int) $cntStmt->fetchColumn();
            $classesTotal = (int) $sub['classes_total'];
            $studentId = (int) $sub['student_id'];
            $tutorName = (string) ($sub['tutor_name'] ?? 'Your tutor');

            $newSubStatus = (string) $sub['status'];
            if ($classesCompleted >= $classesTotal && $newSubStatus === 'active') {
                $newSubStatus = 'completed';
                $subCompletedNow = true;
            }

            $this->db->prepare(
                "UPDATE subscriptions
                 SET classes_completed = ?, status = ?
                 WHERE id = ?"
            )->execute([$classesCompleted, $newSubStatus, $subscriptionId]);

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        if ($subCompletedNow && $studentId > 0) {
            $this->safeNotify(fn () => $this->notifier->notify(
                $studentId,
                "Congratulations! You completed all {$classesTotal} classes with {$tutorName}. Leave a review from your subscriptions page!"
            ));
        } elseif ($studentId > 0) {
            $this->safeNotify(fn () => $this->notifier->notify(
                $studentId,
                "{$tutorName} marked class {$classesCompleted}/{$classesTotal} as completed."
            ));
        }

        return [
            'subscription' => $this->findWithDetails($subscriptionId),
            'classes_completed' => $classesCompleted,
            'classes_total' => $classesTotal,
            'subscription_completed' => $subCompletedNow,
            'already_completed' => false,
        ];
    }

    /**
     * Reschedule a single class inside an active subscription (student or tutor).
     * Rules:
     * - Max 2 reschedules per subscription (reschedules_used < 2)
     * - At least 12 hours before current class start_time
     * - New date strictly inside [start_date, end_date] (GMT+6) and in the future
     * - Uses the same tutor_profiles + availability_slots FOR UPDATE + UNIQUE active_slot_id locking
     *
     * @return array<string, mixed>
     */
    public function rescheduleSession(
        int $subscriptionId,
        int $bookingId,
        int $actorUserId,
        string $newDate,
        string $newStartTime,
        ?string $nowStr = null
    ): array {
        if ($subscriptionId <= 0 || $bookingId <= 0 || $actorUserId <= 0) {
            throw new InvalidArgumentException('Invalid reschedule parameters.', 422);
        }

        $newDate = trim($newDate);
        $newStartTime = trim($newStartTime);
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $newStartTime)) {
            throw new InvalidArgumentException('New start time must be in HH:MM format.', 422);
        }

        $tzLocal = new DateTimeZone(Availability::SCHEDULE_TIMEZONE);
        $tzUtc = new DateTimeZone('UTC');
        $newDateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $newDate, $tzLocal);
        if (!$newDateObj || $newDateObj->format('Y-m-d') !== $newDate) {
            throw new InvalidArgumentException('New date must be in YYYY-MM-DD format.', 422);
        }

        $nowTs = $nowStr !== null ? strtotime($nowStr) : time();
        $driver = (string) $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $forUpdate = $driver === 'sqlite' ? '' : ' FOR UPDATE';
        $notifyUserId = 0;
        $notifyMsg = '';

        try {
            $this->db->beginTransaction();

            // Fetch subscription first to know tutor_id, then lock tutor_profiles first to avoid lock-order inversion
            $preSubStmt = $this->db->prepare("SELECT tutor_id FROM subscriptions WHERE id = ? LIMIT 1");
            $preSubStmt->execute([$subscriptionId]);
            $tutorId = (int) $preSubStmt->fetchColumn();
            if ($tutorId <= 0) {
                throw new RuntimeException('Subscription not found.', 404);
            }

            $this->db->prepare("SELECT user_id FROM tutor_profiles WHERE user_id = ? LIMIT 1{$forUpdate}")
                ->execute([$tutorId]);

            $subStmt = $this->db->prepare(
                "SELECT s.*, tu.name AS tutor_name, su.name AS student_name
                 FROM subscriptions s
                 INNER JOIN users tu ON tu.id = s.tutor_id
                 INNER JOIN users su ON su.id = s.student_id
                 WHERE s.id = ?
                 LIMIT 1{$forUpdate}"
            );
            $subStmt->execute([$subscriptionId]);
            $sub = $subStmt->fetch();
            if (!$sub) {
                throw new RuntimeException('Subscription not found.', 404);
            }

            $studentId = (int) $sub['student_id'];
            if ($actorUserId !== $studentId && $actorUserId !== $tutorId) {
                throw new RuntimeException('You are not authorized to reschedule this class.', 403);
            }

            if ((string) $sub['status'] !== 'active') {
                throw new RuntimeException('Only active subscriptions can be rescheduled.', 409);
            }

            $reschedUsed = (int) ($sub['reschedules_used'] ?? 0);
            if ($reschedUsed >= self::MAX_RESCHEDULES) {
                throw new InvalidArgumentException(
                    'Maximum reschedules (' . self::MAX_RESCHEDULES . ' per subscription) already used.',
                    422
                );
            }

            $startBound = (string) $sub['start_date'];
            $endBound = (string) $sub['end_date'];
            if ($newDate < $startBound || $newDate > $endBound) {
                throw new InvalidArgumentException(
                    "Rescheduled date must be inside the subscription period ({$startBound} to {$endBound}).",
                    422
                );
            }

            $bookStmt = $this->db->prepare(
                "SELECT b.id, b.slot_id, b.status, sl.start_time, sl.end_time
                 FROM bookings b
                 INNER JOIN availability_slots sl ON sl.id = b.slot_id
                 WHERE b.id = ? AND b.subscription_id = ?
                 LIMIT 1{$forUpdate}"
            );
            $bookStmt->execute([$bookingId, $subscriptionId]);
            $booking = $bookStmt->fetch();
            if (!$booking) {
                throw new RuntimeException('Class session not found in this subscription.', 404);
            }
            if (!in_array((string) $booking['status'], ['confirmed', 'pending'], true)) {
                throw new RuntimeException('Only upcoming scheduled classes can be rescheduled.', 422);
            }

            $oldStartTs = strtotime((string) $booking['start_time'] . ' UTC');
            if ($oldStartTs === false || ($oldStartTs - $nowTs) < (self::RESCHEDULE_MIN_HOURS * 3600)) {
                throw new InvalidArgumentException(
                    'Classes can only be rescheduled at least ' . self::RESCHEDULE_MIN_HOURS . ' hours before start time.',
                    422
                );
            }

            $sessionMinutes = (int) ($sub['session_minutes'] ?? 60);
            $newStartLocal = DateTimeImmutable::createFromFormat('Y-m-d H:i', $newDate . ' ' . $newStartTime, $tzLocal);
            if (!$newStartLocal) {
                throw new InvalidArgumentException('Invalid reschedule date/time.', 422);
            }
            $newEndLocal = $newStartLocal->modify("+{$sessionMinutes} minutes");
            if ($newStartLocal->getTimestamp() <= $nowTs) {
                throw new InvalidArgumentException('New class time must be in the future.', 422);
            }

            $newStartUtc = $newStartLocal->setTimezone($tzUtc)->format('Y-m-d H:i:s');
            $newEndUtc = $newEndLocal->setTimezone($tzUtc)->format('Y-m-d H:i:s');
            $oldSlotId = (int) $booking['slot_id'];

            // Verify weekly window covers new time
            $availModel = new Availability($this->db);
            $dow = (int) $newDateObj->format('N');
            $dayWindows = [];
            foreach ($availModel->getForTutorOnDay($tutorId, $dow) as $w) {
                $dayWindows[] = [
                    'start' => substr((string) $w['start_time'], 0, 5),
                    'end' => substr((string) $w['end_time'], 0, 5),
                ];
            }
            if (!$this->isCoveredByWeeklyWindow($dayWindows, $newStartTime, $newEndLocal->format('H:i'))) {
                throw new SubscriptionConflictException(
                    'Selected time is outside the tutor\'s weekly recurring availability.',
                    [],
                    409
                );
            }

            // Lock overlapping slots (excluding oldSlotId so moving slightly within same day doesn't self-conflict)
            $overlapStmt = $this->db->prepare(
                "SELECT id, start_time, end_time, status
                 FROM availability_slots
                 WHERE tutor_id = ? AND id <> ? AND start_time < ? AND end_time > ?{$forUpdate}"
            );
            $overlapStmt->execute([$tutorId, $oldSlotId, $newEndUtc, $newStartUtc]);
            $exactOpenSlotId = null;
            foreach ($overlapStmt->fetchAll() as $os) {
                $osStatus = (string) ($os['status'] ?? '');
                if ($osStatus === 'booked' || $osStatus === 'blocked') {
                    throw new SubscriptionConflictException('The chosen reschedule time is already booked or blocked.', [], 409);
                }
                if (
                    $osStatus === 'open'
                    && (string) $os['start_time'] === $newStartUtc
                    && (string) $os['end_time'] === $newEndUtc
                ) {
                    $exactOpenSlotId = (int) $os['id'];
                }
            }

            $bkOverlapStmt = $this->db->prepare(
                "SELECT b.id
                 FROM bookings b
                 INNER JOIN availability_slots sl ON sl.id = b.slot_id
                 WHERE b.tutor_id = ?
                   AND b.id <> ?
                   AND b.status IN ('pending', 'confirmed')
                   AND sl.start_time < ?
                   AND sl.end_time > ?
                 LIMIT 1{$forUpdate}"
            );
            $bkOverlapStmt->execute([$tutorId, $bookingId, $newEndUtc, $newStartUtc]);
            if ($bkOverlapStmt->fetchColumn()) {
                throw new SubscriptionConflictException('The chosen reschedule time conflicts with another booking.', [], 409);
            }

            // Reopen old slot
            $this->db->prepare("UPDATE availability_slots SET status = 'open' WHERE id = ?")
                ->execute([$oldSlotId]);

            // Claim or create new slot as booked
            if ($exactOpenSlotId !== null) {
                $claim = $this->db->prepare("UPDATE availability_slots SET status = 'booked' WHERE id = ? AND status = 'open'");
                $claim->execute([$exactOpenSlotId]);
                if ($claim->rowCount() === 0) {
                    throw new SubscriptionConflictException('Selected time slot was just taken.', [], 409);
                }
                $newSlotId = $exactOpenSlotId;
            } else {
                $this->db->prepare(
                    "INSERT INTO availability_slots (tutor_id, start_time, end_time, status)
                     VALUES (?, ?, ?, 'booked')"
                )->execute([$tutorId, $newStartUtc, $newEndUtc]);
                $newSlotId = (int) $this->db->lastInsertId();
            }

            try {
                $this->db->prepare(
                    "UPDATE bookings
                     SET slot_id = ?, active_slot_id = ?, rescheduled_at = NOW()
                     WHERE id = ?"
                )->execute([$newSlotId, $newSlotId, $bookingId]);
            } catch (PDOException $e) {
                if ((string) $e->getCode() === '23000') {
                    throw new SubscriptionConflictException('The chosen time slot was just booked by someone else.', [], 409, $e);
                }
                throw $e;
            }

            $this->db->prepare(
                "UPDATE subscriptions
                 SET reschedules_used = reschedules_used + 1
                 WHERE id = ?"
            )->execute([$subscriptionId]);

            $this->db->commit();

            $newWhen = $newStartLocal->format('D, M j \a\t H:i') . ' GMT+6';
            if ($actorUserId === $studentId) {
                $notifyUserId = $tutorId;
                $notifyMsg = ($sub['student_name'] ?? 'Your student') . " rescheduled a monthly class to {$newWhen}.";
            } else {
                $notifyUserId = $studentId;
                $notifyMsg = ($sub['tutor_name'] ?? 'Your tutor') . " rescheduled your monthly class to {$newWhen}.";
            }
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        if ($notifyUserId > 0 && $notifyMsg !== '') {
            $this->safeNotify(fn () => $this->notifier->notify($notifyUserId, $notifyMsg));
        }

        return [
            'subscription' => $this->findWithDetails($subscriptionId),
            'new_date' => $newDate,
            'new_start_time' => $newStartTime,
        ];
    }

    /**
     * Cancel an active subscription (student or tutor).
     * Cancels all remaining pending/confirmed classes, reopens their slots, stores reason,
     * and returns the pro-rated refund amount.
     *
     * @return array<string, mixed>
     */
    public function cancelSubscription(int $subscriptionId, int $actorUserId, string $reason): array
    {
        if ($subscriptionId <= 0 || $actorUserId <= 0) {
            throw new InvalidArgumentException('Invalid subscription ID.', 422);
        }

        $cleanReason = trim($reason);
        $len = mb_strlen($cleanReason);
        if ($len < 5 || $len > 255) {
            throw new InvalidArgumentException('Please provide a cancellation reason (5–255 characters).', 422);
        }

        $driver = (string) $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $forUpdate = $driver === 'sqlite' ? '' : ' FOR UPDATE';
        $notifyUserId = 0;
        $notifyMsg = '';
        $remainingClasses = 0;
        $simulatedRefund = 0.0;

        try {
            $this->db->beginTransaction();

            $subStmt = $this->db->prepare(
                "SELECT s.*, tu.name AS tutor_name, su.name AS student_name
                 FROM subscriptions s
                 INNER JOIN users tu ON tu.id = s.tutor_id
                 INNER JOIN users su ON su.id = s.student_id
                 WHERE s.id = ?
                 LIMIT 1{$forUpdate}"
            );
            $subStmt->execute([$subscriptionId]);
            $sub = $subStmt->fetch();
            if (!$sub) {
                throw new RuntimeException('Subscription not found.', 404);
            }

            $studentId = (int) $sub['student_id'];
            $tutorId = (int) $sub['tutor_id'];
            if ($actorUserId !== $studentId && $actorUserId !== $tutorId) {
                throw new RuntimeException('You are not authorized to cancel this subscription.', 403);
            }

            if ((string) $sub['status'] !== 'active') {
                throw new RuntimeException('Only active subscriptions can be cancelled.', 409);
            }

            $remStmt = $this->db->prepare(
                "SELECT COUNT(*)
                 FROM bookings
                 WHERE subscription_id = ? AND status IN ('pending', 'confirmed')"
            );
            $remStmt->execute([$subscriptionId]);
            $remainingClasses = (int) $remStmt->fetchColumn();

            $price = round((float) $sub['price'], 2);
            $classesTotal = max(1, (int) $sub['classes_total']);
            $simulatedRefund = round(($price / $classesTotal) * $remainingClasses, 2);

            // Reopen all remaining slots and cancel remaining bookings
            $this->db->prepare(
                "UPDATE availability_slots s
                 INNER JOIN bookings b ON b.slot_id = s.id
                 SET s.status = 'open'
                 WHERE b.subscription_id = ? AND b.status IN ('pending', 'confirmed')"
            )->execute([$subscriptionId]);

            $this->db->prepare(
                "UPDATE bookings
                 SET status = 'cancelled', active_slot_id = NULL
                 WHERE subscription_id = ? AND status IN ('pending', 'confirmed')"
            )->execute([$subscriptionId]);

            $this->db->prepare(
                "UPDATE subscriptions
                 SET status = 'cancelled', cancelled_reason = ?
                 WHERE id = ?"
            )->execute([$cleanReason, $subscriptionId]);

            $this->db->commit();

            if ($actorUserId === $studentId) {
                $notifyUserId = $tutorId;
                $notifyMsg = ($sub['student_name'] ?? 'A student') . " cancelled their monthly subscription ({$remainingClasses} remaining classes released). Reason: {$cleanReason}";
            } else {
                $notifyUserId = $studentId;
                $notifyMsg = ($sub['tutor_name'] ?? 'Your tutor') . " cancelled your monthly subscription ({$remainingClasses} remaining classes released). Reason: {$cleanReason}";
            }
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        if ($notifyUserId > 0 && $notifyMsg !== '') {
            $this->safeNotify(fn () => $this->notifier->notify($notifyUserId, $notifyMsg));
        }

        return [
            'subscription' => $this->findWithDetails($subscriptionId),
            'remaining_classes' => $remainingClasses,
            'simulated_refund' => $simulatedRefund,
            'simulated_refund_formatted' => function_exists('money') ? money($simulatedRefund) : ('৳' . $simulatedRefund),
        ];
    }

    /**
     * Send 3-day renewal reminders (in-app notification + Mailer email) for active subscriptions
     * ending within 3 days that have not been notified yet.
     */
    public function sendRenewalReminders(): int
    {
        $tzLocal = new DateTimeZone(Availability::SCHEDULE_TIMEZONE);
        $todayStr = (new DateTimeImmutable('today', $tzLocal))->format('Y-m-d');
        $windowEndStr = (new DateTimeImmutable('today', $tzLocal))
            ->modify('+' . self::RENEWAL_WINDOW_DAYS . ' days')
            ->format('Y-m-d');

        $stmt = $this->db->prepare(
            "SELECT s.id, s.student_id, s.tutor_id, s.plan_id, s.classes_total, s.end_date, s.price,
                    su.name AS student_name, su.email AS student_email,
                    tu.name AS tutor_name
             FROM subscriptions s
             INNER JOIN users su ON su.id = s.student_id
             INNER JOIN users tu ON tu.id = s.tutor_id
             WHERE s.status = 'active'
               AND s.renewal_notified_at IS NULL
               AND s.end_date >= ?
               AND s.end_date <= ?"
        );
        $stmt->execute([$todayStr, $windowEndStr]);
        $rows = $stmt->fetchAll();

        $mailer = new Mailer();
        $markStmt = $this->db->prepare(
            "UPDATE subscriptions
             SET renewal_notified_at = NOW()
             WHERE id = ? AND renewal_notified_at IS NULL"
        );

        $sent = 0;
        foreach ($rows as $row) {
            $subId = (int) $row['id'];
            $markStmt->execute([$subId]);
            if ($markStmt->rowCount() === 0) {
                continue;
            }

            $tutorId = (int) $row['tutor_id'];
            $planId = (int) $row['plan_id'];
            $tutorName = (string) ($row['tutor_name'] ?? 'your tutor');
            $studentName = (string) ($row['student_name'] ?? 'Student');
            $studentEmail = (string) ($row['student_email'] ?? '');
            $endDate = (string) ($row['end_date'] ?? '');
            $classesTotal = (int) ($row['classes_total'] ?? 12);

            $baseUrl = rtrim((string) (defined('APP_URL') ? APP_URL : 'http://localhost:8000'), '/');
            $renewLink = "{$baseUrl}/tutors/{$tutorId}?plan={$planId}#monthlyPlanCard";

            $this->safeNotify(fn () => $this->notifier->notify(
                (int) $row['student_id'],
                "Renew your monthly plan with {$tutorName} ({$classesTotal} classes) — ends on {$endDate}. Renew here: /tutors/{$tutorId}?plan={$planId}#monthlyPlanCard"
            ));

            if ($studentEmail !== '') {
                $subject = 'Renew your monthly plan — TutorConnect';
                $body = "Hi {$studentName},\n\n"
                    . "Your {$classesTotal}-class monthly plan with {$tutorName} ends on {$endDate}.\n"
                    . "Renew with the same plan pre-selected before your schedule expires.";
                try {
                    $mailer->sendTemplate(
                        $studentEmail,
                        $subject,
                        'Renew your monthly plan',
                        $body,
                        'Renew same plan',
                        $renewLink
                    );
                } catch (\Throwable $me) {
                    if (function_exists('log_error')) {
                        log_error('SubscriptionService::sendRenewalReminders mail failed', $me);
                    }
                }
            }

            $sent++;
        }

        return $sent;
    }

    /**
     * Mark overdue active subscriptions (end_date < today GMT+6) as expired and release any
     * remaining uncompleted future slots.
     */
    public function expireOverdueSubscriptions(): int
    {
        $tzLocal = new DateTimeZone(Availability::SCHEDULE_TIMEZONE);
        $todayStr = (new DateTimeImmutable('today', $tzLocal))->format('Y-m-d');
        $driver = (string) $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $forUpdate = $driver === 'sqlite' ? '' : ' FOR UPDATE';

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                "SELECT id FROM subscriptions
                 WHERE status = 'active' AND end_date < ?{$forUpdate}"
            );
            $stmt->execute([$todayStr]);
            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $updSub = $this->db->prepare(
                "UPDATE subscriptions SET status = 'expired' WHERE id = ? AND status = 'active'"
            );
            $reopenSlots = $this->db->prepare(
                "UPDATE availability_slots s
                 INNER JOIN bookings b ON b.slot_id = s.id
                 SET s.status = 'open'
                 WHERE b.subscription_id = ? AND b.status IN ('pending', 'confirmed')"
            );
            $cancelRemain = $this->db->prepare(
                "UPDATE bookings
                 SET status = 'cancelled', active_slot_id = NULL
                 WHERE subscription_id = ? AND status IN ('pending', 'confirmed')"
            );

            $count = 0;
            foreach ($ids as $sid) {
                $subId = (int) $sid;
                $updSub->execute([$subId]);
                if ($updSub->rowCount() > 0) {
                    $reopenSlots->execute([$subId]);
                    $cancelRemain->execute([$subId]);
                    $count++;
                }
            }

            $this->db->commit();
            return $count;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Shared list builder for student or tutor subscriptions.
     *
     * @return array<int, array<string, mixed>>
     */
    private function listByParty(string $column, int $userId): array
    {
        if ($userId <= 0 || !in_array($column, ['student_id', 'tutor_id'], true)) {
            return [];
        }

        // Release any stale pending_payment holds before listing
        try {
            $this->expireStalePending($column === 'tutor_id' ? $userId : null);
        } catch (\Throwable $e) {
            // Non-fatal
        }

        $stmt = $this->db->prepare(
            "SELECT s.*,
                    tu.name AS tutor_name,
                    tu.avatar AS tutor_avatar,
                    su.name AS student_name,
                    su.avatar AS student_avatar,
                    tp.mode AS tutor_mode
             FROM subscriptions s
             INNER JOIN users tu ON tu.id = s.tutor_id
             INNER JOIN users su ON su.id = s.student_id
             LEFT JOIN tutor_profiles tp ON tp.user_id = s.tutor_id
             WHERE s.{$column} = ?
               AND s.status <> 'pending_payment'
             ORDER BY FIELD(s.status, 'active', 'completed', 'cancelled', 'expired'), s.created_at DESC"
        );
        $stmt->execute([$userId]);
        $subs = $stmt->fetchAll();
        if (empty($subs)) {
            return [];
        }

        $tzUtc = new DateTimeZone('UTC');
        $tzLocal = new DateTimeZone(Availability::SCHEDULE_TIMEZONE);
        $todayStr = (new DateTimeImmutable('today', $tzLocal))->format('Y-m-d');
        $renewCutoffStr = (new DateTimeImmutable('today', $tzLocal))
            ->modify('+' . self::RENEWAL_WINDOW_DAYS . ' days')
            ->format('Y-m-d');
        $nowTs = time();

        $sessStmt = $this->db->prepare(
            "SELECT b.id AS booking_id, b.slot_id, b.status, b.price, b.meeting_link, b.rescheduled_at,
                    sl.start_time, sl.end_time,
                    r.id AS review_id
             FROM bookings b
             INNER JOIN availability_slots sl ON sl.id = b.slot_id
             LEFT JOIN reviews r ON r.booking_id = b.id
             WHERE b.subscription_id = ?
             ORDER BY sl.start_time ASC"
        );

        $results = [];
        foreach ($subs as $sub) {
            $subId = (int) $sub['id'];
            $status = (string) ($sub['status'] ?? 'active');
            $classesTotal = max(1, (int) ($sub['classes_total'] ?? 12));
            $classesCompleted = (int) ($sub['classes_completed'] ?? 0);
            $reschedUsed = (int) ($sub['reschedules_used'] ?? 0);
            $price = round((float) ($sub['price'] ?? 0), 2);
            $endDate = (string) ($sub['end_date'] ?? '');

            $sessStmt->execute([$subId]);
            $sessions = [];
            $nextSession = null;
            $remainingClasses = 0;
            $reviewableBookingId = null;
            $hasSubscriptionReview = false;
            $idx = 1;

            foreach ($sessStmt->fetchAll() as $row) {
                $bStatus = (string) ($row['status'] ?? 'pending');
                $sUtc = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $row['start_time'], $tzUtc);
                $eUtc = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $row['end_time'], $tzUtc);
                $startTs = $sUtc ? $sUtc->getTimestamp() : 0;
                $endTs = $eUtc ? $eUtc->getTimestamp() : 0;
                $sLocal = $sUtc ? $sUtc->setTimezone($tzLocal) : null;
                $eLocal = $eUtc ? $eUtc->setTimezone($tzLocal) : null;

                $isRescheduled = !empty($row['rescheduled_at']);
                if ($bStatus === 'completed') {
                    $displayStatus = 'completed';
                    if (!empty($row['review_id'])) {
                        $hasSubscriptionReview = true;
                    } elseif ($reviewableBookingId === null) {
                        $reviewableBookingId = (int) $row['booking_id'];
                    }
                } elseif ($bStatus === 'cancelled' || $bStatus === 'rejected') {
                    $displayStatus = 'cancelled';
                } elseif ($endTs > 0 && $endTs < $nowTs) {
                    $displayStatus = 'missed';
                } elseif ($isRescheduled) {
                    $displayStatus = 'rescheduled';
                } else {
                    $displayStatus = 'upcoming';
                }

                if (in_array($bStatus, ['pending', 'confirmed'], true)) {
                    $remainingClasses++;
                }

                $canComplete = ($status === 'active')
                    && in_array($bStatus, ['confirmed', 'pending'], true)
                    && $startTs > 0
                    && $startTs <= $nowTs;

                $canReschedule = ($status === 'active')
                    && in_array($bStatus, ['confirmed', 'pending'], true)
                    && $reschedUsed < self::MAX_RESCHEDULES
                    && $startTs > 0
                    && ($startTs - $nowTs) >= (self::RESCHEDULE_MIN_HOURS * 3600);

                $canJoin = ($bStatus === 'confirmed')
                    && !empty($row['meeting_link'])
                    && $startTs > 0
                    && $nowTs >= ($startTs - 600)
                    && $nowTs <= ($endTs + 900);

                $item = [
                    'index' => $idx++,
                    'booking_id' => (int) $row['booking_id'],
                    'slot_id' => (int) $row['slot_id'],
                    'status' => $bStatus,
                    'display_status' => $displayStatus,
                    'date' => $sLocal ? $sLocal->format('Y-m-d') : '',
                    'day_label' => $sLocal ? $sLocal->format('D, M j, Y') : (string) $row['start_time'],
                    'start_time' => $sLocal ? $sLocal->format('H:i') : '',
                    'end_time' => $eLocal ? $eLocal->format('H:i') : '',
                    'start_iso' => $sUtc ? $sUtc->format('c') : '',
                    'end_iso' => $eUtc ? $eUtc->format('c') : '',
                    'meeting_link' => $row['meeting_link'] ?? null,
                    'rescheduled_at' => $row['rescheduled_at'] ?? null,
                    'has_review' => !empty($row['review_id']),
                    'can_complete' => $canComplete,
                    'can_reschedule' => $canReschedule,
                    'can_join' => $canJoin,
                ];

                $sessions[] = $item;

                if (
                    $nextSession === null
                    && in_array($bStatus, ['confirmed', 'pending'], true)
                    && $endTs >= $nowTs
                ) {
                    $nextSession = $item;
                }
            }

            $renewalState = 'none';
            if ($status === 'active' && $endDate !== '' && $endDate <= $renewCutoffStr && $endDate >= $todayStr) {
                $renewalState = 'renew_soon';
            } elseif ($status === 'expired' || $status === 'completed') {
                $renewalState = 'renew_now';
            }

            $progressPct = (int) min(100, round(($classesCompleted / $classesTotal) * 100));
            $simulatedRefund = round(($price / $classesTotal) * $remainingClasses, 2);

            $sub['id'] = $subId;
            $sub['student_id'] = (int) $sub['student_id'];
            $sub['tutor_id'] = (int) $sub['tutor_id'];
            $sub['plan_id'] = (int) $sub['plan_id'];
            $sub['classes_total'] = $classesTotal;
            $sub['classes_completed'] = $classesCompleted;
            $sub['progress_pct'] = $progressPct;
            $sub['session_minutes'] = (int) $sub['session_minutes'];
            $sub['price'] = $price;
            $sub['per_class_price'] = round($price / $classesTotal, 2);
            $sub['reschedules_used'] = $reschedUsed;
            $sub['reschedules_left'] = max(0, self::MAX_RESCHEDULES - $reschedUsed);
            $sub['remaining_classes'] = $remainingClasses;
            $sub['simulated_refund'] = $simulatedRefund;
            $sub['renewal_state'] = $renewalState;
            $sub['renew_url'] = 'tutors/' . (int) $sub['tutor_id'] . '?plan=' . (int) $sub['plan_id'] . '#monthlyPlanCard';
            $sub['next_session'] = $nextSession;
            $sub['has_subscription_review'] = $hasSubscriptionReview;
            $sub['reviewable_booking_id'] = $hasSubscriptionReview ? null : $reviewableBookingId;
            $sub['sessions'] = $sessions;

            $results[] = $sub;
        }

        return $results;
    }

    /**
     * Pure deterministic helper: generate chronological class dates (GMT+6) up to maxSpanDays
     * until classesTotal is reached. Used by preview, reservation, and unit tests.
     *
     * @param array<int, string> $dayTimeMap ISO weekday (1..7) => HH:MM (GMT+6)
     * @return array{sessions: array<int, array<string, mixed>>, span_exceeded: bool, end_date: ?string}
     */
    public static function generateScheduleDates(
        string $startDate,
        array $dayTimeMap,
        int $classesTotal,
        int $sessionMinutes,
        int $maxSpanDays = self::MAX_SPAN_DAYS
    ): array {
        $tzLocal = new DateTimeZone(Availability::SCHEDULE_TIMEZONE);
        $tzUtc = new DateTimeZone('UTC');
        $startObj = DateTimeImmutable::createFromFormat('!Y-m-d', trim($startDate), $tzLocal);
        if (!$startObj || $classesTotal <= 0 || $sessionMinutes <= 0 || empty($dayTimeMap)) {
            return ['sessions' => [], 'span_exceeded' => true, 'end_date' => null];
        }

        $sessions = [];
        for ($offset = 0; $offset < $maxSpanDays && count($sessions) < $classesTotal; $offset++) {
            $curDate = $startObj->modify("+{$offset} days");
            $dow = (int) $curDate->format('N');
            if (!isset($dayTimeMap[$dow])) {
                continue;
            }
            $dateStr = $curDate->format('Y-m-d');
            $startTimeLocal = (string) $dayTimeMap[$dow];
            $startDtLocal = DateTimeImmutable::createFromFormat('Y-m-d H:i', $dateStr . ' ' . $startTimeLocal, $tzLocal);
            if (!$startDtLocal) {
                continue;
            }
            $endDtLocal = $startDtLocal->modify("+{$sessionMinutes} minutes");

            $sessions[] = [
                'index' => count($sessions) + 1,
                'date' => $dateStr,
                'day_of_week' => $dow,
                'day_short' => $curDate->format('D'),
                'day_label' => $curDate->format('D, M j, Y'),
                'start_time' => $startTimeLocal,
                'end_time' => $endDtLocal->format('H:i'),
                'start_ts' => $startDtLocal->getTimestamp(),
                'end_ts' => $endDtLocal->getTimestamp(),
                'start_utc' => $startDtLocal->setTimezone($tzUtc)->format('Y-m-d H:i:s'),
                'end_utc' => $endDtLocal->setTimezone($tzUtc)->format('Y-m-d H:i:s'),
            ];
        }

        $endDate = !empty($sessions) ? $sessions[count($sessions) - 1]['date'] : null;
        return [
            'sessions' => $sessions,
            'span_exceeded' => count($sessions) < $classesTotal,
            'end_date' => $endDate,
        ];
    }

    /**
     * Pure deterministic helper: detect schedule sessions overlapping any busy UTC interval.
     *
     * @param array<int, array<string, mixed>> $sessions Output of generateScheduleDates()['sessions']
     * @param array<int, array{0: string, 1: string}> $busyUtcIntervals List of [start_utc, end_utc]
     * @return array<int, array<string, mixed>> Conflicting sessions
     */
    public static function detectScheduleConflicts(array $sessions, array $busyUtcIntervals): array
    {
        $tzUtc = new DateTimeZone('UTC');
        $busyTs = [];
        foreach ($busyUtcIntervals as $pair) {
            $bStart = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) ($pair[0] ?? ''), $tzUtc);
            $bEnd = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) ($pair[1] ?? ''), $tzUtc);
            if ($bStart && $bEnd && $bEnd > $bStart) {
                $busyTs[] = [$bStart->getTimestamp(), $bEnd->getTimestamp()];
            }
        }

        $conflicts = [];
        foreach ($sessions as $sess) {
            $sStart = (int) ($sess['start_ts'] ?? 0);
            $sEnd = (int) ($sess['end_ts'] ?? 0);
            foreach ($busyTs as [$bStart, $bEnd]) {
                if ($bStart < $sEnd && $bEnd > $sStart) {
                    $conflicts[] = $sess;
                    break;
                }
            }
        }
        return $conflicts;
    }

    /**
     * Tutor monthly subscription earnings & analytics from subscription_payments.
     *
     * @return array<string, mixed>
     */
    public function getTutorAnalytics(int $tutorId): array
    {
        $commissionPct = defined('COMMISSION_PERCENT') ? max(0, min(100, (int) COMMISSION_PERCENT)) : 10;
        $netMultiplier = (100 - $commissionPct) / 100.0;

        $thisMonthStart = gmdate('Y-m-01 00:00:00');
        $lastMonthStart = gmdate('Y-m-01 00:00:00', strtotime('first day of last month UTC'));

        $stmt = $this->db->prepare(
            "SELECT
                COALESCE(SUM(sp.amount), 0) AS gross_total,
                COALESCE(SUM(CASE WHEN sp.created_at >= ? THEN sp.amount ELSE 0 END), 0) AS this_month_gross,
                COALESCE(SUM(CASE WHEN sp.created_at >= ? AND sp.created_at < ? THEN sp.amount ELSE 0 END), 0) AS last_month_gross
             FROM subscription_payments sp
             INNER JOIN subscriptions s ON s.id = sp.subscription_id
             WHERE s.tutor_id = ? AND sp.status = 'paid'"
        );
        $stmt->execute([$thisMonthStart, $lastMonthStart, $thisMonthStart, $tutorId]);
        $agg = $stmt->fetch() ?: [];

        $grossTotal = round((float) ($agg['gross_total'] ?? 0), 2);
        $netTotal = round($grossTotal * $netMultiplier, 2);
        $thisMonthGross = round((float) ($agg['this_month_gross'] ?? 0), 2);
        $thisMonthNet = round($thisMonthGross * $netMultiplier, 2);
        $lastMonthGross = round((float) ($agg['last_month_gross'] ?? 0), 2);
        $lastMonthNet = round($lastMonthGross * $netMultiplier, 2);

        $activeStmt = $this->db->prepare(
            "SELECT COUNT(DISTINCT student_id)
             FROM subscriptions
             WHERE tutor_id = ? AND status = 'active'"
        );
        $activeStmt->execute([$tutorId]);
        $activeStudents = (int) $activeStmt->fetchColumn();

        // 14-day revenue per day series (UTC)
        $start14 = gmdate('Y-m-d 00:00:00', strtotime('-13 days UTC'));
        $dailyStmt = $this->db->prepare(
            "SELECT DATE(sp.created_at) AS pay_date, COALESCE(SUM(sp.amount), 0) AS gross
             FROM subscription_payments sp
             INNER JOIN subscriptions s ON s.id = sp.subscription_id
             WHERE s.tutor_id = ? AND sp.status = 'paid' AND sp.created_at >= ?
             GROUP BY DATE(sp.created_at)
             ORDER BY pay_date ASC"
        );
        $dailyStmt->execute([$tutorId, $start14]);
        $dailyMap = [];
        foreach ($dailyStmt->fetchAll() as $row) {
            $dailyMap[(string) $row['pay_date']] = round((float) $row['gross'], 2);
        }

        $revenuePerDay = [];
        for ($i = 13; $i >= 0; $i--) {
            $dKey = gmdate('Y-m-d', strtotime("-{$i} days UTC"));
            $g = $dailyMap[$dKey] ?? 0.0;
            $revenuePerDay[] = [
                'date' => $dKey,
                'gross' => $g,
                'net' => round($g * $netMultiplier, 2),
            ];
        }

        return [
            'commission_percent' => $commissionPct,
            'gross_total' => $grossTotal,
            'net_total' => $netTotal,
            'this_month_gross' => $thisMonthGross,
            'this_month_net' => $thisMonthNet,
            'last_month_gross' => $lastMonthGross,
            'last_month_net' => $lastMonthNet,
            'active_students' => $activeStudents,
            'revenue_per_day' => $revenuePerDay,
        ];
    }

    /**
     * Platform-wide subscription analytics for Admin Dashboard.
     *
     * @return array<string, mixed>
     */
    public function getAdminAnalytics(): array
    {
        $revStmt = $this->db->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM subscription_payments WHERE status = 'paid'"
        );
        $revStmt->execute();
        $totalSubRevenue = round((float) $revStmt->fetchColumn(), 2);

        $activeStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM subscriptions WHERE status = 'active'"
        );
        $activeStmt->execute();
        $activeSubs = (int) $activeStmt->fetchColumn();

        $start14 = gmdate('Y-m-d 00:00:00', strtotime('-13 days UTC'));
        $dailyStmt = $this->db->prepare(
            "SELECT DATE(created_at) AS sub_date, COUNT(*) AS cnt
             FROM subscriptions
             WHERE status <> 'pending_payment' AND created_at >= ?
             GROUP BY DATE(created_at)
             ORDER BY sub_date ASC"
        );
        $dailyStmt->execute([$start14]);
        $dailyMap = [];
        foreach ($dailyStmt->fetchAll() as $row) {
            $dailyMap[(string) $row['sub_date']] = (int) $row['cnt'];
        }

        $newSubsPerDay = [];
        for ($i = 13; $i >= 0; $i--) {
            $dKey = gmdate('Y-m-d', strtotime("-{$i} days UTC"));
            $newSubsPerDay[] = [
                'date' => $dKey,
                'count' => $dailyMap[$dKey] ?? 0,
            ];
        }

        return [
            'total_subscription_revenue' => $totalSubRevenue,
            'active_subscriptions' => $activeSubs,
            'new_subscriptions_per_day' => $newSubsPerDay,
        ];
    }

    /**
     * Fetch a subscription with tutor, student, latest paid receipt, and chronological sessions.
     * Runs lazy 15-minute expiry check first for pending_payment rows.
     */
    public function findWithDetails(int $subscriptionId): ?array
    {
        if ($subscriptionId <= 0) {
            return null;
        }

        // Read-time auto-expiry check for this subscription
        try {
            $this->expireStalePending(null, $subscriptionId);
        } catch (\Throwable $e) {
            if (function_exists('log_error')) {
                log_error('SubscriptionService::findWithDetails lazy expiry failed', $e);
            }
        }

        $stmt = $this->db->prepare(
            "SELECT s.*,
                    tu.name AS tutor_name,
                    tu.avatar AS tutor_avatar,
                    su.name AS student_name,
                    tp.mode AS tutor_mode
             FROM subscriptions s
             INNER JOIN users tu ON tu.id = s.tutor_id
             INNER JOIN users su ON su.id = s.student_id
             LEFT JOIN tutor_profiles tp ON tp.user_id = s.tutor_id
             WHERE s.id = ?
             LIMIT 1"
        );
        $stmt->execute([$subscriptionId]);
        $sub = $stmt->fetch();
        if (!$sub) {
            return null;
        }

        $tzUtc = new DateTimeZone('UTC');
        $tzLocal = new DateTimeZone(Availability::SCHEDULE_TIMEZONE);

        $sessStmt = $this->db->prepare(
            "SELECT b.id AS booking_id, b.slot_id, b.status, b.price, b.meeting_link,
                    sl.start_time, sl.end_time
             FROM bookings b
             INNER JOIN availability_slots sl ON sl.id = b.slot_id
             WHERE b.subscription_id = ?
             ORDER BY sl.start_time ASC"
        );
        $sessStmt->execute([$subscriptionId]);

        $sessions = [];
        $idx = 1;
        foreach ($sessStmt->fetchAll() as $row) {
            $sUtc = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $row['start_time'], $tzUtc);
            $eUtc = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $row['end_time'], $tzUtc);
            $sLocal = $sUtc ? $sUtc->setTimezone($tzLocal) : null;
            $eLocal = $eUtc ? $eUtc->setTimezone($tzLocal) : null;

            $sessions[] = [
                'index' => $idx++,
                'booking_id' => (int) $row['booking_id'],
                'slot_id' => (int) $row['slot_id'],
                'status' => (string) $row['status'],
                'date' => $sLocal ? $sLocal->format('Y-m-d') : '',
                'day_label' => $sLocal ? $sLocal->format('D, M j, Y') : (string) $row['start_time'],
                'start_time' => $sLocal ? $sLocal->format('H:i') : '',
                'end_time' => $eLocal ? $eLocal->format('H:i') : '',
                'meeting_link' => $row['meeting_link'] ?? null,
            ];
        }

        $payStmt = $this->db->prepare(
            "SELECT id, subscription_id, student_id, amount, status, method, account_hint, reference, created_at
             FROM subscription_payments
             WHERE subscription_id = ? AND status = 'paid'
             ORDER BY id DESC
             LIMIT 1"
        );
        $payStmt->execute([$subscriptionId]);
        $payment = $payStmt->fetch() ?: null;

        $sub['id'] = (int) $sub['id'];
        $sub['student_id'] = (int) $sub['student_id'];
        $sub['tutor_id'] = (int) $sub['tutor_id'];
        $sub['plan_id'] = (int) $sub['plan_id'];
        $sub['classes_total'] = (int) $sub['classes_total'];
        $sub['classes_completed'] = (int) $sub['classes_completed'];
        $sub['session_minutes'] = (int) $sub['session_minutes'];
        $sub['price'] = round((float) $sub['price'], 2);
        $sub['per_class_price'] = round($sub['price'] / max(1, $sub['classes_total']), 2);
        $sub['sessions'] = $sessions;
        $sub['payment'] = $payment;

        return $sub;
    }

    /**
     * Internal helper (must be called inside an active transaction).
     */
    private function expireStalePendingInternal(?int $tutorId, ?int $subscriptionId): int
    {
        $driver = (string) $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $forUpdate = $driver === 'sqlite' ? '' : ' FOR UPDATE';

        $sql = "SELECT id FROM subscriptions
                WHERE status = 'pending_payment'
                  AND created_at <= (NOW() - INTERVAL ? MINUTE)";
        $params = [self::PENDING_TTL_MINUTES];

        if ($tutorId !== null) {
            $sql .= ' AND tutor_id = ?';
            $params[] = $tutorId;
        }
        if ($subscriptionId !== null) {
            $sql .= ' AND id = ?';
            $params[] = $subscriptionId;
        }
        $sql .= $forUpdate;

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $expiredCount = 0;
        foreach ($ids as $sid) {
            $this->releasePendingSubscriptionLocked((int) $sid);
            $expiredCount++;
        }

        return $expiredCount;
    }

    /**
     * Mark a locked pending_payment subscription expired and release all its booked slots & bookings.
     */
    private function releasePendingSubscriptionLocked(int $subscriptionId): void
    {
        $this->db->prepare(
            "UPDATE subscriptions
             SET status = 'expired'
             WHERE id = ? AND status = 'pending_payment'"
        )->execute([$subscriptionId]);

        $this->db->prepare(
            "UPDATE availability_slots s
             INNER JOIN bookings b ON b.slot_id = s.id
             SET s.status = 'open'
             WHERE b.subscription_id = ? AND b.status IN ('pending', 'confirmed')"
        )->execute([$subscriptionId]);

        $this->db->prepare(
            "UPDATE bookings
             SET status = 'cancelled', active_slot_id = NULL
             WHERE subscription_id = ? AND status IN ('pending', 'confirmed')"
        )->execute([$subscriptionId]);
    }

    /**
     * @param array<int, array{start: string, end: string}> $windows
     */
    private function isCoveredByWeeklyWindow(array $windows, string $startHHMM, string $endHHMM): bool
    {
        foreach ($windows as $win) {
            if ($startHHMM >= $win['start'] && $endHHMM <= $win['end']) {
                return true;
            }
        }
        return false;
    }

    private function generateJitsiLink(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $max = strlen($chars) - 1;
        $suffix = '';
        for ($i = 0; $i < 12; $i++) {
            $suffix .= $chars[random_int(0, $max)];
        }
        return 'https://meet.jit.si/TutorConnect-' . $suffix;
    }

    private function safeNotify(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            if (function_exists('log_error')) {
                log_error('SubscriptionService notification dispatch failed', $e);
            }
        }
    }
}
