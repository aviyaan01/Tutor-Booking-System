# TutorConnect (Tutor Booking System) — ১০ মিনিটের ভিডিও প্রেজেন্টেশন গাইড

> এই ডকুমেন্টের প্রতিটি ফাইল পাথ, লাইন নাম্বার ও কোড স্নিপেট সরাসরি `tutorconnect/` কোডবেস থেকে যাচাই করে লেখা হয়েছে। (`tutorconnect_backup_2026-12-11` ব্যাকআপ ফোল্ডার সম্পূর্ণ বাদ দেওয়া হয়েছে।)

---

## ১. প্রজেক্ট সারসংক্ষেপ ও টেক স্ট্যাক

### প্রজেক্টের উদ্দেশ্য
**TutorConnect** হলো একটি সম্পূর্ণ ওয়েব-ভিত্তিক টিউটর বুকিং ও লার্নিং প্ল্যাটফর্ম, যেখানে শিক্ষার্থীরা ভেরিফায়েড বিশ্ববিদ্যালয় টিউটরদের খুঁজে **১২ বা ১৫ ক্লাসের মাসিক প্ল্যান (Monthly Plans)** অথবা **১ ঘণ্টার ট্রায়াল সেশন** বুক করতে পারে, ডাবল-বুকিং ছাড়াই নির্ধারিত সময়ে অনলাইন (Jitsi) বা ইন-পার্সন ক্লাস করতে পারে, বুকিং-ভিত্তিক ডিরেক্ট মেসেজিং করতে পারে এবং টিউটরদের তৈরি রেকর্ডেড ভিডিও কোর্স দেখে অটোমেটিক ভেরিফায়েবল সার্টিফিকেট অর্জন করতে পারে।

### টেক স্ট্যাক (কোড থেকে প্রমাণসহ)
- **Backend Language & Architecture:** **PHP 8 (Pure Custom MVC, Zero Framework/Composer)** — `tutorconnect/index.php` (লাইন ৭৪–৭৫) ও `tutorconnect/app/Core/Router.php`-এ কাস্টম `spl_autoload_register` ও Regex Router। প্রজেক্টে কোনো `composer.json` বা `package.json` নেই।
- **Database:** **MySQL / MariaDB (InnoDB, `utf8mb4`) with 100% PDO Prepared Statements** — `tutorconnect/app/Core/Database.php`, `tutorconnect/config/config.php`, এবং `tutorconnect/sql/*.sql`।
- **Frontend:** **Bootstrap 5.3.3 + Bootstrap Icons 1.11.3 + Vanilla JavaScript (Fetch API)** — `tutorconnect/app/Views/layouts/main.php` (লাইন ৮৪–৮৬), `tutorconnect/assets/css/style.css`, এবং `tutorconnect/assets/js/*.js`।
- **Typography:** **Plus Jakarta Sans + Inter + Noto Sans Bengali** — `tutorconnect/app/Views/layouts/main.php` (লাইন ৮৩)।
- **Authentication:** **Session + Bcrypt (`PASSWORD_DEFAULT`) + Google OAuth 2.0 / OIDC (PKCE `S256` via PHP cURL)** — `tutorconnect/app/Controllers/AuthController.php`, `tutorconnect/app/Services/GoogleOAuth.php` (Firebase ব্যবহার করা হয়নি)।
- **AI Service:** **OpenAI-compatible `/chat/completions` REST API via PHP cURL** (ডিফল্ট `gpt-4o-mini`, `.env`-এ Gemini OpenAI-compatible endpoint-ও সাপোর্ট করে) — `tutorconnect/app/Services/AiClient.php` (লাইন ১–৯০) ও `tutorconnect/config/config.php` (লাইন ১৫৮–১৮০)।
- **Real-time / Extra:** Short-polling (`GET /api/messages/{id}` প্রতি ৫ সেকেন্ডে), Built-in PHP socket SMTP Mailer (`app/Services/Mailer.php`), এবং Python Read-Only MCP Server (`tutorconnect/mcp/`)।

---

## ২. ফোল্ডার ট্রি

```text
tutorconnect/
├── index.php                # Front Controller: সিকিউরিটি হেডার, CSP, .env লোড, Session ও Router ডিসপ্যাচ
├── router.php               # PHP built-in dev server (`php -S localhost:8000 router.php`) রাউটার ও প্রাইভেট পাথ ব্লকার
├── .htaccess                # Apache rewrite ও fail-closed প্রাইভেট পাথ ডিনাই রুল
├── .env / .env.example      # ডাটাবেজ, AI, SMTP, পেমেন্ট ও Google OAuth কনফিগ ভ্যারিয়েবল
├── config/                  # config.php — সব env() কনস্ট্যান্ট ডিফাইন করে
├── app/
│   ├── routes.php           # সব Web ও `/api/*` রাউট ডেফিনিশন
│   ├── Core/                # Router, Controller, Model, Database, Session, Csrf, Env, Validator, helpers.php
│   ├── Controllers/         # AuthController, GoogleAuthController, MessageController, TutorController, SubscriptionController ইত্যাদি
│   ├── Models/              # User, UserIdentity, TutorProfile, Conversation, Message, Booking, Subscription ইত্যাদি
│   ├── Services/            # GoogleOAuth, AiClient, AiGuard, AiTutorSearchService, BookingService, SubscriptionService, RateLimiter, LoginThrottle, Notifier, Mailer
│   ├── Exceptions/          # GoogleOAuthException, SlotUnavailableException ইত্যাদি
│   └── Views/               # layouts/main.php, partials/, auth/, home/, tutors/, courses/, messages/, student/, tutor/, admin/, pages/, errors/
├── assets/
│   ├── css/style.css        # পুরো "Paper & Ink" ডিজাইন সিস্টেম, Light/Dark থিম ও CSS অ্যানিমেশন
│   ├── js/                  # app.js, auth.js, tutors.js, messages.js, notifications.js, profile.js ইত্যাদি
│   └── img/                 # লোগো, favicon, og-default.png
├── sql/                     # schema.sql, google_auth.sql, messages.sql, monthly_plans.sql, ai.sql ইত্যাদি মাইগ্রেশন ও seed
├── uploads/                 # পাবলিক আপলোড (avatars/, courses/) — PHP execution .htaccess দিয়ে ব্লক করা
├── storage/                 # প্রাইভেট স্টোরেজ: videos/, verification/, logs/app.log, cache/ai/
├── cli/                     # CLI-only স্ক্রিপ্ট: google_ping.php, ai_ping.php, send_reminders.php, expire_subscriptions.php ইত্যাদি
├── tests/                   # অটোমেটেড CLI টেস্ট স্যুট: run_tests.php, google_oauth_test.php, google_flow_test.php, ai_*_test.php ইত্যাদি
├── docs/                    # schema.dbml, technical.md, user_guide.md, proposal.md
├── mcp/                     # আলাদা Python Read-Only MCP সার্ভার (Claude Desktop ইন্টিগ্রেশনের জন্য)
├── public/                  # পুরোনো ফোল্ডার, `.htaccess` (`Require all denied`) দিয়ে ব্লক করা
└── _archive/                # রি-স্ট্রাকচারের সময় সংরক্ষিত পুরোনো ফাইল (ওয়েব থেকে ব্লক করা)
```

---

## ৩. ১০ মিনিটের ভিডিওর টাইম-প্ল্যান টেবিল

| ক্রম | বিষয় | সময় (মিনিট) | মোট সময় (টাইমলাইন) | মূল যে ফাইল স্ক্রিনে দেখাবেন |
|---|---|---|---|---|
| ১ | ইন্ট্রো ও Project Overview + Routing | ১.৫ মিনিট | 0:00 – 1:30 | `index.php`, `app/Core/Router.php`, `app/routes.php` |
| ২ | Google Authentication (PKCE + Linking) | ১.৫ মিনিট | 1:30 – 3:00 | `GoogleOAuth.php`, `GoogleAuthController.php`, `google_button.php` |
| ৩ | Login, Logout, Session & Route Protection | ১.৫ মিনিট | 3:00 – 4:30 | `AuthController.php`, `Session.php`, `Controller.php` |
| ৪ | অ্যানিমেশন (CSS Keyframes & Scroll Reveal) | ১.০ মিনিট | 4:30 – 5:30 | `assets/css/style.css`, `assets/js/app.js` |
| ৫ | টু-ওয়ে মেসেজিং সিস্টেম + ফ্লোচার্ট | ১.৫ মিনিট | 5:30 – 7:00 | `MessageController.php`, `messages.js`, `sql/messages.sql` |
| ৬ | AI Tutor Finder (Prompt, Schema, Fallback) | ১.৫ মিনিট | 7:00 – 8:30 | `AiClient.php`, `AiTutorSearchService.php`, `tutors.js` |
| ৭ | Booking / Monthly Plans + DB + সমাপনী | ১.৫ মিনিট | 8:30 – 10:00 | `SubscriptionService.php`, `BookingService.php`, `docs/schema.dbml` |

---

## ৪. ফিচার অনুযায়ী বিস্তারিত গাইড

---

### ১. পুরো কোডবেস কীভাবে তৈরি হয়েছে (Project Overview, Entry Point & Routing)

- 📁 **ফোল্ডারের পাথ:** `tutorconnect/` এবং `tutorconnect/app/Core/`
- 📄 **ফাইলের নাম:** `index.php`, `app/Core/Router.php`, `app/routes.php`
- 🔢 **লাইন নাম্বার:**
  - `tutorconnect/index.php`: লাইন **৯–১৭** (প্রাইভেট ফোল্ডার ব্লক), লাইন **৪৩–৬৮** (Security Headers + CSP), লাইন **১৯৩–২১৫** (Session + Router dispatch)
  - `tutorconnect/app/Core/Router.php`: লাইন **১১৭–১৪০** (অটোমেটিক CSRF চেক + Regex রাউট ম্যাচিং)
- 🔑 **সার্চ কিওয়ার্ড:** `Content-Security-Policy`, `Session::start()`, `$router->dispatch`, `Csrf::extractFromRequest`
- 💻 **গুরুত্বপূর্ণ কোড স্নিপেট (`tutorconnect/index.php`, লাইন ২০০–২১৫):**
```php
$router = new Router();
require __DIR__ . '/app/routes.php';

$requestMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$rawUriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
// ... base path বাদ দিয়ে $requestPath তৈরি হয়
$router->dispatch($requestMethod, $requestPath);
```
- 🗣️ **ভিডিও স্ক্রিপ্ট:**
  > *"স্যার, আমাদের প্রজেক্টটি কোনো Laravel বা Composer প্যাকেজ ছাড়াই Pure PHP 8 MVC আর্কিটেকচারে তৈরি। সব রিকোয়েস্ট প্রথমে `index.php` ফ্রন্ট কন্ট্রোলারে আসে। এখানে শুরুতেই `.env` ও `app/`-এর মতো প্রাইভেট পাথ ব্লক করা হয় এবং strict CSP হেডার সেট হয়। এরপর `Router.php` সব `POST` রিকোয়েস্টে অটোমেটিক CSRF টোকেন যাচাই করে কন্ট্রোলারে পাঠায়।"*
- ⚙️ **কীভাবে কাজ করে:** ব্রাউজার → `index.php` (`.env` লোড + Security Headers + `Session::start()` + `Session::enforceActiveUser()`) → `app/routes.php` লোড → `Router::dispatch()` → সংশ্লিষ্ট `Controller@method` → `Model` (PDO) → `View` (`layouts/main.php`)।
- ⏱️ **সময়:** ১.৫ মিনিট

---

### ২. Google Authentication

> **নোট:** এখানে **Firebase ব্যবহার করা হয়নি**; বরং Pure PHP `cURL` দিয়ে সার্ভার-সাইড **OAuth 2.0 / OpenID Connect (Authorization Code + PKCE `S256`)** ইমপ্লিমেন্ট করা হয়েছে।

- 📁 **ফোল্ডারের পাথ:** `tutorconnect/app/Services/`, `tutorconnect/app/Controllers/`, `tutorconnect/app/Views/partials/`, `tutorconnect/config/`, `tutorconnect/sql/`
- 📄 **ফাইলের নাম:** `GoogleOAuth.php`, `GoogleAuthController.php`, `google_button.php`, `config/config.php`, `sql/google_auth.sql`
- 🔢 **লাইন নাম্বার:**
  - `tutorconnect/app/Views/partials/google_button.php`: লাইন **১–২২** ("Continue with Google" বাটন)
  - `tutorconnect/app/Services/GoogleOAuth.php`: লাইন **১৬–২০** (Google Endpoints), লাইন **৬৪–৯৫** (`buildAuthUrl` — PKCE `S256`, `state`, `nonce`)
  - `tutorconnect/app/Controllers/GoogleAuthController.php`: লাইন **৪৩–৬৫** (`start()`), লাইন **৩৯১–৫৭০** (`processCallback`), লাইন **২১৮–৩২৮** (`processComplete` নতুন ইউজার), লাইন **৩৮০–৫৫০** (`processLink` পুরোনো ইউজার)
  - `tutorconnect/config/config.php`: লাইন **১৮১–১৯৪** (`GOOGLE_AUTH_ENABLED`, `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`)
- 🔑 **সার্চ কিওয়ার্ড:** `AUTH_ENDPOINT`, `buildAuthUrl`, `processCallback`, `createWithGoogle`, `GOOGLE_AUTH_ENABLED`
- 💻 **গুরুত্বপূর্ণ কোড স্নিপেট (`tutorconnect/app/Services/GoogleOAuth.php`, লাইন ৭০–৯২):**
```php
$state = bin2hex(random_bytes(32));
$codeVerifier = $this->base64UrlEncode(random_bytes(32));
$codeChallenge = $this->base64UrlEncode(hash('sha256', $codeVerifier, true));
$nonce = bin2hex(random_bytes(16));
```
- 🗣️ **ভিডিও স্ক্রিপ্ট:**
  > *"স্যার, Google Sign-In-এর জন্য আমরা কোনো থার্ড-পার্টি SDK ছাড়াই Pure PHP `cURL`-এ PKCE (`S256`) ফ্লো ব্যবহার করেছি। `/login` ও `/signup`-এ `google_button.php` থেকে ইউজার `/auth/google`-এ ক্লিক করলে `GoogleOAuth::buildAuthUrl()` সেশনে `state`, `nonce` আর `code_verifier` সেভ করে Google-এ পাঠায়। ফিরে এলে আমরা Google ID (`sub`), নাম ও ভেরিফায়েড ইমেইল নিয়ে `user_identities` ও `users` টেবিলে সেভ করি। আর ছবি হটলিঙ্ক করা হয় না strict CSP-র কারণে।"*
- ⚙️ **কীভাবে কাজ করে:**
  1. বাটন (`partials/google_button.php`) → `GET /auth/google` (`GoogleAuthController::start()`) → Google Consent Screen।
  2. Google ফিরে পাঠায় `GET /auth/google/callback`-এ → `GoogleOAuth::handleCallback()` টোকেন এক্সচেঞ্জ করে `sub`, `email` (`email_verified === true`), `name` বের করে।
  3. **৩টি কেস:** (ক) `user_identities`-এ আগে থেকে থাকলে সরাসরি লগইন, (খ) নতুন ইমেইল হলে `/auth/google/complete`-এ Role (`student`/`tutor`) নিয়ে `users` (`password_hash=NULL`, `auth_source='google'`) + `user_identities` তৈরি, (গ) লোকাল অ্যাকাউন্ট আগে থেকেই থাকলে `/auth/google/link`-এ পাসওয়ার্ড যাচাই করে লিঙ্ক।
  4. **Environment Variables:** `tutorconnect/.env` ও `.env.example`-এ `GOOGLE_AUTH_ENABLED`, `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` রাখা আছে (`config/config.php` লাইন ১৮১–১৯৪ থেকে পড়া হয়)।
- ⏱️ **সময়:** ১.৫ মিনিট

---

### ৩. Login ও Logout (ও Protected Routes)

- 📁 **ফোল্ডারের পাথ:** `tutorconnect/app/Controllers/`, `tutorconnect/app/Core/`
- 📄 **ফাইলের নাম:** `AuthController.php`, `Session.php`, `Controller.php`
- 🔢 **লাইন নাম্বার:**
  - `tutorconnect/app/Controllers/AuthController.php`: লাইন **৪৬–১১৩** (`login()`), লাইন **২০৭–২১৫** (`logout()`)
  - `tutorconnect/app/Core/Session.php`: লাইন **১১৫–১৪১** (`setUser()`, `setSessionVersion()`), লাইন **১৪৭–১৭৭** (`enforceActiveUser()`)
  - `tutorconnect/app/Core/Controller.php`: লাইন **১৭৫–২৪৯** (`requireLogin()`, `requireRole()`)
- 🔑 **সার্চ কিওয়ার্ড:** `public function login`, `public function logout`, `Session::setUser`, `requireLogin`, `requireRole`
- 💻 **গুরুত্বপূর্ণ কোড স্নিপেট (`tutorconnect/app/Controllers/AuthController.php`, লাইন ৯৮–১০৬ ও ২০৭–২১৫):**
```php
$throttle->clear($email, $ip);
Session::setUser($user); // ভেতরে Session::regenerate() করে
Session::setSessionVersion($userModel->getSessionVersion((int) $user['id']));
$this->redirectByRole($user['role']);

// Logout:
$this->requireCsrf(false);
Session::logout();
Session::start();
Session::regenerate();
```
- 🗣️ **ভিডিও স্ক্রিপ্ট:**
  > *"লগইনের সময় `AuthController::login()` প্রথমে `LoginThrottle` দিয়ে ৫ বার ভুল পাসওয়ার্ডের পর ১৫ মিনিট ব্লক চেক করে। এরপর `password_verify()` মিললে `Session::setUser()` সেশন আইডি রিজেনারেট করে যাতে Session Fixation না হয়, এবং রোল অনুযায়ী Student, Tutor বা Admin ড্যাশবোর্ডে পাঠায়। লগআউটে CSRF চেক করে `Session::logout()` সব সেশন ডেটা ক্লিয়ার করে। আর প্রতিটা প্রাইভেট পেজ `requireLogin()` বা `requireRole()` দিয়ে প্রোটেক্টেড।"*
- ⚙️ **কীভাবে কাজ করে:**
  - **Auth State:** `$_SESSION['user']`-এ শুধু `id`, `name`, `email`, `role`, `avatar`, `dark_mode` থাকে (`Session.php` লাইন ১২০–১২৭)। প্রতি রিকোয়েস্টে `index.php` লাইন ১৯৫-এ `Session::enforceActiveUser()` ডাটাবেজ থেকে চেক করে ইউজার সাসপেন্ড হয়েছে কি না বা `_session_version` বদলেছে কি না।
  - **Protected Routes:** কন্ট্রোলারের শুরুতে `$this->requireLogin()` বা `$this->requireRole(['tutor'])` কল করা হয় (`Controller.php` লাইন ১৭৫–২৪৯); লগইন না থাকলে `/login`-এ পাঠায়, রোল না মিললে `403` দেখায়।
- ⏱️ **সময়:** ১.৫ মিনিট

---

### ৪. অ্যানিমেশন (বিশেষ করে Blink / Pulse ও Scroll Reveal)

> **নোট:** এখানে **Framer Motion বা কোনো JS অ্যানিমেশন লাইব্রেরি ব্যবহার করা হয়নি** (Zero Node/npm)। সব অ্যানিমেশন **Pure CSS `@keyframes` + Vanilla JS `IntersectionObserver`** দিয়ে করা হয়েছে।

- 📁 **ফোল্ডারের পাথ:** `tutorconnect/assets/css/`, `tutorconnect/assets/js/`
- 📄 **ফাইলের নাম:** `style.css`, `app.js`
- 🔢 **লাইন নাম্বার:**
  - `tutorconnect/assets/css/style.css`:
    - লাইন **৩০৮৬–৩০৯২**: `tc-skeleton-pulse` (**ব্লিঙ্ক/পালস অ্যানিমেশন** — লোডিং স্কেলেটন কার্ডে `opacity` ১ থেকে ০.৪৫ হয়ে ব্লিঙ্ক করে)
    - লাইন **২৪৯–২৫৫**: `tc-fade-in` (অ্যালার্ট/কার্ড ফেড-ইন)
    - লাইন **২৬২** ও **১০৭২**: `tc-toast-in` (নোটিফিকেশন টোস্ট স্লাইড-ইন)
    - লাইন **৭০২৭–৭০৫৩**: `tc-check-stroke` (চেকআউট সাকসেস চেকমার্ক SVG ড্রয়িং অ্যানিমেশন + `@media (prefers-reduced-motion: reduce)`)
  - `tutorconnect/assets/js/app.js`: লাইন **৩১৫–৩৩৫** (আনুমানিক শেষ পর্যন্ত) — `.tc-reveal` স্ক্রল রিভিল (`IntersectionObserver`)
- 🔑 **সার্চ কিওয়ার্ড:** `tc-skeleton-pulse`, `tc-fade-in`, `tc-toast-in`, `tc-check-stroke`, `tc-reveal`
- 💻 **গুরুত্বপূর্ণ কোড স্নিপেট (`tutorconnect/assets/css/style.css`, লাইন ৩০৮৬–৩০৯২):**
```css
.tc-skeleton-card {
    animation: tc-skeleton-pulse 1.5s ease-in-out infinite;
}
@keyframes tc-skeleton-pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.45; }
}
```
- 🗣️ **ভিডিও স্ক্রিপ্ট:**
  > *"স্যার, কোনো ভারী অ্যানিমেশন লাইব্রেরি ছাড়াই আমরা Pure CSS `@keyframes` ব্যবহার করেছি। ডেটা লোড হওয়ার সময় যে ব্লিঙ্কিং/পালসিং ইফেক্ট দেখা যায়, সেটা `style.css`-এর `tc-skeleton-pulse` কি-ফ্রেম দিয়ে করা। এছাড়া হোম পেজের সেকশনগুলোতে `app.js`-এর `IntersectionObserver` দিয়ে `tc-reveal` ফেড-ইন, টোস্টের জন্য `tc-toast-in`, আর পেমেন্ট সাকসেস পেজে `tc-check-stroke` অ্যানিমেশন আছে। অ্যাক্সেসিবিলিটির জন্য `prefers-reduced-motion` অন থাকলে অ্যানিমেশন বন্ধ থাকে।"*
- ⚙️ **অন্যান্য সব অ্যানিমেশনের তালিকা:**
  1. **Blink/Pulse Loading:** `.tc-skeleton-card` → `@keyframes tc-skeleton-pulse` (`style.css` লাইন ৩০৮৬–৩০৯২)
  2. **Card Hover Lift:** `.tc-card-hover:hover` (`transform: translateY(...)`, `transition`)
  3. **Fade-in:** `@keyframes tc-fade-in` (`style.css` লাইন ২৪৯–২৫৫)
  4. **Toast Pop-in:** `@keyframes tc-toast-in` (`style.css` লাইন ২৬২, ১০৭২)
  5. **Scroll Reveal:** `.tc-reveal` + `IntersectionObserver` (`app.js` লাইন ৩১৫)
  6. **Payment Checkmark:** `@keyframes tc-check-stroke` (`style.css` লাইন ৭০২৭–৭০৫৩)
- ⏱️ **সময়:** ১.০ মিনিট

---

### ৫. মেসেজিং সিস্টেম (দুই দিক থেকে: Student ↔ Tutor)

> **নোট:** ডিরেক্ট চ্যাট **Student এবং Tutor**-এর মধ্যে কাজ করে (Admin শুধু রিপোর্ট করা মেসেজ রিভিউ করতে পারে; Admin-এর সাথে লাইভ চ্যাট নয়)।

- 📁 **ফোল্ডারের পাথ:** `tutorconnect/app/Controllers/`, `tutorconnect/app/Models/`, `tutorconnect/assets/js/`, `tutorconnect/sql/`
- 📄 **ফাইলের নাম:** `MessageController.php`, `Conversation.php`, `Message.php`, `messages.js`, `sql/messages.sql`
- 🔢 **লাইন নাম্বার:**
  - `tutorconnect/app/Controllers/MessageController.php`: লাইন **২৫–৪২** (`index()`), লাইন **৪৯–১২৫** (`start()`), লাইন **১৮৯–২৩২** (`apiPoll()`), লাইন **২৩৭–৩০৭** (`apiSend()` — প্রতি মিনিটে সর্বোচ্চ ২০ মেসেজ লিমিট)
  - `tutorconnect/assets/js/messages.js`: লাইন **১২–৯০** (DOM `textContent` দিয়ে সেফ রেন্ডারিং ও পোলিং সেটআপ)
  - `tutorconnect/sql/messages.sql`: লাইন **৬–৩০** (`conversations` ও `messages` টেবিল স্কিমা)
- 🔑 **সার্চ কিওয়ার্ড:** `apiSend`, `apiPoll`, `listAfter`, `preSalesStatus`, `RATE_LIMIT_MAX`
- 💻 **গুরুত্বপূর্ণ কোড স্নিপেট (`tutorconnect/app/Controllers/MessageController.php`, লাইন ২১৩–২২৭ ও ২৯৭–৩০২):**
```php
// রিসিভ/পোলিং:
$newMessages = $msgModel->listAfter($convId, $afterId, 100);
$msgModel->markIncomingRead($convId, $userId);
$this->json(true, 'Messages loaded.', ['messages' => ..., 'unread_total' => $unreadTotal]);

// পাঠানো:
$limiter->hit($rateKey);
$message = (new Message())->create($convId, $userId, $cleanText);
```
- 🗣️ **ভিডিও স্ক্রিপ্ট:**
  > *"আমাদের মেসেজিং সিস্টেম সম্পূর্ণ টু-ওয়ে—Student এবং Tutor দুই দিক থেকেই কাজ করে। টিউটরের প্রোফাইলে 'Message tutor' বা বুকিং কার্ড থেকে `POST /messages/start` হিট করে কনভার্সেশন খোলা যায়। সাবস্ক্রাইব করার আগে স্টুডেন্ট সর্বোচ্চ ৩টি প্রি-সেলস প্রশ্ন করতে পারে, আর টিউটর রিপ্লাই দিলেই আনলিমিটেড চ্যাট খোলে। মেসেজ পাঠালে Fetch API দিয়ে `POST /api/messages/{id}` ডাটাবেজে সেভ করে, আর অপর প্রান্তে `messages.js` প্রতি ৫ সেকেন্ডে ট্যাব ভিজিবল থাকলে `GET /api/messages/{id}?after=<lastId>` পোল করে নতুন মেসেজ আনে।"*
- ⚙️ **ডেটা স্ট্রাকচার (`sql/messages.sql`):**
  - `conversations`: `id`, `student_id`, `tutor_id` (`UNIQUE(student_id, tutor_id)`), `last_message_at`, `created_at`
  - `messages`: `id`, `conversation_id` (FK), `sender_id` (FK), `body` (`VARCHAR(1000)`, প্লেইন টেক্সট), `read_at` (`NULL` বা datetime), `created_at`
- **টেক্সট ফ্লোচার্ট (Send → Receive):**
```text
[Sender UI: #chatComposeForm]
   │  (Submit + X-CSRF-Token)
   ▼
[messages.js] ──POST /api/messages/{id}──▶ [MessageController::apiSend()]
                                                │ 1. Participant & Active check
                                                │ 2. Pre-sales (max 3) & RateLimiter (20/min)
                                                │ 3. Message::sanitizeBody() (No HTML)
                                                ▼
                                           [MySQL: messages + conversations.last_message_at]
                                                ▲
                                                │ 4. SELECT WHERE id > ?after
[Receiver: messages.js] ◀──JSON (5s poll)── [MessageController::apiPoll()]
   │  (DOM textContent দিয়ে বাবল তৈরি + Read receipt আপডেট)
   ▼
[Receiver UI: #chatMessagesList]
```
- ⏱️ **সময়:** ১.৫ মিনিট

---

### ৬. AI Integration (Smart Tutor Finder)

- 📁 **ফোল্ডারের পাথ:** `tutorconnect/app/Services/`, `tutorconnect/assets/js/`, `tutorconnect/config/`
- 📄 **ফাইলের নাম:** `AiClient.php`, `AiTutorSearchService.php`, `tutors.js`, `config/config.php`
- 🔢 **লাইন নাম্বার:**
  - `tutorconnect/app/Services/AiClient.php`: লাইন **২৫৯–৩৫০** (`complete()` — টোকেন ক্যাপ, `AiGuard` রেট/বাজেট লিমিট, ৫xx রিট্রাই, `ai_requests` মেটাডাটা লগ)
  - `tutorconnect/app/Services/AiTutorSearchService.php`: লাইন **১৫১–২০৮** (`$schema` ও `$instruction` সিস্টেম প্রম্পট), লাইন **২৫৭–৩৫৫** (`executeSearchAndFormat` + Soft-filter relaxation), লাইন **৪৩২–৫১৫** (Top-3 "Why this tutor" ব্যাখ্যা)
  - `tutorconnect/assets/js/tutors.js`: লাইন **৯৩৩** ও **১১৮৮** (`aiTutorSearchForm` ও `fetch('api/ai/tutor-search')`)
  - `tutorconnect/config/config.php`: লাইন **১৫৮–১৮০** (`AI_ENABLED`, `AI_BASE_URL`, `AI_API_KEY`, `AI_MODEL`, `AI_TIMEOUT`, `AI_DAILY_BUDGET_REQUESTS`)
- 🔑 **সার্চ কিওয়ার্ড:** `completeJson`, `$instruction`, `SOFT_RELAX_ORDER`, `parseMoneyValue`, `api/ai/tutor-search`
- 💻 **গুরুত্বপূর্ণ কোড স্নিপেট (`tutorconnect/app/Services/AiTutorSearchService.php`, লাইন ১৯২–১৯৮):**
```php
$instruction = implode("\n", [
    'Extract tutor search filters from the student request (English or Bangla).',
    'Use ONLY subject IDs from active_subjects in DATA. If no subject is named (e.g. "under 4000"), return [].',
    'Weekdays use ISO integers: 1=Monday, 2=Tuesday, ... 7=Sunday.',
    'Return JSON object with keys: {"subject_ids": int[], "max_monthly_price": int|string|null, ...}'
]);
```
- 🗣️ **ভিডিও স্ক্রিপ্ট:**
  > *"স্যার, আমাদের AI অ্যাসিস্ট্যান্ট কখনো সরাসরি কোনো বুকিং বা পেমেন্ট করে না—এটা শুধু সাজেশন ও ফিল্টার তৈরি করে। `/tutors` পেজে বাংলা বা ইংরেজিতে লিখলে `tutors.js` রিকোয়েস্ট পাঠায় `POST /api/ai/tutor-search`-এ। `AiTutorSearchService` সিস্টেম প্রম্পট ও ডাটাবেজের অ্যাক্টিভ সাবজেক্ট লিস্ট `AiClient` দিয়ে OpenAI-compatible API-তে পাঠায়। রেসপন্স JSON ভ্যালিডেশনের পর আসল ডাটাবেজ সার্চ চলে, আর বাজেট বা সাবজেক্টের মতো Hard ফ্যাক্টর কখনোই চুপচাপ ছাড় দেওয়া হয় না।"*
- ⚙️ **গুরুত্বপূর্ণ ডিটেইলস:**
  - **API Key কোথায়:** `tutorconnect/.env` (`AI_API_KEY`) এবং `config/config.php` (লাইন ১৬৬–১৬৮)। কখনো ব্রাউজার বা লগে যায় না।
  - **Matching & Ranking:** AI থেকে পাওয়া `subject_ids`, `max_monthly_price` (বাংলা `৪০০০`, `4k`, `4 হাজার` পার্স হয় `parseMoneyValue()`-এ), `mode` ইত্যাদি দিয়ে `TutorProfile::searchPaginated()` চলে। কোনো র‍্যান্ডম shuffle নেই—বাজেট থাকলে `price_asc` + `rating`, আর সাবজেক্ট থাকলে `rating` + `price` অনুযায়ী সাজানো হয়। এরপর টপ ৩ টিউটরের জন্য ১ লাইনের `"Why this tutor"` (`tutor_why`, লাইন ৪৮৯) তৈরি হয়ে UI-তে চিপসহ দেখানো হয়।
  - **Fallback & Error Handling:** `AI_ENABLED=false`, API ডাউন, বা রেট-লিমিট হলে সাইট ভাঙে না—`AiTutorSearchService` স্বয়ংক্রিয়ভাবে নরমাল Keyword Search চালিয়ে রেজাল্ট দেখায়।
- ⏱️ **সময়:** ১.৫ মিনিট

---

### ৭. অন্যান্য গুরুত্বপূর্ণ ফিচার (Booking / Monthly Plans & DB)

- 📁 **ফোল্ডারের পাথ:** `tutorconnect/app/Services/`, `tutorconnect/docs/`
- 📄 **ফাইলের নাম:** `SubscriptionService.php`, `BookingService.php`, `schema.dbml`
- 🔢 **লাইন নাম্বার:**
  - `tutorconnect/app/Services/BookingService.php`: লাইন **৩৬–১২০** (`book()` — স্লট `FOR UPDATE` লক ও ভেন্যু ভ্যালিডেশন)
  - `tutorconnect/app/Services/SubscriptionService.php`: লাইন **৫৭–২০০** (`createPendingSubscription()` — ১২/১৫ ক্লাস অ্যাটমিক রিজার্ভেশন, সর্বোচ্চ ৪২ দিন স্প্যান)
- 🔑 **সার্চ কিওয়ার্ড:** `createPendingSubscription`, `FOR UPDATE`, `active_slot_id`, `SubscriptionConflictException`
- 💻 **গুরুত্বপূর্ণ কোড স্নিপেট (`tutorconnect/app/Services/BookingService.php`, লাইন ৪৫–৪৬):**
```php
$driver = (string) $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
$forUpdate = $driver === 'sqlite' ? '' : ' FOR UPDATE';
```
- 🗣️ **ভিডিও স্ক্রিপ্ট:**
  > *"প্রজেক্টের সবচেয়ে বড় শক্তি হলো এর Double-Booking Prevention। স্টুডেন্ট যখন ১২ বা ১৫ ক্লাসের মাসিক প্ল্যান বুক করে, `SubscriptionService` পুরো ট্রানজ্যাকশনের ভেতর `SELECT ... FOR UPDATE` দিয়ে টিউটরের স্লট লক করে নেয় এবং `bookings` টেবিলে `UNIQUE(active_slot_id)` থাকে। কোনো ১টা তারিখ খালি না থাকলে পুরোটা রোলব্যাক হয়ে `409 Conflict` দেয়। এছাড়াও রয়েছে রেকর্ডেড ভিডিও কোর্স (HTTP Range streaming), অটোমেটিক PDF সার্টিফিকেট, কুপন কোড, এবং টিউটর ভেরিফিকেশন সিস্টেম।"*
- ⚙️ **মূল ফিচারসমূহের সারসংক্ষেপ:**
  - **Monthly Plans (`pending_payment` → `active` → `completed` / `cancelled` / `expired`):** ১৫ মিনিটে অটো-এক্সপায়ার (`cli/expire_pending_subscriptions.php`), ২ বার রিশেডিউল (ক্লাসের ১২ ঘণ্টা আগে)।
  - **Simulated Payments:** Card, bKash, Rocket, Upay — দাম সবসময় DB থেকে পড়া হয়।
  - **Courses & Certificates:** ১ বা ততোধিক লেসন দেখলে রিভিউ, ১০০% শেষ হলে `GET /certificate/{code}`।
  - **Tutor Verification:** Email + Phone OTP + University Email / ID Document (`storage/verification/`-এ প্রাইভেটভাবে সংরক্ষিত)।
- ⏱️ **সময়:** ১.৫ মিনিট

---

## ৫. "ফাইল ইনডেক্স" টেবিল

| ফিচার | ফোল্ডার | ফাইলের নাম | লাইন রেঞ্জ | কিওয়ার্ড (`Ctrl+F`) |
|---|---|---|---|---|
| Entry & CSP | `tutorconnect/` | `index.php` | 9–68, 193–215 | `Content-Security-Policy` |
| Custom Router & CSRF | `tutorconnect/app/Core/` | `Router.php` | 117–140 | `Csrf::extractFromRequest` |
| All Routes | `tutorconnect/app/` | `routes.php` | 12–130 | `$router->get` |
| Google OAuth Client | `tutorconnect/app/Services/` | `GoogleOAuth.php` | 16–95 | `buildAuthUrl` |
| Google Flow Controller | `tutorconnect/app/Controllers/` | `GoogleAuthController.php` | 43–65, 218–570 | `processCallback` |
| Google Button UI | `tutorconnect/app/Views/partials/` | `google_button.php` | 1–22 | `Continue with Google` |
| Login & Logout | `tutorconnect/app/Controllers/` | `AuthController.php` | 46–113, 207–215 | `public function login` |
| Session & Auth Guard | `tutorconnect/app/Core/` | `Session.php` | 115–177 | `enforceActiveUser` |
| Role / Login Guard | `tutorconnect/app/Core/` | `Controller.php` | 175–249 | `requireRole` |
| Blink & CSS Animations | `tutorconnect/assets/css/` | `style.css` | 249–262, 3086–3092, 7027–7053 | `tc-skeleton-pulse` |
| Scroll Reveal JS | `tutorconnect/assets/js/` | `app.js` | 315–335 (আনুমানিক) | `tc-reveal` |
| Two-Way Messaging API | `tutorconnect/app/Controllers/` | `MessageController.php` | 25–125, 189–307 | `apiPoll`, `apiSend` |
| Chat Polling JS | `tutorconnect/assets/js/` | `messages.js` | 12–90 | `createMessageElement` |
| Messaging DB Schema | `tutorconnect/sql/` | `messages.sql` | 6–30 | `uq_conversations_student_tutor` |
| AI Client & Guardrails | `tutorconnect/app/Services/` | `AiClient.php` | 25–90, 259–350 | `complete(` |
| AI Tutor Search & Why | `tutorconnect/app/Services/` | `AiTutorSearchService.php` | 151–208, 257–355, 432–515 | `SOFT_RELAX_ORDER` |
| AI Search Frontend | `tutorconnect/assets/js/` | `tutors.js` | 933, 1188 | `aiTutorSearchForm` |
| Atomic Slot Booking | `tutorconnect/app/Services/` | `BookingService.php` | 36–120 | `FOR UPDATE` |
| Monthly Subscription | `tutorconnect/app/Services/` | `SubscriptionService.php` | 57–200 | `createPendingSubscription` |

---

## ৬. স্যার সম্ভাব্য যে প্রশ্নগুলো করতে পারেন (১০টি) ও উত্তর

1. **প্রশ্ন:** কোনো ফ্রেমওয়ার্ক (Laravel/Symfony) ছাড়াই কীভাবে রাউটিং আর অটোলোডিং করেছো?
   - **উত্তর:** `index.php`-এ `spl_autoload_register` দিয়ে `App\` নেমস্পেস থেকে ফাইল লোড হয়, আর `app/Core/Router.php` HTTP method ও regex দিয়ে URL ম্যাচ করে কন্ট্রোলারে পাঠায়।
2. **প্রশ্ন:** একসাথে দুজন স্টুডেন্ট একই স্লটে ক্লিক করলে ডাবল বুকিং আটকাবে কীভাবে?
   - **উত্তর:** শুধু PHP চেক নয়, ডাটাবেজ ট্রানজ্যাকশনের ভেতর `SELECT ... FOR UPDATE` দিয়ে রো লক করি এবং `bookings` টেবিলে `UNIQUE(active_slot_id)` constraint আছে—তাই দ্বিতীয় রিকোয়েস্ট `409 Conflict` পেয়ে রোলব্যাক হয়।
3. **প্রশ্ন:** SQL Injection থেকে প্রজেক্ট কতটা নিরাপদ?
   - **উত্তর:** পুরো `app/` ফোল্ডারে ১০০% PDO Prepared Statements ব্যবহার করা হয়েছে (`prepare()` + `execute()` / `bindValue()`); কোনো কাঁচা `->query()` বা `->exec()` নেই (ইউনিট টেস্টেও এটি ভেরিফাই করা আছে)।
4. **প্রশ্ন:** XSS ও CSRF কীভাবে ঠেকানো হয়েছে?
   - **উত্তর:** আউটপুটে সবসময় `e()` (`htmlspecialchars`) ব্যবহার করা হয় এবং `index.php`-এ strict CSP হেডার আছে (ভিউতে কোনো inline script নেই)। আর `Router.php` প্রতিটা `POST` রিকোয়েস্টে CSRF টোকেন ভেরিফাই করে।
5. **প্রশ্ন:** Google Sign-In-এ যদি কারো লোকাল অ্যাকাউন্ট আগে থেকেই থাকে, তবে কি অটোমেটিক মার্জ হয়ে যায়?
   - **উত্তর:** না স্যার, নিরাপত্তার জন্য ইমেইল ম্যাচ করলেই অটো-লিঙ্ক করি না। `/auth/google/link`-এ পুরোনো পাসওয়ার্ড একবার কনফার্ম করলে তবেই `user_identities`-এ Google `sub` লিঙ্ক হয়।
6. **প্রশ্ন:** ইউজার পেমেন্ট পেজে Inspect Element দিয়ে দাম বদলে দিলে কী হবে?
   - **উত্তর:** কোনো কাজ হবে না, কারণ সার্ভার কখনোই ক্লায়েন্টের পাঠানো দাম নেয় না; চেকআউট ও পে-ট্রানজ্যাকশনের সময় ডাটাবেজ থেকেই আসল দাম ও কুপন ডিসকাউন্ট রি-ক্যালকুলেট করা হয়।
7. **প্রশ্ন:** কেউ `.php` শেল ফাইলকে `.jpg` নাম দিয়ে অ্যাভাটার বা ভিডিও হিসেবে আপলোড করলে?
   - **উত্তর:** আমরা ফাইলের নাম বা extension বিশ্বাস করি না; PHP `finfo` দিয়ে আসল MIME magic bytes চেক করি, ফাইলনেম `random_bytes` দিয়ে র‍্যান্ডম করি, আর `uploads/.htaccess` দিয়ে PHP execution বন্ধ রাখি।
8. **প্রশ্ন:** AI কী কখনো ভুল বা ক্ষতিকর উত্তর দিয়ে ডাটাবেজ চেঞ্জ করতে পারে?
   - **উত্তর:** না। AI শুধু Assistant—এটা কখনো বুকিং বা ডিলিট করে না। ইউজার ইনপুট `<<<DATA:...>>>` দিয়ে আলাদা করা হয় (Prompt Injection ঠেকাতে), আর AI-এর JSON আউটপুট সার্ভারে Strict Schema ও DB Allowlist দিয়ে যাচাই করার পরই ব্যবহার হয়।
9. **প্রশ্ন:** AI API ডাউন থাকলে বা বন্ধ থাকলে কি সার্চ কাজ করা বন্ধ করে দেবে?
   - **উত্তর:** না, `AiTutorSearchService` স্বয়ংক্রিয়ভাবে fallback করে নরমাল Keyword Search চালিয়ে ভেরিফায়েড টিউটরদের দেখিয়ে দেবে।
10. **প্রশ্ন:** এই প্রজেক্টে কী ধরনের টেস্ট আছে?
    - **উত্তর:** `tests/` ফোল্ডারে কমান্ড-লাইন টেস্ট স্যুট আছে—`run_tests.php` (১৮৯টি ইউনিট ও সিকিউরিটি চেক), `google_oauth_test.php`, `google_flow_test.php`, `ai_tutor_search_test.php`, `monthly_plan_test.php` ও `structure_test.php`।

---

## ৭. ভিডিওর শুরুর ও শেষের জন্য ছোট স্ক্রিপ্ট

### শুরুর স্ক্রিপ্ট (প্রথম ২০ সেকেন্ড)
> *"আসসালামু আলাইকুম স্যার। আমি [আপনার নাম]। আজ আমি আমার প্রজেক্ট **TutorConnect**—একটি ফুল-স্ট্যাক টিউটর বুকিং ও লার্নিং সিস্টেম—প্রেজেন্ট করছি। প্রজেক্টটি কোনো ফ্রেমওয়ার্ক বা Composer ছাড়াই Pure PHP 8 MVC, PDO MySQL, Bootstrap 5 এবং Vanilla JS দিয়ে তৈরি। চলুন প্রথমেই কোডবেস স্ট্রাকচার ও রাউটিং থেকে শুরু করি।"*

### শেষের স্ক্রিপ্ট (শেষ ২০ সেকেন্ড)
> *"স্যার, সংক্ষেপে এটাই ছিল আমাদের TutorConnect-এর আর্কিটেকচার—যেখানে Pure PHP রাউটিং, `FOR UPDATE` দিয়ে ডাবল-বুকিং প্রতিরোধ, PKCE Google OAuth, টু-ওয়ে মেসেজিং এবং গার্ডরেইলড AI টিউটর ফাইন্ডার একসাথে কাজ করছে। সময় দেওয়ার জন্য ধন্যবাদ স্যার!"*
