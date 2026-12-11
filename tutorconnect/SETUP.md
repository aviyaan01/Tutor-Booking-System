# TutorConnect Setup Guide (XAMPP, PHP Built-In Server, Cron, SMTP & AI)

Complete installation and configuration instructions for running TutorConnect locally on Windows (XAMPP) or Linux/macOS.

---

## 1. Setup on XAMPP (Copy-Paste Steps)

1. **Place the project inside XAMPP's `htdocs` directory** (or run from your workspace folder).

2. **Start Apache and MySQL** in the **XAMPP Control Panel**.

3. **Create your `.env` file and generate `ID_HASH_SALT`:**
   ```powershell
   Copy-Item tutorconnect\.env.example tutorconnect\.env
   C:\xampp\php\php.exe tutorconnect\cli\generate_salt.php
   ```
   Open `tutorconnect/.env` and:
   - Set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` (default XAMPP `root` with blank password works out of the box).
   - Paste the 64-character hex string printed by `cli/generate_salt.php` into `ID_HASH_SALT`.
   - Set `BASE_URL` to match your local URL (e.g. `http://localhost/tutorconnect` for XAMPP Apache, or leave blank for `php -S localhost:8000 router.php`).
   - **Restart Apache** in the XAMPP Control Panel after any Apache/PHP config changes.

4. **Import the database schema, migrations, and seed data (`sql/`):**
   Import `sql/schema.sql` first, then `sql/seed.sql` and feature migrations in order:
   ```powershell
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < tutorconnect\sql\schema.sql"
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < tutorconnect\sql\seed.sql"
   ```
   Feature migrations in `sql/` (import in phpMyAdmin or `mysql.exe` into `tutorconnect`):
   - `courses.sql`, `courses_seed.sql`
   - `verification.sql`, `verification_seed.sql`
   - `monthly_plans.sql`, `monthly_plans_seed.sql`
   - `weekly_availability.sql`, `subscription_management.sql`
   - `password_reset.sql`, `course_reviews.sql`, `favorites.sql`, `reminders.sql`, `messaging.sql`, `coupons.sql`, `certificates.sql`, `contact.sql`, `payment_methods.sql`
   - `ai.sql`, `ai_review_summaries.sql`, `study_plan.sql`, `mcp_readonly.sql`

5. **Open TutorConnect in your browser:**
   - Via XAMPP Apache: `http://localhost/tutorconnect/`
   - Or via PHP's built-in server (from inside `tutorconnect/`):
     ```powershell
     C:\xampp\php\php.exe -S localhost:8000 router.php
     ```
     Then open `http://localhost:8000/`.

---

## 2. Course Video & `php.ini` Setup

Recorded Courses store lesson MP4 videos **outside** web-accessible folders in `storage/videos/<courseId>/` (max **300 MB**, max **2K** `2560x1440`) and course thumbnails in `uploads/courses/` (JPG/PNG/WEBP, max **2 MB**).

1. **Raise PHP upload limits on XAMPP** by editing `C:\xampp\php\php.ini` (Apache `mod_php` ignores `.user.ini`, though `.user.ini` at the project root is included for PHP-FPM/CGI hosts):
   ```ini
   upload_max_filesize = 320M
   post_max_size = 330M
   max_execution_time = 300
   memory_limit = 256M
   ```
   **Restart Apache** in the XAMPP Control Panel after saving `php.ini`.

2. **Verify your PHP limits and storage directories:**
   ```powershell
   C:\xampp\php\php.exe tutorconnect/tests/check_php_limits.php
   ```

---

## 3. SMTP Email Configuration

By default (`MAIL_DRIVER=log` or empty `SMTP_HOST`), outgoing emails are logged safely to `storage/logs/mail.log`. To send real emails via SMTP over built-in PHP sockets:

```env
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=your-account@gmail.com
SMTP_PASS=your-app-password
SMTP_FROM=no-reply@tutorconnect.local
SMTP_SECURE=tls
```

Test your SMTP settings with:
```powershell
C:\xampp\php\php.exe tutorconnect/cli/send_test_mail.php you@example.com
```

---

## 4. AI Assistant `.env` Settings & How to Disable

All AI features are **disabled by default**. To enable them, set these keys in `tutorconnect/.env`:

```env
AI_ENABLED=false
AI_BASE_URL=https://api.openai.com/v1
AI_API_KEY=
AI_MODEL=gpt-4o-mini
AI_TIMEOUT=20
AI_MAX_OUTPUT_TOKENS=600
AI_DAILY_BUDGET_REQUESTS=200
```

- **How to disable AI:** Set `AI_ENABLED=false` or leave `AI_API_KEY=` blank. Every AI feature falls back cleanly to standard non-AI behavior.
- **Test AI connectivity (never prints API key):**
  ```powershell
  C:\xampp\php\php.exe tutorconnect/cli/ai_ping.php
  ```

---

## 5. Maintenance CLI Scripts (Cron / Task Scheduler)

CLI-only maintenance scripts in `tutorconnect/cli/` refuse to run over HTTP (`php_sapi_name() !== 'cli'`):

1. `cli/expire_students.php`: Expires verified student tutors past `student_valid_until`.
2. `cli/cleanup_verification_files.php`: Deletes reviewed verification files older than `VERIFICATION_RETENTION_DAYS` (`30`) and prunes expired tokens/OTPs/rate limits.
3. `cli/send_reminders.php`: Sends 24h and 1h booking reminders (`Notifier` + `Mailer`).
4. `cli/expire_pending_subscriptions.php`: Releases unpaid `pending_payment` holds older than 15 minutes.
5. `cli/expire_subscriptions.php`: Marks overdue subscriptions `expired` and sends 3-day renewal reminders.

### Linux Cron Example
```cron
0 2 * * * /usr/bin/php /var/www/tutorconnect/cli/expire_students.php >> /var/www/tutorconnect/storage/logs/cron.log 2>&1
15 2 * * * /usr/bin/php /var/www/tutorconnect/cli/cleanup_verification_files.php >> /var/www/tutorconnect/storage/logs/cron.log 2>&1
30 2 * * * /usr/bin/php /var/www/tutorconnect/cli/expire_subscriptions.php >> /var/www/tutorconnect/storage/logs/cron.log 2>&1
*/15 * * * * /usr/bin/php /var/www/tutorconnect/cli/send_reminders.php >> /var/www/tutorconnect/storage/logs/cron.log 2>&1
*/5 * * * * /usr/bin/php /var/www/tutorconnect/cli/expire_pending_subscriptions.php >> /var/www/tutorconnect/storage/logs/cron.log 2>&1
```

### Windows Task Scheduler Example
- **Program/script:** `C:\xampp\php\php.exe`
- **Add arguments:** `C:\xampp\htdocs\Tutor-Booking-System\tutorconnect\cli\expire_students.php` (repeat for `cleanup_verification_files.php` daily, and `send_reminders.php` every 15 minutes).

---

## 6. Google OAuth 2.0 / OpenID Connect Setup

Google Sign-In is **disabled by default** (`GOOGLE_AUTH_ENABLED=false`). When disabled, Google buttons are hidden and `/auth/google*` routes return `404`.

### Google Cloud Console Steps
1. Open [Google Cloud Console](https://console.cloud.google.com/) and select or create a project.
2. Go to **APIs & Services → OAuth consent screen**:
   - Choose **External** (or Internal for Google Workspace) and fill in App name (`TutorConnect`) and support/developer contact emails.
   - Add scopes: `openid`, `email`, and `profile` only.
   - **Test users note:** While Publishing status is **Testing**, only emails listed under **Test users** can sign in with Google. Add your test Gmail addresses before testing locally.
3. Go to **APIs & Services → Credentials → Create Credentials → OAuth client ID**:
   - Application type: **Web application**.
   - Add **Authorized redirect URIs** matching how you run the app:
     - PHP built-in server (`router.php`): `http://localhost:8000/auth/google/callback`
     - XAMPP Apache subfolder: `http://localhost/tutorconnect/auth/google/callback`
     - Production (HTTPS required): `https://yourdomain.com/auth/google/callback`
4. Copy the **Client ID** and **Client secret** into `tutorconnect/.env`:
   ```env
   GOOGLE_AUTH_ENABLED=true
   GOOGLE_CLIENT_ID=your-client-id.apps.googleusercontent.com
   GOOGLE_CLIENT_SECRET=your-client-secret
   GOOGLE_REDIRECT_URI=http://localhost:8000/auth/google/callback
   ```
5. Verify configuration and cURL/SSL status (never prints the secret):
   ```powershell
   C:\xampp\php\php.exe tutorconnect/cli/google_ping.php
   ```
