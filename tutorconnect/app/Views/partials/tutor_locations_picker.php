<?php
/**
 * Reusable Teaching Areas & Venues Picker partial.
 * Used on /tutor/profile and /tutor/verification (Step 5).
 *
 * Expected variables:
 *   $pickerMode string ('online' | 'offline' | 'both')
 *   $pickerSavedAreas array<int, array<string, mixed>>
 *   $pickerSavedVenues array<int, string>
 *   $pickerWatchModeSelect bool (true on /tutor/profile so changing #tutorMode toggles visibility)
 */

$pickerMode = strtolower(trim((string) ($pickerMode ?? 'online')));
$pickerSavedAreas = is_array($pickerSavedAreas ?? null) ? $pickerSavedAreas : [];
$pickerSavedVenues = is_array($pickerSavedVenues ?? null) ? $pickerSavedVenues : [];
$pickerWatchModeSelect = !empty($pickerWatchModeSelect);
$pickerEmbeddedInForm = !empty($pickerEmbeddedInForm);
$pickerErrors = is_array($pickerErrors ?? null) ? $pickerErrors : [];
$maxAreas = defined('MAX_TUTOR_AREAS') ? (int) MAX_TUTOR_AREAS : 5;

$venueOptions = [
    'student_home' => ["Student's home", 'bi-house-door'],
    'tutor_place' => ['My place', 'bi-door-open'],
    'public_place' => ['Public place', 'bi-cup-hot'],
    'campus' => ['Campus', 'bi-mortarboard'],
];

$initialAreasJson = json_encode(array_values(array_map(static function (array $a): array {
    return [
        'id' => (int) ($a['id'] ?? 0),
        'name' => (string) ($a['name'] ?? ''),
        'path' => (string) ($a['path'] ?? ($a['name'] ?? '')),
    ];
}, $pickerSavedAreas))) ?: '[]';

$isOnlineOnly = ($pickerMode === 'online');
?>
<div
    id="tutorLocationsPickerRoot"
    data-max-areas="<?= $maxAreas ?>"
    data-mode="<?= e($pickerMode) ?>"
    data-watch-mode="<?= $pickerWatchModeSelect ? '1' : '0' ?>"
    data-initial-areas="<?= e($initialAreasJson) ?>"
>
    <div id="tutorLocationsOnlineNotice" class="small text-body-secondary<?= $isOnlineOnly ? '' : ' d-none' ?>">
        <i class="bi bi-camera-video me-1" aria-hidden="true"></i>
        Your teaching mode is <strong>Online only</strong>, so in-person teaching areas and venues are not required.
    </div>

    <div id="tutorLocationsFormWrap" class="<?= $isOnlineOnly ? 'd-none' : '' ?>">
        <!-- Venue type checkboxes as chips -->
        <div class="mb-4">
            <label class="form-label small fw-semibold d-block mb-2">
                Where can you meet for in-person sessions? <span class="text-danger" aria-hidden="true">*</span>
            </label>
            <div class="tc-subject-chips-wrap<?= isset($pickerErrors['venues']) ? ' tc-field-group-invalid' : '' ?>" id="tutorVenuesChipsWrap">
                <?php foreach ($venueOptions as $vKey => [$vLabel, $vIcon]): ?>
                    <?php $vChecked = in_array($vKey, $pickerSavedVenues, true); ?>
                    <div class="tc-subject-chip-item">
                        <input
                            class="visually-hidden tc-subject-chip-input js-tutor-venue-cb"
                            type="checkbox"
                            name="venues[]"
                            value="<?= e($vKey) ?>"
                            id="tutorVenue_<?= e($vKey) ?>"
                            <?= $vChecked ? 'checked' : '' ?>
                        >
                        <label class="tc-subject-chip" for="tutorVenue_<?= e($vKey) ?>">
                            <i class="bi bi-check-lg tc-subject-chip-check" aria-hidden="true"></i>
                            <i class="bi <?= e($vIcon) ?> me-1" aria-hidden="true"></i>
                            <span><?= e($vLabel) ?></span>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="invalid-feedback d-block<?= isset($pickerErrors['venues']) ? '' : ' d-none' ?>" id="tutorVenuesError">
                <?= e((string) ($pickerErrors['venues'] ?? '')) ?>
            </div>
        </div>

        <!-- Selected Areas Chips + Counter -->
        <div class="mb-3">
            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                <label class="form-label small fw-semibold mb-0">
                    Selected teaching areas <span class="text-danger" aria-hidden="true">*</span>
                </label>
                <span id="tutorAreasCounter" class="tc-chip tc-chip-teal"><?= count($pickerSavedAreas) ?> of <?= $maxAreas ?></span>
            </div>
            <div id="selectedAreasChips" class="d-flex flex-wrap gap-2 mb-2">
                <?php foreach ($pickerSavedAreas as $savedArea): ?>
                    <?php $saId = (int) ($savedArea['id'] ?? 0); ?>
                    <?php if ($saId > 0): ?>
                        <input type="hidden" name="location_ids[]" value="<?= $saId ?>">
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <div id="selectedAreasEmpty" class="small text-body-secondary<?= empty($pickerSavedAreas) ? '' : ' d-none' ?>">
                No areas selected yet. Use quick search or the Division &rarr; District &rarr; Area selector below (1 to <?= $maxAreas ?> areas).
            </div>
            <div class="invalid-feedback d-block<?= isset($pickerErrors['location_ids']) ? '' : ' d-none' ?>" id="tutorAreasError">
                <?= e((string) ($pickerErrors['location_ids'] ?? '')) ?>
            </div>
        </div>

        <!-- Quick Search Box -->
        <div class="mb-3 position-relative">
            <label for="locQuickSearchInput" class="form-label small fw-semibold mb-1">Quick search an area</label>
            <div class="input-group tc-input-group">
                <span class="input-group-text tc-input-icon" aria-hidden="true"><i class="bi bi-search"></i></span>
                <input
                    type="search"
                    id="locQuickSearchInput"
                    class="form-control"
                    placeholder="Type area or district (e.g. Dhanmondi, Kotbari, Uttara)..."
                    autocomplete="off"
                >
            </div>
            <div id="locQuickSearchResults" class="list-group mt-1 shadow-sm d-none" role="listbox" aria-label="Matching areas"></div>
        </div>

        <!-- Cascading Division -> District -> Area Selects -->
        <div class="row g-2 align-items-end mb-3">
            <div class="col-12 col-sm-4">
                <label for="locDivisionSelect" class="form-label small fw-semibold mb-1">Division</label>
                <select id="locDivisionSelect" class="form-select form-select-sm">
                    <option value="">Select division...</option>
                </select>
            </div>
            <div class="col-12 col-sm-4">
                <label for="locDistrictSelect" class="form-label small fw-semibold mb-1">District</label>
                <select id="locDistrictSelect" class="form-select form-select-sm" disabled>
                    <option value="">Select district...</option>
                </select>
            </div>
            <div class="col-12 col-sm-4">
                <label for="locAreaSelect" class="form-label small fw-semibold mb-1">Area</label>
                <div class="d-flex gap-1">
                    <select id="locAreaSelect" class="form-select form-select-sm" disabled>
                        <option value="">Select area...</option>
                    </select>
                    <button type="button" id="locAddAreaBtn" class="btn btn-sm btn-outline-primary flex-shrink-0" disabled>
                        Add
                    </button>
                </div>
            </div>
        </div>

        <div id="tutorLocationsError" class="small text-danger mb-3 d-none" role="alert"></div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span class="small text-body-secondary">
                <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Only general area names are shown publicly &mdash; never your exact address.
            </span>
            <?php if (!$pickerEmbeddedInForm): ?>
                <button type="button" id="saveTutorLocationsBtn" class="btn btn-primary btn-sm">
                    <i class="bi bi-geo-alt-fill me-1" aria-hidden="true"></i>Save teaching areas &amp; venues
                </button>
            <?php endif; ?>
        </div>
    </div>
</div>
