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
  - Verified tutors create Free or Paid (`$0.01–$500.00`) video courses, upload 2K MP4 lessons, reorder lessons, and submit for admin review (`draft -> pending -> published | rejected`).
  - Students browse published courses, preview free lessons in a modal player, enroll for free or via simulated checkout, track per-lesson completion with auto-advance, and resume from their dashboard.
  - Admins review pending courses with embedded lesson playback, approve/reject with reasons, and monitor platform course revenue and enrollments.
- **Light / Dark Theme & Mobile-First UI:**
  - Persistent light/dark theme toggle (saved in DB for authenticated users and `localStorage` for guests) with responsive layouts across 360px, 768px, and 1200px viewports and 44px mobile touch targets.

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
├── config/
│   ├── config.php                # App constants & defaults
│   ├── database.example.php      # Template DB config
│   └── database.php              # Local DB credentials (gitignored)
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

3. **Create the local database configuration file:**
   ```powershell
   Copy-Item C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\config\database.example.php C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\config\database.php
   ```
   Default XAMPP settings (`host: 127.0.0.1`, `dbname: tutorconnect`, `user: root`, `pass: ''`) work out of the box. Edit `config/database.php` if your MySQL password differs.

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
   - Paid course checkout (`/checkout/{courseId}`) is **simulated** for demonstration — no real payment gateway is called and no money is charged. Demo card fields have no `name` attributes and are never transmitted or stored; the server always reads the course price from MySQL and records a `SIM-...` receipt in `payments`.
   - Platform commission defaults to `COMMISSION_PERCENT = 10` in `config/config.php` (displaying net tutor earnings separately without modifying stored payment amounts).

---

## Demo Accounts (Seeded)

All accounts in `database/seed.sql` share the demo password: **`Password123`**

| Role    | Name            | Email                      | Notes                                             |
|---------|-----------------|----------------------------|---------------------------------------------------|
| Admin   | Admin User      | `admin@tutorconnect.local` | Full `/admin` dashboard, charts, users & subjects |
| Tutor   | Dr. Maya Rahman | `maya@tutorconnect.local`  | Verified tutor (Math, Physics, Statistics — Both) |
| Tutor   | Alex Carter     | `alex@tutorconnect.local`  | Verified tutor (CS, Math — Online)                |
| Tutor   | Priya Nair      | `priya@tutorconnect.local` | Verified tutor (Physics, Chemistry — Offline)     |
| Tutor   | Jordan Lee      | `jordan@tutorconnect.local`| Verified tutor (English, Economics — Both)        |
| Tutor   | Elena Brooks    | `elena@tutorconnect.local` | Verified tutor (Biology, Statistics — Online)     |
| Student | Sara Ahmed      | `sara@tutorconnect.local`  | Student with seeded completed bookings & reviews  |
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

## Security

- **SQL Injection Prevention:** 100% PDO prepared statements with parameter placeholders (`?`) and native prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`); all sort, role, mode, and status filters are strictly whitelisted.
- **XSS Prevention & Strict CSP:** All server-rendered HTML escapes untrusted output with `e()` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`), client-side rendering uses DOM APIs (`createElement`/`textContent`), and `public/index.php` emits a strict `Content-Security-Policy` (`script-src 'self' https://cdn.jsdelivr.net`, no inline `<script>` or `on*=` attributes).
- **CSRF Protection:** Constant-time token verification (`hash_equals`) enforced globally in `Router` on all state-changing HTTP methods (`POST`, `PUT`, `PATCH`, `DELETE`) and explicitly in controllers.
- **Authentication, Sessions & Access Control:** Passwords hashed with `password_hash(..., PASSWORD_DEFAULT)` (bcrypt), session IDs regenerated on login/password change, cookies configured with `HttpOnly`, `SameSite=Lax`, proxy-aware `Secure`, `use_strict_mode=1`, `use_only_cookies=1`, and 30-minute idle timeout. `Session::enforceActiveUser()` immediately logs out suspended accounts on their next request; server-side role & ownership checks guard every route (`401`/`403`).
- **HTTP Security Headers:** `public/index.php` removes `X-Powered-By` and sends `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, and `Content-Security-Policy`.
- **Upload Hardening:** `FileUploader` enforces a 2 MB limit, `finfo` real MIME verification, `getimagesize()` image geometry validation, and random filenames; `public/uploads/.htaccess`, `public/uploads/avatars/.htaccess`, and the built-in server guard block PHP/script execution in uploaded directories.
- **Safe Error Handling:** `display_errors=0` in `public/index.php`; exceptions and stack traces are written to `storage/logs/app.log` while users receive friendly HTTP/JSON error messages.
