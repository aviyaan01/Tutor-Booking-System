<?php
/**
 * PageController: public static pages (/about, /contact, /terms, /privacy, /faq)
 * and admin contact messages inbox (/admin/messages).
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\ContactMessage;
use App\Services\RateLimiter;

class PageController extends Controller
{
    private const CONTACT_RATE_MAX = 3;
    private const CONTACT_RATE_WINDOW = 3600; // 3 per hour per IP

    public function about(): void
    {
        $this->render('pages/about', [
            'pageTitle' => 'About TutorConnect',
            'metaDescription' => 'Learn how TutorConnect connects students with verified university tutors for conflict-free monthly plans and recorded courses.',
        ]);
    }

    public function terms(): void
    {
        $this->render('pages/terms', [
            'pageTitle' => 'Terms of Service',
            'metaDescription' => 'Plain-language Terms of Service for TutorConnect (demo project), covering monthly plans, simulated checkout, and tutor verification.',
        ]);
    }

    public function privacy(): void
    {
        $this->render('pages/privacy', [
            'pageTitle' => 'Privacy Policy',
            'metaDescription' => 'How TutorConnect (demo project) handles account data, simulated payments, messaging, and tutor ID verification documents.',
        ]);
    }

    public function faq(): void
    {
        $this->render('pages/faq', [
            'pageTitle' => 'Frequently Asked Questions',
            'metaDescription' => 'Answers to common questions about 12 and 15 class monthly plans, tutor verification, rescheduling, messaging, and recorded courses.',
        ]);
    }

    /**
     * GET /sitemap.xml — dynamically lists public pages, verified active tutors, and published courses.
     */
    public function sitemap(): void
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost:8000');
        $origin = $scheme . '://' . $host;

        $urls = [
            ['loc' => $origin . url(''), 'changefreq' => 'daily', 'priority' => '1.0'],
            ['loc' => $origin . url('tutors'), 'changefreq' => 'daily', 'priority' => '0.9'],
            ['loc' => $origin . url('courses'), 'changefreq' => 'daily', 'priority' => '0.9'],
            ['loc' => $origin . url('about'), 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => $origin . url('faq'), 'changefreq' => 'monthly', 'priority' => '0.6'],
            ['loc' => $origin . url('contact'), 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => $origin . url('terms'), 'changefreq' => 'yearly', 'priority' => '0.3'],
            ['loc' => $origin . url('privacy'), 'changefreq' => 'yearly', 'priority' => '0.3'],
        ];

        try {
            $pdo = \App\Core\Database::getConnection();

            $tutorStmt = $pdo->prepare(
                "SELECT u.id, u.created_at
                 FROM users u
                 INNER JOIN tutor_profiles tp ON tp.user_id = u.id
                 WHERE u.role = ? AND u.status = ? AND tp.verified = 1
                 ORDER BY u.id ASC"
            );
            $tutorStmt->execute(['tutor', 'active']);
            foreach ($tutorStmt->fetchAll() as $t) {
                $urls[] = [
                    'loc' => $origin . url('tutors/' . (int) $t['id']),
                    'lastmod' => !empty($t['created_at']) ? date('Y-m-d', strtotime((string) $t['created_at'])) : null,
                    'changefreq' => 'weekly',
                    'priority' => '0.8',
                ];
            }

            $courseStmt = $pdo->prepare(
                "SELECT id, updated_at, created_at
                 FROM courses
                 WHERE status = ?
                 ORDER BY id ASC"
            );
            $courseStmt->execute(['published']);
            foreach ($courseStmt->fetchAll() as $c) {
                $dtRaw = (string) ($c['updated_at'] ?? ($c['created_at'] ?? ''));
                $urls[] = [
                    'loc' => $origin . url('courses/' . (int) $c['id']),
                    'lastmod' => $dtRaw !== '' ? date('Y-m-d', strtotime($dtRaw)) : null,
                    'changefreq' => 'weekly',
                    'priority' => '0.8',
                ];
            }
        } catch (\Throwable $e) {
            log_error('PageController::sitemap DB query skipped', $e);
        }

        header('Content-Type: application/xml; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');

        echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach ($urls as $entry) {
            $loc = htmlspecialchars((string) $entry['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            echo "  <url>\n";
            echo "    <loc>{$loc}</loc>\n";
            if (!empty($entry['lastmod'])) {
                $lm = htmlspecialchars((string) $entry['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                echo "    <lastmod>{$lm}</lastmod>\n";
            }
            if (!empty($entry['changefreq'])) {
                echo "    <changefreq>{$entry['changefreq']}</changefreq>\n";
            }
            if (!empty($entry['priority'])) {
                echo "    <priority>{$entry['priority']}</priority>\n";
            }
            echo "  </url>\n";
        }
        echo "</urlset>\n";
        exit;
    }

    public function showContact(): void
    {
        $errors = Session::get('_contact_errors', []);
        Session::remove('_contact_errors');
        $user = auth();

        $this->render('pages/contact', [
            'pageTitle' => 'Contact Us',
            'errors' => is_array($errors) ? $errors : [],
            'defaultName' => (string) ($user['name'] ?? ''),
            'defaultEmail' => (string) ($user['email'] ?? ''),
        ]);
    }

    public function submitContact(): void
    {
        $this->requireCsrf(false);

        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));

        $oldInput = [
            'name' => $name,
            'email' => $email,
            'subject' => $subject,
            'message' => $message,
        ];

        $validator = new Validator();
        $validator->validate($oldInput, [
            'name' => 'required|min:2|max:100',
            'email' => 'required|email|max:191',
            'subject' => 'required|min:3|max:150',
            'message' => 'required|min:10|max:1000',
        ]);

        if ($validator->fails()) {
            Session::set('_contact_errors', $validator->errors());
            flash_old($oldInput);
            flash('error', $validator->firstError() ?: 'Please check the highlighted fields.');
            $this->redirect('contact');
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $rateKey = 'contact:ip:' . $ip;

        try {
            $limiter = new RateLimiter();
            if ($limiter->tooMany($rateKey, self::CONTACT_RATE_MAX, self::CONTACT_RATE_WINDOW)) {
                $mins = max(1, (int) ceil($limiter->remainingSeconds($rateKey, self::CONTACT_RATE_MAX, self::CONTACT_RATE_WINDOW) / 60));
                flash_old($oldInput);
                flash('error', "You have reached the contact limit (3 messages per hour). Please try again in {$mins} minute(s).");
                $this->redirect('contact');
            }

            (new ContactMessage())->create($name, $email, $subject, $message, $ip);
            $limiter->hit($rateKey);

            flash('success', 'Thank you! Your message has been received and our team will review it shortly.');
            $this->redirect('contact');
        } catch (\Throwable $e) {
            log_error('PageController::submitContact failed', $e);
            flash_old($oldInput);
            flash('error', 'Could not send your message right now. Please try again.');
            $this->redirect('contact');
        }
    }

    /**
     * GET /admin/messages — Admin inbox for contact_messages with Read/Unread filter and pagination.
     */
    public function adminMessages(): void
    {
        $admin = $this->requireRole(['admin'], false);

        $filter = strtolower(trim((string) ($_GET['filter'] ?? 'all')));
        if (!in_array($filter, ['all', 'unread', 'read'], true)) {
            $filter = 'all';
        }
        $page = max(1, (int) ($_GET['page'] ?? 1));

        try {
            $result = (new ContactMessage())->paginate($filter, $page, 10);
            $this->render('admin/messages', [
                'pageTitle' => 'Contact Messages',
                'user' => $admin,
                'activeAdminNav' => 'messages',
                'filter' => $filter,
                'messages' => $result['items'],
                'pagination' => $result,
            ]);
        } catch (\Throwable $e) {
            log_error('PageController::adminMessages failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    /**
     * POST /admin/messages/{id}/toggle-read — Mark a contact message as read or unread.
     */
    public function adminToggleRead(string $id): void
    {
        $this->requireRole(['admin'], false);
        $this->requireCsrf(false);

        $filter = strtolower(trim((string) ($_POST['filter'] ?? 'all')));
        if (!in_array($filter, ['all', 'unread', 'read'], true)) {
            $filter = 'all';
        }
        $page = max(1, (int) ($_POST['page'] ?? 1));
        $returnUrl = 'admin/messages?filter=' . rawurlencode($filter) . '&page=' . $page;

        if (!ctype_digit($id) || (int) $id <= 0) {
            flash('error', 'Invalid message ID.');
            $this->redirect($returnUrl);
        }

        try {
            $model = new ContactMessage();
            $existing = $model->findById((int) $id);
            if (!$existing) {
                flash('error', 'Message not found.');
                $this->redirect($returnUrl);
            }

            $nextRead = !empty($_POST['is_read']) && (string) $_POST['is_read'] === '1';
            $model->setReadStatus((int) $id, $nextRead);
            flash('success', $nextRead ? 'Message marked as read.' : 'Message marked as unread.');
        } catch (\Throwable $e) {
            log_error('PageController::adminToggleRead failed', $e);
            flash('error', 'Could not update message status.');
        }

        $this->redirect($returnUrl);
    }
}
