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

---

## Tutor Verification, Trust & Location Feature

- **Step 1 — Schema & Seed (`database/verification.sql`, `database/verification_seed.sql`, `docs/schema.dbml`):**
  - *Prompt summary:* Add verification, institution, location, OTP, token, audit log, and rate limit tables/columns and Bangladesh seed data.
  - *Review / Verification:* Imported cleanly into XAMPP MySQL; verified re-runnable seed and DBML documentation.
- **Step 2 — Shared Infrastructure (`config/config.php`, `Mailer.php`, `RateLimiter.php`, `AuditLog.php`, `VerificationStatus.php`, `helpers.php`):**
  - *Prompt summary:* Add verification constants, log-based mailer, DB-backed rate limiter, audit logger, status state machine, and BD phone/email helpers.
  - *Review / Verification:* Verified `normalizePhone()`, `maskEmail()`, `VerificationStatus` transitions, and `tests/run_tests.php` green.
- **Step 3 — PDO Models (`Institution`, `VerificationDocument`, `EmailToken`, `PhoneOtp`, `Location`, `TutorLocation`, `TutorProfile`):**
  - *Prompt summary:* Build prepared-statement PDO models for verification and location hierarchy.
  - *Review / Verification:* Verified 100% prepared statements and SQLite unit test compatibility.
- **Step 4 — Tutor Profile "Who are you?" (`tutor/profile.php`, `tutor-type.js`, `TutorDashboardController`, `AuthController`):**
  - *Prompt summary:* Add Teacher/Student tutor cards, institution select + Other, student validity date, 18+ confirmation, and verification reset warning modal.
  - *Review / Verification:* Verified `POST /api/tutor/type`, reset modal behavior, and signup 18+ check.
- **Step 5 — Email Verification (`VerificationController`, `tutor/verification.php`, `verify_email_result.php`):**
  - *Prompt summary:* Implement 24h single-use hashed email tokens, institution domain matching, rate limiting, and Path A auto-accept.
  - *Review / Verification:* Verified token single-use, domain matching, and `storage/logs/mail.log` output.
- **Step 6 — Phone Verification (OTP) (`VerificationController`, `tutor/verification.php`, `tutor-verification.js`):**
  - *Prompt summary:* Implement simulated 6-digit OTP with SHA-256 hashing, 1/60s + 5/hr rate limits, 3-attempt lock, and 6-box auto-advance UI.
  - *Review / Verification:* Verified cooldown, 3-try lockout, `dev_code` gating, and `storage/logs/otp.log`.
- **Step 7 — Identity Document Upload (`VerificationUploader.php`, `VerificationController`, `tutor/verification.php`):**
  - *Prompt summary:* Private upload outside `public/` with `finfo` validation, salted `id_hash` + `id_last4`, consent checkbox, drag-drop preview, and XHR progress bar.
  - *Review / Verification:* Verified fake `.jpg` rejection, old pending file deletion on re-upload, and zero path leakage.
- **Step 8 — Verification Center & Submit Logic (`VerificationController::apiSubmit`, `partials/verification_badges.php`, navbar/dashboard/profile):**
  - *Prompt summary:* Build 5-step progress hub, Path A/B tabs, server-authoritative submit transitions, reusable badges partial, and dashboard/profile status banners.
  - *Review / Verification:* Verified Path A instant verification, Path B pending + admin notification, and public badges.
- **Step 9 — Admin Verification Queue, Secure Viewer & Audit Log (`AdminVerificationController`, `admin/verification.php`, `admin/audit_log.php`):**
  - *Prompt summary:* Build tabbed review queue, duplicate ID hash warning, admin-only streaming viewer with `view_document` audit logging, approve/reject/revoke APIs, and `/admin/audit-log`.
  - *Review / Verification:* Verified 403 for non-admins, `nosniff`/`private` headers, audit trail, and `/admin/tutors` redirect.
- **Step 10 — Admin Institutions & Locations CRUD (`AdminDirectoryController`, `admin/institutions.php`, `admin/locations.php`):**
  - *Prompt summary:* Add admin CRUD with domain validation, tutor-usage disable fallback, and Division → District → Area tree enforcement.
  - *Review / Verification:* Verified 25/25 live CRUD and hierarchy-rule checks.
- **Step 11 — Tutor Teaching Areas & Venues (`LocationApiController`, `partials/tutor_locations_picker.php`, `tutor-locations.js`, `TutorDashboardController::apiSaveLocations`):**
  - *Prompt summary:* Add cascading location lookup APIs, max-5 area chip picker + venue chips on profile & verification pages, and public profile display.
  - *Review / Verification:* Verified 14/14 live API and UI checks with zero exact-address exposure.
- **Step 12 — Tutor Search & Display (`TutorApiController`, `TutorProfile::searchPaginated`, `tutors/index.php`, `tutors.js`):**
  - *Prompt summary:* Extend `/api/tutors` with `area`, `district`, and `venue` filters, enforce `verification_status = 'verified' AND verified = 1`, enrich cards, and add area empty state.
  - *Review / Verification:* Verified 13/13 live search checks including expired-tutor exclusion.
- **Step 13 — In-Person Booking Integration & Reporting (`BookingService`, `Booking`, `BookingApiController`, `tutors/show.php`, dashboards, `reports` table):**
  - *Prompt summary:* Add in-person mode/venue/area selection, pre-lock validation, tutor `meeting_place` confirmation modal, confirmed-only visibility, and booking safety reporting.
  - *Review / Verification:* Verified 14/14 live checks without modifying slot-locking logic; all 167 unit tests green.
- **Step 14 — CLI Maintenance Scripts & Expiry Banner (`cli/expire_students.php`, `cli/cleanup_verification_files.php`, `tutor/dashboard.php`, `README.md`):**
  - *Prompt summary:* Add CLI-only student expiry and retention cleanup scripts, `< 30`-day tutor dashboard warning banner, and cron/Task Scheduler documentation.
  - *Review / Verification:* Verified both scripts end-to-end (expiry + notification, file unlink + NULL path + token/OTP/rate-limit purge) and dashboard banner.
- **Step 15 — Security Audit, CLI Test Suite & Docs (`tests/verification_test.php`, `README.md`, `AI_LOG.md`, `docs/technical.md`, `docs/user_guide.md`):**
  - *Prompt summary:* Audit all new routes (hardened `/admin/verification/file/{docId}` to return 403 for logged-out requests), create 13-check CLI security test suite, and update all documentation.
  - *Review / Verification:* `tests/verification_test.php` 13/13 PASS and `tests/run_tests.php` 167/167 PASS.

- **Navbar Redesign (`navbar.php`, `style.css`, `app.js`):** Added desktop (`>=992px`) role-aware inline links with `$isNavActive` underline, desktop/mobile drawer tutor search (`GET /tutors?q=...`), compact avatar menu (Profile, Dashboard, Dark mode, Logout), and passive scroll shadow while preserving all JS hook IDs and mobile drawer.
- **Home Page Polish (`HomeController.php`, `home/index.php`, `style.css`, `app.js`):** Added hero subject select + "Find tutors" button and active subject chips, 10-minute file-cached live stats strip, "Why students trust us" real-feature row, 6-question Bootstrap FAQ accordion, and reduced-motion-safe IntersectionObserver scroll reveal.
- **Dashboard Next-Session Hero Card (`Booking.php`, `partials/next_session_hero.php`, `student/dashboard.php`, `tutor/dashboard.php`, `app.js`, `style.css`):** Added prominent top next-session card with partner avatar, subject, local date/time, 30s live countdown, 10-min-before-start online Join now button (or in-person venue/area), and empty state with Find a tutor button.
- **Week-Strip Slot Picker (`tutors/show.php`, `booking.js`, `style.css`):** Replaced plain slot list on `/tutors/{id}` with a 14-day horizontal week-strip with availability dots, local-time slot chips, highlight + confirmation modal flow, and a fixed mobile sticky Book bar showing selected slot and price without changing slot or booking APIs.
- **Tutor Profile Strength Card (`TutorDashboardController.php`, `tutor/dashboard.php`, `style.css`):** Added server-computed 0–100% Profile strength card with SVG progress ring, progress bar, and 8 linked checklist items (photo, bio, subjects, hourly rate, teaching areas, availability, verification, first course), automatically hidden at 100%.
- **Shared UI Polish (`partials/empty-state.php`, `partials/mobile_tab_bar.php`, `Course.php`, `home/index.php`, `tutors.js`, `courses.js`, `app.js`, Fetch JS modules, `style.css`):** Unified tutor/course cards (hover lift, aspect-ratio boxes, ratings, price pills, Verified badge), added reusable inline-SVG empty-state partial across views, centralized `window.setButtonLoading` across all Fetch buttons, and added `<768px` mobile bottom tab bar with safe-area padding.
- **Tutor Profile Strength Card (`TutorDashboardController.php`, `tutor/dashboard.php`, `style.css`):** Added server-computed 0–100% Profile strength card with SVG progress ring, progress bar, and 8 linked checklist items (photo, bio, subjects, hourly rate, teaching areas, availability, verification, first course), automatically hidden at 100%.
- **Shared UI Polish (`partials/empty-state.php`, `partials/mobile_tab_bar.php`, `Course.php`, `home/index.php`, `tutors.js`, `courses.js`, `app.js`, Fetch JS modules, `style.css`):** Unified tutor/course cards (hover lift, aspect-ratio boxes, ratings, price pills, Verified badge), added reusable inline-SVG empty-state partial across views, centralized `window.setButtonLoading` across all Fetch buttons, and added `<768px` mobile bottom tab bar with safe-area padding.
- **Password Reset (`password_reset.sql`, `password_reset_seed.sql`, `schema.dbml`, `PasswordReset.php`, `User.php`, `Session.php`, `AuthController.php`, `forgot_password.php`, `reset_password.php`, `login.php`, `auth.js`):** Added SHA-256 30-minute single-use password resets via `Mailer` (`mail.log`), non-enumerating `/forgot-password` with 3/hr per email+IP `RateLimiter`, `/reset-password/{token}` with signup password rules + strength meter, `session_version` cross-session invalidation, user notifications, and login page link.
- **Course Reviews (`course_reviews.sql`, `course_reviews_seed.sql`, `schema.dbml`, `CourseReview.php`, `Course.php`, `CourseApiController.php`, `CourseController.php`, `courses/show.php`, `courses/index.php`, `home/index.php`, `courses.js`, `course-detail.js`, `style.css`):** Added `course_reviews` table + cached `courses.rating_avg`/`rating_count`, transactional `POST /api/courses/{id}/review` (enrolled + >=1 completed lesson, editable single review per student, tutor notification on new review), `GET /api/courses/{id}/reviews` pagination, 5–1 summary bars, course card ratings, and "Top rated" catalog sort.
- **Saved Tutors & Courses (`favorites.sql`, `favorites_seed.sql`, `schema.dbml`, `Favorite.php`, `FavoriteController.php`, `student/saved.php`, `AuthController.php`, `navbar.php`, `home/index.php`, `tutors/show.php`, `courses/show.php`, `app.js`, `tutors.js`, `courses.js`, `style.css`):** Added `favorites` table, student-only `POST /api/favorites/toggle` with optimistic heart UI + error rollback across cards/detail pages, tabbed `/student/saved` page with remove & SVG empty states, navbar/drawer "Saved" link, and guest login `?next=` return flow.
- **Calendar Export & Session Reminders (`reminders.sql`, `reminders_seed.sql`, `schema.dbml`, `Booking.php`, `BookingController.php`, `routes.php`, `student/dashboard.php`, `tutor/dashboard.php`, `partials/next_session_hero.php`, `cli/send_reminders.php`, `README.md`):** Added participant-only confirmed `GET /bookings/{id}/calendar.ics` (UTC DTSTART/DTEND, SUMMARY, DESCRIPTION with meeting link/venue, 30-min VALARM), "Add to calendar" buttons on student and tutor dashboards, idempotent `cli/send_reminders.php` (24h & 1h in-app + Mailer reminders to both parties with `reminder_24h_sent`/`reminder_1h_sent` tracking), and cron/Task Scheduler documentation.
- **Booking-Based Messaging (`messages.sql`, `messages_seed.sql`, `schema.dbml`, `Conversation.php`, `Message.php`, `MessageController.php`, `Controller.php`, `routes.php`, `messages/index.php`, `messages/show.php`, `messages.js`, `navbar.php`, `student/dashboard.php`, `bookings/student.php`, `style.css`):** Added `conversations` and `messages` tables + `reports.message_id`, booking-gated student chat start & tutor replies (blocking suspended users), inbox with unread dots, chat bubbles with visibility-aware 5s polling (`GET /api/messages/{id}?after=`), 20/min `RateLimiter` + plain-text sanitization (`POST /api/messages/{id}`), message reporting into `reports`, navbar unread badge, and "Message tutor" buttons on booking cards.
- **Course Coupons (`coupons.sql`, `coupons_seed.sql`, `schema.dbml`, `Coupon.php`, `CouponController.php`, `EnrollmentController.php`, `routes.php`, `coupons/manage.php`, `coupons.js`, `checkout/show.php`, `checkout/success.php`, `checkout.js`, `navbar.php`):** Added `coupons` table, tutor own-course coupon manager (`/tutor/coupons`) and admin global coupon manager (`/admin/coupons`), server-validated `POST /api/checkout/{courseId}/coupon`, and transactional server-recomputed `POST /api/checkout/{courseId}/pay` with `FOR UPDATE` locking, atomic `used_count` increment, discounted `price_paid`, 100%-off free enrollment, and preserved `UNIQUE(student_id, course_id)` idempotency.
- **Course Completion Certificates (`certificates.sql`, `certificates_seed.sql`, `schema.dbml`, `Certificate.php`, `CertificateController.php`, `LearningController.php`, `Enrollment.php`, `routes.php`, `certificates/show.php`, `certificate.js`, `learn/player.php`, `course-player.js`, `student/courses.php`, `style.css`):** Added `certificates` table (`enrollment_id UNIQUE FK`, `code CHAR(16) UNIQUE`), auto-issuance + student notification on 100% lesson completion in `LearningController`, public verification page `GET /certificate/{code}` with Valid badge and A4 landscape `@media print` Save-as-PDF layout, and "Download certificate" buttons on the course player and My Courses.
- **Security Audit, A11y Pass & Docs Sync (`tests/new_features_test.php`, `tests/course_access_test.php`, `style.css`, `auth/forgot_password.php`, `README.md`, `docs/technical.md`, `docs/user_guide.md`, `docs/schema.dbml`):** Added 56-check CLI security/access/rate-limit/double-submit/a11y suite (`tests/new_features_test.php`), fixed dark-mode chat bubble contrast (`var(--tc-primary-text)`), visible `:focus-visible` rings, `aria-live="polite"` status regions, and mobile tab-bar print hiding, kept `run_tests.php` (167/167) and `course_access_test.php` (17/17) green, and synchronized all documentation.
- **Navbar Overlap Bug Fix (`navbar.php`, `style.css`):** Fixed desktop navbar link/search overlap by promoting `.tc-desktop-nav` (`flex: 0 1 auto; min-width: 0`) and `.tc-nav-search` (`flex: 1 1 180px; min-width: 140px; max-width: 320px`) to direct flex items in `.tc-navbar-inner`, adding a `992px–1199px` compact search popover dropdown, containing active `::after` underline (`bottom: 0; width: 100%`), capping `.tc-nav-user-name`, and hiding the wordmark `<420px`; verified 36/36 headless Chrome geometry checks across 360–1920px, all 4 roles, dark mode, and 50-char names.
- **Monthly Plans Schema & Seed (`monthly_plans.sql`, `monthly_plans_seed.sql`, `schema.dbml`):** Added `tutor_plans` (`UNIQUE(tutor_id, classes_per_month)` + `CHECK` constraints for 12/15 classes, 30/45/60/90 min, BDT 500–50000), `subscriptions`, `subscription_payments`, and nullable `bookings.subscription_id` FK (`ON DELETE SET NULL`), plus re-runnable seed (6 plans across 3 tutors, 1 active subscription with paid receipt and 3 linked completed bookings) and DBML definitions.
- **Tutor Monthly Plans UI & Sitewide Pricing Migration (`TutorPlan.php`, `TutorPlanController.php`, `tutor/plans.php`, `tutor-plans.js`, `TutorProfile.php`, `TutorApiController.php`, `TutorController.php`, `Favorite.php`, `config.php`, `.env.example`, `routes.php`, `navbar.php`, `tutors/index.php`, `tutors.js`, `tutors/show.php`, `home/index.php`, `student/saved.php`, `admin/tutors.php`, `admin-verification.js`):** Added `GET/POST /tutor/plans` (verified tutors only, 12 & 15 class cards with live `= ৳X per class` helper, optional `TRIAL_ENABLED` 1-hour trial rate), replaced `/hr` displays sitewide with `From ৳X / month` (or `No plan yet` + disabled Book button), and migrated `/api/tutors` to `max_monthly_price` filter and cheapest-plan sorting.

- **Weekly Recurring Availability Grid & `openStartTimes` (`weekly_availability.sql`, `weekly_availability_seed.sql`, `schema.dbml`, `Availability.php`, `TutorDashboardController.php`, `tutor/availability.php`, `tutor.js`, `style.css`):** Added idempotent `tutor_availability` migration/seed, implemented `Availability::openStartTimes(tutorId, date, sessionMinutes)` (GMT+6 windows mapped to UTC to exclude booked/blocked slots and single or subscription bookings), and built a responsive 7-column weekly grid (add/pause/remove, overlap prevention, GMT+6 note) coexisting cleanly with the one-off slot manager.

- **4-Step Monthly Plan Card & Preview API (`routes.php`, `Availability.php`, `TutorController.php`, `tutors/show.php`, `monthly-plan.js`, `style.css`):** Replaced the `/tutors/{id}` slot picker card with a 4-step "Choose your monthly plan" stepper (Plan → 2–5 Weekly days + open time selects → Start date tomorrow..+30d → server-computed Review via `GET /api/tutors/{id}/subscription-preview` with 42-day span & conflict flagging, collapsible mobile dates, cancellation policy, guest login return, updated mobile sticky bar, and small optional 1-hour trial link/modal underneath).
