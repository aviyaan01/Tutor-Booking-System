<?php
/**
 * AdminController: tutor verification, user management, subject CRUD, and Chart.js statistics.
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Validator;
use App\Models\Booking;
use App\Models\Subject;
use App\Models\TutorProfile;
use App\Models\User;

class AdminController extends Controller
{
    public function index(): void
    {
        $this->requireRole('admin', false);

        try {
            $stats = (new Booking())->getAdminStats();
            $tutors = (new TutorProfile())->listForAdmin();
            $users = (new User())->allForAdmin();
            $subjects = (new Subject())->all();

            $this->render('admin/dashboard', [
                'pageTitle' => 'Admin Dashboard',
                'stats' => $stats,
                'tutors' => $tutors,
                'users' => $users,
                'subjects' => $subjects,
            ]);
        } catch (\Throwable $e) {
            log_error('AdminController::index failed', $e);
            $this->render('errors/500', ['pageTitle' => 'Error']);
        }
    }

    public function apiStats(): void
    {
        $this->requireRole('admin', true);

        try {
            $stats = (new Booking())->getAdminStats();
            $this->json(true, 'Stats loaded.', $stats, 200);
        } catch (\Throwable $e) {
            log_error('AdminController::apiStats failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiToggleVerifyTutor(string $id): void
    {
        $this->requireRole('admin', true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid tutor ID.', null, 400);
        }

        $verified = !empty($body['is_verified']);

        try {
            $ok = (new TutorProfile())->setVerified((int) $id, $verified);
            if (!$ok) {
                $this->json(false, 'Tutor profile not found.', null, 404);
            }

            $msg = $verified ? 'Tutor verified successfully.' : 'Tutor verification removed.';
            $this->json(true, $msg, ['is_verified' => $verified], 200);
        } catch (\Throwable $e) {
            log_error('AdminController::apiToggleVerifyTutor failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiToggleUserActive(string $id): void
    {
        $admin = $this->requireRole('admin', true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid user ID.', null, 400);
        }

        $targetId = (int) $id;
        if ($targetId === (int) $admin['id']) {
            $this->json(false, 'You cannot deactivate your own admin account.', null, 422);
        }

        $active = !empty($body['is_active']);

        try {
            $userModel = new User();
            if (!$userModel->findById($targetId)) {
                $this->json(false, 'User not found.', null, 404);
            }

            $userModel->setActive($targetId, $active);
            $msg = $active ? 'User account activated.' : 'User account deactivated.';
            $this->json(true, $msg, ['is_active' => $active], 200);
        } catch (\Throwable $e) {
            log_error('AdminController::apiToggleUserActive failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiCreateSubject(): void
    {
        $this->requireRole('admin', true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $name = trim((string) ($body['name'] ?? ''));
        $description = trim((string) ($body['description'] ?? ''));

        $validator = new Validator();
        $validator->required(['name' => $name], ['name' => 'Subject name'])
            ->minLength('name', $name, 2, 'Subject name')
            ->maxLength('name', $name, 100, 'Subject name')
            ->maxLength('description', $description, 255, 'Description');

        if ($validator->fails()) {
            $this->json(false, $validator->firstError(), ['errors' => $validator->errors()], 422);
        }

        try {
            $subjectModel = new Subject();
            if ($subjectModel->findByName($name)) {
                $this->json(false, 'A subject with this name already exists.', null, 409);
            }

            $id = $subjectModel->create($name, $description !== '' ? $description : null);
            $this->json(true, 'Subject created successfully.', [
                'subject' => $subjectModel->findById($id),
                'subjects' => $subjectModel->all(),
            ], 201);
        } catch (\Throwable $e) {
            log_error('AdminController::apiCreateSubject failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiUpdateSubject(string $id): void
    {
        $this->requireRole('admin', true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid subject ID.', null, 400);
        }

        $subjectId = (int) $id;
        $name = trim((string) ($body['name'] ?? ''));
        $description = trim((string) ($body['description'] ?? ''));
        $isActive = !isset($body['is_active']) || (bool) $body['is_active'];

        $validator = new Validator();
        $validator->required(['name' => $name], ['name' => 'Subject name'])
            ->minLength('name', $name, 2, 'Subject name')
            ->maxLength('name', $name, 100, 'Subject name')
            ->maxLength('description', $description, 255, 'Description');

        if ($validator->fails()) {
            $this->json(false, $validator->firstError(), null, 422);
        }

        try {
            $subjectModel = new Subject();
            if (!$subjectModel->findById($subjectId)) {
                $this->json(false, 'Subject not found.', null, 404);
            }

            $existing = $subjectModel->findByName($name);
            if ($existing && (int) $existing['id'] !== $subjectId) {
                $this->json(false, 'Another subject already uses that name.', null, 409);
            }

            $subjectModel->update($subjectId, $name, $description !== '' ? $description : null, $isActive);
            $this->json(true, 'Subject updated successfully.', ['subjects' => $subjectModel->all()], 200);
        } catch (\Throwable $e) {
            log_error('AdminController::apiUpdateSubject failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function apiDeleteSubject(string $id): void
    {
        $this->requireRole('admin', true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid subject ID.', null, 400);
        }

        $subjectId = (int) $id;

        try {
            $subjectModel = new Subject();
            if (!$subjectModel->findById($subjectId)) {
                $this->json(false, 'Subject not found.', null, 404);
            }

            if ($subjectModel->isUsedInBookings($subjectId)) {
                $this->json(false, 'Cannot delete a subject that has existing bookings. Deactivate it instead.', null, 409);
            }

            $subjectModel->delete($subjectId);
            $this->json(true, 'Subject deleted successfully.', ['subjects' => $subjectModel->all()], 200);
        } catch (\Throwable $e) {
            log_error('AdminController::apiDeleteSubject failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }
}
