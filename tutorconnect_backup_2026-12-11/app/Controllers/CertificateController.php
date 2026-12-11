<?php
/**
 * CertificateController: public certificate verification & print-to-PDF view (GET /certificate/{code}).
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Certificate;

class CertificateController extends Controller
{
    /**
     * GET /certificate/{code} — Public verification page + A4 landscape print layout.
     */
    public function show(string $code): void
    {
        $normalized = Certificate::normalizeCode($code);

        try {
            $certificate = Certificate::isValidCodeFormat($normalized)
                ? (new Certificate())->findByCodeWithDetails($normalized)
                : null;

            if (!$certificate) {
                http_response_code(404);
                $this->render('certificates/show', [
                    'pageTitle' => 'Certificate Not Found',
                    'certificate' => null,
                    'queriedCode' => $normalized,
                ]);
                return;
            }

            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $verifyUrl = $scheme . '://' . $host . url('certificate/' . $certificate['code']);

            $this->render('certificates/show', [
                'pageTitle' => 'Certificate — ' . (string) $certificate['course_title'],
                'certificate' => $certificate,
                'verifyUrl' => $verifyUrl,
                'queriedCode' => $normalized,
            ]);
        } catch (\Throwable $e) {
            log_error('CertificateController::show failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }
}

