<?php
/**
 * LocationApiController: public read-only endpoints for cascading location selects
 * (GET /api/locations?parent_id=) and area quick search (GET /api/locations/search?q=).
 */

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Models\Location;

class LocationApiController extends Controller
{
    /**
     * GET /api/locations?parent_id= — returns direct children (divisions when parent_id is empty).
     */
    public function children(): void
    {
        $rawParent = trim((string) ($_GET['parent_id'] ?? ''));
        $parentId = null;

        if ($rawParent !== '') {
            if (!ctype_digit($rawParent) || (int) $rawParent <= 0) {
                $this->json(false, 'Invalid parent_id parameter.', null, 422);
            }
            $parentId = (int) $rawParent;
        }

        try {
            $items = (new Location())->children($parentId);
            $this->json(true, 'Locations loaded.', ['locations' => $items], 200);
        } catch (\Throwable $e) {
            log_error('LocationApiController::children failed', $e);
            $this->json(false, 'Could not load locations.', null, 500);
        }
    }

    /**
     * GET /api/locations/search?q= — returns matching area-level locations with path strings.
     */
    public function search(): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $limit = isset($_GET['limit']) && ctype_digit((string) $_GET['limit'])
            ? max(1, min(50, (int) $_GET['limit']))
            : 20;

        try {
            $items = (new Location())->searchAreas($q, $limit);
            $this->json(true, 'Areas loaded.', ['areas' => $items], 200);
        } catch (\Throwable $e) {
            log_error('LocationApiController::search failed', $e);
            $this->json(false, 'Could not search areas.', null, 500);
        }
    }
}
