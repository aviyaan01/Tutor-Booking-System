# TutorConnect

A university final project built with **PHP 8 OOP (MVC)**, **MySQL (PDO)**, **Bootstrap 5 (CDN)**, **Chart.js (CDN)**, and **vanilla JavaScript (Fetch API)** — designed to run cleanly on **XAMPP** without Composer dependencies.

## Features

- **Students:** Search verified tutors by subject, maximum hourly rate, minimum rating, teaching mode (`online`, `in_person`, `both`), and keyword; view real-time 1-hour available slots computed from weekly tutor schedules minus active bookings; book slots conflict-free; cancel upcoming bookings; rate completed sessions.
- **Tutors:** Manage bio, hourly rate, teaching mode, location, subjects taught, and optional profile photo upload; configure weekly recurring availability windows (add/pause/delete); accept, reject, or complete incoming booking requests.
- **Admins:** Verify or revoke tutor verification, activate/deactivate user accounts, manage subjects (add/enable/disable/delete), and inspect live booking statistics with Chart.js charts.
- **Conflict-Proof Booking:** Uses a database transaction (`beginTransaction()`), row-level locking (`SELECT ... FOR UPDATE` on tutor profile and overlapping bookings), and a MySQL unique constraint (`UNIQUE KEY uniq_tutor_slot_active (tutor_id, booking_date, start_time, active_lock)`).

## Project Structure

```text
tutorconnect/
  public/
    index.php            # Front controller & route definitions
    .htaccess            # Apache mod_rewrite rules
    assets/css/style.css
    assets/js/app.js     # Fetch API wrapper (with loading spinner) & validation
    uploads/             # Tutor profile photos
  app/
    Core/                # Router, Controller, Database, Session, Csrf, Validator, Helpers
    Controllers/         # Home, Auth, Tutor, Booking, TutorDashboard, Admin
    Models/              # User, TutorProfile, Subject, Availability, Booking, Review
    Services/            # BookingService (slot generation & atomic booking)
    Views/               # Bootstrap 5 mobile-first views & layouts
  config/
    config.php
    database.example.php
    database.php         # Local credentials (gitignored)
  database/
    schema.sql
    seed.sql
  tests/
    run_tests.php
  AI_LOG.md
  README.md
```

## Setup on XAMPP

1. **Copy or clone** the project inside `C:\xampp\htdocs\Tutor-Booking-System` (or point an Apache VirtualHost to `tutorconnect/public`).
2. **Start Apache and MySQL** in the XAMPP Control Panel.
3. **Create and seed the database** (using phpMyAdmin or MySQL CLI):
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root < tutorconnect/database/schema.sql
   C:\xampp\mysql\bin\mysql.exe -u root < tutorconnect/database/seed.sql
   ```
4. **Configure database credentials:** Copy `tutorconnect/config/database.example.php` to `tutorconnect/config/database.php` and verify host/user/password (default XAMPP is `root` with empty password).
5. **Open the app in your browser:**
   - `http://localhost/Tutor-Booking-System/tutorconnect/public/`
   - Or run PHP's built-in server from the project root:
     ```powershell
     C:\xampp\php\php.exe -S localhost:8000 -t tutorconnect/public tutorconnect/public/index.php
     ```
     Then open `http://localhost:8000/`.

## Demo Accounts (Seeded)

All seeded demo accounts use password: `Password123!`

| Role    | Email                         | Notes                                |
|---------|-------------------------------|--------------------------------------|
| Admin   | `admin@tutorconnect.local`    | Full admin dashboard & verification  |
| Tutor   | `maya@tutorconnect.local`     | Verified tutor (Math & Physics)      |
| Tutor   | `alex@tutorconnect.local`     | Verified tutor (CS & Math)           |
| Tutor   | `jordan@tutorconnect.local`   | Unverified tutor (for admin testing) |
| Student | `sara@tutorconnect.local`     | Student with past & upcoming bookings|
| Student | `liam@tutorconnect.local`     | Student account                      |

## Running Automated Tests

```powershell
C:\xampp\php\php.exe tutorconnect/tests/run_tests.php
```
