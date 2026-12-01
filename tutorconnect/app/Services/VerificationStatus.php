<?php
/**
 * VerificationStatus: central state machine for tutor_profiles.verification_status
 * and badge computation (Email verified, Phone verified, Institution verified, Fully verified).
 */

namespace App\Services;

use App\Core\Database;
use PDO;

class VerificationStatus
{
    public const UNVERIFIED = 'unverified';
    public const PENDING = 'pending';
    public const VERIFIED = 'verified';
    public const REJECTED = 'rejected';
    public const EXPIRED = 'expired';

    public const VALID_STATUSES = [
        self::UNVERIFIED,
        self::PENDING,
        self::VERIFIED,
        self::REJECTED,
        self::EXPIRED,
    ];

    /**
     * Allowed verification_status transitions:
     *   unverified -> pending
     *   pending    -> verified | rejected
     *   verified   -> expired (student tutors only)
     *   rejected   -> pending (resubmit)
     *   expired    -> pending (resubmit)
     */
    public const TRANSITIONS = [
        self::UNVERIFIED => [self::PENDING],
        self::PENDING => [self::VERIFIED, self::REJECTED],
        self::VERIFIED => [self::EXPIRED, self::REJECTED],
        self::REJECTED => [self::PENDING],
        self::EXPIRED => [self::PENDING],
    ];

    /**
     * Check whether transitioning from $from to $to is permitted.
     * Enforces that verified -> expired is only valid for student tutors when $tutorType is supplied.
     */
    public static function canTransition(string $from, string $to, ?string $tutorType = null): bool
    {
        $fromNorm = strtolower(trim($from));
        $toNorm = strtolower(trim($to));
        $allowed = self::TRANSITIONS[$fromNorm] ?? [];

        if (!in_array($toNorm, $allowed, true)) {
            return false;
        }

        if ($fromNorm === self::VERIFIED && $toNorm === self::EXPIRED && $tutorType !== null) {
            return strtolower(trim($tutorType)) === 'student';
        }

        return true;
    }

    /**
     * Recompute verification sub-badges from a joined tutor row (users + tutor_profiles + institutions).
     *
     * @return array{
     *   email_verified: bool,
     *   phone_verified: bool,
     *   institution_verified: bool,
     *   fully_verified: bool,
     *   is_expired: bool,
     *   verification_status: string,
     *   tutor_type: ?string,
     *   tutor_type_label: string,
     *   institution_name: string,
     *   headline: string
     * }
     */
    public static function computeBadges(array $tutorRow, bool $hasApprovedDocument = false): array
    {
        $emailVerified = !empty($tutorRow['email_verified_at']);
        $phoneVerified = !empty($tutorRow['phone_verified_at']);
        $institutionEmailVerified = !empty($tutorRow['institution_email_verified_at']);
        $institutionVerified = $institutionEmailVerified || $hasApprovedDocument;

        $status = strtolower(trim((string) ($tutorRow['verification_status'] ?? self::UNVERIFIED)));
        if (!in_array($status, self::VALID_STATUSES, true)) {
            $status = self::UNVERIFIED;
        }

        $tutorType = !empty($tutorRow['tutor_type']) ? strtolower(trim((string) $tutorRow['tutor_type'])) : null;
        $tutorTypeLabel = match ($tutorType) {
            'teacher' => 'Teacher',
            'student' => 'Student tutor',
            default => '',
        };

        $institutionName = trim((string) ($tutorRow['institution_name'] ?? ''));
        if ($institutionName === '') {
            $institutionName = trim((string) ($tutorRow['institution_other'] ?? ''));
        }

        $headlineParts = array_filter([$tutorTypeLabel, $institutionName], static fn(string $v): bool => $v !== '');
        $headline = implode(', ', $headlineParts);

        $fullyVerified = $emailVerified
            && $phoneVerified
            && $institutionVerified
            && $status === self::VERIFIED;

        return [
            'email_verified' => $emailVerified,
            'phone_verified' => $phoneVerified,
            'institution_verified' => $institutionVerified,
            'fully_verified' => $fullyVerified,
            'is_expired' => $status === self::EXPIRED,
            'verification_status' => $status,
            'tutor_type' => $tutorType,
            'tutor_type_label' => $tutorTypeLabel,
            'institution_name' => $institutionName,
            'headline' => $headline,
        ];
    }

    /**
     * Load a tutor's verification data from the database and compute all badges.
     */
    public static function badgesForTutor(int $tutorId, ?PDO $db = null): array
    {
        $pdo = $db ?? Database::getConnection();

        $stmt = $pdo->prepare(
            'SELECT u.email_verified_at, u.phone_verified_at,
                    tp.tutor_type, tp.institution_other, tp.institution_email_verified_at,
                    tp.verification_status, tp.verified,
                    i.name AS institution_name,
                    (SELECT COUNT(*)
                     FROM verification_documents vd
                     WHERE vd.user_id = tp.user_id AND vd.status = ?) AS approved_doc_count
             FROM tutor_profiles tp
             INNER JOIN users u ON u.id = tp.user_id
             LEFT JOIN institutions i ON i.id = tp.institution_id
             WHERE tp.user_id = ?
             LIMIT 1'
        );
        $stmt->execute(['approved', $tutorId]);
        $row = $stmt->fetch();

        if (!$row) {
            return self::computeBadges([], false);
        }

        $hasApprovedDoc = (int) ($row['approved_doc_count'] ?? 0) > 0;
        return self::computeBadges($row, $hasApprovedDoc);
    }
}
