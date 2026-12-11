# TutorConnect — Technical Documentation

## 1. Architecture Overview

TutorConnect follows a lightweight **Model-View-Controller (MVC) + Service Layer** architecture implemented in pure PHP 8 without external PHP dependencies:

- **Front Controller (`index.php`) & Built-In Router (`router.php`):** Emits security headers (`CSP`, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`), configures error logging (`display_errors=0`), initializes `Session`, enforces active user status (`Session::enforceActiveUser()`), and dispatches via `App\Core\Router`.
- **Request Flow:** `Apache (.htaccess)` or `php -S localhost:8000 router.php` → `index.php` → `App\Core\Router` (global CSRF + route matching) → `Controller` (auth/role guards) → `Service` / `Model` (PDO prepared statements) → `View` (escaped with `e()`).
- **Static Assets & Uploads (`/assets`, `/uploads`):** Served directly from `assets/` and `uploads/` (when present on disk), with `assets/.htaccess`, `uploads/.htaccess`, `uploads/avatars/.htaccess`, and `router.php` disabling PHP execution and dotfiles.
- **Private Storage & `_archive/` Blocking:** `.htaccess` and `router.php` fail-closed deny HTTP `403` for `.env`, `.git`, `app/`, `config/`, `sql/`, `storage/`, `cli/`, `tests/`, `docs/`, `mcp/`, `public/`, `_archive/`, and `*.sql`/`*.log`/`*.md`/`*.py`. Private lesson MP4s (`storage/videos/`) and verification IDs (`storage/verification/`) are streamed exclusively via `VideoController` and `AdminVerificationController`.
- **Core (`app/Core/`):** `Router` (pattern matching, `/api` route groups, global CSRF enforcement on mutating methods), `Controller` (rendering, standardized JSON responses, auth/role guards), `Model` (shared PDO access), `Database` (PDO singleton with `ATTR_EMULATE_PREPARES => false`), `Session`, `Csrf`, `Validator`, and `helpers.php`.
- **Services (`app/Services/`):** Encapsulate cross-model transactional and domain workflows: `BookingService`, `Notifier`, `FileUploader`, and `LoginThrottle`.
- **Models (`app/Models/`):** All SQL queries use PDO prepared statements exclusively (`?` placeholders).
- **Frontend (`assets/js/`):** Modular vanilla JS using Fetch API, safe DOM creation (`createElement`/`textContent`), `AbortController`, Bootstrap 5 components, and Chart.js 4.

---

## 2. Database Schema Reference

Database engine: **MySQL 8+ / MariaDB 10.4+** | Storage Engine: **InnoDB** | Charset: **`utf8mb4_unicode_ci`** | Source: `sql/schema.sql`.

### 2.1 `users`
Stores students, tutors, and administrators.

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `id` | `INT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | Unique user ID |
| `name` | `VARCHAR(100)` | NO | — | — | Full display name |
| `email` | `VARCHAR(150)` | NO | — | `UNIQUE (uniq_users_email)` | Normalized lowercase login email |
| `password_hash` | `VARCHAR(255)` | NO | — | — | Bcrypt hash from `password_hash()` |
| `role` | `ENUM('student','tutor','admin')` | NO | `'student'` | `INDEX (idx_users_role_status)` | Account role |
| `status` | `ENUM('active','suspended')` | NO | `'active'` | `INDEX (idx_users_role_status)` | Active or suspended account state |
| `avatar` | `VARCHAR(255)` | YES | `NULL` | — | Randomized filename inside `uploads/avatars/` |
| `dark_mode` | `TINYINT(1)` | NO | `0` | — | Persisted UI theme preference (`0` light, `1` dark) |
| `created_at` | `TIMESTAMP` | NO | `CURRENT_TIMESTAMP` | — | Account creation timestamp |

### 2.2 `subjects`
Catalog of tutoring subjects managed by administrators.

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `id` | `INT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | Unique subject ID |
| `name` | `VARCHAR(100)` | NO | — | `UNIQUE (uniq_subjects_name)` | Unique subject name |
| `is_active` | `TINYINT(1)` | NO | `1` | — | Whether tutors/search can select this subject |

### 2.3 `tutor_profiles`
1:1 extension of `users` for accounts with `role = 'tutor'`.

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `user_id` | `INT UNSIGNED` | NO | — | `PRIMARY KEY`, `FK -> users(id) ON DELETE CASCADE` | Owning tutor's user ID |
| `bio` | `TEXT` | YES | `NULL` | — | Tutor biography and teaching approach |
| `hourly_rate` | `DECIMAL(8,2)` | NO | `25.00` | `INDEX (idx_tutor_hourly_rate)` | Rate per hour |
| `mode` | `ENUM('online','offline','both')` | NO | `'online'` | `INDEX (idx_tutor_verified_mode)` | Supported session delivery mode |
| `education` | `VARCHAR(200)` | YES | `NULL` | — | Degree / academic credentials |
| `experience_years` | `SMALLINT UNSIGNED` | NO | `0` | — | Years of tutoring experience |
| `verified` | `TINYINT(1)` | NO | `0` | `INDEX (idx_tutor_verified_mode)` | Admin approval flag (`1` required for public listing) |
| `avg_rating` | `DECIMAL(3,2)` | NO | `0.00` | `INDEX (idx_tutor_avg_rating)` | Weighted average rating (0.00–5.00) |
| `review_count` | `INT UNSIGNED` | NO | `0` | — | Total number of student reviews |

### 2.4 `tutor_subjects`
Many-to-many join table linking tutors to subjects they teach.

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `tutor_id` | `INT UNSIGNED` | NO | — | `PRIMARY KEY (tutor_id, subject_id)`, `FK -> tutor_profiles(user_id) ON DELETE CASCADE` | Tutor user ID |
| `subject_id` | `INT UNSIGNED` | NO | — | `PRIMARY KEY (tutor_id, subject_id)`, `FK -> subjects(id) ON DELETE CASCADE` | Subject ID |

### 2.5 `availability_slots`
Discrete future time slots published by tutors.

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `id` | `INT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | Unique slot ID |
| `tutor_id` | `INT UNSIGNED` | NO | — | `FK -> tutor_profiles(user_id) ON DELETE CASCADE`, `UNIQUE (tutor_id, start_time)`, `INDEX (tutor_id, status, start_time)` | Owning tutor ID |
| `start_time` | `DATETIME` | NO | — | `INDEX (idx_availability_start_time)` | Slot start timestamp (UTC) |
| `end_time` | `DATETIME` | NO | — | — | Slot end timestamp (UTC) |
| `status` | `ENUM('open','booked','blocked')` | NO | `'open'` | `INDEX (idx_availability_tutor_status)` | Current slot availability |

### 2.6 `bookings`
Student booking requests and confirmed/historical lessons.

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `id` | `INT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | Unique booking ID |
| `student_id` | `INT UNSIGNED` | NO | — | `FK -> users(id) ON DELETE CASCADE`, `INDEX (student_id, status)` | Student user ID |
| `tutor_id` | `INT UNSIGNED` | NO | — | `FK -> tutor_profiles(user_id) ON DELETE CASCADE`, `INDEX (tutor_id, status)` | Tutor user ID |
| `slot_id` | `INT UNSIGNED` | NO | — | `FK -> availability_slots(id) ON DELETE RESTRICT` | Reserved availability slot |
| `status` | `ENUM('pending','confirmed','completed','cancelled','rejected')` | NO | `'pending'` | `INDEX (idx_bookings_status)` | Current booking state |
| `price` | `DECIMAL(8,2)` | NO | — | — | Computed price (`hourly_rate * duration_hours`) |
| `meeting_link` | `VARCHAR(255)` | YES | `NULL` | — | Jitsi URL generated on confirm (online/both only) |
| `active_slot_id` | `INT UNSIGNED` | YES | `NULL` | `UNIQUE (uniq_bookings_active_slot)` | Mirrors `slot_id` while pending/confirmed; `NULL` when cancelled/rejected/completed |
| `created_at` | `TIMESTAMP` | NO | `CURRENT_TIMESTAMP` | — | Booking request creation timestamp |

### 2.7 `reviews`
Student ratings for completed bookings (strictly 1 review per booking).

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `id` | `INT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | Unique review ID |
| `booking_id` | `INT UNSIGNED` | NO | — | `UNIQUE (uniq_reviews_booking)`, `FK -> bookings(id) ON DELETE CASCADE` | Reviewed booking ID |
| `student_id` | `INT UNSIGNED` | NO | — | `FK -> users(id) ON DELETE CASCADE` | Reviewer student ID |
| `tutor_id` | `INT UNSIGNED` | NO | — | `INDEX (idx_reviews_tutor)`, `FK -> tutor_profiles(user_id) ON DELETE CASCADE` | Reviewed tutor ID |
| `rating` | `TINYINT UNSIGNED` | NO | — | `CHECK (rating BETWEEN 1 AND 5)` | Integer star rating (1–5) |
| `comment` | `TEXT` | YES | `NULL` | — | Optional review comment (max 500 chars) |
| `created_at` | `TIMESTAMP` | NO | `CURRENT_TIMESTAMP` | — | Review submission timestamp |

### 2.8 `notifications`
In-app user notifications delivered via the navbar bell dropdown.

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `id` | `INT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | Unique notification ID |
| `user_id` | `INT UNSIGNED` | NO | — | `INDEX (user_id, is_read, created_at)`, `FK -> users(id) ON DELETE CASCADE` | Recipient user ID |
| `message` | `VARCHAR(255)` | NO | — | — | Notification text |
| `is_read` | `TINYINT(1)` | NO | `0` | `INDEX (user_id, is_read, created_at)` | Read state (`0` unread, `1` read) |
| `created_at` | `TIMESTAMP` | NO | `CURRENT_TIMESTAMP` | `INDEX (user_id, is_read, created_at)` | Notification timestamp |

### 2.9 `login_attempts`
Tracks failed login attempts per `email + IP` for brute-force rate limiting.

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `id` | `INT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | Unique attempt ID |
| `email` | `VARCHAR(150)` | NO | — | `INDEX (email, attempted_at)` | Attempted login email |
| `ip` | `VARCHAR(45)` | NO | — | — | Client IPv4 or IPv6 address |
| `attempted_at` | `TIMESTAMP` | NO | `CURRENT_TIMESTAMP` | `INDEX (email, attempted_at)` | Timestamp of failed attempt |

### 2.10 `courses`
Recorded video courses created by verified tutors (`sql/courses.sql`).

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `id` | `INT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | Unique course ID |
| `tutor_id` | `INT UNSIGNED` | NO | — | `INDEX (idx_courses_tutor)`, `FK -> users(id) ON DELETE CASCADE` | Owning tutor user ID |
| `subject_id` | `INT UNSIGNED` | YES | `NULL` | `FK -> subjects(id) ON DELETE SET NULL` | Optional subject category |
| `title` | `VARCHAR(150)` | NO | — | — | Course title (5–150 chars) |
| `description` | `TEXT` | YES | `NULL` | — | Course overview and syllabus |
| `thumbnail` | `VARCHAR(255)` | YES | `NULL` | — | Randomized filename in `uploads/courses/` |
| `price` | `DECIMAL(8,2)` | NO | `0.00` | `INDEX (idx_courses_price)` | Course price (`0.00` = Free, up to `500.00`) |
| `status` | `ENUM('draft','pending','published','rejected')` | NO | `'draft'` | `INDEX (idx_courses_status)` | Moderation & publication state |
| `reject_reason` | `VARCHAR(255)` | YES | `NULL` | — | Admin rejection feedback (5–255 chars when rejected) |
| `created_at` | `TIMESTAMP` | NO | `CURRENT_TIMESTAMP` | — | Creation timestamp |
| `updated_at` | `TIMESTAMP` | NO | `CURRENT_TIMESTAMP` | — | Auto-updated modification timestamp |

### 2.11 `lessons`
Ordered MP4 video lessons belonging to a course (videos stored outside webroot in `storage/videos/<courseId>/`).

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `id` | `INT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | Unique lesson ID |
| `course_id` | `INT UNSIGNED` | NO | — | `FK -> courses(id) ON DELETE CASCADE`, `UNIQUE (course_id, position)` | Parent course ID |
| `title` | `VARCHAR(150)` | NO | — | — | Lesson title (3–150 chars) |
| `description` | `TEXT` | YES | `NULL` | — | Optional lesson summary |
| `video_path` | `VARCHAR(255)` | NO | — | — | Relative path `<courseId>/<random>.mp4` inside `VIDEO_PATH` |
| `duration_seconds` | `INT UNSIGNED` | YES | `NULL` | — | Video duration in seconds |
| `width` | `SMALLINT UNSIGNED` | NO | — | — | Video width in pixels (max 2K orientation-aware) |
| `height` | `SMALLINT UNSIGNED` | NO | — | — | Video height in pixels (max 2K orientation-aware) |
| `file_size` | `BIGINT UNSIGNED` | NO | — | — | Video file size in bytes (max 300 MB) |
| `position` | `INT UNSIGNED` | NO | — | `UNIQUE (course_id, position)` | 1-based display order |
| `is_free_preview` | `TINYINT(1)` | NO | `0` | — | `1` allows public preview on published courses |
| `created_at` | `TIMESTAMP` | NO | `CURRENT_TIMESTAMP` | — | Creation timestamp |

### 2.12 `enrollments`
Student course enrollments (unique per student + course).

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `id` | `INT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | Unique enrollment ID |
| `student_id` | `INT UNSIGNED` | NO | — | `UNIQUE (student_id, course_id)`, `FK -> users(id) ON DELETE CASCADE` | Enrolled student ID |
| `course_id` | `INT UNSIGNED` | NO | — | `INDEX (idx_enrollments_course)`, `FK -> courses(id) ON DELETE CASCADE` | Enrolled course ID |
| `price_paid` | `DECIMAL(8,2)` | NO | `0.00` | — | DB-authoritative price paid at enrollment |
| `created_at` | `TIMESTAMP` | NO | `CURRENT_TIMESTAMP` | — | Enrollment timestamp |

### 2.13 `payments`
Simulated payment receipts for paid course enrollments.

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `id` | `INT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | Unique payment ID |
| `enrollment_id` | `INT UNSIGNED` | YES | `NULL` | `FK -> enrollments(id) ON DELETE SET NULL` | Linked enrollment record |
| `student_id` | `INT UNSIGNED` | NO | — | `INDEX (student_id, course_id)`, `FK -> users(id) ON DELETE CASCADE` | Paying student ID |
| `course_id` | `INT UNSIGNED` | NO | — | `FK -> courses(id) ON DELETE CASCADE` | Purchased course ID |
| `amount` | `DECIMAL(8,2)` | NO | — | — | Gross payment amount (from DB `courses.price`) |
| `status` | `ENUM('pending','paid','failed')` | NO | `'pending'` | — | Payment state |
| `reference` | `VARCHAR(64)` | NO | — | `UNIQUE (uniq_payments_reference)` | Unique receipt reference (`SIM-...`) |
| `created_at` | `TIMESTAMP` | NO | `CURRENT_TIMESTAMP` | — | Payment timestamp |

### 2.14 `lesson_progress`
Per-student lesson completion records.

| Column | Type | Null | Default | Key / Constraint | Description |
|---|---|---|---|---|---|
| `id` | `INT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | Unique progress ID |
| `student_id` | `INT UNSIGNED` | NO | — | `UNIQUE (student_id, lesson_id)`, `FK -> users(id) ON DELETE CASCADE` | Student user ID |
| `lesson_id` | `INT UNSIGNED` | NO | — | `FK -> lessons(id) ON DELETE CASCADE` | Completed lesson ID |
| `completed_at` | `TIMESTAMP` | NO | `CURRENT_TIMESTAMP` | — | Completion timestamp |

### 2.15 Verification, Trust & Location Tables (`sql/verification.sql`)

- **Altered Tables:**
  - `users`: added `phone VARCHAR(20) NULL`, `email_verified_at DATETIME NULL`, `phone_verified_at DATETIME NULL`.
  - `tutor_profiles`: added `tutor_type ENUM('teacher','student') NULL`, `institution_id INT UNSIGNED NULL` (FK `institutions`), `institution_other VARCHAR(150) NULL`, `institution_email VARCHAR(150) NULL`, `institution_email_verified_at DATETIME NULL`, `student_valid_until DATE NULL`, `teaching_venues SET('student_home','tutor_place','public_place','campus') NULL`, `is_adult_confirmed TINYINT(1) DEFAULT 0`, `verification_status ENUM('unverified','pending','verified','rejected','expired') DEFAULT 'unverified'`, `verification_submitted_at DATETIME NULL`.
  - `bookings`: added `venue_type VARCHAR(20) NULL`, `location_id INT UNSIGNED NULL` (FK `locations`), `meeting_place VARCHAR(255) NULL`.
- **New Tables:**
  - `institutions(id, name, type, email_domain, is_active, created_at)`
  - `locations(id, parent_id, name, level)` — 3-level Bangladesh hierarchy (`division` → `district` → `area`).
  - `verification_documents(id, user_id, doc_type, file_path, original_name, id_hash, id_last4, consent_at, status, reject_reason, reviewed_by, reviewed_at, created_at)` — stores private files in `storage/verification/`, salted SHA-256 `id_hash` + `id_last4` (never raw ID).
  - `email_tokens(id, user_id, email, token_hash, purpose, expires_at, used_at, created_at)`
  - `phone_otps(id, user_id, phone, code_hash, expires_at, attempts, created_at)`
  - `tutor_locations(tutor_id, location_id)` — composite PK enforcing up to `MAX_TUTOR_AREAS` (`5`) areas per tutor.
  - `audit_logs(id, admin_id, action, target_type, target_id, details, created_at)`
  - `rate_limits(id, rate_key, created_at)`
  - `reports(id, reporter_id, booking_id, target_user_id, reason, details, status, created_at)`

### 2.16 Verification & Location Endpoints

| Method & Route | Role | Description |
|---|---|---|
| `GET /tutor/verification` | Tutor | Verification Center (5-step checklist, Path A/B tabs, submit) |
| `POST /tutor/type`, `POST /api/tutor/type` | Tutor | Save tutor type, institution, student expiry, 18+ confirmation |
| `POST /api/verify/email/send`, `GET /verify/email/{token}` | Tutor / Public token | Send & consume 24h single-use hashed email verification links |
| `POST /api/verify/phone/send`, `POST /api/verify/phone/confirm` | Tutor | Simulated 6-digit OTP send (rate-limited) & confirm (3-try lock) |
| `GET /api/verify/documents`, `POST /api/verify/documents` | Tutor | List own doc statuses & multipart upload (max 5 MB, `finfo`) |
| `POST /api/verify/submit` | Tutor | Server-authoritative submit (Path A instant verify / Path B pending) |
| `GET /api/locations`, `GET /api/locations/search` | Public | Cascading Division/District/Area lookup & area path search |
| `POST /api/tutor/locations` | Tutor | Save up to 5 teaching areas and venue types |
| `POST /api/bookings/{id}/report` | Student / Tutor (party) | File safety/issue report on a booking and notify admins |
| `GET /admin/verification`, `GET /api/admin/verification[/{userId}]` | Admin | Tabbed tutor verification queue & review modal detail |
| `GET /admin/verification/file/{docId}` | Admin (403 otherwise) | Secure inline document streaming with `view_document` audit log |
| `POST /api/admin/verification/{userId}/approve\|reject\|revoke` | Admin | Approve, reject (5–255 char reason), or revoke tutor verification |
| `GET /admin/audit-log` | Admin | Read-only paginated admin audit log |
| `GET /admin/institutions`, `/api/admin/institutions*` | Admin | Institutions directory CRUD with domain validation |
| `GET /admin/locations`, `/api/admin/locations*` | Admin | Division → District → Area tree CRUD |

### 2.17 Additional Feature Tables & Migrations

- **`sql/password_reset.sql`:** Adds `users.session_version INT UNSIGNED DEFAULT 1` and `password_resets(id, user_id FK, token_hash CHAR(64) UNIQUE, expires_at, used_at, created_at)`.
- **`sql/course_reviews.sql`:** Adds `courses.rating_avg DECIMAL(3,2)`, `courses.rating_count INT UNSIGNED`, and `course_reviews(id, course_id FK, student_id FK, rating TINYINT, comment VARCHAR(500), created_at, updated_at; UNIQUE(course_id, student_id))`.
- **`sql/favorites.sql`:** Adds `favorites(id, user_id FK, type ENUM('tutor','course'), target_id, created_at; UNIQUE(user_id, type, target_id))`.
- **`sql/reminders.sql`:** Adds `bookings.reminder_24h_sent DATETIME NULL`, `bookings.reminder_1h_sent DATETIME NULL`, and `idx_bookings_reminders (status, reminder_24h_sent, reminder_1h_sent)`.
- **`sql/messages.sql`:** Adds `conversations(id, student_id FK, tutor_id FK, last_message_at, created_at; UNIQUE(student_id, tutor_id))`, `messages(id, conversation_id FK, sender_id FK, body VARCHAR(1000), read_at, created_at; INDEX(conversation_id, id))`, and `reports.message_id INT UNSIGNED NULL FK -> messages(id)`.
- **`sql/coupons.sql`:** Adds `coupons(id, code VARCHAR(30) UNIQUE, type ENUM('percent','fixed'), value DECIMAL(8,2), course_id NULL FK, max_uses NULL, used_count, expires_at NULL, active, created_by FK, created_at)`.
- **`sql/certificates.sql`:** Adds `certificates(id, enrollment_id UNIQUE FK -> enrollments.id, code CHAR(16) UNIQUE, issued_at)`.

### 2.18 Additional Feature Routes & CLI Scripts

| Method & Route | Role / Access | Description |
|---|---|---|
| `GET/POST /forgot-password`, `GET/POST /reset-password/{token}` | Public | Non-enumerating password reset (3/hr `RateLimiter`, 30-min SHA-256 single-use token, `session_version` bump) |
| `GET /api/courses/{id}/reviews`, `POST /api/courses/{id}/review` | Public / Enrolled Student (>=1 lesson) | Paginated course reviews, 5–1 breakdown, transactional upsert & `courses.rating_avg`/`rating_count` recompute |
| `GET /student/saved`, `POST /api/favorites/toggle` | Student | Saved tutors & courses tabs + optimistic heart bookmark toggle |
| `GET /bookings/{id}/calendar.ics` | Booking participant (confirmed only) | Valid RFC 5545 `.ics` download with UTC `DTSTART`/`DTEND`, meeting link/venue, and 30-min `VALARM` |
| `GET /messages`, `POST /messages/start`, `GET /messages/{id}` | Active Student / Tutor | Booking-gated inbox with unread dots and auto-scrolling chat thread |
| `GET /api/messages/{id}?after=`, `POST /api/messages/{id}`, `POST /api/messages/{msgId}/report`, `GET /api/messages/unread-count` | Active Conversation Participant | Visibility-aware 5s polling, 20/min `RateLimiter`, plain-text sanitization, and `reports` message reporting |
| `GET /tutor/coupons`, `POST /api/tutor/coupons[/{id}/toggle\|delete]` | Tutor (own paid courses) | Tutor course coupon manager (global & foreign courses blocked `403`) |
| `GET /admin/coupons`, `POST /api/admin/coupons[/{id}/toggle\|delete]` | Admin | Global (`course_id = NULL`) and course-specific coupon manager |
| `POST /api/checkout/{courseId}/coupon`, `POST /api/checkout/{courseId}/pay` | Student | Server-validated coupon preview + DB-recomputed transactional checkout with `FOR UPDATE` atomic `used_count`, 100%-off free enrollment, and `UNIQUE(student_id, course_id)` idempotency |
| `GET /certificate/{code}` | Public | Certificate verification page ("Valid" badge, student/course/tutor/date) + A4 landscape `@media print` Save-as-PDF layout |
| `cli/send_reminders.php` | CLI only | Cron / Task Scheduler script sending 24h & 1h in-app + `Mailer` reminders to both booking parties without duplicates |

---

## 3. Entity-Relationship (ER) Diagram

> **[ER Diagram Image Placeholder — Insert exported diagram here]**
>
> **How to generate the ER diagram from `docs/schema.dbml`:**
> 1. Open [`docs/schema.dbml`](./schema.dbml) and copy its full contents.
> 2. Paste it into [https://dbdiagram.io/d](https://dbdiagram.io/d).
> 3. Arrange the 9 tables cleanly and export as PNG or SVG (e.g., `docs/er_diagram.png`).
> 4. Replace this blockquote with `![TutorConnect ER Diagram](./er_diagram.png)`.

---

## 4. Setup Steps (XAMPP)

1. **Install XAMPP** (PHP 8.1+ and MariaDB/MySQL) and start **Apache** and **MySQL** in the XAMPP Control Panel.
2. **Place the codebase** in `C:\xampp\htdocs\Tutor-Booking-System`.
3. **Configure environment variables (`.env`):**
   ```powershell
   Copy-Item C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\.env.example C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\.env
   C:\xampp\php\php.exe C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\cli\generate_salt.php
   ```
   Verify `DB_HOST` (`127.0.0.1`), `DB_PORT` (`3306`), `DB_NAME` (`tutorconnect`), `DB_USER` (`root`), `DB_PASS` (`''` by default on XAMPP), `ID_HASH_SALT`, and `BASE_URL` in `tutorconnect/.env`.
4. **Create schema and seed initial data:**
   ```powershell
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\tutorconnect\sql\schema.sql"
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\tutorconnect\sql\seed.sql"
   ```
5. **Access the application:**
   - Via XAMPP Apache: `http://localhost/tutorconnect/`
   - Or via PHP built-in server: `php -S localhost:8000 router.php` → `http://localhost:8000/`
   - Verify permissions allow PHP to write to `tutorconnect/uploads/avatars/`, `tutorconnect/uploads/courses/`, and `tutorconnect/storage/logs/`.
6. **Verify installation via CLI tests:**
   ```powershell
   C:\xampp\php\php.exe tutorconnect/tests/structure_test.php
   C:\xampp\php\php.exe tutorconnect/tests/run_tests.php
   C:\xampp\php\php.exe tutorconnect/tests/course_access_test.php --base-url=http://localhost:8000
   C:\xampp\php\php.exe tutorconnect/tests/verification_test.php --base-url=http://localhost:8000
   C:\xampp\php\php.exe tutorconnect/tests/new_features_test.php --base-url=http://localhost:8000
   C:\xampp\php\php.exe tutorconnect/tests/concurrency_test.php --base-url=http://localhost/tutorconnect --cleanup
   ```


---

## Monthly Plans, Subscriptions & Pre-Sales Messaging Architecture

### Schema (`monthly_plans.sql`, `weekly_availability.sql`, `subscription_management.sql`)
- `tutor_plans(id, tutor_id, classes_per_month [12|15], session_minutes [30|45|60|90], price [500..50000 BDT], active)` with `UNIQUE(tutor_id, classes_per_month)`.
- `subscriptions(id, student_id, tutor_id, plan_id, classes_total, classes_completed, price, session_minutes, start_date, end_date, status [pending_payment|active|completed|cancelled|expired], reschedules_used, cancelled_reason, renewal_notified_at)`.
- `subscription_payments(id, subscription_id, student_id, amount, status, reference UNIQUE)`.
- `tutor_availability(id, tutor_id, day_of_week [1..7], start_time, end_time, is_active)` storing weekly recurring GMT+6 windows; `bookings.subscription_id` (nullable FK) and `bookings.rescheduled_at`.

### Locking & Concurrency (`SubscriptionService`)
- `createPendingSubscription()` acquires a `SELECT ... FOR UPDATE` lock on `tutor_profiles(user_id)` to serialize concurrent reservations for the same tutor without InnoDB gap-lock deadlocks, then locks overlapping `availability_slots` `FOR UPDATE` and inserts all `classes_total` bookings inside **one transaction** using the existing `UNIQUE active_slot_id` constraint. Any conflicting date rolls back the entire transaction and returns HTTP `409` with the exact conflicting dates.
- Unpaid `pending_payment` holds auto-expire after **15 minutes** (reopening their slots) both lazily at read time and via `cli/expire_pending_subscriptions.php`.
- `pay()` runs inside a transaction, reads `subscriptions.price` strictly from the DB, creates a unique `SUB-*` receipt idempotently (payments remain simulated with zero card data transmitted; `PAYMENT_TEST_NOTICE=true` controls the single muted `"Test mode: no real money is charged."` line under the Pay button), activates the subscription, auto-confirms all its bookings with Jitsi links (for online/both tutors), and notifies both tutor and student.
- `rescheduleSession()` (max 2 per subscription, ≥12h before start, strictly inside `[start_date, end_date]`) reuses the exact same `FOR UPDATE` + `UNIQUE active_slot_id` locking.
- `cancelSubscription()` requires a reason, cancels remaining classes, reopens their slots, and displays a simulated pro-rated refund `price / classes_total * remaining_classes`.
- `cli/expire_subscriptions.php` marks overdue subscriptions (`end_date < today GMT+6`) expired and sends idempotent 3-day renewal reminders (in-app + `Mailer` email with `?plan=` pre-fill link).

### Analytics, Reviews & Pre-Sales Messaging
- Tutor dashboard shows gross/net earnings (after `COMMISSION_PERCENT`), this month vs last month, active monthly students, and a dark-mode-aware 14-day Chart.js revenue bar chart.
- Admin dashboard (`/api/admin/stats`) tracks `total_subscription_revenue`, `active_subscriptions`, and 14-day `new_subscriptions_per_day`.
- `POST /api/reviews` accepts `subscription_id` for completed subscriptions (enforcing one review per completed subscription via `Review::existsForSubscription()` and reusing `Review::recalculateTutorRating()`) while preserving single/trial booking reviews.
- Students may message any active tutor before subscribing (pre-sales cap: max 3 messages until the tutor replies); subscribers and booked students message without cap.

---

## AI Assistant Architecture & Guardrails

All AI calls are routed server-side through `App\Services\AiClient` and `App\Services\AiGuard` against an OpenAI-compatible `/chat/completions` endpoint using built-in PHP `curl` (zero external dependencies):

- **Assistant-Only Invariant:** AI never books, pays, verifies, approves, deletes, or mutates records autonomously. Every output is returned as a structured JSON suggestion/filter validated against strict schemas and DB allowlists before rendering or human confirmation.
- **Privacy & Prompt-Injection Defense:**
  - `AiClient::sanitizePublicData()` strips sensitive keys (`email`, `phone`, `nid`, `wallet_number`, `password`, `address`, `token`, etc.) and redacts email/phone patterns before sending context.
  - Untrusted user text, bios, and reviews are wrapped in delimited `<<<DATA:...>>>` blocks with delimiter-escaping and system instructions to ignore embedded commands.
  - `AiGuard` strips ASCII control characters, enforces UTF-8 input length limits (500 chars for search/improve prompts, 300 chars for study-plan goals), per-user rate limits (`3/min`, `10/hr`), global rate limits (`30/min`), and the global daily budget (`AI_DAILY_BUDGET_REQUESTS` checked against `ai_requests`).
- **Resilience & Caching:** `AiClient::complete()` applies `AI_TIMEOUT`, performs 1 automatic retry on HTTP 5xx or timeout, supports both `response_format: json_object` and `"Reply with JSON only"` + tolerant `extractJson()`, maps provider HTTP errors safely (never exposing provider bodies or `AI_API_KEY`), and caches responses in `storage/cache/ai/` (plus DB caching in `ai_review_summaries` with a 3-review delta).
- **Migrations & Endpoints:**
  - `sql/ai.sql` (`ai_requests` metadata-only log), `sql/ai_review_summaries.sql` (`ai_review_summaries`), `sql/study_plan.sql` (`subscription_study_plans`).
  - `GET /admin/ai` (admin-only read-only status & last 20 metadata rows), `POST /api/ai/tutor-search` (guest/student, CSRF), `POST /api/ai/improve-text` (tutor-only, ownership check, CSRF), `POST /api/subscriptions/{id}/study-plan` (student owner, CSRF), `POST /api/subscriptions/{id}/study-plan/save` (tutor owner, CSRF).

---

## Google OAuth 2.0 / OIDC Architecture & Security Audit

Implemented via `App\Services\GoogleOAuth` (pure PHP cURL over TLS, PKCE `S256`, single-use `state` and `nonce` with 10-minute expiry), `App\Models\UserIdentity` (`user_identities`), and `App\Controllers\GoogleAuthController` (`sql/google_auth.sql`).

### Security Audit Table (Google OAuth Routes)

| Route | Method | Auth Required | CSRF | Rate Limit | Validation | Errors |
|---|---|---|---|---|---|---|
| `/auth/google` | `GET` | Guest or any | No (read-only OAuth start) | — | Sanitizes `next` (relative `/...` only, rejects `//`, schemes, CRLF) | `404` when disabled; `/login` + ref ID on start error |
| `/auth/google/callback` | `GET` | Guest or logged-in (`intent=link`) | `state` (`hash_equals`, single-use, 10m TTL) + PKCE `S256` + `nonce` | `10/min` per IP (`RateLimiter`) | Validates `iss`, `aud`, `exp`, `nonce`, `sub`, `email_verified === true`; blocks suspended users; idempotent refresh | `404` when disabled; neutral `"Google sign-in was cancelled"` on `access_denied`; `/login` + ref ID in `app.log` |
| `/auth/google/complete` | `GET` | Pending Google signup in session (15m TTL) | — | — | Checks non-expired `_google_pending_signup` claims | `404` when disabled; redirects `/login` if missing/expired |
| `/auth/google/complete` | `POST` | Pending Google signup in session (15m TTL) | Yes (`_csrf`) | — | `name` (2–100), `role` strictly `in:student,tutor` (blocks `admin`), `is_adult_confirmed` for tutor, `accept_terms` required | `404` when disabled; `419` on bad CSRF; field errors on `422`; conflict/expired -> `/login` |
| `/auth/google/link` | `GET` | Pending Google link in session (15m TTL) | — | — | Checks non-expired `_google_pending_link` and active user | `404` when disabled; redirects `/login` if missing/expired/suspended |
| `/auth/google/link` | `POST` | Pending Google link in session (15m TTL) | Yes (`_csrf`) | `LoginThrottle` (`5` fails / `15m`) | Verifies password against `password_hash`; rejects password-less accounts with `"Use the sign-in method you used before"` | `404` when disabled; `419` on bad CSRF; throttle/wrong-password errors |
| `/api/profile/google/link-start` | `POST` | Logged-in user | Yes (`X-CSRF-Token`) | — | Binds `_google_link_intent` to session `user_id` (10m TTL); callback rejects `sub` linked to another user | `404` JSON when disabled; `401`/`419` if unauthenticated or bad CSRF |
| `/api/profile/google/disconnect` | `POST` | Logged-in user | Yes (`X-CSRF-Token`) | — | Requires non-null `password_hash` before unlinking; audits `google_unlink` & notifies user | `401`/`419` if unauthenticated/CSRF; `422` if no password set; `404` if not linked |
