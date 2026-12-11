<?php
/**
 * Certificate model for course completion certificates.
 * All queries use PDO prepared statements exclusively.
 */

namespace App\Models;

use App\Core\Model;
use PDOException;

class Certificate extends Model
{
    /**
     * Generate a 16-character uppercase hex verification code (CHAR(16)).
     */
    public static function generateCode(): string
    {
        return strtoupper(bin2hex(random_bytes(8)));
    }

    /**
     * Normalize and validate a 16-char uppercase alphanumeric/hex certificate code.
     */
    public static function normalizeCode(string $raw): string
    {
        return strtoupper(trim($raw));
    }

    public static function isValidCodeFormat(string $code): bool
    {
        return (bool) preg_match('/^[A-Z0-9]{16}$/', $code);
    }

    public function findByEnrollmentId(int $enrollmentId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, enrollment_id, code, issued_at
             FROM certificates
             WHERE enrollment_id = ?
             LIMIT 1'
        );
        $stmt->execute([$enrollmentId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['enrollment_id'] = (int) $row['enrollment_id'];
        return $row;
    }

    public function findByStudentAndCourse(int $studentId, int $courseId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT cert.id, cert.enrollment_id, cert.code, cert.issued_at
             FROM certificates cert
             INNER JOIN enrollments e ON e.id = cert.enrollment_id
             WHERE e.student_id = ? AND e.course_id = ?
             LIMIT 1'
        );
        $stmt->execute([$studentId, $courseId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['enrollment_id'] = (int) $row['enrollment_id'];
        return $row;
    }

    /**
     * Fetch full certificate details for public verification (/certificate/{code}).
     */
    public function findByCodeWithDetails(string $code): ?array
    {
        $clean = self::normalizeCode($code);
        if (!self::isValidCodeFormat($clean)) {
            return null;
        }

        $stmt = $this->db()->prepare(
            'SELECT cert.id, cert.enrollment_id, cert.code, cert.issued_at,
                    e.student_id, e.course_id,
                    stu.name AS student_name,
                    c.title AS course_title,
                    tut.name AS tutor_name,
                    s.name AS subject_name,
                    (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count
             FROM certificates cert
             INNER JOIN enrollments e ON e.id = cert.enrollment_id
             INNER JOIN users stu ON stu.id = e.student_id
             INNER JOIN courses c ON c.id = e.course_id
             INNER JOIN users tut ON tut.id = c.tutor_id
             LEFT JOIN subjects s ON s.id = c.subject_id
             WHERE cert.code = ?
             LIMIT 1'
        );
        $stmt->execute([$clean]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['enrollment_id'] = (int) $row['enrollment_id'];
        $row['student_id'] = (int) $row['student_id'];
        $row['course_id'] = (int) $row['course_id'];
        $row['lesson_count'] = (int) ($row['lesson_count'] ?? 0);
        return $row;
    }

    /**
     * Idempotently issue a certificate for an enrollment (one per enrollment via UNIQUE enrollment_id).
     *
     * @return array{certificate: array<string, mixed>, created: bool}
     */
    public function issueForEnrollment(int $enrollmentId): array
    {
        $existing = $this->findByEnrollmentId($enrollmentId);
        if ($existing) {
            return ['certificate' => $existing, 'created' => false];
        }

        $issuedAt = gmdate('Y-m-d H:i:s');
        $created = false;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $code = self::generateCode();
            try {
                $stmt = $this->db()->prepare(
                    'INSERT IGNORE INTO certificates (enrollment_id, code, issued_at)
                     VALUES (?, ?, ?)'
                );
                $stmt->execute([$enrollmentId, $code, $issuedAt]);
                if ($stmt->rowCount() === 1) {
                    $created = true;
                    break;
                }
                // Either enrollment_id already existed concurrently or rare code collision
                $recheck = $this->findByEnrollmentId($enrollmentId);
                if ($recheck) {
                    return ['certificate' => $recheck, 'created' => false];
                }
            } catch (PDOException $e) {
                $recheck = $this->findByEnrollmentId($enrollmentId);
                if ($recheck) {
                    return ['certificate' => $recheck, 'created' => false];
                }
                if ($attempt === 2) {
                    throw $e;
                }
            }
        }

        $final = $this->findByEnrollmentId($enrollmentId);
        if (!$final) {
            throw new \RuntimeException("Failed to issue certificate for enrollment #{$enrollmentId}.");
        }

        return ['certificate' => $final, 'created' => $created];
    }
}

