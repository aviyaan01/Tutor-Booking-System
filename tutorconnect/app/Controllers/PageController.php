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
        ]);
    }

    public function terms(): void
    {
        $this->render('pages/terms', [
            'pageTitle' => 'Terms of Service',
        ]);
    }

    public function privacy(): void
    {
        $this->render('pages/privacy', [
            'pageTitle' => 'Privacy Policy',
        ]);
    }

    public function faq(): void
    {
        $this->render('pages/faq', [
            'pageTitle' => 'Frequently Asked Questions',
        ]);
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
