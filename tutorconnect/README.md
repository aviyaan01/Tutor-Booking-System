# TutorConnect

A verified university-tutor booking, monthly tutoring plan, and recorded-courses platform built with clean **PHP 8+ MVC**, **MySQL (PDO)**, **Bootstrap 5.3**, and **vanilla JavaScript (`Fetch API`)** — completely dependency-free (zero Composer or Node tooling).

---

## Features

- **Public Tutor Directory & Smart Finder (`/`, `/tutors`, `/tutors/{id}`):** Search verified tutors by keyword, active subject, monthly plan price, rating, online/in-person mode, Bangladesh location (`Division > District > Area`), and teaching venue, plus an optional AI **"Describe what you need"** finder.
- **Monthly Tutoring Plans & Atomic Scheduling:** Verified tutors offer 12-class and 15-class monthly plans (BDT 500–50,000; 30/45/60/90 min) with weekly recurring GMT+6 availability. Students book all classes atomically inside one transaction (`SELECT ... FOR UPDATE` + `UNIQUE active_slot_id`) with 15-minute checkout holds, up to 2 reschedules per plan, 3-day renewal reminders, and optional 1-hour trial sessions.
- **Recorded Courses & Certificates (`/courses`, `/courses/{id}`):** Tutors publish free or paid video courses (`storage/videos/<courseId>/`, MP4 up to 300 MB / 2K, streamed via `VideoController` with `206 Partial Content`), students track lesson progress, apply coupons (`percent` / `fixed`), leave verified reviews, and earn printable completion certificates (`/certificate/{code}`).
- **Trust, Verification & In-Person Safety:** Two verification paths (instant Institution Email or Admin-reviewed ID upload stored outside webroot in `storage/verification/`), student tutor expiry, audit logs, and booking-based + pre-sales messaging (`/messages`).
- **Role Dashboards & Favorites:** Student, Tutor, and Admin dashboards with Chart.js analytics, ICS calendar exports (`/bookings/{id}/calendar.ics`), saved tutors/courses (`/student/saved`), password reset (`/forgot-password`), static pages (`/about`, `/contact`, `/terms`, `/privacy`, `/faq`), and light/dark mode.

---

## Tech

- **Backend:** PHP 8+ custom MVC (`App\Core\Router`, `Controller`, `Model`, `Database`, `Session`, `Csrf`, `Validator`), 100% PDO prepared statements (`InnoDB`, `utf8mb4`).
- **Frontend:** Server-rendered PHP views + Bootstrap 5.3 + Bootstrap Icons + Chart.js (CDN) + vanilla JavaScript (`Fetch API`) + strict Content-Security-Policy (zero inline `<script>`).
- **Database:** MySQL / MariaDB (`sql/schema.sql` + modular migrations in `sql/`).
- **Optional Add-ons:** Built-in PHP socket SMTP `Mailer`, `AiClient` + `AiGuard` (OpenAI-compatible cURL, disabled by default), and a standalone read-only Python MCP server in `mcp/`.

---

## Data model

Full DBML schema and relationships live in [`docs/schema.dbml`](docs/schema.dbml) and SQL migrations live in [`sql/`](sql/):
- **Core:** `users`, `tutor_profiles`, `subjects`, `tutor_subjects`, `availability_slots`, `bookings`, `reviews`, `notifications`, `reports`, `login_attempts`, `rate_limits`, `password_resets`
- **Monthly Plans & Messaging:** `tutor_plans`, `tutor_availability`, `subscriptions`, `subscription_payments`, `conversations`, `messages`
- **Courses & Commerce:** `courses`, `lessons`, `enrollments`, `payments`, `lesson_progress`, `course_reviews`, `favorites`, `coupons`, `certificates`, `contact_messages`
- **Verification & Locations:** `institutions`, `locations`, `tutor_locations`, `verification_documents`, `email_tokens`, `phone_otps`, `verification_audit_logs`
- **AI & Read-Only MCP:** `ai_requests`, `ai_review_summaries`, `subscription_study_plans`, `mcp_public_*` views

---

## Setup

See **[SETUP.md](SETUP.md)** for full copy-paste XAMPP Apache & PHP built-in server (`php -S localhost:8000 router.php`) setup, `php.ini` video upload limits, `.env` configuration, SMTP testing, AI setup/disablement, and cron / Windows Task Scheduler commands.

---

## Where to look

```text
tutorconnect/
├── index.php                # Front controller (security headers, CSP, error handling, routing)
├── router.php               # PHP built-in server router (php -S localhost:8000 router.php)
├── .htaccess                # Fail-closed Apache rules (denies private dirs/files, routes to index.php)
├── .editorconfig            # Editor formatting rules
├── .env / .env.example      # Environment config (DB, SMTP, AI_*, PAYMENT_METHODS)
├── .user.ini                # PHP-FPM/CGI upload overrides
├── robots.txt               # Search crawler rules
├── app/                     # MVC Controllers/, Models/, Views/, Core/, Services/, Exceptions/, routes.php
├── assets/                  # Public css/, js/, img/ (with assets/.htaccess no-PHP execution)
├── uploads/                 # Public avatars/ and courses/ thumbnails (with no-PHP .htaccess)
├── config/                  # config.php, database.php, env.php
├── sql/                     # schema.sql, seed.sql, and all feature migrations & seeds
├── storage/                 # Private lesson videos/, verification/ IDs, logs/, cache/
├── cli/                     # CLI-only cron maintenance & diagnostics (ai_ping.php, send_reminders.php, etc.)
├── tests/                   # PHP & JS unit, security, structure, concurrency, and AI tests
├── docs/                    # technical.md, user_guide.md, proposal.md, schema.dbml
├── mcp/                     # Standalone read-only Python MCP server (MCPServer stdio)
├── public/                  # Retained with Require all denied (.htaccess)
├── _archive/                # Archived files from restructure (e.g. _archive/public/.htaccess), web-blocked
├── SETUP.md                 # Full XAMPP, PHP-FPM, php.ini, cron, SMTP, and AI setup
├── FEATURE_SUGGESTIONS.md   # Planned future enhancements
├── MOVE_LOG.md              # Non-destructive restructure move log
└── AI_LOG.md                # Development & AI changelog
```

---

## AI Assistant Features (Optional, Assistant-Only)

TutorConnect includes optional AI-assisted features. **AI is strictly an assistant: it never books, pays, verifies, approves, deletes, or changes database records by itself** — every suggestion requires human confirmation, and all AI output is clearly labelled in the UI (`AI-generated`, `AI-generated summary`, or `AI draft, reviewed by your tutor`).

- **Smart Tutor Finder (`POST /api/ai/tutor-search`):** Available on the home hero and `/tutors` (`Describe what you need`). Converts English or Bangla requests into validated, removable filter chips (`subject_ids` checked against active DB subjects, `max_monthly_price` clamped `500–50,000`, `classes_per_month` `12`/`15`, `weekdays`, `time_of_day`, `mode`, `min_rating`), relaxes filters one at a time on zero matches, and optionally adds a 1-sentence `"Why this tutor"` note. Falls back to keyword search when AI is disabled or unavailable.
- **Bio & Course Description Helper (`POST /api/ai/improve-text`):** Tutors can click **Improve with AI** on `/tutor/profile` (bio) or `/tutor/courses/create` & `/edit` (description) to polish rough notes in the same language, compare **Original** vs **AI-improved** side by side, and click **Use this** or **Discard** (nothing is saved until clicking Save).
- **"What students say" Review Summaries:** Summarizes the latest 20 anonymous public review texts into 2–3 sentences plus up to 3 `"Most mentioned"` tags on `/tutors/{id}` and `/courses/{id}`. Hidden when fewer than 3 reviews exist; cached in `ai_review_summaries` and regenerated only when the review count changes by `>= 3`.
- **Subscription Study Plan (`POST /api/subscriptions/{id}/study-plan`):** Students with active subscriptions can generate a per-class checklist from a goal (max 300 chars) and optional exam date, stored in `subscription_study_plans` as `"AI draft, reviewed by your tutor"` for the tutor to edit and approve (`POST /api/subscriptions/{id}/study-plan/save`).
- **Admin AI Status (`/admin/ai`):** Read-only dashboard showing AI enabled status, model name, daily request count, error count, average latency, last 20 metadata-only rows from `ai_requests`, and a **Test connection** button (API keys and prompts are never stored or shown).

---

## Google OAuth 2.0 / OpenID Connect

- **Server-Side PKCE (`S256`) Flow:** Pure PHP cURL against Google's OAuth 2.0 / OIDC endpoints (zero Composer packages, zero Google JS SDK, strict CSP `form-action 'self'` preserved). Disabled by default (`GOOGLE_AUTH_ENABLED=false`, returning 404 on Google auth routes and hiding `"Continue with Google"` buttons).
- **Safe Account Rules:** Identifies users by Google `sub` (`user_identities`), requires `email_verified === true`, never auto-links silently by email (existing local accounts require password confirmation via `LoginThrottle`), blocks admin creation/role changes, and enforces a 10-minute recent-auth check before password-less Google users can set a local password. See `SETUP.md` for Google Cloud Console setup.

---

## Seeded Test Accounts

All seeded accounts in `sql/seed.sql` share the password: **`Password123`** (documented only in `README.md` and `docs/user_guide.md`, never displayed on `/login`).

| Role    | Name            | Email                      | Notes                                             |
|---------|-----------------|----------------------------|---------------------------------------------------|
| Admin   | Tanvir Ahmed    | `admin@tutorconnect.local` | Full `/admin` dashboard, charts, users & subjects |
| Tutor   | Dr. Maya Rahman | `maya@tutorconnect.local`  | Verified tutor (Math, Physics, Statistics — Both) |
| Tutor   | Alex Carter     | `alex@tutorconnect.local`  | Verified tutor (CS, Math — Online)                |
| Tutor   | Priya Nair      | `priya@tutorconnect.local` | Verified tutor (Physics, Chemistry — Offline)     |
| Tutor   | Jordan Lee      | `jordan@tutorconnect.local`| Verified tutor (English, Economics — Both)        |
| Tutor   | Elena Brooks    | `elena@tutorconnect.local` | Verified tutor (Biology, Statistics — Online)     |
| Student | Noyon           | `noyon@tutorconnect.local` | Student with seeded completed bookings & reviews  |
| Student | Liam OConnor    | `liam@tutorconnect.local`  | Student account                                   |
| Student | Noah Patel      | `noah@tutorconnect.local`  | Student account                                   |

---

## Running Tests & Concurrency Stress Test

```powershell
# Structure & fail-closed security test
C:\xampp\php\php.exe tutorconnect/tests/structure_test.php

# Core unit + security regression tests
C:\xampp\php\php.exe tutorconnect/tests/run_tests.php
C:\xampp\php\php.exe tutorconnect/tests/security_env_test.php --base-url=http://localhost:8000

# Course, monthly plan, and AI test suites
C:\xampp\php\php.exe tutorconnect/tests/course_access_test.php
C:\xampp\php\php.exe tutorconnect/tests/monthly_plan_test.php
C:\xampp\php\php.exe tutorconnect/tests/ai_core_test.php
C:\xampp\php\php.exe tutorconnect/tests/ai_tutor_search_test.php
C:\xampp\php\php.exe tutorconnect/tests/ai_content_features_test.php
C:\xampp\php\php.exe tutorconnect/tests/ai_study_plan_test.php
C:\xampp\php\php.exe tutorconnect/tests/ai_features_test.php
C:\xampp\php\php.exe tutorconnect/tests/ai_finder_diagnostics_test.php

# Google OAuth 2.0 / OIDC tests & diagnostics (no real Google network calls)
C:\xampp\php\php.exe tutorconnect/tests/google_oauth_test.php
C:\xampp\php\php.exe tutorconnect/tests/google_flow_test.php
C:\xampp\php\php.exe tutorconnect/cli/google_ping.php
```

---

## Security & Trust Notes

- **Fail-Closed Root Protection:** `.htaccess` and `router.php` block direct HTTP access to dotfiles (`.env`, `.git`, `.user.ini`), private directories (`app/`, `config/`, `sql/`, `storage/`, `cli/`, `tests/`, `docs/`, `mcp/`, `public/`, `_archive/`), and `*.sql` / `*.log` / `*.md` / `*.py` files.
- **No-PHP `uploads/`:** `uploads/.htaccess`, `uploads/avatars/.htaccess`, and `uploads/courses/.htaccess` (plus `router.php`) block PHP execution and dotfiles inside `uploads/`.
- **Private Video & ID Streaming:** Lesson MP4s (`storage/videos/`) and verification documents (`storage/verification/`) are served exclusively through authorized controllers (`VideoController`, `AdminVerificationController`).
- **Simulated Payments:** Course and monthly subscription checkouts simulate Card, bKash, Rocket, and Upay payments on the server without transmitting card numbers or storing wallet numbers (only masked `***789` hints).
- **Strict Headers & Prepared Statements:** `index.php` sends `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, and strict CSP; all DB queries in `app/` use PDO prepared statements exclusively.
