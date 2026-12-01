# AI Collaboration Log

## Session 1 — Initial TutorConnect Implementation
- **Goal:** Scaffold and implement the complete TutorConnect PHP 8 OOP MVC application, MySQL schema/seed data, conflict-proof booking service, Bootstrap 5 UI, vanilla JS Fetch workflows, and CLI test suite.
- **Key Architectural Decisions:**
  - **Dynamic Base URL Routing (`Helpers.php` + `Router.php`):** Derived base URL from `$_SERVER['SCRIPT_NAME']` so the app runs cleanly both under XAMPP subdirectories (`/Tutor-Booking-System/tutorconnect/public/`) and `php -S localhost:8000 -t tutorconnect/public` without editing config files.
  - **Conflict-Proof Double-Booking Prevention (`BookingService.php` + `schema.sql`):** Combined a PDO transaction (`beginTransaction()`), `SELECT ... FOR UPDATE` locks on `tutor_profiles` and overlapping `bookings`, and a nullable `active_lock` column in `UNIQUE KEY uniq_tutor_slot_active (tutor_id, booking_date, start_time, active_lock)` (`1` when active, `NULL` when `cancelled`/`rejected`) so active slots are uniquely enforced by MySQL while cancelled/rejected slots can be re-booked.
  - **Security Hardening:** Used PDO prepared statements with `ATTR_EMULATE_PREPARES => false` everywhere, `password_hash()`/`password_verify()`, `e()` (`htmlspecialchars`) on all HTML outputs, `escapeHtml()` in JS Fetch templates, CSRF token validation (`_csrf` form field & `X-CSRF-Token` header), MIME verification via `finfo` for tutor avatar uploads, and logged errors (`storage/logs/app.log`) with generic user-facing error messages.
  ## Weighted tutor rating
  Wrote the logic myself (queries, formula, update). AI only converted my mysqli calls to PDO to match the Review model.

---

## Session 2 — Recorded Courses Feature (Step-by-Step Template)
- **Step 1 — Course Database Schema & Seed (`database/courses.sql`, `database/courses_seed.sql`, `docs/schema.dbml`):**
  - *Prompt / Task:* Add `courses`, `lessons`, `enrollments`, `payments`, `lesson_progress` tables with InnoDB foreign keys, unique constraints, indexes, and re-runnable seed data.
  - *Review / Verification:* Imported into XAMPP MySQL and verified re-runnability.
- **Step 2 — Video Storage & PHP Upload Limits (`storage/videos/`, `public/uploads/courses/`, `config/config.php`, `tests/check_php_limits.php`):**
  - *Prompt / Task:* Store private MP4s outside webroot, block PHP execution in `public/uploads/courses/.htaccess`, add 2K/300 MB constants and PHP limits checker.
  - *Review / Verification:* Ran `tests/check_php_limits.php` and verified directory writability.
- **Step 3 — Course Models (`Course`, `Lesson`, `Enrollment`, `Payment`, `LessonProgress`):**
  - *Prompt / Task:* Implement 100% PDO prepared-statement models including transactional two-phase lesson reordering and whitelisted catalog search.
  - *Review / Verification:* Tested all model methods in a rolled-back MySQL transaction.
- **Step 4 — Tutor Course Management (`TutorCourseController`, `/tutor/courses`, `tutor-courses.js`):**
  - *Prompt / Task:* Tutor-only CRUD, Free/Paid toggle, thumbnail upload via `FileUploader`, submit/unpublish/delete APIs with paid-enrollment delete guard.
  - *Review / Verification:* Verified ownership 403, 0-lesson submit guard, and paid-enrollment delete protection.
- **Step 5 — Lesson Management & 2K Video Uploader (`VideoUploader`, `TutorLessonController`, `lesson-upload.js`):**
  - *Prompt / Task:* Client-side `<video>` 2K metadata check, XHR progress bar + cancel, server `finfo` + `ffprobe` validation, drag-and-drop reorder, and published 0-lesson guard.
  - *Review / Verification:* Verified disguised MP4 rejection (`finfo`), reorder persistence, and 2K orientation-aware checks.
- **Step 6 — Protected Range Video Streaming (`VideoController` — `GET /video/{lessonId}`):**
  - *Prompt / Task:* Stream MP4s from `storage/videos/` with access control, `session_write_close()`, and HTTP `206`/`416` Range support in 8 KB chunks.
  - *Review / Verification:* Verified 403 for guests/unenrolled students and `206`/`416` headers via cURL.
- **Step 7 — Public Catalog & Course Detail (`CourseController`, `Api\CourseApiController`, `courses.js`, `course-detail.js`):**
  - *Prompt / Task:* Filterable `/courses` catalog (9/page, AbortController, URL sync), Home popular courses strip, and `/courses/{id}` with preview player modal and role-aware action card.
  - *Review / Verification:* Verified filter/sort API responses and owner/admin preview of draft courses.
- **Step 8 — Free Enrollment & Simulated Checkout (`EnrollmentController`, `/checkout/{courseId}`, `checkout.js`):**
  - *Prompt / Task:* Free enroll API, DB-priced transactional simulated checkout with `SQLSTATE 23000` idempotency, demo card form (no `name` attributes), receipt page, and tutor/student notifications.
  - *Review / Verification:* Verified price tampering ignored, double-enrollment idempotency, and receipt rendering.
- **Step 9 — Student Learning Area (`LearningController`, `/student/courses`, `/learn/{courseId}`, `course-player.js`):**
  - *Prompt / Task:* Enrolled courses page, two-column video player with `nodownload`, progress toggles, `localStorage` resume, 3-second cancelable auto-advance, and dashboard Continue Learning card.
  - *Review / Verification:* Verified enrollment access guards and live progress percentage updates.
- **Step 10 — Admin Course Moderation (`AdminCourseController`, `/admin/courses`, `admin-courses.js`):**
  - *Prompt / Task:* Admin Pending/Published/Rejected tabs, Review modal with `/video/{id}` playback, Approve/Reject/Unpublish endpoints with tutor notifications, and Pending Courses dashboard card.
  - *Review / Verification:* Verified non-admin 403, status transition guards, and tutor rejection/approval notifications.
- **Step 11 — Course Earnings Analytics (`GET /api/tutor/course-stats`, `tutor-course-stats.js`, `COMMISSION_PERCENT`):**
  - *Prompt / Task:* Tutor 14-day revenue Chart.js bar chart, per-course sales table, net earnings after 10% platform fee, and admin course revenue/enrollment stat card.
  - *Review / Verification:* Verified tutor/admin stats APIs and dark-mode chart re-rendering.
- **Step 12 — Security Audit, CLI Access Test & Docs (`tests/course_access_test.php`, `README.md`, `docs/`):**
  - *Prompt / Task:* Full security audit, automated cURL access-control test suite, and technical/user documentation updates.
  - *Review / Verification:* All 17 checks in `tests/course_access_test.php` and 167 tests in `tests/run_tests.php` passed.
