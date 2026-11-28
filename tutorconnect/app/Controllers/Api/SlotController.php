<?php
/**
 * Api\SlotController: JSON endpoints for tutor slot delete, block, and unblock.
 */

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Models\Slot;

class SlotController extends Controller
{
    public function delete(string $id): void
    {
        $tutor = $this->requireRole(['tutor'], true);

        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid slot ID.', null, 400);
        }

        try {
            $result = (new Slot())->deleteOpenOwned((int) $id, (int) $tutor['id']);
            $this->json($result['ok'], $result['message'], $result['data'], $result['status']);
        } catch (\Throwable $e) {
            log_error('Api\SlotController::delete failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }

    public function block(string $id): void
    {
        $this->toggleBlock($id, true);
    }

    public function unblock(string $id): void
    {
        $this->toggleBlock($id, false);
    }

    private function toggleBlock(string $id, bool $block): void
    {
        $tutor = $this->requireRole(['tutor'], true);

        if (!ctype_digit($id)) {
            $this->json(false, 'Invalid slot ID.', null, 400);
        }

        try {
            $result = (new Slot())->setBlockedStatusOwned((int) $id, (int) $tutor['id'], $block);
            $this->json($result['ok'], $result['message'], $result['data'], $result['status']);
        } catch (\Throwable $e) {
            log_error('Api\SlotController::toggleBlock failed', $e);
            $this->json(false, 'Something went wrong, please try again.', null, 500);
        }
    }
}
