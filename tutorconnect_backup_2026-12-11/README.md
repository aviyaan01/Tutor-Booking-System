# TutorConnect

**TutorConnect** is a conflict-proof 1-on-1 tutoring marketplace and scheduling web application built with **PHP 8 OOP (MVC)**, **MySQL/InnoDB (PDO)**, **Bootstrap 5**, **Chart.js**, and **vanilla JavaScript (Fetch API)**. It runs directly on **XAMPP** with zero Composer or Node build dependencies.

Students can discover verified tutors, book open time slots without double-booking races, join auto-generated Jitsi video rooms, and review completed lessons. Tutors manage their profile, availability slots, and booking requests; administrators verify tutors, moderate users, manage subjects, and monitor platform analytics.

---

## Core Features

- **Public Tutor Discovery (`/tutors`, `/tutors/{id}`):**
  - Live Fetch-powered search and filtering by keyword (name/bio), subject, minimum rating, maximum hourly price, teaching mode (`online`, `offline`, `both`), and sort order (`rating`, `price_asc`, `price_desc`, `newest`).
  - Debounced search (300 ms), `AbortController` request cancellation, URL query-string sync (`history.replaceState`), loading skeletons, empty/error states, and Bootstrap pagination (10 per page).
  - Public tutor profiles displaying bio, education, experience, subjects, reviews, and open future time slots grouped by date with a confirmation modal.
- **Conflict-Proof Atomic Booking Engine:**
  - Strict booking state machine (`pending -> confirmed | rejected | cancelled`; `confirmed -> completed | cancelled`) with `InvalidTransitionException` and `SlotUnavailableException`.
  - Runs inside an InnoDB transaction with row-level locking (`SELECT ... FOR UPDATE`) plus a `UNIQUE` index on `bookings.active_slot_id` (set to `NULL` on cancel/reject/complete, reopening the slot on cancel/reject).
  - Auto-generates unique Jitsi Meet links (`https://meet.jit.si/TutorConnect-<12-hex-chars>`) on confirmation for `online`/`both` tutors and exposes the link only while the booking is `confirmed`.
- **Student Dashboard (`/student/dashboard`) & Reviews:**
  - Stat cards (Upcoming, Pending, Completed, Total Spent), Bootstrap tabs (`Upcoming`, `Pending`, `Past`), live booking cancellation (enforcing the >12-hour notice rule) with confirmation modal and in-place updates.
  - Star-rating review modal (`POST /api/reviews`) for completed bookings with 1-review-per-booking enforcement and weighted tutor rating recalculation.
  - Paginated **Booking History** section with status filter dropdown and loading skeletons.
- **Tutor Dashboard (`/tutor/dashboard`, `/tutor/profile`, `/tutor/availability`):**
  - Unverified-account warning banner, stat cards (Pending Requests, Upcoming Sessions, Completed Sessions, Total Earnings), Accept/Reject pending requests, and Mark Completed (enabled only after session start time) with live meeting links.
  - Availability slot manager with overlap prevention (30 min – 4 hr slots, UTC) and in-place Block/Unblock/Delete Fetch actions.
  - Paginated **Booking History** section.
- **Recorded Courses (`/courses`, `/courses/{id}`, `/learn/{courseId}`, `/tutor/courses`, `/admin/courses`):**
  - Verified tutors create Free or Paid (`৳1–৳5,000`) video courses, upload 2K MP4 lessons, reorder lessons, and submit for admin review (`draft -> pending -> published | rejected`).
  - Students browse published courses, preview free lessons in a modal player, enroll for free or via simulated checkout, track per-lesson completion with auto-advance, and resume from their dashboard.
  - Admins review pending courses with embedded lesson playback, approve/reject with reasons, and monitor platform course revenue and enrollments.
- **Light / Dark Theme & Mobile-First UI:**
  - Persistent light/dark theme toggle (saved in DB for authenticated users and `localStorage` for guests) with responsive layouts across 360px, 768px, and 1200px viewports, 44px mobile touch targets, `<768px` bottom tab bar, reusable SVG empty states, and WCAG AA contrast + `:focus-visible` focus rings.
- **Engagement, Security & Conversion Features:**
  - **Password Reset (`/forgot-password`, `/reset-password/{token}`):** Non-enumerating reset requests (3/hr `RateLimiter`), 30-min single-use SHA-256 hashed tokens via `Mailer`, strength meter, `session_version` cross-session invalidation, and user notifications.
  - **Course Reviews (`/api/courses/{id}/review`, `top_rated` sort):** Enrolled students with >=1 completed lesson can post/edit a 1–5 star review with transactional `rating_avg`/`rating_count` updates, 5–1 breakdown bars, and tutor notifications.
  - **Saved Tutors & Courses (`/student/saved`, `/api/favorites/toggle`):** Student heart bookmarking with optimistic UI + rollback, tabbed saved page, and guest `?next=` login return flow.
  - **Calendar Export & Reminders (`GET /bookings/{id}/calendar.ics`, `cli/send_reminders.php`):** Participant-only confirmed RFC 5545 `.ics` downloads with UTC `DTSTART`/`DTEND` and 30-min `VALARM`, plus idempotent 24h & 1h in-app + email reminders.
  - **Booking-Based Chat (`/messages`, `/messages/{id}`, `/api/messages/*`):** Booking-gated student–tutor chat with inbox unread dots, navbar unread badge, visibility-aware 5s polling, 20/min `RateLimiter`, plain-text sanitization, suspended-user blocking, and message reporting via `reports`.
  - **Course Coupons (`/tutor/coupons`, `/admin/coupons`, `/api/checkout/{id}/coupon`):** Tutor own-course and admin global discount codes (`percent`/`fixed`), server-recomputed transactional checkout discounts with atomic `used_count`, 100%-off free enrollment, and preserved `UNIQUE(student_id, course_id)` idempotency.
  - **Completion Certificates (`/certificate/{code}`):** Auto-issued `CHAR(16)` certificates with student notification upon 100% lesson completion, public verification page with "Valid" badge, and A4 landscape `@media print` Save-as-PDF layout.

---

## Advanced Features Built

1. **Structured JSON REST-Style API (`/api/*`):**
   - Standardized `{ "success": bool, "message": string, "data": ... }` responses with explicit HTTP status codes (`200`, `201`, `401`, `403`, `404`, `409`, `419`, `422`, `500`), input clamping/whitelisting, and friendly error mapping.
   - Key endpoints: `GET /api/tutors`, `GET /api/bookings/history`, `POST /api/bookings`, `POST /api/bookings/{id}/{confirm,reject,complete,cancel}`, `POST /api/reviews`, `GET /api/notifications`, `POST /api/notifications/read`, `POST /api/slots/{id}/{block,unblock,delete}`, `POST /api/profile/dark-mode`, and `/api/admin/*`.
2. **CSRF Protection & Login Attempt Rate Limiting:**
   - Automatic router-level + controller-level CSRF verification (`_csrf` form field or `X-CSRF-Token` header) using `hash_equals()`.
   - `LoginThrottle` tracks failed logins per `email + IP` in `login_attempts` and temporarily locks out after 5 failed attempts within 15 minutes with a countdown message.
3. **Hardened Avatar File Upload (`FileUploader`):**
   - Validates upload error codes, 2 MB max file size, genuine MIME type via `finfo` (`image/jpeg`, `image/png`, `image/webp`), and real image geometry via `getimagesize()`.
   - Generates random 32-char hex filenames, deletes replaced avatars safely via `basename()`, and blocks PHP execution in `public/uploads/` and `public/uploads/avatars/`.
4. **Admin Area (`/admin`, `/admin/tutors`, `/admin/users`, `/admin/subjects`):**
   - Admin-only sidebar navigation with live platform stat cards (Total Students, Total Tutors, Pending Verifications, Active Bookings, Completed Bookings, Total Revenue from completed bookings) fetched via `GET /api/admin/stats` with `placeholder-glow` loading states.
   - **Tutor Verification (`/admin/tutors`):** Pending & Verified tabs with Approve, Reject (with custom notification message), and Unverify flows.
   - **User Management (`/admin/users`):** Search by name/email, Role & Status filters, 10/page pagination, and Suspend/Reactivate (server-side guard prevents suspending self or other admins; suspended users are logged out on their next request).
   - **Subject Catalog (`/admin/subjects`):** Add, rename, enable/disable, and delete subjects (blocks deleting subjects referenced in `tutor_subjects` with `"Subject is in use, disable it instead"`).
5. **Interactive Chart.js Analytics (`/admin`):**
   - Responsive 14-day **Bookings per Day** line chart (including zero-booking days) and **Bookings by Status** doughnut chart via Chart.js 4 CDN.
   - Live dark-mode reactivity via `MutationObserver` on `<html data-bs-theme>` for readable axis/legend/grid colors in both themes.
6. **In-App Notifications (`Notification` + `Notifier` + `notifications.js`):**
   - Navbar bell with unread count badge and dropdown fetching `GET /api/notifications` (latest 10 + `unread_count`) every 20 seconds, automatically pausing when `document.hidden` is true and resuming on `visibilitychange`.
   - Emits notifications on booking requested, confirmed, rejected, cancelled (to the other party), completed, tutor verification decisions, course enrollments, and course moderation (approve/reject with reason); supports marking individual items or all notifications read via `POST /api/notifications/read`.
7. **Recorded Courses Advanced Features:**
   - **File Upload with Type, Size & Resolution Checks (`VideoUploader` + `lesson-upload.js`):** Client-side hidden `<video>` metadata inspection + server-side `finfo` (`video/mp4`), `<= 300 MB`, and orientation-aware 2K (`2560x1440`) checks via `ffprobe` (with safe fallback) plus XHR progress bar and Cancel support.
   - **Secure HTTP Range Video Streaming (`VideoController` — `GET /video/{lessonId}`):** Streams MP4s stored outside `public/` (`storage/videos/`) with `206 Partial Content` / `416` seeking, 8 KB chunked `fread`, `session_write_close()`, and access control (free preview on published course, enrolled student, owning tutor, or admin).
   - **Simulated Checkout & Idempotent Payments (`EnrollmentController`):** DB-authoritative pricing (never trusts client amounts), transactional payment + enrollment creation with `UNIQUE(student_id, course_id)` idempotency (`SQLSTATE 23000` handling), demo card inputs with no `name` attributes, and receipt page.
   - **Per-Lesson Progress Tracking & Auto-Advance (`LearningController` + `course-player.js`):** Interactive completion toggles (`POST /api/lessons/{id}/{complete,uncomplete}`), live progress bars, `localStorage` last-lesson resume, and 3-second cancelable auto-advance.
   - **Chart.js Course Earnings Analytics (`tutor-course-stats.js`):** Tutor 14-day gross revenue bar chart, per-course sales breakdown, configurable `COMMISSION_PERCENT` (default `10%`) net payout calculation, and admin dashboard course revenue/enrollment metrics.

---

## Tech Stack

- **Backend:** PHP 8+ (OOP MVC, custom PSR-4-style autoloader, zero external PHP packages)
- **Database:** MySQL 8+ / MariaDB 10.4+ (InnoDB, `utf8mb4`, PDO with native prepared statements)
- **Frontend:** HTML5, Bootstrap 5.3.3 (CDN), Bootstrap Icons 1.11.3 (CDN), Chart.js 4.4.3 (CDN), Vanilla JavaScript (ES6+, Fetch API)
- **Video Rooms:** Jitsi Meet links (`https://meet.jit.si/TutorConnect-...`)
- **Local Server:** XAMPP (Apache + MySQL + PHP)

---

## Folder Structure

```text
tutorconnect/
├── .htaccess                     # Root rewrite into public/
├── README.md
├── AI_LOG.md
├── app/
│   ├── routes.php                # All web & /api route definitions
│   ├── Core/                     # Router, Controller, Model, Database, Session, Csrf, Validator, helpers
│   ├── Controllers/
│   │   ├── Api/                  # BookingApiController, NotificationApiController, ReviewApiController, SlotController, TutorApiController
│   │   ├── AdminController.php
│   │   ├── AuthController.php
│   │   ├── BookingController.php
│   │   ├── HomeController.php
│   │   ├── ProfileController.php
│   │   ├── StudentDashboardController.php
│   │   ├── TutorController.php
│   │   └── TutorDashboardController.php
│   ├── Exceptions/               # InvalidTransitionException, SlotUnavailableException
│   ├── Models/                   # User, TutorProfile, Subject, Availability, Slot, Booking, Review, Notification
│   ├── Services/                 # BookingService, FileUploader, LoginThrottle, Notifier
│   └── Views/
│       ├── admin/                # _sidebar, dashboard, tutors, users, subjects
│       ├── auth/                 # login, signup
│       ├── bookings/             # student
│       ├── errors/               # 403, 404, 500
│       ├── home/                 # index
│       ├── layouts/              # main
│       ├── partials/             # booking_history
│       ├── profile/              # index
│       ├── student/              # dashboard
│       ├── tutor/                # dashboard, profile, availability
│       └── tutors/               # index, show
├── .env.example                  # Committed environment template
├── .env                          # Local secrets & DB config (gitignored)
├── config/
│   └── config.php                # App constants read from .env via env()
├── database/
│   ├── schema.sql                # MySQL schema (9 InnoDB tables & constraints)
│   ├── seed.sql                  # Demo users, subjects, profiles, slots, reviews
│   └── make_hash.php             # Helper to generate bcrypt password hashes
├── docs/
│   └── schema.dbml               # Database ER schema in DBML
├── public/
│   ├── index.php                 # Front controller, security headers, error handling
│   ├── .htaccess                 # Apache mod_rewrite front-controller routing
│   ├── assets/
│   │   ├── css/style.css         # Custom responsive & dark-mode styles
│   │   └── js/                   # app, theme-init, auth, profile, tutors, booking, tutor, student-dashboard, tutor-dashboard, history, notifications, admin-dashboard, admin-tutors, admin-users, admin-subjects
│   └── uploads/
│       ├── .htaccess             # Blocks PHP/script execution in uploads
│       └── avatars/              # Uploaded profile photos + nested .htaccess
├── storage/
│   └── logs/app.log              # Application error log
└── tests/
    ├── run_tests.php             # Automated unit & security test suite (CLI)
    └── concurrency_test.php      # 20-student simultaneous booking stress test (CLI)
```

---

## Setup on XAMPP (Copy-Paste Steps)

1. **Place the project inside XAMPP's `htdocs` directory:**
   ```powershell
   git clone <your-repo-url> C:\xampp\htdocs\Tutor-Booking-System
   ```
   *(Or copy the existing `Tutor-Booking-System` folder into `C:\xampp\htdocs\Tutor-Booking-System`.)*

2. **Start Apache and MySQL** in the **XAMPP Control Panel**.

3. **Create your `.env` file and generate `ID_HASH_SALT`:**
   ```powershell
   Copy-Item C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\.env.example C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\.env
   C:\xampp\php\php.exe C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\cli\generate_salt.php
   ```
   Open `tutorconnect/.env` and:
   - Set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` (default XAMPP `root` with blank password works out of the box).
   - Paste the 64-character hex string printed by `cli/generate_salt.php` into `ID_HASH_SALT`.
   - Set `BASE_URL` to match your local URL (e.g. `http://localhost/Tutor-Booking-System/tutorconnect/public`).
   - **Restart Apache** in the XAMPP Control Panel after any Apache/PHP config changes.

4. **Import the database schema and seed data:**
   ```powershell
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\database\schema.sql"
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\database\seed.sql"
   ```
   *(Alternatively, import `database/schema.sql` then `database/seed.sql` in phpMyAdmin at `http://localhost/phpmyadmin`.)*

5. **Open TutorConnect in your browser:**
   - Via XAMPP Apache: `http://localhost/Tutor-Booking-System/tutorconnect/public/`
   - Or via PHP's built-in server (from the repository root):
     ```powershell
     C:\xampp\php\php.exe -S localhost:8000 -t tutorconnect/public tutorconnect/public/index.php
     ```
     Then open `http://localhost:8000/`.

---

## Course Video Setup

Recorded Courses store lesson MP4 videos **outside** the public webroot in `storage/videos/<courseId>/` (max **300 MB**, max **2K** `2560x1440`) and course thumbnails in `public/uploads/courses/` (JPG/PNG/WEBP, max **2 MB**).

1. **Import the course tables and sample data** (after `schema.sql` and `seed.sql`):
   ```powershell
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\database\courses.sql"
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\database\courses_seed.sql"
   ```

2. **Raise PHP upload limits on XAMPP** by editing `C:\xampp\php\php.ini` (Apache `mod_php` ignores `public/.user.ini`, though `public/.user.ini` is included for PHP-FPM/CGI hosts):
   ```ini
   upload_max_filesize = 320M
   post_max_size = 330M
   max_execution_time = 300
   memory_limit = 256M
   ```
   **Restart Apache** in the XAMPP Control Panel after saving `php.ini`.

3. **Verify your PHP limits and storage directories:**
   ```powershell
   C:\xampp\php\php.exe tutorconnect/tests/check_php_limits.php
   ```

4. **Simulated Payment Note:**
   - Paid course checkout (`/checkout/{courseId}`) and monthly plan checkout (`/subscribe/checkout/{id}`) are **simulated** — no real payment gateway is called and no money is charged. Card fields have no `name` attributes and are never transmitted or stored; the server always reads prices strictly from MySQL and records `PAY-...` / `SUB-...` receipts.
   - Controlled by `PAYMENT_TEST_NOTICE` (default `true` in `.env` / `config/config.php`), a single minimal notice (`"Test mode: no real money is charged."`) appears under the checkout Pay button.
   - Platform commission defaults to `COMMISSION_PERCENT = 10` in `config/config.php` (displaying net tutor earnings separately without modifying stored payment amounts).

---

## Seeded Test Accounts

All seeded accounts in `database/seed.sql` share the password: **`Password123`** (documented only in `README.md` and `docs/user_guide.md`, never displayed on `/login`).

| Role    | Name            | Email                      | Notes                                             |
|---------|-----------------|----------------------------|---------------------------------------------------|
| Admin   | Tanvir Ahmed    | `admin@tutorconnect.local` | Full `/admin` dashboard, charts, users & subjects |
| Tutor   | Dr. Maya Rahman | `maya@tutorconnect.local`  | Verified tutor (Math, Physics, Statistics — Both) |
| Tutor   | Alex Carter     | `alex@tutorconnect.local`  | Verified tutor (CS, Math — Online)                |
| Tutor   | Priya Nair      | `priya@tutorconnect.local` | Verified tutor (Physics, Chemistry — Offline)     |
| Tutor   | Jordan Lee      | `jordan@tutorconnect.local`| Verified tutor (English, Economics — Both)        |
| Tutor   | Elena Brooks    | `elena@tutorconnect.local` | Verified tutor (Biology, Statistics — Online)     |
| Student | Noyon      | `noyon@tutorconnect.local`  | Student with seeded completed bookings & reviews  |
| Student | Liam OConnor    | `liam@tutorconnect.local`  | Student account                                   |
| Student | Noah Patel      | `noah@tutorconnect.local`  | Student account                                   |

---

## Running Tests & Concurrency Stress Test

### 1. Unit & Security Test Suite
Run all automated PHP unit and security tests from the repository root:

```powershell
C:\xampp\php\php.exe tutorconnect/tests/run_tests.php
```

### 1b. Recorded Courses Access & Security Test (CLI)
With the local server running (`http://localhost:8000` or XAMPP Apache), verify video access control, ownership checks, CSRF, price-tampering defense, double-enrollment idempotency, and upload validation:

```powershell
C:\xampp\php\php.exe tutorconnect/tests/course_access_test.php --base-url=http://localhost:8000
```

1. **Import the additional feature migrations** (after `schema.sql`, `seed.sql`, `courses.sql`, `courses_seed.sql`, `verification.sql`, `verification_seed.sql`):
   ```powershell
   foreach ($sql in @('password_reset.sql','password_reset_seed.sql','course_reviews.sql','course_reviews_seed.sql','favorites.sql','favorites_seed.sql','reminders.sql','reminders_seed.sql','messages.sql','messages_seed.sql','coupons.sql','coupons_seed.sql','certificates.sql','certificates_seed.sql','monthly_plans.sql','monthly_plans_seed.sql','weekly_availability.sql','weekly_availability_seed.sql','subscription_management.sql')) {
     Get-Content "C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\database\$sql" -Raw | C:\xampp\mysql\bin\mysql.exe -u root
   }
   ```

### 1c. Verification, Trust & Location Security Test (CLI)
Verify domain matching, single-use/expired email tokens, OTP attempt lockout & resend cooldown, `.exe`-as-`.jpg` & >5 MB upload blocking, private document 403 guards, student expiry search exclusion, unserved-area booking rejection, and `verified` flag synchronization:

```powershell
C:\xampp\php\php.exe tutorconnect/tests/verification_test.php --base-url=http://localhost:8000
```

### 1d. New Features Security, Access, Rate-Limit & Accessibility Test (CLI)
Verify every new route across password reset, course reviews, favorites, `.ics` calendar export, booking-based chat, course coupons, completion certificates, and accessibility invariants (logged-out, wrong role, wrong owner, missing CSRF, rate limits, and double-submit idempotency):

```powershell
C:\xampp\php\php.exe tutorconnect/tests/new_features_test.php --base-url=http://localhost:8000
```

### 1e. Monthly Plans, Subscriptions & Pre-Sales Messaging Security Test (CLI)
Verify monthly plan access controls, CSRF, price-tampering defense, double-pay idempotency, 10-way parallel reservation conflict handling (`tests/subscription_concurrency_test.php`), reschedule limits, cancel refund math, non-participant chat blocking, and chat rate limiting:

```powershell
C:\xampp\php\php.exe tutorconnect/tests/monthly_plan_test.php --base-url=http://localhost:8000
C:\xampp\php\php.exe tutorconnect/tests/subscription_concurrency_test.php
```

### 2. Concurrent Double-Booking Test (20 Simultaneous Students)
`tests/concurrency_test.php` creates one fresh open slot and 20 active test students, authenticates each via cURL to obtain a real session cookie + CSRF token, fires **20 simultaneous `POST /api/bookings` requests** using `curl_multi`, and inspects the final database state.

Make sure **XAMPP Apache and MySQL** are running (Apache handles parallel worker threads for true MySQL `FOR UPDATE` lock contention), then run from `tutorconnect/`:

```powershell
cd C:\xampp\htdocs\Tutor-Booking-System\tutorconnect
C:\xampp\php\php.exe tests/concurrency_test.php --base-url=http://localhost/Tutor-Booking-System/tutorconnect/public
```

Optional flags:
- `--students=20` — adjust concurrency level (2–50, default `20`).
- `--cleanup` — delete the test booking and slot after printing the final DB state.
- `--help` — show CLI usage.

**Expected output:** `Succeeded (HTTP 201): 1`, `Conflict (HTTP 409): 19`, `Other responses: 0`, final slot status `booked` with `1` booking row, and `VERDICT: PASS` (exit code `0`).

---

## Verification Maintenance CLI Scripts (Cron / Task Scheduler)

Three CLI-only scripts in `tutorconnect/cli/` handle student tutor expiry, verification file retention cleanup, and session reminders (all refuse to run over HTTP via `php_sapi_name() !== 'cli'`):

1. **`cli/expire_students.php`**: Finds verified student tutors whose `student_valid_until` date is in the past, transitions them to `verification_status = 'expired'` and `verified = 0` via the `VerificationStatus` state machine, notifies them with a link to `/tutor/verification`, and prints the updated count.
2. **`cli/cleanup_verification_files.php`**: Unlinks reviewed verification files older than `VERIFICATION_RETENTION_DAYS` (default `30` days), sets `file_path = NULL` while preserving the audit row, and purges expired `email_tokens`, expired `phone_otps`, and `rate_limits` rows older than 24 hours.
3. **`cli/send_reminders.php`**: Finds confirmed bookings starting in ~24 hours or ~1 hour, sends in-app notifications (`Notifier`) and reminder emails (`Mailer` → `storage/logs/mail.log`) to both student and tutor, and atomically records `bookings.reminder_24h_sent` / `bookings.reminder_1h_sent` to prevent duplicate reminders.
4. **`cli/expire_pending_subscriptions.php`**: Expires unpaid `pending_payment` monthly subscription holds older than 15 minutes and releases their reserved slots.
5. **`cli/expire_subscriptions.php`**: Marks overdue `active` monthly subscriptions (`end_date < today`) as `expired` (releasing remaining uncompleted slots) and sends 3-day renewal reminders (in-app notification + `Mailer` email with a pre-filled plan link).

### Running Manually (XAMPP / Windows)
```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\cli\expire_students.php
C:\xampp\php\php.exe C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\cli\cleanup_verification_files.php
C:\xampp\php\php.exe C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\cli\send_reminders.php
C:\xampp\php\php.exe C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\cli\expire_pending_subscriptions.php
C:\xampp\php\php.exe C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\cli\expire_subscriptions.php
```

### Scheduling with Linux Cron (Daily Maintenance + Every-15-Min Reminders & Holds)
```cron
0 2 * * * /usr/bin/php /var/www/tutorconnect/cli/expire_students.php >> /var/www/tutorconnect/storage/logs/cron.log 2>&1
15 2 * * * /usr/bin/php /var/www/tutorconnect/cli/cleanup_verification_files.php >> /var/www/tutorconnect/storage/logs/cron.log 2>&1
30 2 * * * /usr/bin/php /var/www/tutorconnect/cli/expire_subscriptions.php >> /var/www/tutorconnect/storage/logs/cron.log 2>&1
*/15 * * * * /usr/bin/php /var/www/tutorconnect/cli/send_reminders.php >> /var/www/tutorconnect/storage/logs/cron.log 2>&1
*/5 * * * * /usr/bin/php /var/www/tutorconnect/cli/expire_pending_subscriptions.php >> /var/www/tutorconnect/storage/logs/cron.log 2>&1
```

### Scheduling with Windows Task Scheduler (XAMPP Example)
1. Open **Task Scheduler** → **Create Basic Task** → Name it `TutorConnect Expire Students` → Trigger: **Daily** at `02:00`.
2. Action: **Start a program**:
   - **Program/script:** `C:\xampp\php\php.exe`
   - **Add arguments:** `C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\cli\expire_students.php`
3. Repeat for `cleanup_verification_files.php` at `02:15`, and add a recurring **Every 15 minutes** task for `send_reminders.php`.

### How to Test via phpMyAdmin
1. **Test student expiry**: Open `tutor_profiles` in phpMyAdmin, pick a verified student tutor (e.g. `tutor_type = 'student'`), temporarily set `student_valid_until` to yesterday's date (e.g. `2025-01-01`), and run `C:\xampp\php\php.exe tutorconnect/cli/expire_students.php`. Confirm it prints `Expired student tutors: 1`, sets `verification_status = 'expired'` and `verified = 0`, and inserts a notification. Restore the date and `verified = 1` afterward.
2. **Test retention cleanup**: In `verification_documents`, pick a reviewed (`approved` or `rejected`) row with a `file_path`, temporarily set `reviewed_at` to 40 days ago, and run `C:\xampp\php\php.exe tutorconnect/cli/cleanup_verification_files.php`. Confirm the file is removed from `storage/verification/`, `file_path` becomes `NULL`, and the row remains in the table.

---

## Security

- **SQL Injection Prevention:** 100% PDO prepared statements with parameter placeholders (`?`) and native prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`); all sort, role, mode, and status filters are strictly whitelisted.
- **XSS Prevention & Strict CSP:** All server-rendered HTML escapes untrusted output with `e()` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`), client-side rendering uses DOM APIs (`createElement`/`textContent`), and `public/index.php` emits a strict `Content-Security-Policy` (`script-src 'self' https://cdn.jsdelivr.net`, no inline `<script>` or `on*=` attributes).
- **CSRF Protection:** Constant-time token verification (`hash_equals`) enforced globally in `Router` on all state-changing HTTP methods (`POST`, `PUT`, `PATCH`, `DELETE`) and explicitly in controllers.

---

## Tutor Verification, Trust & Location

- **Tutor Type & Eligibility:** Every tutor identifies as a **Teacher** or **Student tutor**, selects an institution (or "Other"), confirms they are **18+**, and student tutors set a `student_valid_until` date (max 6 years; automatically expired by `cli/expire_students.php` with a `< 30`-day dashboard warning banner).
- **Two Verification Paths (`/tutor/verification`):**
  - **Path A (Institution Email):** One-time 24-hour verification link matching `institutions.email_domain` (exact or subdomain). Once email, phone (OTP), and profile details are complete, submitting grants instant verification (`verified = 1`).
  - **Path B (Private ID Upload):** Upload JPG/PNG/PDF (max 5 MB, `finfo` verified) stored outside `public/` in `storage/verification/<userId>/<random>.<ext>`, with required consent and optional salted SHA-256 `id_hash` + `id_last4` (raw ID number discarded immediately). Reviewed by admins in `/admin/verification` with a secure streaming viewer (`/admin/verification/file/{docId}`), duplicate-ID alerts, and full audit logging (`/admin/audit-log`).
- **Local Delivery Logs (`APP_ENV=local`):**
  - Outgoing verification emails fall back to `tutorconnect/storage/logs/mail.log` when `SMTP_HOST` is not configured.
  - 6-digit phone OTP codes are appended to `tutorconnect/storage/logs/otp.log` (never exposed in the UI or API when `APP_ENV=production`).
- **Location & In-Person Safety:** Hierarchical Bangladesh locations (`Division > District > Area`) managed in `/admin/locations`. Offline/both tutors pick 1–5 teaching areas and accepted venues (`student_home`, `tutor_place`, `public_place`, `campus`). Students filter by District/Area/Venue on `/tutors`, choose an area + venue when booking in person, and see the tutor's exact `meeting_place` only after confirmation (with a **Report** button on bookings).
- **Demo Verification Flow:**
  1. Import `database/verification.sql` and `database/verification_seed.sql` after `schema.sql` and `seed.sql`.
  2. Log in as a tutor → open `/tutor/profile` ("Who are you?" + Teaching areas & venues) → open `/tutor/verification` → confirm Email link (from `storage/logs/mail.log` or dev banner), Phone OTP (from `storage/logs/otp.log` or dev banner), and upload ID or use Path A → Submit.
  3. Log in as Admin (`admin@tutorconnect.local` / `Password123`) → review in `/admin/verification` → inspect `/admin/audit-log`, `/admin/institutions`, and `/admin/locations`.

---

## Future Work

- **Real NID Verification:** Integrate with a licensed national ID verification provider rather than manual ID-card review.
- **Real SMS Gateway:** Replace the simulated OTP log driver with a production Bangladesh SMS provider for phone verification.
- **Face Match & Liveness Check:** Automated selfie-to-ID comparison and liveness detection during tutor onboarding.
- **Interactive Map Pins with Radius:** Geospatial map picker and distance-radius filtering alongside the Division → District → Area hierarchy.
- **Authentication, Sessions & Access Control:** Passwords hashed with `password_hash(..., PASSWORD_DEFAULT)` (bcrypt), session IDs regenerated on login/password change, cookies configured with `HttpOnly`, `SameSite=Lax`, proxy-aware `Secure`, `use_strict_mode=1`, `use_only_cookies=1`, and 30-minute idle timeout. `Session::enforceActiveUser()` immediately logs out suspended accounts on their next request; server-side role & ownership checks guard every route (`401`/`403`).
- **HTTP Security Headers:** `public/index.php` removes `X-Powered-By` and sends `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, and `Content-Security-Policy`.
- **Upload Hardening:** `FileUploader` enforces a 2 MB limit, `finfo` real MIME verification, `getimagesize()` image geometry validation, and random filenames; `public/uploads/.htaccess`, `public/uploads/avatars/.htaccess`, and the built-in server guard block PHP/script execution in uploaded directories.
- **Safe Error Handling:** `display_errors=0` in `public/index.php`; exceptions and stack traces are written to `storage/logs/app.log` while users receive friendly HTTP/JSON error messages.

---

## AI Assistant Features (Optional, Assistant-Only)

TutorConnect includes optional AI-assisted features. **AI is strictly an assistant: it never books, pays, verifies, approves, deletes, or changes database records by itself** — every suggestion requires human confirmation, and all AI output is clearly labelled in the UI (`AI-generated`, `AI-generated summary`, or `AI draft, reviewed by your tutor`).

- **Smart Tutor Finder (`POST /api/ai/tutor-search`):** Available on the home hero and `/tutors` (`Describe what you need`). Converts English or Bangla requests into validated, removable filter chips (`subject_ids` checked against active DB subjects, `max_monthly_price` clamped `500–50,000`, `classes_per_month` `12`/`15`, `weekdays`, `time_of_day`, `mode`, `min_rating`), relaxes filters one at a time on zero matches, and optionally adds a 1-sentence `"Why this tutor"` note. Falls back to keyword search when AI is disabled or unavailable.
- **Bio & Course Description Helper (`POST /api/ai/improve-text`):** Tutors can click **Improve with AI** on `/tutor/profile` (bio) or `/tutor/courses/create` & `/edit` (description) to polish rough notes in the same language, compare **Original** vs **AI-improved** side by side, and click **Use this** or **Discard** (nothing is saved until clicking Save).
- **"What students say" Review Summaries:** Summarizes the latest 20 anonymous public review texts into 2–3 sentences plus up to 3 `"Most mentioned"` tags on `/tutors/{id}` and `/courses/{id}`. Hidden when fewer than 3 reviews exist; cached in `ai_review_summaries` and regenerated only when the review count changes by `>= 3`.
- **Subscription Study Plan (`POST /api/subscriptions/{id}/study-plan`):** Students with active subscriptions can generate a per-class checklist from a goal (max 300 chars) and optional exam date, stored in `subscription_study_plans` as `"AI draft, reviewed by your tutor"` for the tutor to edit and approve (`POST /api/subscriptions/{id}/study-plan/save`).
- **Admin AI Status (`/admin/ai`):** Read-only dashboard showing AI enabled status, model name, daily request count, error count, average latency, and the last 20 metadata-only rows from `ai_requests` (API keys and prompts are never stored or shown).

### AI `.env` Settings & How to Disable

Import `database/ai.sql`, `database/ai_review_summaries.sql`, and `database/study_plan.sql` after `schema.sql`, then configure `tutorconnect/.env`:

```env
AI_ENABLED=false
AI_BASE_URL=https://api.openai.com/v1
AI_API_KEY=
AI_MODEL=gpt-4o-mini
AI_TIMEOUT=20
AI_MAX_OUTPUT_TOKENS=600
AI_DAILY_BUDGET_REQUESTS=200
```

- **How to disable AI:** Set `AI_ENABLED=false` (the default) or leave `AI_API_KEY=` blank in `tutorconnect/.env`. All AI features automatically fall back to standard non-AI behavior without breaking any user flow.
- **Run AI CLI tests (no live API key required):** `tests/ai_core_test.php`, `tests/ai_tutor_search_test.php`, `tests/ai_content_features_test.php`, `tests/ai_study_plan_test.php`, and `tests/ai_features_test.php`.
