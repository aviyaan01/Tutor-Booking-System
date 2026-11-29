# AI Collaboration Log

## Session 1 — Initial TutorConnect Implementation
- **Goal:** Scaffold and implement the complete TutorConnect PHP 8 OOP MVC application, MySQL schema/seed data, conflict-proof booking service, Bootstrap 5 UI, vanilla JS Fetch workflows, and CLI test suite.
- **Key Architectural Decisions:**
  - **Dynamic Base URL Routing (`Helpers.php` + `Router.php`):** Derived base URL from `$_SERVER['SCRIPT_NAME']` so the app runs cleanly both under XAMPP subdirectories (`/Tutor-Booking-System/tutorconnect/public/`) and `php -S localhost:8000 -t tutorconnect/public` without editing config files.
  - **Conflict-Proof Double-Booking Prevention (`BookingService.php` + `schema.sql`):** Combined a PDO transaction (`beginTransaction()`), `SELECT ... FOR UPDATE` locks on `tutor_profiles` and overlapping `bookings`, and a nullable `active_lock` column in `UNIQUE KEY uniq_tutor_slot_active (tutor_id, booking_date, start_time, active_lock)` (`1` when active, `NULL` when `cancelled`/`rejected`) so active slots are uniquely enforced by MySQL while cancelled/rejected slots can be re-booked.
  - **Security Hardening:** Used PDO prepared statements with `ATTR_EMULATE_PREPARES => false` everywhere, `password_hash()`/`password_verify()`, `e()` (`htmlspecialchars`) on all HTML outputs, `escapeHtml()` in JS Fetch templates, CSRF token validation (`_csrf` form field & `X-CSRF-Token` header), MIME verification via `finfo` for tutor avatar uploads, and logged errors (`storage/logs/app.log`) with generic user-facing error messages.
  ## Weighted tutor rating
  Wrote the logic myself (queries, formula, update). AI only converted my mysqli calls to PDO to match the Review model.
