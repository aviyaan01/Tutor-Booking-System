<?php
/**
 * Api\NotificationApiController: JSON endpoints for fetching and marking in-app notifications as read.
 */

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Models\Notification;

class NotificationApiController extends Controller
{
    public function index(): void
    {
        $user = $this->requireLogin(true);
        $userId = (int) $user['id'];

        try {
            $model = new Notification();
            $items = $model->getLatestForUser($userId, 10);
            $unreadCount = $model->countUnread($userId);

            $this->json(true, 'Notifications loaded.', [
                'items' => $items,
                'unread_count' => $unreadCount,
            ], 200);
        } catch (\Throwable $e) {
            log_error('NotificationApiController::index failed', $e);
            $this->json(false, 'Unable to load notifications.', null, 500);
        }
    }

    public function markRead(): void
    {
        $this->requireCsrf(true, $this->jsonBody());
        $user = $this->requireLogin(true);
        $userId = (int) $user['id'];

        $rawId = $this->input('id');
        $notificationId = null;
        if ($rawId !== null && $rawId !== '') {
            if (is_int($rawId) && $rawId > 0) {
                $notificationId = $rawId;
            } elseif (is_string($rawId) && ctype_digit(trim($rawId)) && (int) trim($rawId) > 0) {
                $notificationId = (int) trim($rawId);
            } else {
                $this->json(false, 'Invalid notification ID.', null, 422);
            }
        }

        try {
            $model = new Notification();
            $updated = $notificationId !== null
                ? $model->markReadById($userId, $notificationId)
                : $model->markAllRead($userId);
            $unreadCount = $model->countUnread($userId);

            $this->json(true, 'Notifications marked as read.', [
                'updated' => $updated,
                'unread_count' => $unreadCount,
            ], 200);
        } catch (\Throwable $e) {
            log_error('NotificationApiController::markRead failed', $e);
            $this->json(false, 'Unable to update notifications.', null, 500);
        }
    }
}
