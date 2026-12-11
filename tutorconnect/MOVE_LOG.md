# Restructure Move Log

Every file and folder moved or archived during the project root restructure (`tutorconnect_backup_2026-12-11` created prior to changes). Zero files were removed.

| Old Path | New Path | Reason |
|---|---|---|
| `database/` | `sql/` | Rename migrations & seeds folder to match campus-feed layout (all 35 files preserved) |
| `public/assets/` | `assets/` | Move static CSS, JS, and images directly under project root |
| `public/uploads/` | `uploads/` | Move user avatars, course thumbnails, and `.htaccess` no-PHP rules directly under project root |
| `public/index.php` | `index.php` | Move front controller to project root |
| `public/robots.txt` | `robots.txt` | Move `robots.txt` to project root |
| `public/.user.ini` | `.user.ini` | Move PHP upload INI overrides to project root |
| `public/.htaccess` | `_archive/public/.htaccess` | Archive original `public/.htaccess` (merged into root `.htaccess`; `public/` kept with `Require all denied`) |
| `index.php` (`cli-server` block) | Commented out inline (`// archived by restructure`) | Handled by new `router.php` without deleting code |
| `app/Core/helpers.php` (`base_path_url` `/public` strip) | Commented out inline (`// archived by restructure`) | Front controller now runs from project root |
| `README.md` (install/XAMPP/php.ini/cron/SMTP/AI setup) | `SETUP.md` (linked from `README.md`) | Separate setup guide while keeping all content |
| `docs/proposal.md` (Future Work) | `FEATURE_SUGGESTIONS.md` | Dedicated roadmap file from existing proposal & AI log items |
