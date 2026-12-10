<?php
/**
 * Payment model for recorded-course checkout records.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use App\Services\PaymentMethods;
use InvalidArgumentException;

class Payment extends Model
{
    public const VALID_STATUSES = ['pending', 'paid', 'failed'];

    /**
     * Create a payment record and return its inserted ID.
     */
    public function create(array $data): int
    {
        $status = isset($data['status']) ? strtolower(trim((string) $data['status'])) : 'pending';
        if (!in_array($status, self::VALID_STATUSES, true)) {
            throw new InvalidArgumentException("Invalid payment status '{$status}'.");
        }

        $method = isset($data['method']) ? strtolower(trim((string) $data['method'])) : 'card';
        if (!in_array($method, PaymentMethods::ALL_METHODS, true)) {
            throw new InvalidArgumentException("Invalid payment method '{$method}'.");
        }
        $accountHint = isset($data['account_hint']) && trim((string) $data['account_hint']) !== ''
            ? substr(trim((string) $data['account_hint']), 0, 8)
            : null;

        $enrollmentId = isset($data['enrollment_id']) && $data['enrollment_id'] !== '' && $data['enrollment_id'] !== null
            ? (int) $data['enrollment_id']
            : null;
        $amount = number_format(max(0.0, (float) ($data['amount'] ?? 0)), 2, '.', '');
        $reference = isset($data['reference']) && trim((string) $data['reference']) !== ''
            ? trim((string) $data['reference'])
            : PaymentMethods::generateReference($method, 'PAY-');

        $stmt = $this->db()->prepare(
            'INSERT INTO payments (enrollment_id, student_id, course_id, amount, status, method, account_hint, reference)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $enrollmentId,
            (int) $data['student_id'],
            (int) $data['course_id'],
            $amount,
            $status,
            $method,
            $accountHint,
            $reference,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Mark a payment as paid by its unique reference, optionally linking its enrollment_id.
     */
    public function markPaid(string $reference, ?int $enrollmentId = null): bool
    {
        $cleanRef = trim($reference);
        if ($cleanRef === '') {
            return false;
        }

        if ($enrollmentId !== null) {
            $stmt = $this->db()->prepare(
                'UPDATE payments
                 SET status = ?, enrollment_id = ?
                 WHERE reference = ?'
            );
            $stmt->execute(['paid', $enrollmentId, $cleanRef]);
        } else {
            $stmt = $this->db()->prepare(
                'UPDATE payments
                 SET status = ?
                 WHERE reference = ?'
            );
            $stmt->execute(['paid', $cleanRef]);
        }

        return $stmt->rowCount() > 0;
    }

    /**
     * Find a payment record by its unique reference.
     */
    public function findByReference(string $reference): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT p.id, p.enrollment_id, p.student_id, p.course_id, p.amount,
                    p.status, p.method, p.account_hint, p.reference, p.created_at,
                    c.title AS course_title,
                    u.name AS student_name
             FROM payments p
             LEFT JOIN courses c ON c.id = p.course_id
             LEFT JOIN users u ON u.id = p.student_id
             WHERE p.reference = ?
             LIMIT 1'
        );
        $stmt->execute([trim($reference)]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $row['id'] = (int) $row['id'];
        $row['enrollment_id'] = $row['enrollment_id'] !== null ? (int) $row['enrollment_id'] : null;
        $row['student_id'] = (int) $row['student_id'];
        $row['course_id'] = (int) $row['course_id'];
        $row['amount'] = (float) $row['amount'];
        return $row;
    }

    /**
     * Find the most recent paid payment for a student and course.
     */
    public function findLatestForStudentCourse(int $studentId, int $courseId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT p.id, p.enrollment_id, p.student_id, p.course_id, p.amount,
                    p.status, p.method, p.account_hint, p.reference, p.created_at
             FROM payments p
             WHERE p.student_id = ? AND p.course_id = ? AND p.status = ?
             ORDER BY p.id DESC
             LIMIT 1'
        );
        $stmt->execute([$studentId, $courseId, 'paid']);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['enrollment_id'] = $row['enrollment_id'] !== null ? (int) $row['enrollment_id'] : null;
        $row['student_id'] = (int) $row['student_id'];
        $row['course_id'] = (int) $row['course_id'];
        $row['amount'] = (float) $row['amount'];
        return $row;
    }
}
