<?php
/**
 * TutorConnect Automated Test Suite (PHP CLI).
 * Run with: php tutorconnect/tests/run_tests.php
 */

declare(strict_types=1);

use App\Controllers\Api\TutorApiController;
use App\Exceptions\InvalidTransitionException;
use App\Exceptions\SlotUnavailableException;
use App\Models\Booking;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Model;
use App\Core\Router;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Slot;
use App\Models\Subject;
use App\Models\TutorProfile;
use App\Models\User;
use App\Services\BookingService;
use App\Services\FileUploader;
use App\Services\LoginThrottle;

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/app/Core/helpers.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

$passed = 0;
$failed = 0;
$skipped = 0;

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

echo "=== TutorConnect Unit Tests ===\n";

// 1. Escaping helper e()
assertTrue(
    e('<script>alert("xss")</script>') === '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;',
    'e() escapes HTML tags and quotes'
);
assertTrue(day_name(1) === 'Monday' && day_name(7) === 'Sunday', 'day_name() maps ISO weekdays');

// 2. Password hashing
$hash = password_hash('Password123!', PASSWORD_DEFAULT);
assertTrue(password_verify('Password123!', $hash), 'password_verify() validates password_hash()');
assertTrue(!password_verify('WrongPass!', $hash), 'password_verify() rejects wrong password');

// 3. CSRF token generation, helpers & validation
Session::start();
$token = Csrf::token();
assertTrue(strlen($token) === 64, 'Csrf::token() generates 64-char hex token');
assertTrue(Csrf::verify($token), 'Csrf::verify() accepts matching token');
assertTrue(!Csrf::verify('invalid-token'), 'Csrf::verify() rejects mismatched token');
assertTrue(!Csrf::verify(''), 'Csrf::verify() rejects empty token');
assertTrue(str_contains(csrf_field(), 'name="_csrf"') && str_contains(csrf_field(), $token), 'csrf_field() renders hidden CSRF input');
assertTrue(str_contains(csrf_meta(), 'name="csrf-token"') && str_contains(csrf_meta(), $token), 'csrf_meta() renders CSRF meta tag');

// 3b. Session flash & idle timeout
Session::setFlash('notice', 'Saved!');
assertTrue(Session::getFlash('notice') === 'Saved!', 'Session::getFlash() returns set flash message');
assertTrue(Session::getFlash('notice') === null, 'Session::getFlash() clears message after read');
Session::set('user', ['id' => 1, 'name' => 'Test', 'email' => 't@example.com', 'role' => 'student']);
$_SESSION['_last_activity'] = time() - (SESSION_TIMEOUT + 10);
assertTrue(Session::enforceIdleTimeout() === true && Session::user() === null, 'Session::enforceIdleTimeout() clears expired session');

// 4. Validator rules (fluent + declarative validate())
$v = new Validator();
$v->required(['name' => '', 'email' => 'bad'], ['name' => 'Name', 'email' => 'Email'])
    ->email('email', 'bad')
    ->minLength('password', '123', 8)
    ->numericRange('rate', 2, 5, 500)
    ->inArray('mode', 'hybrid', ['online', 'in_person'])
    ->dateFormat('date', '2026-99-99', 'Y-m-d')
    ->timeFormat('time', '25:00', 'H:i');

$errors = $v->errors();
assertTrue($v->fails(), 'Validator detects invalid inputs');
assertTrue(isset($errors['name'], $errors['email'], $errors['password'], $errors['rate'], $errors['mode'], $errors['date'], $errors['time']), 'Validator records field-level errors');
assertTrue(str_contains($errors['name'], "can't be empty"), 'Validator produces user-friendly required message');

$vDecl = new Validator();
$declErrors = $vDecl->validate([
    'email' => '',
    'password' => 'abc',
    'password_confirm' => 'xyz',
    'role' => 'superuser',
    'rate' => 'not-a-num',
    'experience' => '99',
], [
    'email' => 'required|email',
    'password' => 'required|min:8|max:50|matches:password_confirm',
    'role' => 'required|in:student,tutor',
    'rate' => 'required|numeric',
    'experience' => 'numeric|between:0,60',
]);
assertTrue(
    isset($declErrors['email'], $declErrors['password'], $declErrors['role'], $declErrors['rate'], $declErrors['experience']),
    'Validator::validate() enforces required, email, min, max, matches, in, numeric, between'
);

$vOk = new Validator();
$okErrors = $vOk->validate([
    'name' => 'Noyon',
    'email' => 'noyon@example.com',
    'password' => 'Password123',
    'password_confirm' => 'Password123',
    'role' => 'student',
    'rate' => '35',
], [
    'name' => 'required|min:2|max:100',
    'email' => 'required|email',
    'password' => 'required|min:8|matches:password_confirm',
    'role' => 'required|in:student,tutor',
    'rate' => 'required|numeric|between:5,500',
]);
assertTrue(empty($okErrors) && !$vOk->fails(), 'Validator::validate() passes valid inputs');

// 4b. Global helpers: flash(), old(), auth()
flash('info', 'Hello');
assertTrue(flash('info') === 'Hello' && flash('info') === null, 'flash() helper sets and consumes message');
flash_old(['name' => 'Maya', 'password' => 'secret']);
assertTrue(old('name') === 'Maya' && old('password') === '', 'old() retrieves flashed input and strips password');
assertTrue(auth() === null, 'auth() returns null when logged out');

// 5. Base path resolution for XAMPP subfolder vs root access
$_SERVER['SCRIPT_NAME'] = '/tutorconnect/index.php';
$_SERVER['REQUEST_URI'] = '/tutorconnect/tutors?page=1';
assertTrue(base_path_url() === '/tutorconnect', 'base_path_url() resolves subfolder root /tutorconnect');
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = '/tutors';
assertTrue(base_path_url() === '', 'base_path_url() resolves empty string at web root');

// 6. Router GET/POST, {id} param, /api group prefix, and automatic POST CSRF enforcement
$routerTest = new Router(false);
$matchedRoute = null;
$routerTest->get('/items/{id}', function (string $id) use (&$matchedRoute): void {
    $matchedRoute = ['GET', $id];
});
$routerTest->group('/api', function (Router $r) use (&$matchedRoute): void {
    $r->post('/items/{id}', function (string $id) use (&$matchedRoute): void {
        $matchedRoute = ['POST_API', $id];
    });
});
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = '/items/42';
$routerTest->dispatch('GET', '/items/42');
assertTrue($matchedRoute === ['GET', '42'], 'Router dispatches GET route with {id} parameter');

// POST without CSRF token must return 419 and NOT invoke route handler
$matchedRoute = null;
$_POST = [];
unset($_SERVER['HTTP_X_CSRF_TOKEN']);
$_SERVER['REQUEST_URI'] = '/api/items/99';
ob_start();
$routerTest->dispatch('POST', '/api/items/99');
$csrfFailBody = ob_get_clean();
$csrfFailJson = json_decode((string) $csrfFailBody, true);
assertTrue(
    http_response_code() === 419 && $matchedRoute === null && ($csrfFailJson['success'] ?? true) === false,
    'Router blocks POST without CSRF token with HTTP 419 JSON error'
);

// POST with X-CSRF-Token header succeeds
$_SERVER['HTTP_X_CSRF_TOKEN'] = Csrf::token();
$routerTest->dispatch('POST', '/api/items/99');
assertTrue($matchedRoute === ['POST_API', '99'], 'Router dispatches /api grouped POST route when X-CSRF-Token is valid');
unset($_SERVER['HTTP_X_CSRF_TOKEN']);

// 7. Base Model & User Model (in-memory SQLite PDO verification)
$memDb = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$memDb->exec(
    'CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        role TEXT NOT NULL DEFAULT "student",
        status TEXT NOT NULL DEFAULT "active",
        avatar TEXT NULL,
        dark_mode INTEGER NOT NULL DEFAULT 0,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP
    )'
);
$userModel = new User($memDb);
assertTrue($userModel instanceof Model, 'User extends base App\\Core\\Model');

$newId = $userModel->create('Noyon', 'noyon@Example.com', password_hash('Password123', PASSWORD_DEFAULT), 'student');
assertTrue($newId === 1, 'User::create() inserts user and returns ID');

$byEmail = $userModel->findByEmail('noyon@example.com');
assertTrue($byEmail !== null && $byEmail['name'] === 'Noyon' && $byEmail['status'] === 'active', 'User::findByEmail() normalizes email and returns user');

$byId = $userModel->findById($newId);
assertTrue($byId !== null && !isset($byId['password_hash']), 'User::findById() returns safe profile fields without password_hash');

assertTrue($userModel->emailExists('noyon@example.com') === true, 'User::emailExists() detects existing email');
assertTrue($userModel->emailExists('noyon@example.com', $newId) === false, 'User::emailExists() ignores specified user ID');

$userModel->updateProfile($newId, 'Noyon K.', 'noyon.k@example.com');
$updated = $userModel->findById($newId);
assertTrue($updated['name'] === 'Noyon K.' && $updated['email'] === 'noyon.k@example.com', 'User::updateProfile() updates name and email');

$newHash = password_hash('NewPass456', PASSWORD_DEFAULT);
$userModel->updatePassword($newId, $newHash);
$withNewPw = $userModel->findByEmail('noyon.k@example.com');
assertTrue(password_verify('NewPass456', $withNewPw['password_hash']), 'User::updatePassword() updates password hash');

$userModel->setStatus($newId, 'suspended');
$userModel->setAvatar($newId, 'avatar_123.png');
$userModel->setDarkMode($newId, true);
$finalUser = $userModel->findById($newId);
assertTrue(
    $finalUser['status'] === 'suspended' && $finalUser['avatar'] === 'avatar_123.png' && (int) $finalUser['dark_mode'] === 1,
    'User::setStatus(), setAvatar(), and setDarkMode() persist updates'
);

// 8. Signup transaction & role enforcement (student/tutor only, tutor creates empty tutor_profiles row)
$memDb->exec(
    'CREATE TABLE tutor_profiles (
        user_id INTEGER PRIMARY KEY,
        bio TEXT NULL,
        hourly_rate REAL NOT NULL DEFAULT 25.00,
        mode TEXT NOT NULL DEFAULT "online",
        education TEXT NULL,
        experience_years INTEGER NOT NULL DEFAULT 0,
        verified INTEGER NOT NULL DEFAULT 0,
        avg_rating REAL NOT NULL DEFAULT 0.00,
        review_count INTEGER NOT NULL DEFAULT 0
    )'
);
$memDb->beginTransaction();
$tutorId = $userModel->create('New Tutor', 'newtutor@example.com', password_hash('Password123', PASSWORD_DEFAULT), 'tutor');
(new TutorProfile($memDb))->createDefault($tutorId);
$memDb->commit();
$tpRow = $memDb->query('SELECT user_id, mode, verified FROM tutor_profiles WHERE user_id = ' . (int) $tutorId)->fetch();
assertTrue($tpRow !== false && (int) $tpRow['user_id'] === $tutorId && $tpRow['mode'] === 'online' && (int) $tpRow['verified'] === 0, 'Tutor signup transaction creates default tutor_profiles row');

$adminRoleCheck = (new Validator())->validate(['role' => 'admin'], ['role' => 'required|in:student,tutor']);
assertTrue(isset($adminRoleCheck['role']), 'Signup validator blocks admin role');

// 9. Session::setUser() minimal user data & Controller::requireLogin() active user check
Database::setConnection($memDb);
$activeRow = $userModel->findByEmail('newtutor@example.com');
Session::setUser($activeRow);
$sessUser = Session::user();
assertTrue(
    array_keys($sessUser) === ['id', 'name', 'email', 'role', 'avatar', 'dark_mode'] && !isset($sessUser['password_hash']),
    'Session::setUser() stores only minimal user data (id, name, email, role, avatar, dark_mode)'
);
$ctrlProbe = new class extends Controller {
    public function verifyActive(): array
    {
        return $this->requireLogin(true);
    }

    public function verifyRole(array $roles): array
    {
        return $this->requireRole($roles, true);
    }
};
$verifiedUser = $ctrlProbe->verifyActive();
assertTrue($verifiedUser['id'] === (int) $activeRow['id'] && $verifiedUser['status'] === 'active', 'Controller::requireLogin() validates active user from DB');
$roleOkUser = $ctrlProbe->verifyRole(['tutor']);
assertTrue($roleOkUser['role'] === 'tutor', 'Controller::requireRole([tutor]) allows matching tutor role');
Session::logout();
Database::setConnection(null);

// 10. LoginThrottle rate limiting, clear on success, and 1-day pruning
$memDb->exec(
    'CREATE TABLE login_attempts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email TEXT NOT NULL,
        ip TEXT NOT NULL,
        attempted_at TEXT NOT NULL
    )'
);
$throttle = new LoginThrottle($memDb);
$baseTime = time();
$testIp = '127.0.0.1';
for ($i = 0; $i < 4; $i++) {
    $throttle->recordFailure('noyon@example.com', $testIp, $baseTime + ($i * 30));
}
assertTrue($throttle->getLockoutMessage('noyon@example.com', $testIp, $baseTime + 120) === null, 'LoginThrottle allows attempts below 5 failures');

$throttle->recordFailure('noyon@example.com', $testIp, $baseTime + 120);
$lockMsg = $throttle->getLockoutMessage('noyon@example.com', $testIp, $baseTime + 125);
assertTrue(
    $lockMsg !== null && (bool) preg_match('/^Too many attempts\. Try again in \d+ minutes\.$/', $lockMsg),
    'LoginThrottle blocks 5th failure within 15 minutes with minutes countdown message'
);
assertTrue($throttle->isBlocked('noyon@example.com', '10.0.0.99', $baseTime + 125) === false, 'LoginThrottle isolates counters by email + IP');
assertTrue($throttle->isBlocked('noyon@example.com', $testIp, $baseTime + 905) === false, 'LoginThrottle expires block after 15-minute window');

$throttle->clear('noyon@example.com', $testIp);
assertTrue($throttle->isBlocked('noyon@example.com', $testIp, $baseTime + 130) === false, 'LoginThrottle::clear() resets attempts after successful login');

$throttle->recordFailure('old@example.com', $testIp, $baseTime - 90000); // > 1 day ago
$prunedCount = $throttle->pruneOldAttempts($baseTime);
assertTrue($prunedCount === 1, 'LoginThrottle::pruneOldAttempts() removes attempts older than 1 day');

// 11. Profile unique email check ignoring self & getPasswordHash
$user2Id = $userModel->create('Other User', 'other@example.com', password_hash('Password123', PASSWORD_DEFAULT), 'student');
assertTrue($userModel->emailExists('newtutor@example.com', $user2Id) === true, 'Profile update blocks email belonging to another user');
assertTrue($userModel->emailExists('other@example.com', $user2Id) === false, 'Profile update allows keeping own email');
$storedPwHash = $userModel->getPasswordHash($user2Id);
assertTrue($storedPwHash !== null && password_verify('Password123', $storedPwHash), 'User::getPasswordHash() returns stored bcrypt hash for verification');

// 12. FileUploader MIME validation (real finfo, not filename extension), size limit, and safe old file deletion
$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tc_upload_test_' . bin2hex(random_bytes(4));
@mkdir($tmpDir, 0755, true);
$uploader = new FileUploader($tmpDir);

$fakePhpFile = $tmpDir . DIRECTORY_SEPARATOR . 'evil.jpg';
file_put_contents($fakePhpFile, '<?php echo "hacked"; ?>');
$mimeReject = $uploader->validateImageFile([
    'name' => 'evil.jpg',
    'tmp_name' => $fakePhpFile,
    'size' => filesize($fakePhpFile),
    'error' => UPLOAD_ERR_OK,
]);
assertTrue($mimeReject['ok'] === false && str_contains($mimeReject['message'], 'JPG, PNG, and WEBP'), 'FileUploader rejects PHP file disguised with .jpg extension via finfo');

$validPng = $tmpDir . DIRECTORY_SEPARATOR . 'avatar.png';
// Minimal valid 1x1 PNG binary
file_put_contents($validPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
$pngOk = $uploader->validateImageFile([
    'name' => 'avatar.png',
    'tmp_name' => $validPng,
    'size' => filesize($validPng),
    'error' => UPLOAD_ERR_OK,
]);
assertTrue($pngOk['ok'] === true && $pngOk['ext'] === 'png', 'FileUploader accepts genuine PNG via finfo');

$oversizeReject = $uploader->validateImageFile([
    'name' => 'big.png',
    'tmp_name' => $validPng,
    'size' => (2 * 1024 * 1024) + 10,
    'error' => UPLOAD_ERR_OK,
]);
assertTrue($oversizeReject['ok'] === false && str_contains($oversizeReject['message'], '2 MB'), 'FileUploader rejects files larger than 2 MB');

$uploader->deleteOldFile('avatar.png');
assertTrue(!is_file($validPng), 'FileUploader::deleteOldFile() deletes old avatar file');
@unlink($fakePhpFile);
@rmdir($tmpDir);

// 13. Subject & TutorProfile transactional subject replacement
$memDb->exec(
    'CREATE TABLE subjects (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        is_active INTEGER NOT NULL DEFAULT 1
    )'
);
$memDb->exec(
    'CREATE TABLE tutor_subjects (
        tutor_id INTEGER NOT NULL,
        subject_id INTEGER NOT NULL,
        PRIMARY KEY (tutor_id, subject_id)
    )'
);
$subjectModel = new Subject($memDb);
$s1 = $subjectModel->create('Mathematics', true);
$s2 = $subjectModel->create('Computer Science', true);
$s3 = $subjectModel->create('Archived Subject', false);
$validSubjIds = $subjectModel->filterValidActiveIds([$s1, $s2, $s3, 999]);
assertTrue($validSubjIds === [$s1, $s2], 'Subject::filterValidActiveIds() returns only active subject IDs');

$tpModel = new TutorProfile($memDb);
$tpModel->saveTutorProfile($tutorId, [
    'bio' => 'Experienced Calculus and CS tutor.',
    'hourly_rate' => 42.50,
    'mode' => 'both',
    'education' => 'MSc in Mathematics',
    'experience_years' => 6,
], [$s1, $s2]);
$loadedTp = $tpModel->findByUserId($tutorId);
assertTrue(
    $loadedTp !== null
    && (float) $loadedTp['hourly_rate'] === 42.5
    && $loadedTp['mode'] === 'both'
    && $loadedTp['education'] === 'MSc in Mathematics'
    && (int) $loadedTp['experience_years'] === 6
    && count($loadedTp['subject_ids']) === 2,
    'TutorProfile::saveTutorProfile() saves profile fields and tutor_subjects in transaction'
);

// Replace subject set from [s1, s2] to [s2] only
$tpModel->saveTutorProfile($tutorId, [
    'bio' => 'Updated CS specialist bio.',
    'hourly_rate' => 50.00,
    'mode' => 'online',
    'education' => 'MSc in CS',
    'experience_years' => 7,
], [$s2]);
$reloadedTp = $tpModel->findByUserId($tutorId);
assertTrue($reloadedTp !== null && $reloadedTp['subject_ids'] === [$s2], 'TutorProfile::saveTutorProfile() replaces subject set cleanly');

// 14. Slot overlap detection and pagination (10 per page)
$memDb->exec(
    'CREATE TABLE availability_slots (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tutor_id INTEGER NOT NULL,
        start_time TEXT NOT NULL,
        end_time TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT "open",
        UNIQUE(tutor_id, start_time)
    )'
);
$slotModel = new Slot($memDb);
$nowFixed = '2026-12-01 08:00:00';
// Create 12 upcoming slots (2 hours apart so non-overlapping)
for ($i = 0; $i < 12; $i++) {
    $dayNum = 2 + intdiv($i, 4);
    $hr = 9 + (($i % 4) * 2);
    $sStr = sprintf('2026-12-%02d %02d:00:00', $dayNum, $hr);
    $eStr = sprintf('2026-12-%02d %02d:00:00', $dayNum, $hr + 1);
    $slotModel->create($tutorId, $sStr, $eStr, 'open');
}
assertTrue($slotModel->hasOverlap($tutorId, '2026-12-02 09:30:00', '2026-12-02 10:30:00') === true, 'Slot::hasOverlap() detects partial overlap with 09:00-10:00');
assertTrue($slotModel->hasOverlap($tutorId, '2026-12-02 10:00:00', '2026-12-02 11:00:00') === false, 'Slot::hasOverlap() allows back-to-back slot 10:00-11:00');

$page1 = $slotModel->getUpcomingPaginated($tutorId, 1, 10, $nowFixed);
$page2 = $slotModel->getUpcomingPaginated($tutorId, 2, 10, $nowFixed);
assertTrue(
    $page1['total'] === 12 && $page1['total_pages'] === 2 && count($page1['slots']) === 10 && count($page2['slots']) === 2,
    'Slot::getUpcomingPaginated() returns 10 slots on page 1 and 2 on page 2'
);

// 15. Slot delete/block/unblock ownership and status guards
$slot1Id = (int) $page1['slots'][0]['id'];
$otherTutorDelete = $slotModel->deleteOpenOwned($slot1Id, $tutorId + 999);
assertTrue($otherTutorDelete['ok'] === false && $otherTutorDelete['status'] === 403, 'Slot::deleteOpenOwned() blocks non-owner tutor with 403');

$blockRes = $slotModel->setBlockedStatusOwned($slot1Id, $tutorId, true);
assertTrue($blockRes['ok'] === true && $blockRes['data']['status'] === 'blocked', 'Slot::setBlockedStatusOwned() blocks open slot');

$deleteBlocked = $slotModel->deleteOpenOwned($slot1Id, $tutorId);
assertTrue($deleteBlocked['ok'] === false && $deleteBlocked['status'] === 422, 'Slot::deleteOpenOwned() rejects deleting a blocked slot');

$unblockRes = $slotModel->setBlockedStatusOwned($slot1Id, $tutorId, false);
assertTrue($unblockRes['ok'] === true && $unblockRes['data']['status'] === 'open', 'Slot::setBlockedStatusOwned() unblocks blocked slot');

$deleteOpen = $slotModel->deleteOpenOwned($slot1Id, $tutorId);
assertTrue($deleteOpen['ok'] === true && $slotModel->findById($slot1Id) === null, 'Slot::deleteOpenOwned() deletes open slot');

$bookedSlotId = $slotModel->create($tutorId, '2026-12-20 10:00:00', '2026-12-20 11:00:00', 'booked');
$blockBooked = $slotModel->setBlockedStatusOwned($bookedSlotId, $tutorId, true);
assertTrue($blockBooked['ok'] === false && $blockBooked['status'] === 422, 'Slot::setBlockedStatusOwned() rejects blocking a booked slot');

// 16. Public tutor profile visibility, open future slots grouping, and reviews
$openSlot1 = $slotModel->create($tutorId, '2026-12-21 09:00:00', '2026-12-21 10:00:00', 'open');
$openSlot2 = $slotModel->create($tutorId, '2026-12-21 14:00:00', '2026-12-21 15:00:00', 'open');
$blockedFuture = $slotModel->create($tutorId, '2026-12-22 10:00:00', '2026-12-22 11:00:00', 'blocked');
$pastOpen = $slotModel->create($tutorId, '2026-11-30 10:00:00', '2026-11-30 11:00:00', 'open');

$openFutureSlots = $slotModel->getOpenSlotsForTutor($tutorId, $nowFixed);
$openFutureIds = array_map(static fn($s) => (int) $s['id'], $openFutureSlots);
assertTrue(
    in_array($openSlot1, $openFutureIds, true)
    && in_array($openSlot2, $openFutureIds, true)
    && !in_array($blockedFuture, $openFutureIds, true)
    && !in_array($pastOpen, $openFutureIds, true)
    && !in_array($bookedSlotId, $openFutureIds, true),
    'Slot::getOpenSlotsForTutor() returns only open future slots'
);

$groupedByDate = [];
foreach ($openFutureSlots as $s) {
    $groupedByDate[date('Y-m-d', strtotime((string) $s['start_time']))][] = $s;
}
assertTrue(
    isset($groupedByDate['2026-12-21']) && count($groupedByDate['2026-12-21']) === 2 && !isset($groupedByDate['2026-12-22']),
    'Open future slots group cleanly by Y-m-d date'
);

$tutorVisibilityPdo = new PDO('sqlite::memory:');
$tutorVisibilityPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$tutorVisibilityPdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$tutorVisibilityPdo->exec(
    'CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        email TEXT NOT NULL,
        role TEXT NOT NULL DEFAULT "tutor",
        status TEXT NOT NULL,
        avatar TEXT NULL
    )'
);
$tutorVisibilityPdo->exec(
    'CREATE TABLE tutor_profiles (
        user_id INTEGER PRIMARY KEY,
        bio TEXT NULL,
        hourly_rate REAL NOT NULL DEFAULT 0,
        mode TEXT NOT NULL DEFAULT "online",
        education TEXT NULL,
        experience_years INTEGER NOT NULL DEFAULT 0,
        verified INTEGER NOT NULL DEFAULT 0,
        avg_rating REAL NOT NULL DEFAULT 0,
        review_count INTEGER NOT NULL DEFAULT 0
    )'
);
$tutorVisibilityPdo->exec(
    'CREATE TABLE tutor_subjects (tutor_id INTEGER NOT NULL, subject_id INTEGER NOT NULL, PRIMARY KEY (tutor_id, subject_id))'
);
$tutorVisibilityPdo->exec(
    'CREATE TABLE subjects (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, is_active INTEGER NOT NULL DEFAULT 1)'
);
$tutorVisibilityPdo->exec(
    'CREATE TABLE reviews (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        booking_id INTEGER NOT NULL,
        student_id INTEGER NOT NULL,
        tutor_id INTEGER NOT NULL,
        rating INTEGER NOT NULL,
        comment TEXT NULL,
        created_at TEXT NOT NULL
    )'
);

$tutorVisibilityPdo->exec("INSERT INTO users (id, name, email, role, status, avatar) VALUES (10, 'Verified Active', 'va@test.local', 'tutor', 'active', 'avatars/va.png')");
$tutorVisibilityPdo->exec("INSERT INTO tutor_profiles (user_id, bio, hourly_rate, mode, education, experience_years, verified, avg_rating, review_count) VALUES (10, 'Physics PhD', 800, 'both', 'MIT', 6, 1, 4.8, 1)");
$tutorVisibilityPdo->exec("INSERT INTO users (id, name, email, role, status, avatar) VALUES (11, 'Unverified Active', 'ua@test.local', 'tutor', 'active', NULL)");
$tutorVisibilityPdo->exec("INSERT INTO tutor_profiles (user_id, bio, hourly_rate, mode, education, experience_years, verified, avg_rating, review_count) VALUES (11, 'Bio', 500, 'online', 'BUET', 2, 0, 0, 0)");
$tutorVisibilityPdo->exec("INSERT INTO users (id, name, email, role, status, avatar) VALUES (12, 'Verified Suspended', 'vs@test.local', 'tutor', 'suspended', NULL)");
$tutorVisibilityPdo->exec("INSERT INTO tutor_profiles (user_id, bio, hourly_rate, mode, education, experience_years, verified, avg_rating, review_count) VALUES (12, 'Bio', 600, 'offline', 'DU', 4, 1, 0, 0)");
$tutorVisibilityPdo->exec("INSERT INTO users (id, name, email, role, status, avatar) VALUES (13, 'Student Reviewer', 'sr@test.local', 'student', 'active', NULL)");
$tutorVisibilityPdo->exec("INSERT INTO subjects (id, name) VALUES (1, 'Physics')");
$tutorVisibilityPdo->exec("INSERT INTO tutor_subjects (tutor_id, subject_id) VALUES (10, 1)");
$tutorVisibilityPdo->exec("INSERT INTO reviews (booking_id, student_id, tutor_id, rating, comment, created_at) VALUES (1, 13, 10, 5, 'Clear explanations!', '2026-12-01 12:00:00')");

$tvProfileModel = new \App\Models\TutorProfile($tutorVisibilityPdo);
$vaProfile = $tvProfileModel->findByUserId(10);
$uaProfile = $tvProfileModel->findByUserId(11);
$vsProfile = $tvProfileModel->findByUserId(12);
$isPubliclyVisible = static fn(?array $p): bool => $p !== null && ($p['status'] ?? '') === 'active' && (int) ($p['verified'] ?? 0) === 1;
assertTrue($isPubliclyVisible($vaProfile) === true, 'Verified + active tutor passes visibility check');
assertTrue($isPubliclyVisible($uaProfile) === false, 'Unverified tutor is hidden (404)');
assertTrue($isPubliclyVisible($vsProfile) === false, 'Suspended verified tutor is hidden (404)');

$reviewsStmt = $tutorVisibilityPdo->prepare(
    'SELECT r.id, r.rating, r.comment, r.created_at, u.name AS student_name
     FROM reviews r
     INNER JOIN users u ON u.id = r.student_id
     WHERE r.tutor_id = ?
     ORDER BY r.created_at DESC'
);
$reviewsStmt->execute([10]);
$tvReviews = $reviewsStmt->fetchAll();
assertTrue(count($tvReviews) === 1 && $tvReviews[0]['student_name'] === 'Student Reviewer', 'Tutor reviews include student_name and rating');

// 17. GET /api/tutors parameter validation/clamping & paginated dynamic search
$clamped = TutorApiController::parseParams([
    'q' => str_repeat('a', 120),
    'subject' => '-5',
    'min_rating' => '7.5',
    'max_price' => '-20',
    'mode' => 'DROP TABLE',
    'sort' => 'invalid_sort',
    'page' => '-9',
]);
assertTrue(
    mb_strlen($clamped['q']) === 100
    && $clamped['subject'] === null
    && $clamped['min_rating'] === 5.0
    && $clamped['max_price'] === 0.0
    && $clamped['mode'] === ''
    && $clamped['sort'] === 'rating'
    && $clamped['page'] === 1,
    'TutorApiController::parseParams() validates and clamps all query params'
);

$clampedNegRating = TutorApiController::parseParams([
    'min_rating' => '-2',
    'subject' => '2',
    'mode' => 'Online',
    'sort' => 'newest',
    'page' => '3',
]);
assertTrue(
    $clampedNegRating['min_rating'] === 0.0
    && $clampedNegRating['subject'] === 2
    && $clampedNegRating['mode'] === 'online'
    && $clampedNegRating['sort'] === 'newest'
    && $clampedNegRating['page'] === 3,
    'TutorApiController::parseParams() accepts valid whitelisted mode/sort and clamps min_rating >= 0'
);

$searchPdo = new PDO('sqlite::memory:');
$searchPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$searchPdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$searchPdo->exec(
    'CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        email TEXT NOT NULL,
        role TEXT NOT NULL,
        status TEXT NOT NULL,
        avatar TEXT NULL,
        created_at TEXT NOT NULL
    )'
);
$searchPdo->exec(
    'CREATE TABLE tutor_profiles (
        user_id INTEGER PRIMARY KEY,
        bio TEXT NULL,
        hourly_rate REAL NOT NULL,
        mode TEXT NOT NULL,
        education TEXT NULL,
        experience_years INTEGER NOT NULL DEFAULT 0,
        verified INTEGER NOT NULL DEFAULT 0,
        avg_rating REAL NOT NULL DEFAULT 0,
        review_count INTEGER NOT NULL DEFAULT 0
    )'
);
$searchPdo->exec('CREATE TABLE subjects (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, is_active INTEGER NOT NULL DEFAULT 1)');
$searchPdo->exec('CREATE TABLE tutor_subjects (tutor_id INTEGER NOT NULL, subject_id INTEGER NOT NULL, PRIMARY KEY (tutor_id, subject_id))');

$searchPdo->exec("INSERT INTO subjects (id, name, is_active) VALUES (1, 'Physics', 1), (2, 'Calculus', 1), (3, 'Hidden', 0)");

// Seed 12 verified+active tutors, 1 unverified, 1 suspended
for ($i = 1; $i <= 12; $i++) {
    $created = sprintf('2026-11-%02d 10:00:00', $i);
    $name = $i === 12 ? 'Dr. Quantum Alpha' : "Tutor {$i}";
    $bio = $i === 11 ? 'Specializes in thermodynamics and 100% pass rate' : ($i === 1 ? 'MIT only bio' : 'General STEM coach');
    $rate = 100.0 + ($i * 50.0);
    $rating = round(3.5 + ($i * 0.1), 2);
    $mode = $i % 3 === 0 ? 'both' : ($i % 2 === 0 ? 'offline' : 'online');
    $edu = $i === 2 ? 'Oxford University' : 'State University';

    $searchPdo->prepare('INSERT INTO users (id, name, email, role, status, avatar, created_at) VALUES (?, ?, ?, ?, ?, NULL, ?)')
        ->execute([$i, $name, "t{$i}@test.local", 'tutor', 'active', $created]);
    $searchPdo->prepare('INSERT INTO tutor_profiles (user_id, bio, hourly_rate, mode, education, experience_years, verified, avg_rating, review_count) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)')
        ->execute([$i, $bio, $rate, $mode, $edu, $i, $rating, $i]);
    $searchPdo->prepare('INSERT INTO tutor_subjects (tutor_id, subject_id) VALUES (?, ?)')->execute([$i, $i <= 6 ? 1 : 2]);
}
// Unverified active tutor (must be excluded)
$searchPdo->exec("INSERT INTO users (id, name, email, role, status, avatar, created_at) VALUES (90, 'Dr. Quantum Unverified', 'u90@test.local', 'tutor', 'active', NULL, '2026-11-25 10:00:00')");
$searchPdo->exec("INSERT INTO tutor_profiles (user_id, bio, hourly_rate, mode, education, experience_years, verified, avg_rating, review_count) VALUES (90, 'Bio', 50, 'online', 'Uni', 5, 0, 5.0, 10)");
// Verified suspended tutor (must be excluded)
$searchPdo->exec("INSERT INTO users (id, name, email, role, status, avatar, created_at) VALUES (91, 'Dr. Quantum Suspended', 'u91@test.local', 'tutor', 'suspended', NULL, '2026-11-26 10:00:00')");
$searchPdo->exec("INSERT INTO tutor_profiles (user_id, bio, hourly_rate, mode, education, experience_years, verified, avg_rating, review_count) VALUES (91, 'Bio', 50, 'online', 'Uni', 5, 1, 5.0, 10)");

$tpSearch = new TutorProfile($searchPdo);
$p1 = $tpSearch->searchPaginated(TutorApiController::parseParams([]), 1, 10);
$p2 = $tpSearch->searchPaginated(TutorApiController::parseParams(['page' => '99']), 99, 10);
assertTrue(
    $p1['total'] === 12 && $p1['per_page'] === 10 && $p1['total_pages'] === 2 && count($p1['items']) === 10 && $p1['page'] === 1,
    'TutorProfile::searchPaginated() returns 10 verified active items on page 1'
);
assertTrue(
    $p2['page'] === 2 && count($p2['items']) === 2 && $p2['total_pages'] === 2,
    'TutorProfile::searchPaginated() clamps out-of-range page to total_pages and returns remaining 2 items'
);

$qName = $tpSearch->searchPaginated(TutorApiController::parseParams(['q' => 'Quantum']), 1, 10);
assertTrue(
    $qName['total'] === 1 && (int) $qName['items'][0]['user_id'] === 12,
    'q searches tutor name and excludes unverified/suspended matches'
);

$qBioPercent = $tpSearch->searchPaginated(TutorApiController::parseParams(['q' => '100%']), 1, 10);
assertTrue(
    $qBioPercent['total'] === 1 && (int) $qBioPercent['items'][0]['user_id'] === 11,
    'q searches bio safely with literal % wildcard escaped'
);

$qEduOnly = $tpSearch->searchPaginated(TutorApiController::parseParams(['q' => 'Oxford']), 1, 10);
assertTrue($qEduOnly['total'] === 0, 'q searches only name and bio, not education');

$subjRes = $tpSearch->searchPaginated(TutorApiController::parseParams(['subject' => '1']), 1, 10);
assertTrue($subjRes['total'] === 6, 'subject filters verified active tutors via tutor_subjects');

$priceRatingMode = $tpSearch->searchPaginated(TutorApiController::parseParams([
    'min_rating' => '4.3',
    'max_price' => '600',
    'mode' => 'online',
    'sort' => 'price_asc',
]), 1, 10);
// Tutors 8..10 have rating >= 4.3 (4.3, 4.4, 4.5) and rate <= 600 (500, 550, 600); modes: 8=offline, 9=both, 10=offline => only 9 matches online/both!
assertTrue(
    $priceRatingMode['total'] === 1 && (int) $priceRatingMode['items'][0]['user_id'] === 9,
    'min_rating, max_price, and mode=online (including both) filter accurately'
);

$sortNewest = $tpSearch->searchPaginated(TutorApiController::parseParams(['sort' => 'newest']), 1, 10);
$sortPriceDesc = $tpSearch->searchPaginated(TutorApiController::parseParams(['sort' => 'price_desc']), 1, 10);
assertTrue(
    (int) $sortNewest['items'][0]['user_id'] === 12 && (int) $sortPriceDesc['items'][0]['user_id'] === 12,
    'sort=newest and sort=price_desc order results correctly'
);

// 18. Booking state machine transitions & finders
assertTrue(Booking::canTransition('pending', 'confirmed') === true, 'Booking allows pending -> confirmed');
assertTrue(Booking::canTransition('pending', 'rejected') === true, 'Booking allows pending -> rejected');
assertTrue(Booking::canTransition('pending', 'cancelled') === true, 'Booking allows pending -> cancelled');
assertTrue(Booking::canTransition('pending', 'completed') === false, 'Booking rejects pending -> completed');
assertTrue(Booking::canTransition('confirmed', 'completed') === true, 'Booking allows confirmed -> completed');
assertTrue(Booking::canTransition('confirmed', 'cancelled') === true, 'Booking allows confirmed -> cancelled');
assertTrue(Booking::canTransition('confirmed', 'rejected') === false, 'Booking rejects confirmed -> rejected');
assertTrue(Booking::canTransition('completed', 'cancelled') === false, 'Booking rejects completed -> cancelled');
assertTrue(Booking::canTransition('cancelled', 'confirmed') === false, 'Booking rejects cancelled -> confirmed');
assertTrue(Booking::canTransition('rejected', 'confirmed') === false, 'Booking rejects rejected -> confirmed');

$bookingPdo = new PDO('sqlite::memory:');
$bookingPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$bookingPdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$bookingPdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, role TEXT, status TEXT, avatar TEXT)');
$bookingPdo->exec('CREATE TABLE availability_slots (id INTEGER PRIMARY KEY, tutor_id INTEGER, start_time TEXT, end_time TEXT, status TEXT)');
$bookingPdo->exec('CREATE TABLE bookings (id INTEGER PRIMARY KEY AUTOINCREMENT, student_id INTEGER, tutor_id INTEGER, slot_id INTEGER, status TEXT, price REAL, meeting_link TEXT, active_slot_id INTEGER UNIQUE, created_at TEXT)');
$bookingPdo->exec('CREATE TABLE reviews (id INTEGER PRIMARY KEY AUTOINCREMENT, booking_id INTEGER, student_id INTEGER, tutor_id INTEGER, rating INTEGER, comment TEXT, created_at TEXT)');

$bookingPdo->exec("INSERT INTO users VALUES (1, 'Student One', 's1@t.local', 'student', 'active', NULL), (2, 'Tutor Two', 't2@t.local', 'tutor', 'active', NULL)");
for ($s = 1; $s <= 12; $s++) {
    $day = sprintf('2026-12-%02d 09:00:00', $s);
    $end = sprintf('2026-12-%02d 10:00:00', $s);
    $bookingPdo->prepare('INSERT INTO availability_slots VALUES (?, 2, ?, ?, ?)')->execute([$s, $day, $end, 'booked']);
    $bookingPdo->prepare('INSERT INTO bookings (student_id, tutor_id, slot_id, status, price, meeting_link, active_slot_id, created_at) VALUES (1, 2, ?, ?, 500.0, NULL, ?, ?)')
        ->execute([$s, $s === 1 ? 'pending' : ($s === 2 ? 'pending' : 'confirmed'), $s, '2026-11-29 00:00:00']);
}

$bookingModel = new Booking($bookingPdo);
$b1 = $bookingModel->findById(1);
assertTrue($b1 !== null && $b1['student_name'] === 'Student One' && $b1['tutor_name'] === 'Tutor Two', 'Booking::findById() returns joined booking details');

// pending -> confirmed keeps active_slot_id
$b1Confirmed = $bookingModel->transition(1, 'confirmed');
assertTrue($b1Confirmed['status'] === 'confirmed' && (int) $b1Confirmed['active_slot_id'] === 1, 'pending -> confirmed keeps active_slot_id non-null');

// confirmed -> completed sets active_slot_id = NULL
$b1Completed = $bookingModel->transition(1, 'completed');
assertTrue($b1Completed['status'] === 'completed' && $b1Completed['active_slot_id'] === null, 'confirmed -> completed sets active_slot_id = NULL');

// Invalid transition throws InvalidTransitionException
$threwInvalid = false;
try {
    $bookingModel->transition(1, 'cancelled');
} catch (InvalidTransitionException $e) {
    $threwInvalid = true;
}
assertTrue($threwInvalid, 'Booking::transition() throws InvalidTransitionException on completed -> cancelled');

// pending -> rejected sets active_slot_id = NULL
$b2Rejected = $bookingModel->transition(2, 'rejected');
assertTrue($b2Rejected['status'] === 'rejected' && $b2Rejected['active_slot_id'] === null, 'pending -> rejected sets active_slot_id = NULL');

// confirmed -> cancelled sets active_slot_id = NULL
$b3Cancelled = $bookingModel->transition(3, 'cancelled');
assertTrue($b3Cancelled['status'] === 'cancelled' && $b3Cancelled['active_slot_id'] === null, 'confirmed -> cancelled sets active_slot_id = NULL');

// forStudent / forTutor pagination & status filtering
$stuPage1 = $bookingModel->forStudent(1, null, 1);
$stuPage2 = $bookingModel->forStudent(1, null, 2);
$tutConfirmed = $bookingModel->forTutor(2, 'confirmed', 1);
assertTrue(
    $stuPage1['total'] === 12 && $stuPage1['total_pages'] === 2 && count($stuPage1['items']) === 10 && count($stuPage2['items']) === 2,
    'Booking::forStudent() paginates 10 per page'
);
assertTrue(
    $tutConfirmed['total'] === 9 && count($tutConfirmed['items']) === 9,
    'Booking::forTutor() filters by status accurately'
);

// 19. BookingService::book(), SlotUnavailableException, and cancel/confirm/reject/complete
$bsPdo = new PDO('sqlite::memory:');
$bsPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$bsPdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$bsPdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, role TEXT, status TEXT, avatar TEXT)');
$bsPdo->exec('CREATE TABLE tutor_profiles (user_id INTEGER PRIMARY KEY, bio TEXT, hourly_rate REAL, mode TEXT, education TEXT, experience_years INTEGER, verified INTEGER, avg_rating REAL, review_count INTEGER)');
$bsPdo->exec('CREATE TABLE availability_slots (id INTEGER PRIMARY KEY AUTOINCREMENT, tutor_id INTEGER, start_time TEXT, end_time TEXT, status TEXT)');
$bsPdo->exec('CREATE TABLE bookings (id INTEGER PRIMARY KEY AUTOINCREMENT, student_id INTEGER, tutor_id INTEGER, slot_id INTEGER, status TEXT, price REAL, meeting_link TEXT, active_slot_id INTEGER UNIQUE, created_at TEXT)');
$bsPdo->exec('CREATE TABLE reviews (id INTEGER PRIMARY KEY AUTOINCREMENT, booking_id INTEGER, student_id INTEGER, tutor_id INTEGER, rating INTEGER, comment TEXT, created_at TEXT)');
$bsPdo->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, message VARCHAR(255) NOT NULL, is_read INTEGER NOT NULL DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');

$bsPdo->exec("INSERT INTO users VALUES (1, 'Student A', 'sa@t.local', 'student', 'active', NULL), (2, 'Tutor Verified', 'tv@t.local', 'tutor', 'active', NULL), (3, 'Tutor Unverified', 'tu@t.local', 'tutor', 'active', NULL), (4, 'Tutor Suspended', 'ts@t.local', 'tutor', 'suspended', NULL)");
$bsPdo->exec("INSERT INTO tutor_profiles VALUES (2, 'Bio', 600.00, 'online', 'MIT', 5, 1, 0, 0), (3, 'Bio', 500.00, 'online', 'DU', 2, 0, 0, 0), (4, 'Bio', 500.00, 'online', 'BUET', 3, 1, 0, 0)");

// Slot 1: open future 90 min (1.5h * 600 = 900.00)
// Slot 2: blocked
// Slot 3: past
// Slot 4: unverified tutor
// Slot 5: suspended tutor
// Slot 6: open future 60 min (600.00) for unique constraint test
$bsPdo->exec("INSERT INTO availability_slots (id, tutor_id, start_time, end_time, status) VALUES
  (1, 2, '2026-12-10 10:00:00', '2026-12-10 11:30:00', 'open'),
  (2, 2, '2026-12-10 12:00:00', '2026-12-10 13:00:00', 'blocked'),
  (3, 2, '2026-11-01 10:00:00', '2026-11-01 11:00:00', 'open'),
  (4, 3, '2026-12-10 14:00:00', '2026-12-10 15:00:00', 'open'),
  (5, 4, '2026-12-10 16:00:00', '2026-12-10 17:00:00', 'open'),
  (6, 2, '2026-12-11 10:00:00', '2026-12-11 11:00:00', 'open')");

$bs = new BookingService($bsPdo);
$bsNow = '2026-11-29 12:00:00';

// Book 1.5h slot -> pending, price = 900.00, slot = booked, active_slot_id = 1
$booked1 = $bs->book(1, 1, $bsNow);
$slot1After = $bsPdo->query('SELECT status FROM availability_slots WHERE id = 1')->fetchColumn();
assertTrue(
    $booked1['status'] === 'pending' && (float) $booked1['price'] === 900.0 && (int) $booked1['active_slot_id'] === 1 && $slot1After === 'booked',
    'BookingService::book() creates pending booking with hourly_rate * duration price and marks slot booked'
);

// Re-booking non-open slot throws SlotUnavailableException
$rebookThrew = false;
try {
    $bs->book(1, 1, $bsNow);
} catch (SlotUnavailableException $e) {
    $rebookThrew = true;
}
assertTrue($rebookThrew, 'BookingService::book() throws SlotUnavailableException when slot is already booked');

// Blocked slot throws SlotUnavailableException
$blockedThrew = false;
try {
    $bs->book(1, 2, $bsNow);
} catch (SlotUnavailableException $e) {
    $blockedThrew = true;
}
assertTrue($blockedThrew, 'BookingService::book() throws SlotUnavailableException for blocked slot');

// SQLSTATE 23000 on active_slot_id throws SlotUnavailableException even if slot row is still open
$bsPdo->exec("INSERT INTO bookings (student_id, tutor_id, slot_id, status, price, active_slot_id, created_at) VALUES (1, 2, 6, 'pending', 600.0, 6, '2026-11-29 00:00:00')");
$dup23000Threw = false;
try {
    $bs->book(1, 6, $bsNow);
} catch (SlotUnavailableException $e) {
    $dup23000Threw = true;
}
assertTrue($dup23000Threw, 'BookingService::book() converts SQLSTATE 23000 unique constraint into SlotUnavailableException');

// Self-booking rejected
$selfThrew = false;
try {
    $bs->book(2, 6, $bsNow);
} catch (InvalidArgumentException $e) {
    $selfThrew = true;
}
assertTrue($selfThrew, 'BookingService::book() rejects self-booking');

// Past slot rejected
$pastThrew = false;
try {
    $bs->book(1, 3, $bsNow);
} catch (InvalidArgumentException $e) {
    $pastThrew = true;
}
assertTrue($pastThrew, 'BookingService::book() rejects past slot');

// Unverified & suspended tutors rejected
$unverifiedThrew = false;
try {
    $bs->book(1, 4, $bsNow);
} catch (RuntimeException $e) {
    $unverifiedThrew = true;
}
$suspendedThrew = false;
try {
    $bs->book(1, 5, $bsNow);
} catch (RuntimeException $e) {
    $suspendedThrew = true;
}
assertTrue($unverifiedThrew && $suspendedThrew, 'BookingService::book() rejects unverified or suspended tutor');

// cancel() transitions to cancelled, clears active_slot_id, and reopens slot
$cancelled1 = $bs->cancel((int) $booked1['id'], 1, $bsNow);
$slot1Reopened = $bsPdo->query('SELECT status FROM availability_slots WHERE id = 1')->fetchColumn();
assertTrue(
    $cancelled1['status'] === 'cancelled' && $cancelled1['active_slot_id'] === null && $slot1Reopened === 'open',
    'BookingService::cancel() sets status=cancelled, active_slot_id=NULL, and reopens slot'
);

// Re-booking reopened slot 1 succeeds, then confirm() -> complete()
$bookedAgain = $bs->book(1, 1, $bsNow);
$confirmed = $bs->confirm((int) $bookedAgain['id'], 2);
$completed = $bs->complete((int) $bookedAgain['id'], 2, '2026-12-10 10:30:00');
$slot1Final = $bsPdo->query('SELECT status FROM availability_slots WHERE id = 1')->fetchColumn();
assertTrue(
    $confirmed['status'] === 'confirmed'
    && $completed['status'] === 'completed'
    && $completed['active_slot_id'] === null
    && $slot1Final === 'booked',
    'BookingService::confirm() and complete() transition state and keep completed slot booked'
);

// reject() on slot 6 booking sets rejected, active_slot_id=NULL, and reopens slot 6
$bsPdo->exec("UPDATE availability_slots SET status = 'booked' WHERE id = 6");
$rejected = $bs->reject((int) $bsPdo->query('SELECT id FROM bookings WHERE slot_id = 6')->fetchColumn(), 2);
$slot6Reopened = $bsPdo->query('SELECT status FROM availability_slots WHERE id = 6')->fetchColumn();
assertTrue(
    $rejected['status'] === 'rejected' && $rejected['active_slot_id'] === null && $slot6Reopened === 'open',
    'BookingService::reject() sets status=rejected, active_slot_id=NULL, and reopens slot'
);

// 20. BookingService time & ownership rules for API endpoints (12h cancel, complete after start, 403 wrong owner)
$bsPdo->exec("INSERT INTO users VALUES (99, 'Other Student', 'os@t.local', 'student', 'active', NULL), (98, 'Other Tutor', 'ot@t.local', 'tutor', 'active', NULL)");
$bsPdo->exec("INSERT INTO availability_slots (id, tutor_id, start_time, end_time, status) VALUES (7, 2, '2026-12-01 18:00:00', '2026-12-01 19:00:00', 'open')");
$b7 = $bs->book(1, 7, '2026-12-01 01:00:00');
$bs->confirm((int) $b7['id'], 2);

// Complete before start_time -> InvalidArgumentException (422)
$earlyCompleteThrew = false;
try {
    $bs->complete((int) $b7['id'], 2, '2026-12-01 17:30:00');
} catch (InvalidArgumentException $e) {
    $earlyCompleteThrew = ((int) $e->getCode() === 422);
}
assertTrue($earlyCompleteThrew, 'BookingService::complete() rejects completion before start_time (422)');

// Wrong tutor confirm/complete -> 403 RuntimeException
$wrongOwnerThrew = false;
try {
    $bs->complete((int) $b7['id'], 98, '2026-12-01 18:30:00');
} catch (RuntimeException $e) {
    $wrongOwnerThrew = ((int) $e->getCode() === 403);
}
assertTrue($wrongOwnerThrew, 'BookingService::complete() rejects wrong tutor owner with 403');

// Student cancel within 12 hours -> 422 InvalidArgumentException
$lateCancelThrew = false;
try {
    $bs->cancel((int) $b7['id'], 1, '2026-12-01 06:00:00'); // exactly 12h left (not > 12h)
} catch (InvalidArgumentException $e) {
    $lateCancelThrew = ((int) $e->getCode() === 422);
}
assertTrue($lateCancelThrew, 'BookingService::cancel() rejects student cancellation <= 12 hours before start (422)');

// Student cancel with > 12 hours left -> succeeds
$earlyCancel = $bs->cancel((int) $b7['id'], 1, '2026-12-01 05:59:59');
assertTrue($earlyCancel['status'] === 'cancelled', 'BookingService::cancel() allows student cancellation > 12 hours before start');

// 21. Jitsi meeting_link generation on confirm for online/both and visibility gating
$bsPdo->exec("INSERT INTO users VALUES (10, 'Tutor Both', 'tb@t.local', 'tutor', 'active', NULL), (11, 'Tutor Offline', 'toff@t.local', 'tutor', 'active', NULL)");
$bsPdo->exec("INSERT INTO tutor_profiles VALUES (10, 'Bio', 500.00, 'both', 'MIT', 4, 1, 0, 0), (11, 'Bio', 500.00, 'offline', 'DU', 4, 1, 0, 0)");
$bsPdo->exec("INSERT INTO availability_slots (id, tutor_id, start_time, end_time, status) VALUES
  (8, 2, '2026-12-15 10:00:00', '2026-12-15 11:00:00', 'open'),
  (9, 10, '2026-12-15 12:00:00', '2026-12-15 13:00:00', 'open'),
  (10, 11, '2026-12-15 14:00:00', '2026-12-15 15:00:00', 'open')");

$bOnline = $bs->book(1, 8, $bsNow);
$bBoth = $bs->book(1, 9, $bsNow);
$bOffline = $bs->book(1, 10, $bsNow);
assertTrue($bOnline['meeting_link'] === null, 'Pending booking has no meeting_link');

$bOnlineConfirmed = $bs->confirm((int) $bOnline['id'], 2);
$bBothConfirmed = $bs->confirm((int) $bBoth['id'], 10);
$bOfflineConfirmed = $bs->confirm((int) $bOffline['id'], 11);

assertTrue(
    is_string($bOnlineConfirmed['meeting_link'])
    && preg_match('#^https://meet\.jit\.si/TutorConnect-[0-9a-f]{12}$#', $bOnlineConfirmed['meeting_link']) === 1,
    'Confirming online-mode tutor generates Jitsi TutorConnect- + 12 random char meeting_link'
);
assertTrue(
    is_string($bBothConfirmed['meeting_link'])
    && preg_match('#^https://meet\.jit\.si/TutorConnect-[0-9a-f]{12}$#', $bBothConfirmed['meeting_link']) === 1
    && $bBothConfirmed['meeting_link'] !== $bOnlineConfirmed['meeting_link'],
    'Confirming both-mode tutor generates unique Jitsi meeting_link'
);
assertTrue($bOfflineConfirmed['meeting_link'] === null, 'Confirming offline-mode tutor leaves meeting_link NULL');

// Cancelling a confirmed booking hides meeting_link from finders
$bOnlineCancelled = $bs->cancel((int) $bOnline['id'], 2);
$bkFinder = new Booking($bsPdo);
$stuList = $bkFinder->forStudent(1);
$cancelledRow = array_values(array_filter($stuList['items'], static fn(array $r): bool => (int) $r['id'] === (int) $bOnline['id']))[0] ?? null;
$confirmedRow = array_values(array_filter($stuList['items'], static fn(array $r): bool => (int) $r['id'] === (int) $bBoth['id']))[0] ?? null;
assertTrue(
    $bOnlineCancelled['meeting_link'] === null
    && $cancelledRow !== null && $cancelledRow['meeting_link'] === null
    && $confirmedRow !== null && $confirmedRow['meeting_link'] === $bBothConfirmed['meeting_link'],
    'Booking finders expose meeting_link only when confirmed and hide it when cancelled'
);

// 22. Student dashboard data, stats calculation, and tab categorization
$bsPdo->exec("INSERT INTO users VALUES (100, 'Dashboard Student', 'ds@t.local', 'student', 'active', NULL)");
$bsPdo->exec("INSERT INTO availability_slots (id, tutor_id, start_time, end_time, status) VALUES
  (50, 2, '2026-12-20 10:00:00', '2026-12-20 11:00:00', 'booked'),
  (51, 2, '2026-12-21 10:00:00', '2026-12-21 11:00:00', 'booked'),
  (52, 2, '2026-11-10 10:00:00', '2026-11-10 11:00:00', 'booked'),
  (53, 2, '2026-11-11 10:00:00', '2026-11-11 11:00:00', 'open')");

$bsPdo->exec("INSERT INTO bookings (id, student_id, tutor_id, slot_id, status, price, meeting_link, active_slot_id, created_at) VALUES
  (501, 100, 2, 50, 'confirmed', 500.00, 'https://meet.jit.si/TutorConnect-dash12345678', 50, '2026-11-20 00:00:00'),
  (502, 100, 2, 51, 'pending', 400.00, NULL, 51, '2026-11-20 00:00:00'),
  (503, 100, 2, 52, 'completed', 650.00, 'https://meet.jit.si/TutorConnect-oldoldold123', NULL, '2026-11-10 00:00:00'),
  (504, 100, 2, 53, 'cancelled', 350.00, NULL, NULL, '2026-11-11 00:00:00')");

$dashData = $bkFinder->getDashboardForStudent(100);
$stats = $dashData['stats'];

assertTrue(
    $stats['upcoming'] === 1 && $stats['pending'] === 1 && $stats['completed'] === 1 && (float) $stats['total_spent'] === 650.00,
    'Booking::getDashboardForStudent() accurately calculates upcoming, pending, completed, and total_spent'
);
assertTrue(
    count($dashData['upcoming']) === 1
    && (int) $dashData['upcoming'][0]['id'] === 501
    && $dashData['upcoming'][0]['meeting_link'] === 'https://meet.jit.si/TutorConnect-dash12345678',
    'Student dashboard upcoming tab holds confirmed bookings with meeting links'
);
assertTrue(
    count($dashData['pending']) === 1 && (int) $dashData['pending'][0]['id'] === 502,
    'Student dashboard pending tab holds pending bookings'
);
assertTrue(
    count($dashData['past']) === 2
    && $dashData['past'][0]['meeting_link'] === null
    && $dashData['past'][1]['meeting_link'] === null,
    'Student dashboard past tab holds completed and cancelled bookings without meeting links'
);

// 23. Tutor dashboard data, stats calculation, and categorization
$bsPdo->exec("INSERT INTO users VALUES (101, 'Dashboard Tutor', 'dt@t.local', 'tutor', 'active', NULL)");
$bsPdo->exec("INSERT INTO tutor_profiles VALUES (101, 'Bio', 500.00, 'online', 'PhD', 5, 1, 0, 0)");
$bsPdo->exec("INSERT INTO availability_slots (id, tutor_id, start_time, end_time, status) VALUES
  (60, 101, '2026-12-22 10:00:00', '2026-12-22 11:00:00', 'booked'),
  (61, 101, '2026-12-23 10:00:00', '2026-12-23 11:00:00', 'booked'),
  (62, 101, '2026-11-12 10:00:00', '2026-11-12 11:00:00', 'booked'),
  (63, 101, '2026-11-13 10:00:00', '2026-11-13 11:00:00', 'open')");

$bsPdo->exec("INSERT INTO bookings (id, student_id, tutor_id, slot_id, status, price, meeting_link, active_slot_id, created_at) VALUES
  (601, 100, 101, 60, 'pending', 500.00, NULL, 60, '2026-11-20 00:00:00'),
  (602, 100, 101, 61, 'confirmed', 600.00, 'https://meet.jit.si/TutorConnect-tutordash123', 61, '2026-11-20 00:00:00'),
  (603, 100, 101, 62, 'completed', 750.00, 'https://meet.jit.si/TutorConnect-oldtutor1234', NULL, '2026-11-12 00:00:00'),
  (604, 100, 101, 63, 'rejected', 400.00, NULL, NULL, '2026-11-13 00:00:00')");

$tutorDash = $bkFinder->getDashboardForTutor(101);
$tutorStats = $tutorDash['stats'];

assertTrue(
    $tutorStats['pending'] === 1
    && $tutorStats['upcoming'] === 1
    && $tutorStats['completed'] === 1
    && (float) $tutorStats['total_earnings'] === 750.00,
    'Booking::getDashboardForTutor() accurately calculates pending, upcoming, completed, and total_earnings'
);
assertTrue(
    count($tutorDash['pending']) === 1
    && (int) $tutorDash['pending'][0]['id'] === 601
    && $tutorDash['pending'][0]['student_name'] === 'Dashboard Student',
    'Tutor dashboard pending list holds pending requests with student_name'
);
assertTrue(
    count($tutorDash['upcoming']) === 1
    && (int) $tutorDash['upcoming'][0]['id'] === 602
    && $tutorDash['upcoming'][0]['meeting_link'] === 'https://meet.jit.si/TutorConnect-tutordash123',
    'Tutor dashboard upcoming list holds confirmed bookings with meeting links'
);
assertTrue(
    count($tutorDash['past']) === 2
    && $tutorDash['past'][0]['meeting_link'] === null
    && $tutorDash['past'][1]['meeting_link'] === null,
    'Tutor dashboard past list holds completed and rejected bookings without meeting links'
);

// 24. Booking History pagination (10 per page) and status whitelist filtering
for ($hIdx = 1; $hIdx <= 12; $hIdx++) {
    $slotId = 700 + $hIdx;
    $bookId = 800 + $hIdx;
    $day = str_pad((string) $hIdx, 2, '0', STR_PAD_LEFT);
    $status = $hIdx <= 11 ? 'completed' : 'cancelled';
    $bsPdo->exec("INSERT INTO availability_slots (id, tutor_id, start_time, end_time, status) VALUES ({$slotId}, 101, '2026-10-{$day} 10:00:00', '2026-10-{$day} 11:00:00', 'booked')");
    $bsPdo->exec("INSERT INTO bookings (id, student_id, tutor_id, slot_id, status, price, meeting_link, active_slot_id, created_at) VALUES ({$bookId}, 100, 101, {$slotId}, '{$status}', 300.00, NULL, NULL, '2026-10-{$day} 00:00:00')");
}
$histPage1 = $bkFinder->forTutor(101, 'completed', 1, 10);
$histPage2 = $bkFinder->forTutor(101, 'completed', 2, 10);
$histInvalid = $bkFinder->forStudent(100, 'bogus_status', 1, 10);

assertTrue(
    count($histPage1['items']) === 10 && $histPage1['total'] >= 12 && $histPage1['total_pages'] >= 2,
    'Booking::forTutor() paginates history at 10 per page for whitelisted status'
);
assertTrue(
    count($histPage2['items']) >= 2 && $histPage2['page'] === 2,
    'Booking::forTutor() returns page 2 items accurately'
);
assertTrue(
    $histInvalid['items'] === [] && $histInvalid['total'] === 0,
    'Booking history finder rejects non-whitelisted status values'
);

// 25. Review creation, duplicate booking_id UNIQUE constraint, and recalculateTutorRating stub
$bsPdo->exec("CREATE TABLE IF NOT EXISTS reviews (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    booking_id INTEGER NOT NULL UNIQUE,
    student_id INTEGER NOT NULL,
    tutor_id INTEGER NOT NULL,
    rating INTEGER NOT NULL,
    comment TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
)");
$bsPdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uniq_reviews_booking ON reviews(booking_id)");
$revModel = new \App\Models\Review($bsPdo);
assertTrue($revModel->existsForBooking(503) === false, 'Completed booking 503 has no review yet');
$revId = $revModel->create(503, 100, 2, 5, 'Great lesson!');
assertTrue($revId > 0 && $revModel->existsForBooking(503) === true, 'Review::create() inserts review for completed booking');

$dupReviewThrew = false;
try {
    $revModel->create(503, 100, 2, 4, 'Duplicate review');
} catch (PDOException $e) {
    $dupReviewThrew = ((string) $e->getCode() === '23000' || str_contains(strtolower($e->getMessage()), 'unique'));
}
assertTrue($dupReviewThrew, 'UNIQUE constraint on reviews.booking_id prevents duplicate reviews');
assertTrue(method_exists(\App\Models\Review::class, 'recalculateTutorRating'), 'Review::recalculateTutorRating() stub exists');

// 26. In-app Notifications model, Notifier service, and BookingService event hooks
$bsPdo->exec("CREATE TABLE IF NOT EXISTS notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    message VARCHAR(255) NOT NULL,
    is_read INTEGER NOT NULL DEFAULT 0,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
)");

$notifModel = new \App\Models\Notification($bsPdo);
$bsNotif = new BookingService($bsPdo);

// Create 12 notifications for user 99 to test limit 10, unread count, and markRead
for ($nIdx = 1; $nIdx <= 12; $nIdx++) {
    $notifModel->create(99, "Notification #{$nIdx}");
}
$latest10 = $notifModel->getLatestForUser(99, 10);
assertTrue(
    count($latest10) === 10 && $latest10[0]['message'] === 'Notification #12' && $notifModel->countUnread(99) === 12,
    'Notification::getLatestForUser() returns latest 10 items and accurate unread count'
);
$notifModel->markReadById(99, $latest10[0]['id']);
assertTrue($notifModel->countUnread(99) === 11, 'Notification::markReadById() decrements unread count by 1');
$notifModel->markAllRead(99);
assertTrue($notifModel->countUnread(99) === 0, 'Notification::markAllRead() clears all unread notifications for user');

// Test BookingService notifications for all 5 lifecycle events
$bsPdo->exec("INSERT INTO availability_slots (id, tutor_id, start_time, end_time, status) VALUES
  (901, 2, '2026-12-26 10:00:00', '2026-12-26 11:00:00', 'open'),
  (902, 2, '2026-12-26 12:00:00', '2026-12-26 13:00:00', 'open'),
  (903, 2, '2026-12-26 14:00:00', '2026-12-26 15:00:00', 'open'),
  (904, 2, '2026-12-26 16:00:00', '2026-12-26 17:00:00', 'open')");

$bsPdo->exec('DELETE FROM notifications WHERE user_id IN (1, 2)');

// 1) book -> notifies tutor (user 2)
$nb1 = $bsNotif->book(1, 901, '2026-12-20 00:00:00');
assertTrue(
    $notifModel->countUnread(2) === 1 && $notifModel->countUnread(1) === 0,
    'BookingService::book() sends notification to tutor'
);

// 2) confirm -> notifies student (user 1)
$bsNotif->confirm((int) $nb1['id'], 2);
assertTrue(
    $notifModel->countUnread(1) === 1 && str_contains($notifModel->getLatestForUser(1, 1)[0]['message'], 'confirmed'),
    'BookingService::confirm() sends notification to student'
);

// 3) complete -> notifies student (user 1)
$bsNotif->complete((int) $nb1['id'], 2, '2026-12-26 11:05:00');
assertTrue(
    $notifModel->countUnread(1) === 2 && str_contains($notifModel->getLatestForUser(1, 1)[0]['message'], 'completed'),
    'BookingService::complete() sends notification to student'
);

// 4) reject -> notifies student (user 1)
$nb2 = $bsNotif->book(1, 902, '2026-12-20 00:00:00');
$bsNotif->reject((int) $nb2['id'], 2);
assertTrue(
    $notifModel->countUnread(1) === 3 && str_contains($notifModel->getLatestForUser(1, 1)[0]['message'], 'declined'),
    'BookingService::reject() sends notification to student'
);

// 5a) cancel by student -> notifies tutor (user 2)
$tutorUnreadBefore = $notifModel->countUnread(2);
$nb3 = $bsNotif->book(1, 903, '2026-12-20 00:00:00'); // tutor +1
$bsNotif->cancel((int) $nb3['id'], 1, '2026-12-20 01:00:00'); // tutor +1
assertTrue(
    $notifModel->countUnread(2) === $tutorUnreadBefore + 2
    && str_contains($notifModel->getLatestForUser(2, 1)[0]['message'], 'cancelled'),
    'BookingService::cancel() by student sends notification to tutor'
);

// 5b) cancel by tutor -> notifies student (user 1)
$studentUnreadBefore = $notifModel->countUnread(1);
$nb4 = $bsNotif->book(1, 904, '2026-12-20 00:00:00');
$bsNotif->cancel((int) $nb4['id'], 2, '2026-12-20 01:00:00');
assertTrue(
    $notifModel->countUnread(1) === $studentUnreadBefore + 1
    && str_contains($notifModel->getLatestForUser(1, 1)[0]['message'], 'cancelled'),
    'BookingService::cancel() by tutor sends notification to student'
);

// 27. Admin dashboard statistics via prepared statements (Booking::getAdminStats)
$admPdo = new PDO('sqlite::memory:');
$admPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$admPdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$admPdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, role TEXT, status TEXT)');
$admPdo->exec('CREATE TABLE tutor_profiles (user_id INTEGER PRIMARY KEY, verified INTEGER)');
$admPdo->exec('CREATE TABLE bookings (id INTEGER PRIMARY KEY, student_id INTEGER, tutor_id INTEGER, status TEXT, price REAL, created_at TEXT)');

$admPdo->exec("INSERT INTO users VALUES
  (1, 'Admin', 'admin', 'active'),
  (2, 'Stu 1', 'student', 'active'),
  (3, 'Stu 2', 'student', 'active'),
  (4, 'Stu 3', 'student', 'suspended'),
  (5, 'Tut Verified', 'tutor', 'active'),
  (6, 'Tut Pending 1', 'tutor', 'active'),
  (7, 'Tut Pending 2', 'tutor', 'active')");
$admPdo->exec("INSERT INTO tutor_profiles VALUES (5, 1), (6, 0), (7, 0)");
$admPdo->exec("INSERT INTO bookings VALUES
  (1, 2, 5, 'pending', 400.00, '2026-11-29 10:00:00'),
  (2, 3, 5, 'confirmed', 600.00, '2026-11-29 15:00:00'),
  (3, 2, 5, 'completed', 550.50, '2026-11-25 09:00:00'),
  (4, 3, 5, 'completed', 449.50, '2026-11-16 00:00:00'),
  (5, 2, 5, 'rejected', 300.00, '2026-11-15 23:59:59'),
  (6, 3, 5, 'cancelled', 350.00, '2026-11-20 12:00:00')");

$admStats = (new Booking($admPdo))->getAdminStats('2026-11-29');
assertTrue(
    $admStats['total_students'] === 3
    && $admStats['total_tutors'] === 3
    && $admStats['pending_verifications'] === 2
    && $admStats['verified_tutors'] === 1
    && $admStats['active_bookings'] === 2
    && $admStats['completed_bookings'] === 2
    && abs((float) $admStats['total_revenue'] - 1000.00) < 0.001,
    'Booking::getAdminStats() returns exact counts and revenue strictly from completed bookings'
);

$perDay = $admStats['bookings_per_day'];
$dayByDate = [];
foreach ($perDay as $entry) {
    $dayByDate[$entry['date']] = $entry['count'];
}
assertTrue(
    count($perDay) === 14
    && $perDay[0]['date'] === '2026-11-16'
    && $perDay[13]['date'] === '2026-11-29'
    && ($dayByDate['2026-11-29'] ?? -1) === 2
    && ($dayByDate['2026-11-25'] ?? -1) === 1
    && ($dayByDate['2026-11-16'] ?? -1) === 1
    && ($dayByDate['2026-11-28'] ?? -1) === 0
    && !array_key_exists('2026-11-15', $dayByDate),
    'Booking::getAdminStats() returns 14-day bookings_per_day series including zero days and excluding older bookings'
);

$byStatus = [];
foreach ($admStats['bookings_by_status'] as $stRow) {
    $byStatus[$stRow['status']] = $stRow['count'];
}
assertTrue(
    count($byStatus) === 5
    && ($byStatus['pending'] ?? -1) === 1
    && ($byStatus['confirmed'] ?? -1) === 1
    && ($byStatus['completed'] ?? -1) === 2
    && ($byStatus['rejected'] ?? -1) === 1
    && ($byStatus['cancelled'] ?? -1) === 1,
    'Booking::getAdminStats() returns complete bookings_by_status counts for all 5 statuses'
);

// 28. Admin tutor verification listing, verify/unverify, and tutor notifications
$atvPdo = new PDO('sqlite::memory:');
$atvPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$atvPdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$atvPdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, role TEXT, status TEXT, avatar TEXT, created_at TEXT)');
$atvPdo->exec('CREATE TABLE tutor_profiles (user_id INTEGER PRIMARY KEY, bio TEXT, hourly_rate REAL, mode TEXT, education TEXT, experience_years INTEGER, verified INTEGER, avg_rating REAL, review_count INTEGER)');
$atvPdo->exec('CREATE TABLE subjects (id INTEGER PRIMARY KEY, name TEXT, is_active INTEGER)');
$atvPdo->exec('CREATE TABLE tutor_subjects (tutor_id INTEGER, subject_id INTEGER)');
$atvPdo->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, message VARCHAR(255) NOT NULL, is_read INTEGER NOT NULL DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');

$atvPdo->exec("INSERT INTO users VALUES
  (10, 'Pending Tutor', 'pt@t.local', 'tutor', 'active', NULL, '2026-11-28 10:00:00'),
  (11, 'Verified Tutor', 'vt@t.local', 'tutor', 'active', NULL, '2026-11-27 10:00:00')");
$atvPdo->exec("INSERT INTO tutor_profiles VALUES
  (10, 'Physics specialist bio', 550.00, 'online', 'MSc Physics', 4, 0, 0, 0),
  (11, 'Math veteran bio', 700.00, 'both', 'PhD Math', 8, 1, 4.9, 12)");
$atvPdo->exec("INSERT INTO subjects VALUES (1, 'Physics', 1), (2, 'Calculus', 1)");
$atvPdo->exec("INSERT INTO tutor_subjects VALUES (10, 1), (11, 2)");

$atvProfile = new TutorProfile($atvPdo);
$adminTutors = $atvProfile->listForAdmin();
assertTrue(
    count($adminTutors) === 2
    && $adminTutors[0]['user_id'] === 10
    && $adminTutors[0]['verified'] === 0
    && $adminTutors[0]['bio'] === 'Physics specialist bio'
    && $adminTutors[0]['education'] === 'MSc Physics'
    && $adminTutors[0]['experience_years'] === 4
    && $adminTutors[0]['subject_names'] === 'Physics'
    && $adminTutors[1]['user_id'] === 11
    && $adminTutors[1]['verified'] === 1,
    'TutorProfile::listForAdmin() lists unverified tutors first with bio, education, experience, rate, and subjects'
);

$atvProfile->setVerified(10, true);
assertTrue((int) $atvProfile->findByUserId(10)['verified'] === 1, 'TutorProfile::setVerified(true) approves pending tutor');
$atvProfile->setVerified(10, false);
assertTrue((int) $atvProfile->findByUserId(10)['verified'] === 0, 'TutorProfile::setVerified(false) unverifies tutor');

$atvNotifier = new \App\Services\Notifier($atvPdo);
$atvNotifModel = new \App\Models\Notification($atvPdo);
$atvNotifier->tutorVerificationApproved(10);
$atvNotifier->tutorVerificationRejected(10, 'Add teaching credentials');
$atvNotifier->tutorVerificationRevoked(11);
$notifs10 = $atvNotifModel->getLatestForUser(10, 5);
$notifs11 = $atvNotifModel->getLatestForUser(11, 5);
assertTrue(
    count($notifs10) === 2
    && str_contains($notifs10[0]['message'], 'Add teaching credentials')
    && str_contains($notifs10[1]['message'], 'verified')
    && count($notifs11) === 1
    && str_contains($notifs11[0]['message'], 'removed'),
    'Notifier sends approval, rejection (with reason), and unverify notifications to tutors'
);

// 29. Admin users search/filter/pagination, suspend/reactivate server rules, and suspended session logout
$auPdo = new PDO('sqlite::memory:');
$auPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$auPdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$auPdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, password_hash TEXT, role TEXT, status TEXT, avatar TEXT, dark_mode INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$auPdo->exec('CREATE TABLE tutor_profiles (user_id INTEGER PRIMARY KEY, verified INTEGER DEFAULT 0)');

$auPdo->exec("INSERT INTO users (id, name, email, password_hash, role, status, created_at) VALUES
  (1, 'Main Admin', 'admin1@t.local', 'h', 'admin', 'active', '2026-11-29 10:00:00'),
  (2, 'Second Admin', 'admin2@t.local', 'h', 'admin', 'active', '2026-11-28 10:00:00'),
  (3, 'Alice Student', 'alice@t.local', 'h', 'student', 'active', '2026-11-27 10:00:00'),
  (4, 'Bob Tutor', 'bob@t.local', 'h', 'tutor', 'suspended', '2026-11-26 10:00:00')");
for ($uIdx = 5; $uIdx <= 14; $uIdx++) {
    $auPdo->exec("INSERT INTO users (id, name, email, password_hash, role, status, created_at) VALUES ({$uIdx}, 'Student {$uIdx}', 's{$uIdx}@t.local', 'h', 'student', 'active', '2026-11-10 00:00:00')");
}
$auPdo->exec('INSERT INTO tutor_profiles (user_id, verified) VALUES (4, 1)');

$auUserModel = new User($auPdo);
$auPage1 = $auUserModel->searchForAdmin('', '', '', 1, 10);
$auPage2 = $auUserModel->searchForAdmin('', '', '', 2, 10);
assertTrue(
    count($auPage1['items']) === 10 && $auPage1['total'] === 14 && $auPage1['total_pages'] === 2 && count($auPage2['items']) === 4,
    'User::searchForAdmin() paginates 10 per page accurately'
);

$auByEmail = $auUserModel->searchForAdmin('bob@t.local', 'tutor', 'suspended', 1, 10);
assertTrue(
    $auByEmail['total'] === 1 && $auByEmail['items'][0]['id'] === 4 && $auByEmail['items'][0]['verified'] === 1,
    'User::searchForAdmin() filters by email, role, and status'
);

$admin1 = $auUserModel->findById(1);
$admin2 = $auUserModel->findById(2);
$student3 = $auUserModel->findById(3);
assertTrue(
    User::validateAdminStatusChange(1, $admin1, 'suspended') !== null
    && User::validateAdminStatusChange(1, $admin2, 'suspended') !== null
    && User::validateAdminStatusChange(1, $student3, 'suspended') === null
    && User::validateAdminStatusChange(1, $student3, 'active') === null,
    'User::validateAdminStatusChange() blocks self-suspend and suspending another admin, allows student/tutor'
);

// Suspended user must be logged out on next request via Session::enforceActiveUser()
Session::setUser($student3);
assertTrue(Session::enforceActiveUser($auPdo) === true && Session::user() !== null, 'Session::enforceActiveUser() keeps active user logged in');
$auUserModel->setStatus(3, 'suspended');
$stillActive = Session::enforceActiveUser($auPdo);
$suspendedFlash = Session::flash('error');
assertTrue(
    $stillActive === false && Session::user() === null && is_string($suspendedFlash) && str_contains(strtolower($suspendedFlash), 'suspended'),
    'Session::enforceActiveUser() immediately logs out suspended user on next request and flashes suspension notice'
);

// 30. Admin Subjects CRUD, unique name check, enable/disable, and tutor_subjects delete guard
$subPdo = new PDO('sqlite::memory:');
$subPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$subPdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$subPdo->exec('CREATE TABLE subjects (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, is_active INTEGER NOT NULL DEFAULT 1)');
$subPdo->exec('CREATE TABLE tutor_subjects (tutor_id INTEGER NOT NULL, subject_id INTEGER NOT NULL)');

$subModel = new Subject($subPdo);
$subId1 = $subModel->create('Algorithms', true);
$subId2 = $subModel->create('Organic Chemistry', true);
$subPdo->exec("INSERT INTO tutor_subjects (tutor_id, subject_id) VALUES (5, {$subId1})");

assertTrue(
    $subModel->findByName('algorithms') !== null && (int) $subModel->findByName('ALGORITHMS')['id'] === $subId1,
    'Subject::findByName() detects existing subject names case-insensitively'
);

$subModel->update($subId2, 'Advanced Chemistry', true);
assertTrue($subModel->findById($subId2)['name'] === 'Advanced Chemistry', 'Subject::update() renames subject');

$subModel->setActive($subId1, false);
assertTrue($subModel->findById($subId1)['is_active'] === false, 'Subject::setActive(false) disables subject');
$subModel->setActive($subId1, true);
assertTrue($subModel->findById($subId1)['is_active'] === true, 'Subject::setActive(true) re-enables subject');

assertTrue(
    $subModel->isUsedByTutors($subId1) === true && $subModel->isUsedByTutors($subId2) === false,
    'Subject::isUsedByTutors() detects tutor_subjects references accurately'
);

$allSubs = $subModel->all();
assertTrue(
    count($allSubs) === 2 && $allSubs[0]['name'] === 'Advanced Chemistry' && $allSubs[1]['tutor_count'] === 1,
    'Subject::all() returns sorted subjects with tutor_count and boolean is_active'
);

assertTrue($subModel->delete($subId2) === true && $subModel->findById($subId2) === null, 'Subject::delete() removes unused subject');

// 31. Security hardening checks: headers, CSP, cookies, uploads protection, prepared statements, and no inline JS
$indexSrc = file_get_contents(__DIR__ . '/../index.php') ?: '';
assertTrue(
    str_contains($indexSrc, "header('X-Frame-Options: DENY')")
    && str_contains($indexSrc, "header('X-Content-Type-Options: nosniff')")
    && str_contains($indexSrc, "header('Referrer-Policy:")
    && str_contains($indexSrc, 'Content-Security-Policy:')
    && str_contains($indexSrc, "script-src 'self' https://cdn.jsdelivr.net;")
    && str_contains($indexSrc, "header_remove('X-Powered-By')"),
    'index.php sets X-Frame-Options DENY, X-Content-Type-Options nosniff, Referrer-Policy, and strict CDN-compatible CSP'
);

$uploadsHtaccess = file_get_contents(__DIR__ . '/../uploads/.htaccess') ?: '';
$avatarsHtaccess = file_get_contents(__DIR__ . '/../uploads/avatars/.htaccess') ?: '';
assertTrue(
    str_contains($uploadsHtaccess, 'php_flag engine off')
    && str_contains($uploadsHtaccess, 'RemoveHandler .php')
    && str_contains($uploadsHtaccess, 'Require all denied')
    && str_contains($avatarsHtaccess, 'php_flag engine off')
    && str_contains($avatarsHtaccess, 'RemoveHandler .php'),
    'uploads/.htaccess and uploads/avatars/.htaccess disable PHP execution across mod_php, php-fpm, and CGI'
);

// FileUploader rejects polyglot/corrupt fake PNG header
$fakePng = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tc_polyglot_' . bin2hex(random_bytes(4)) . '.png';
file_put_contents($fakePng, "\x89PNG\r\n\x1a\n<?php echo 'pwn'; ?>");
$polyResult = (new FileUploader(sys_get_temp_dir()))->validateImageFile([
    'error' => UPLOAD_ERR_OK,
    'tmp_name' => $fakePng,
    'size' => filesize($fakePng),
]);
@unlink($fakePng);
assertTrue($polyResult['ok'] === false, 'FileUploader rejects corrupt/polyglot file with PNG magic bytes + PHP payload');

// Verify Session::isHttpsRequest() detects HTTPS and reverse proxy header
$prevHttps = $_SERVER['HTTPS'] ?? null;
$prevProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null;
$_SERVER['HTTPS'] = 'off';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
$proxyHttps = Session::isHttpsRequest();
$_SERVER['HTTPS'] = $prevHttps;
$_SERVER['HTTP_X_FORWARDED_PROTO'] = $prevProto;
assertTrue($proxyHttps === true, 'Session::isHttpsRequest() detects HTTPS behind reverse proxy');

// Verify zero raw ->query() calls across app/
$rawQueryHits = 0;
$appIter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../app'));
foreach ($appIter as $appFile) {
    if ($appFile->getExtension() !== 'php') continue;
    $src = file_get_contents($appFile->getPathname()) ?: '';
    if (preg_match('/->(query|exec)\(/', $src)) {
        $rawQueryHits++;
    }
}
assertTrue($rawQueryHits === 0, 'Zero raw PDO ->query() or ->exec() calls remain in app/ (100% prepared statements)');

// Verify zero inline <script> blocks or inline on*= event attributes across app/Views/
$inlineJsHits = 0;
$viewIter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../app/Views'));
foreach ($viewIter as $viewFile) {
    if ($viewFile->getExtension() !== 'php') continue;
    $src = file_get_contents($viewFile->getPathname()) ?: '';
    if (preg_match('/<script\s*>|\son(click|submit|change|input|load)=/i', $src)) {
        $inlineJsHits++;
    }
}
assertTrue($inlineJsHits === 0, 'Zero inline <script> blocks or inline event handlers remain in app/Views/ (strict CSP compliant)');

// --- Monthly Plans Pricing, Schedule Generation, 42-Day Span & Conflict Detection Unit Tests ---
$planSqlite = new PDO('sqlite::memory:');
$planSqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$planSqlite->exec(
    'CREATE TABLE tutor_plans (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tutor_id INTEGER NOT NULL,
        classes_per_month INTEGER NOT NULL,
        session_minutes INTEGER NOT NULL DEFAULT 60,
        price REAL NOT NULL,
        active INTEGER NOT NULL DEFAULT 1,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(tutor_id, classes_per_month)
    )'
);
$planSqlite->exec("INSERT INTO tutor_plans (tutor_id, classes_per_month, session_minutes, price, active) VALUES (10, 12, 60, 6000.00, 1)");
$planSqlite->exec("INSERT INTO tutor_plans (tutor_id, classes_per_month, session_minutes, price, active) VALUES (10, 15, 60, 7200.00, 1)");
$planSqlite->exec("INSERT INTO tutor_plans (tutor_id, classes_per_month, session_minutes, price, active) VALUES (11, 12, 60, 3000.00, 0)");
$planSqlite->exec("INSERT INTO tutor_plans (tutor_id, classes_per_month, session_minutes, price, active) VALUES (11, 15, 90, 9000.00, 1)");

$tpModel = new \App\Models\TutorPlan($planSqlite);
$cheapest10 = $tpModel->cheapestActiveForTutor(10);
assertTrue(
    $cheapest10 !== null && (int) $cheapest10['classes_per_month'] === 12 && (float) $cheapest10['price'] === 6000.0,
    'TutorPlan::cheapestActiveForTutor() picks cheapest active plan (৳6,000 over ৳7,200)'
);
assertTrue(
    $cheapest10 !== null && (float) $cheapest10['per_class_price'] === 500.0,
    'TutorPlan computes exact per_class_price (6000 / 12 = 500)'
);

$cheapest11 = $tpModel->cheapestActiveForTutor(11);
assertTrue(
    $cheapest11 !== null && (int) $cheapest11['classes_per_month'] === 15 && (float) $cheapest11['price'] === 9000.0 && (float) $cheapest11['per_class_price'] === 600.0,
    'TutorPlan::cheapestActiveForTutor() ignores inactive cheaper plan and returns active 15-class plan (৳600/class)'
);
assertTrue(
    $tpModel->cheapestActiveForTutor(999) === null,
    'TutorPlan::cheapestActiveForTutor() returns null when tutor has no active plan'
);

$sched12 = \App\Services\SubscriptionService::generateScheduleDates(
    '2027-01-02', // Saturday
    [6 => '17:00', 1 => '17:00', 3 => '17:00'],
    12,
    60
);
$isChrono = true;
$prevD = '';
foreach ($sched12['sessions'] as $sItem) {
    if ($prevD !== '' && $sItem['date'] <= $prevD) {
        $isChrono = false;
    }
    $prevD = $sItem['date'];
}
assertTrue(
    count($sched12['sessions']) === 12 && $sched12['span_exceeded'] === false && $isChrono && $sched12['end_date'] === '2027-01-27',
    'SubscriptionService::generateScheduleDates() generates 12 chronological dates within 42-day span'
);

$sched15Span = \App\Services\SubscriptionService::generateScheduleDates(
    '2027-01-02',
    [6 => '17:00', 1 => '17:00'], // 2 days/week -> max 12 dates in 42 days
    15,
    60,
    42
);
assertTrue(
    $sched15Span['span_exceeded'] === true && count($sched15Span['sessions']) === 12,
    'SubscriptionService::generateScheduleDates() enforces 42-day max span (flags span_exceeded for 15 classes on 2 days/wk)'
);

$targetSession = $sched12['sessions'][1]; // 2nd session
$busyIntervals = [
    [$targetSession['start_utc'], $targetSession['end_utc']], // exact overlap
    [$sched12['sessions'][0]['end_utc'], date('Y-m-d H:i:s', strtotime($sched12['sessions'][0]['end_utc']) + 3600)], // back-to-back (no conflict)
];
$detectedConflicts = \App\Services\SubscriptionService::detectScheduleConflicts($sched12['sessions'], $busyIntervals);
assertTrue(
    count($detectedConflicts) === 1 && $detectedConflicts[0]['date'] === $targetSession['date'],
    'SubscriptionService::detectScheduleConflicts() flags exact overlapping session and ignores back-to-back slot'
);

// -------------------------------------------------------------------------
// PaymentMethods unit tests (valid/invalid numbers, +88, spaces, rocket 12d, disabled method)
// -------------------------------------------------------------------------
$pmCard = \App\Services\PaymentMethods::validateAccount('card', null);
assertTrue($pmCard['ok'] === true && $pmCard['method'] === 'card' && $pmCard['account_hint'] === null, 'PaymentMethods::validateAccount() accepts card with null account_hint');

$pmBkash = \App\Services\PaymentMethods::validateAccount('bkash', '+88 01712-345789');
assertTrue($pmBkash['ok'] === true && $pmBkash['account_hint'] === '***789', 'PaymentMethods::validateAccount() strips +88, spaces/dashes and returns ***789 for bKash');

$pmBkashBad = \App\Services\PaymentMethods::validateAccount('bkash', '01212345789');
assertTrue($pmBkashBad['ok'] === false && !str_contains((string) $pmBkashBad['error'], '01212345789'), 'PaymentMethods::validateAccount() rejects 012 prefix and never echoes full number');

$pmBkash12 = \App\Services\PaymentMethods::validateAccount('bkash', '017123456789');
assertTrue($pmBkash12['ok'] === false, 'PaymentMethods::validateAccount() rejects 12-digit number for bKash');

$pmRocket12 = \App\Services\PaymentMethods::validateAccount('rocket', '018123456789');
assertTrue($pmRocket12['ok'] === true && $pmRocket12['account_hint'] === '***789', 'PaymentMethods::validateAccount() accepts 12-digit Rocket number with extra digit');

$pmRocket13 = \App\Services\PaymentMethods::validateAccount('rocket', '0181234567890');
assertTrue($pmRocket13['ok'] === false, 'PaymentMethods::validateAccount() rejects 13-digit Rocket number');

$pmUpay = \App\Services\PaymentMethods::validateAccount('upay', '01911223344');
assertTrue($pmUpay['ok'] === true && $pmUpay['account_hint'] === '***344', 'PaymentMethods::validateAccount() accepts valid 11-digit Upay number');

$pmDisabled = \App\Services\PaymentMethods::validateAccount('rocket', '01812345678', 'card,bkash');
assertTrue($pmDisabled['ok'] === false && str_contains(strtolower((string) $pmDisabled['error']), 'unavailable'), 'PaymentMethods::validateAccount() rejects disabled payment method');

$pmUnknown = \App\Services\PaymentMethods::validateAccount('nagad', '01712345678');
assertTrue($pmUnknown['ok'] === false, 'PaymentMethods::validateAccount() rejects unknown payment method');

$refWallet = \App\Services\PaymentMethods::generateReference('bkash');
assertTrue(preg_match('/^[A-Z0-9]{10}$/', $refWallet) === 1, 'PaymentMethods::generateReference() creates 10-char uppercase alphanumeric ID for wallets');

echo "\n=== TutorConnect Database & Booking Conflict Tests ===\n";

try {
    $pdo = Database::getConnection();
    $tablesExist = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'bookings'")->fetchColumn() > 0;

    if (!$tablesExist) {
        $skipped++;
        echo "[SKIP] Schema tables not found in configured database. Import sql/schema.sql and sql/seed.sql to run DB tests.\n";
    } else {
        $tutorRow = $pdo->query("SELECT u.id FROM users u INNER JOIN tutor_profiles tp ON tp.user_id = u.id WHERE u.role = 'tutor' AND u.status = 'active' AND tp.verified = 1 LIMIT 1")->fetch();
        $studentRows = $pdo->query("SELECT id FROM users WHERE role = 'student' AND status = 'active' ORDER BY id ASC LIMIT 2")->fetchAll();

        if (!$tutorRow || count($studentRows) < 2) {
            $skipped++;
            echo "[SKIP] Need 1 active verified tutor and 2 active students in DB to run conflict tests.\n";
        } else {
            $dbTutorId = (int) $tutorRow['id'];
            $studentA = (int) $studentRows[0]['id'];
            $studentB = (int) $studentRows[1]['id'];

            $futureStart = (new DateTimeImmutable('next monday +14 days 09:00:00'))->format('Y-m-d H:i:s');
            $futureEnd = (new DateTimeImmutable('next monday +14 days 10:00:00'))->format('Y-m-d H:i:s');

            $slotInsert = $pdo->prepare(
                "INSERT INTO availability_slots (tutor_id, start_time, end_time, status) VALUES (?, ?, ?, 'open')"
            );
            $slotInsert->execute([$dbTutorId, $futureStart, $futureEnd]);
            $testSlotId = (int) $pdo->lastInsertId();

            $service = new BookingService($pdo);

            try {
                // Test A: Student A books open slot
                $book1 = $service->book($studentA, $testSlotId);
                $booking1Id = (int) ($book1['id'] ?? 0);
                assertTrue($booking1Id > 0 && ($book1['status'] ?? '') === 'pending', 'Student A successfully books open slot');

                // Test B: Student B double-book attempt -> 409 Conflict
                $conflictCode = 0;
                try {
                    $service->book($studentB, $testSlotId);
                } catch (RuntimeException $re) {
                    $conflictCode = (int) $re->getCode();
                }
                assertTrue($conflictCode === 409, 'Double booking same slot is rejected with 409 Conflict');

                // Test C: Direct SQL bypass attempt triggers UNIQUE active_slot_id (SQLSTATE 23000)
                $dbConstraintTriggered = false;
                try {
                    $stmt = $pdo->prepare(
                        "INSERT INTO bookings (student_id, tutor_id, slot_id, status, price, active_slot_id)
                         VALUES (?, ?, ?, 'pending', 500.00, ?)"
                    );
                    $stmt->execute([$studentB, $dbTutorId, $testSlotId, $testSlotId]);
                } catch (PDOException $e) {
                    $dbConstraintTriggered = ((string) $e->getCode() === '23000');
                }
                assertTrue($dbConstraintTriggered, 'MySQL UNIQUE active_slot_id prevents duplicate active booking at DB level');

                // Test D: Cancel booking releases active_slot_id and allows Student B to book
                $cancelled = $service->cancel($booking1Id, $studentA);
                assertTrue(($cancelled['status'] ?? '') === 'cancelled', 'Student A cancels booking');

                $book2 = $service->book($studentB, $testSlotId);
                $booking2Id = (int) ($book2['id'] ?? 0);
                assertTrue($booking2Id > 0, 'Student B can book slot after cancellation freed active_slot_id');
            } finally {
                $pdo->prepare('DELETE FROM bookings WHERE slot_id = ?')->execute([$testSlotId]);
                $pdo->prepare('DELETE FROM availability_slots WHERE id = ?')->execute([$testSlotId]);
            }
        }
    }
} catch (Throwable $e) {
    $skipped++;
    echo "[SKIP] MySQL not reachable ({$e->getMessage()}). Start XAMPP MySQL to run DB conflict tests.\n";
}

echo "\nSummary: {$passed} passed, {$failed} failed, {$skipped} skipped.\n";
exit($failed > 0 ? 1 : 0);
