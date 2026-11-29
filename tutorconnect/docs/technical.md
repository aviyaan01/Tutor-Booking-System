# TutorConnect — Technical Documentation

## 1. Architecture Overview

TutorConnect follows a lightweight **Model-View-Controller (MVC) + Service Layer** architecture implemented in pure PHP 8 without external PHP dependencies:

- **Front Controller (`public/index.php`):** Emits security headers (`CSP`, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`), configures error logging (`display_errors=0`), initializes `Session`, enforces active user status (`Session::enforceActiveUser()`), and dispatches via `App\Core\Router`.
- **Core (`app/Core/`):** `Router` (pattern matching, `/api` route groups, global CSRF enforcement on mutating methods), `Controller` (rendering, standardized JSON responses, auth/role guards), `Model` (shared PDO access), `Database` (PDO singleton with `ATTR_EMULATE_PREPARES => false`), `Session`, `Csrf`, `Validator`, and `helpers.php`.
- **Services (`app/Services/`):** Encapsulate cross-model transactional and domain workflows: `BookingService`, `Notifier`, `FileUploader`, and `LoginThrottle`.
- **Models (`app/Models/`):** All SQL queries use PDO prepared statements exclusively (`?` placeholders).
- **Frontend (`public/assets/js/`):** Modular vanilla JS using Fetch API, safe DOM creation (`createElement`/`textContent`), `AbortController`, Bootstrap 5 components, and Chart.js 4.

---

## 2. Database Schema Reference

Database engine: **MySQL 8+ / MariaDB 10.4+** | Storage Engine: **InnoDB** | Charset: **`utf8mb4_unicode_ci`** | Source: `database/schema.sql`.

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
| `avatar` | `VARCHAR(255)` | YES | `NULL` | — | Randomized filename inside `public/uploads/avatars/` |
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
3. **Configure database credentials:**
   ```powershell
   Copy-Item C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\config\database.example.php C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\config\database.php
   ```
   Verify `host` (`127.0.0.1`), `dbname` (`tutorconnect`), `user` (`root`), and `pass` (`''` by default on XAMPP).
4. **Create schema and seed demo data:**
   ```powershell
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\database\schema.sql"
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\database\seed.sql"
   ```
5. **Access the application:**
   - Open `http://localhost/Tutor-Booking-System/tutorconnect/public/`
   - Verify permissions allow PHP to write to `tutorconnect/public/uploads/avatars/` and `tutorconnect/storage/logs/`.
6. **Verify installation via CLI tests:**
   ```powershell
   C:\xampp\php\php.exe tutorconnect/tests/run_tests.php
   C:\xampp\php\php.exe tutorconnect/tests/concurrency_test.php --base-url=http://localhost/Tutor-Booking-System/tutorconnect/public --cleanup
   ```
