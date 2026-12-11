<?php
/**
 * AdminDirectoryController: admin-only CRUD pages and JSON APIs for
 * Institutions (/admin/institutions) and Locations (/admin/locations).
 */

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Institution;
use App\Models\Location;

class AdminDirectoryController extends Controller
{
    /* =========================================================================
     * Institutions (/admin/institutions)
     * ========================================================================= */

    public function institutions(): void
    {
        $admin = $this->requireRole(['admin'], false);

        $this->render('admin/institutions', [
            'pageTitle' => 'Manage Institutions',
            'user' => $admin,
            'activeAdminNav' => 'institutions',
        ]);
    }

    public function apiInstitutions(): void
    {
        $this->requireRole(['admin'], true);
        $q = trim((string) ($_GET['q'] ?? ''));

        try {
            $items = (new Institution())->allWithUsage($q);
            $this->json(true, 'Institutions loaded.', ['institutions' => $items], 200);
        } catch (\Throwable $e) {
            log_error('AdminDirectoryController::apiInstitutions failed', $e);
            $this->json(false, 'Could not load institutions.', null, 500);
        }
    }

    public function apiCreateInstitution(): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $validated = $this->validateInstitutionPayload($body);
        if (!$validated['ok']) {
            $this->json(false, $validated['message'], null, 422);
        }

        try {
            $model = new Institution();
            if ($model->existsByName($validated['name'])) {
                $this->json(false, 'An institution with this name already exists.', null, 422);
            }

            $id = $model->create(
                $validated['name'],
                $validated['type'],
                $validated['domains'],
                true
            );
            $item = $model->findById($id);
            if ($item) {
                $item['tutor_count'] = 0;
            }

            $this->json(true, 'Institution added.', ['institution' => $item], 201);
        } catch (\Throwable $e) {
            log_error('AdminDirectoryController::apiCreateInstitution failed', $e);
            $this->json(false, 'Could not add institution.', null, 500);
        }
    }

    public function apiUpdateInstitution(string $id): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid institution ID.', null, 422);
        }

        $instId = (int) $id;
        $validated = $this->validateInstitutionPayload($body);
        if (!$validated['ok']) {
            $this->json(false, $validated['message'], null, 422);
        }

        try {
            $model = new Institution();
            $existing = $model->findById($instId);
            if (!$existing) {
                $this->json(false, 'Institution not found.', null, 404);
            }

            if ($model->existsByName($validated['name'], $instId)) {
                $this->json(false, 'Another institution already has this name.', null, 422);
            }

            $isActive = array_key_exists('is_active', $body)
                ? (bool) $body['is_active']
                : (bool) $existing['is_active'];

            $model->update($instId, $validated['name'], $validated['type'], $validated['domains'], $isActive);
            $updated = $model->findById($instId);

            $this->json(true, 'Institution updated.', ['institution' => $updated], 200);
        } catch (\Throwable $e) {
            log_error('AdminDirectoryController::apiUpdateInstitution failed', $e);
            $this->json(false, 'Could not update institution.', null, 500);
        }
    }

    public function apiToggleInstitution(string $id): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid institution ID.', null, 422);
        }

        $instId = (int) $id;

        try {
            $model = new Institution();
            $nextActive = $model->toggle($instId);
            if ($nextActive === null) {
                $this->json(false, 'Institution not found.', null, 404);
            }

            $msg = $nextActive ? 'Institution enabled.' : 'Institution disabled.';
            $this->json(true, $msg, ['id' => $instId, 'is_active' => $nextActive], 200);
        } catch (\Throwable $e) {
            log_error('AdminDirectoryController::apiToggleInstitution failed', $e);
            $this->json(false, 'Could not update institution status.', null, 500);
        }
    }

    public function apiDeleteInstitution(string $id): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid institution ID.', null, 422);
        }

        $instId = (int) $id;

        try {
            $model = new Institution();
            if (!$model->findById($instId)) {
                $this->json(false, 'Institution not found.', null, 404);
            }

            if ($model->isUsedByTutors($instId)) {
                $this->json(
                    false,
                    'Cannot delete this institution because one or more tutors use it. Disable it instead.',
                    ['can_disable' => true],
                    422
                );
            }

            $model->delete($instId);
            $this->json(true, 'Institution deleted.', ['id' => $instId], 200);
        } catch (\Throwable $e) {
            log_error('AdminDirectoryController::apiDeleteInstitution failed', $e);
            $this->json(false, 'Could not delete institution.', null, 500);
        }
    }

    /**
     * Validate institution name, type, and optional list of email domains (e.g. cou.ac.bd, student.cou.ac.bd).
     *
     * @return array{ok:bool, message:string, name:string, type:string, domains:string[]}
     */
    private function validateInstitutionPayload(array $body): array
    {
        $name = trim((string) ($body['name'] ?? ($_POST['name'] ?? '')));
        $type = strtolower(trim((string) ($body['type'] ?? ($_POST['type'] ?? ''))));

        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            return ['ok' => false, 'message' => 'Institution name must be between 2 and 150 characters.', 'name' => '', 'type' => '', 'domains' => []];
        }

        if (!in_array($type, Institution::VALID_TYPES, true)) {
            return ['ok' => false, 'message' => 'Please choose a valid institution type.', 'name' => '', 'type' => '', 'domains' => []];
        }

        $rawDomains = [];
        if (isset($body['domains']) && is_array($body['domains'])) {
            $rawDomains = $body['domains'];
        } else {
            $rawStr = trim((string) ($body['domains'] ?? ($body['email_domain'] ?? ($_POST['email_domain'] ?? ''))));
            if ($rawStr !== '') {
                $rawDomains = preg_split('/[\s,]+/', $rawStr) ?: [];
            }
        }

        $domains = [];
        foreach ($rawDomains as $raw) {
            $cleanDomain = strtolower(ltrim(trim((string) $raw), '@'));
            if ($cleanDomain === '') {
                continue;
            }
            if (
                mb_strlen($cleanDomain) > 100
                || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $cleanDomain)
            ) {
                return ['ok' => false, 'message' => "Invalid email domain \"{$cleanDomain}\". Use a domain like cou.ac.bd or student.cou.ac.bd.", 'name' => '', 'type' => '', 'domains' => []];
            }
            if (!in_array($cleanDomain, $domains, true)) {
                $domains[] = $cleanDomain;
            }
        }

        return [
            'ok' => true,
            'message' => 'OK',
            'name' => $name,
            'type' => $type,
            'domains' => $domains,
        ];
    }

    /* =========================================================================
     * Locations (/admin/locations)
     * ========================================================================= */

    public function locations(): void
    {
        $admin = $this->requireRole(['admin'], false);

        $this->render('admin/locations', [
            'pageTitle' => 'Manage Locations',
            'user' => $admin,
            'activeAdminNav' => 'locations',
        ]);
    }

    public function apiLocations(): void
    {
        $this->requireRole(['admin'], true);

        try {
            $tree = $this->buildLocationTree();
            $this->json(true, 'Locations loaded.', $tree, 200);
        } catch (\Throwable $e) {
            log_error('AdminDirectoryController::apiLocations failed', $e);
            $this->json(false, 'Could not load locations.', null, 500);
        }
    }

    public function apiCreateLocation(): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        $name = trim((string) ($body['name'] ?? ($_POST['name'] ?? '')));
        $level = strtolower(trim((string) ($body['level'] ?? ($_POST['level'] ?? ''))));
        $rawParent = $body['parent_id'] ?? ($_POST['parent_id'] ?? null);
        $parentId = ($rawParent === null || $rawParent === '' || $rawParent === 0 || $rawParent === '0')
            ? null
            : (is_numeric($rawParent) ? (int) $rawParent : -1);

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $this->json(false, 'Location name must be between 2 and 100 characters.', null, 422);
        }

        if (!in_array($level, Location::VALID_LEVELS, true)) {
            $this->json(false, 'Invalid location level. Must be division, district, or area.', null, 422);
        }

        try {
            $model = new Location();

            // Enforce hierarchy level rules
            if ($level === 'division') {
                if ($parentId !== null) {
                    $this->json(false, 'A division cannot have a parent location.', null, 422);
                }
            } else {
                if ($parentId === null || $parentId <= 0) {
                    $requiredParent = $level === 'district' ? 'division' : 'district';
                    $this->json(false, "A {$level} must belong to a parent {$requiredParent}.", null, 422);
                }
                $parent = $model->findById($parentId);
                if (!$parent) {
                    $this->json(false, 'Selected parent location was not found.', null, 422);
                }
                if ($level === 'district' && $parent['level'] !== 'division') {
                    $this->json(false, 'A district parent must be a division.', null, 422);
                }
                if ($level === 'area' && $parent['level'] !== 'district') {
                    $this->json(false, 'An area parent must be a district.', null, 422);
                }
            }

            if ($model->existsUnderParent($parentId, $name)) {
                $this->json(false, 'A location with this name already exists under the selected parent.', null, 422);
            }

            $newId = $model->create($parentId, $name, $level);
            $tree = $this->buildLocationTree();

            $this->json(true, ucfirst($level) . " \"{$name}\" added.", array_merge(['id' => $newId], $tree), 201);
        } catch (\Throwable $e) {
            log_error('AdminDirectoryController::apiCreateLocation failed', $e);
            $this->json(false, 'Could not add location.', null, 500);
        }
    }

    public function apiRenameLocation(string $id): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid location ID.', null, 422);
        }

        $locId = (int) $id;
        $name = trim((string) ($body['name'] ?? ($_POST['name'] ?? '')));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $this->json(false, 'Location name must be between 2 and 100 characters.', null, 422);
        }

        try {
            $model = new Location();
            $existing = $model->findById($locId);
            if (!$existing) {
                $this->json(false, 'Location not found.', null, 404);
            }

            if ($model->existsUnderParent($existing['parent_id'], $name, $locId)) {
                $this->json(false, 'Another location under the same parent already has this name.', null, 422);
            }

            $model->rename($locId, $name);
            $tree = $this->buildLocationTree();

            $this->json(true, 'Location renamed.', array_merge(['id' => $locId], $tree), 200);
        } catch (\Throwable $e) {
            log_error('AdminDirectoryController::apiRenameLocation failed', $e);
            $this->json(false, 'Could not rename location.', null, 500);
        }
    }

    public function apiDeleteLocation(string $id): void
    {
        $this->requireRole(['admin'], true);
        $body = $this->jsonBody();
        $this->requireCsrf(true, $body);

        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->json(false, 'Invalid location ID.', null, 422);
        }

        $locId = (int) $id;

        try {
            $model = new Location();
            $existing = $model->findById($locId);
            if (!$existing) {
                $this->json(false, 'Location not found.', null, 404);
            }

            $usage = $model->usageCounts($locId);
            if ($usage['children'] > 0) {
                $this->json(
                    false,
                    "Cannot delete \"{$existing['name']}\" because it still has {$usage['children']} child location(s). Delete its children first.",
                    ['usage' => $usage],
                    422
                );
            }
            if ($usage['tutors'] > 0 || $usage['bookings'] > 0) {
                $this->json(
                    false,
                    "Cannot delete \"{$existing['name']}\" because it is currently used by {$usage['tutors']} tutor(s) and {$usage['bookings']} booking(s).",
                    ['usage' => $usage],
                    422
                );
            }

            $model->delete($locId);
            $tree = $this->buildLocationTree();

            $this->json(true, "Location \"{$existing['name']}\" deleted.", array_merge(['id' => $locId], $tree), 200);
        } catch (\Throwable $e) {
            log_error('AdminDirectoryController::apiDeleteLocation failed', $e);
            $this->json(false, 'Could not delete location.', null, 500);
        }
    }

    /**
     * Build a Division -> District -> Area nested tree with counts.
     *
     * @return array{tree: array<int, array<string, mixed>>, counts: array{divisions:int, districts:int, areas:int}}
     */
    private function buildLocationTree(): array
    {
        $rows = (new Location())->allWithUsage();

        $divisions = [];
        $districtsByDiv = [];
        $areasByDist = [];
        $counts = ['divisions' => 0, 'districts' => 0, 'areas' => 0];

        foreach ($rows as $row) {
            $lvl = (string) ($row['level'] ?? '');
            if ($lvl === 'division') {
                $counts['divisions']++;
                $divisions[] = $row;
            } elseif ($lvl === 'district') {
                $counts['districts']++;
                $pid = (int) ($row['parent_id'] ?? 0);
                $districtsByDiv[$pid][] = $row;
            } elseif ($lvl === 'area') {
                $counts['areas']++;
                $pid = (int) ($row['parent_id'] ?? 0);
                $areasByDist[$pid][] = $row;
            }
        }

        $tree = [];
        foreach ($divisions as $div) {
            $divId = (int) $div['id'];
            $divDistricts = [];
            foreach ($districtsByDiv[$divId] ?? [] as $dist) {
                $distId = (int) $dist['id'];
                $dist['areas'] = $areasByDist[$distId] ?? [];
                $divDistricts[] = $dist;
            }
            $div['districts'] = $divDistricts;
            $tree[] = $div;
        }

        return [
            'tree' => $tree,
            'counts' => $counts,
        ];
    }
}
