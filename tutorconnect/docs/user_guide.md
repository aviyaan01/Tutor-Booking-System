# TutorConnect — User Guide

This guide walks through every page in TutorConnect by role, describing what users can do on each screen. On XAMPP Apache the base URL is `http://localhost/tutorconnect/` (or `http://localhost:8000/` when running `php -S localhost:8000 router.php`).

---

## 1. Public & Authentication Pages

### 1.1 Home Page (`/`)
`[screenshot here]`

**What the user can do:**
- Read a brief overview of TutorConnect and the 3-step booking workflow.
- Use the **Find a Tutor Now** quick-search card to filter by keyword, subject, or teaching mode and jump directly to `/tutors`.
- Click **Browse Tutors** or **Signup Free**, or toggle light/dark mode from the navbar.

### 1.2 Find Verified Tutors (`/tutors`)
`[screenshot here]`

**What the user can do:**
- Search verified, active tutors by name or bio (debounced live search).
- Filter by **Subject**, **Min Rating**, **Max Price (৳/hr)**, and **Mode** (`Online`, `In-Person`, `Online & In-Person`).
- Sort results by Highest Rated, Price (Low to High / High to Low), or Newest.
- Navigate pages via Bootstrap pagination, share/refresh URLs while keeping active filters, or click **Reset Filters**.
- Click **View Profile** on any tutor card to view their details and open slots.

### 1.3 Tutor Public Profile & Slot Booking (`/tutors/{id}`)
`[screenshot here]`

**What the user can do:**
- View the tutor's avatar, verified badge, average rating, hourly rate, teaching mode, subjects, bio, education, experience, and past student reviews.
- Browse open future availability slots grouped by date (UTC).
- **As a logged-in Student:** Click **Book** on an open slot to open the booking confirmation modal (displaying date, time, and calculated price), then confirm to submit a booking request (`POST /api/bookings`). If another student booked the slot first, a friendly conflict toast appears and the slot is removed automatically.
- **As a Guest:** Click **Login to book** to sign in first.

### 1.4 Sign Up (`/signup`), Log In (`/login`), & Password Reset (`/forgot-password`)
`[screenshot here]`

**What the user can do:**
- Register as either a **Student** or **Tutor** with client-side and server-side validation (name, unique email, password ≥8 chars) and live password strength meter.
- Log in with email and password. After 5 failed login attempts within 15 minutes, the login form displays a temporary lockout timer.
- Click **Forgot password?** on `/login` to request a single-use 30-minute reset link (rate-limited to 3/hr per email+IP; logged to `storage/logs/mail.log` when SMTP is unconfigured) and set a new password on `/reset-password/{token}`, signing out other active sessions.

**Seeded Test Accounts (Password: `Password123`):**

| Role    | Name            | Email                       | Notes                                             |
|---------|-----------------|-----------------------------|---------------------------------------------------|
| Admin   | Tanvir Ahmed    | `admin@tutorconnect.local`  | Full `/admin` dashboard, charts, users & subjects |
| Tutor   | Dr. Maya Rahman | `maya@tutorconnect.local`   | Verified tutor (Math, Physics, Statistics — Both) |
| Tutor   | Alex Carter     | `alex@tutorconnect.local`   | Verified tutor (CS, Math — Online)                |
| Tutor   | Priya Nair      | `priya@tutorconnect.local`  | Verified tutor (Physics, Chemistry — Offline)     |
| Tutor   | Jordan Lee      | `jordan@tutorconnect.local` | Verified tutor (English, Economics — Both)        |
| Tutor   | Elena Brooks    | `elena@tutorconnect.local`  | Verified tutor (Biology, Statistics — Online)     |
| Student | Noyon           | `noyon@tutorconnect.local`  | Student with seeded completed bookings & reviews  |
| Student | Liam OConnor    | `liam@tutorconnect.local`   | Student account                                   |
| Student | Noah Patel      | `noah@tutorconnect.local`   | Student account                                   |

### 1.5 Browse Recorded Courses (`/courses`)
`[screenshot here]`

**What the user can do:**
- Search published video courses by title, description, subject, or tutor (debounced search with URL sync).
- Filter by **Subject**, **All / Free / Paid** segmented toggle, **Max Price**, and **Sort** (`Newest`, `Most popular`, `Price: low to high`, `Price: high to low`).
- Browse course cards showing thumbnails, price or green `Free` pills, lesson counts, total duration, and enrolled counts, with pagination and empty/retry states.

### 1.6 Course Detail & Free Preview (`/courses/{id}`)
`[screenshot here]`

**What the user can do:**
- View the course thumbnail, tutor profile link, subject, total duration, last updated date, description, and ordered curriculum.
- Click **Preview** on any free-preview lesson to watch it in an embedded modal player (`/video/{lessonId}`); locked lessons show a lock icon.
- Use the sticky action card: **Enroll for free**, **Buy now**, **Go to course** (with progress bar if enrolled), **Log in to enroll** (guests), or **Edit course** (owning tutor).

---

## 2. Shared Account Features (All Logged-In Roles)

### 2.1 My Profile (`/profile`)
`[screenshot here]`

**What the user can do:**
- Upload or replace their profile photo (JPG, PNG, or WEBP up to 2 MB).
- Update their full name and email address.
- Change their password after verifying their current password (or **Set password** without a current password for Google-created accounts, provided you signed in with Google within the last 10 minutes).
- Under **Connected accounts**, view your linked Google email/date, **Connect** Google to an existing account, or **Disconnect** Google once a password is set.

### 2.3 Google Sign-In (`/auth/google`)
- When enabled, `/login` and `/signup` display **Continue with Google** above the form.
- First-time Google users complete their role (**Student** or **Tutor**, 18+ confirmation for tutors, Terms & Privacy) on `/auth/google/complete`.
- If a local account already uses that email, `/auth/google/link` asks for your existing password once to connect Google safely.

### 2.2 Navbar Notifications Bell & Theme Toggle (All Pages)
`[screenshot here]`

**What the user can do:**
- See an unread red badge count on the navbar bell (updated automatically every 20 seconds while the browser tab is active).
- Open the dropdown to read the latest 10 notifications (booking requests, confirmations, rejections, cancellations, completions, and tutor verification decisions).
- Click an individual unread notification or **Mark all read** to clear unread badges.
- Toggle Light / Dark theme (persisted to the database across sessions).

---

## 3. Student Pages

### 3.1 Student Dashboard (`/student/dashboard`)
`[screenshot here]`

**What the user can do:**
- Review 4 summary stat cards: **Upcoming**, **Pending**, **Completed**, and **Total Spent**.
- Switch between **Upcoming**, **Pending**, and **Past** booking tabs:
  - **Upcoming (Confirmed):** View session time, price, and click **Join** to open the Jitsi video meeting room (for online/both tutors), or click **Cancel Booking** (>12 hours before start) via confirmation modal.
  - **Pending:** Track requests awaiting tutor approval or cancel pending requests.
  - **Past:** View completed, cancelled, or rejected sessions; click **Leave review** on any unreviewed completed session to open the 1–5 star rating modal and submit a comment.
- Scroll to **Booking History** to filter all personal bookings by status and paginate 10 per page.
- Resume enrolled video courses directly from the **Continue learning** card.

### 3.2 Course Checkout & Receipt (`/checkout/{courseId}`, `/checkout/{courseId}/success`)
`[screenshot here]`

**What the user can do:**
- Review the DB-verified order summary (course, tutor, lesson count, price), optionally apply a coupon code, and complete the **Payment details** form (card inputs have no `name` attributes and are never sent to the server; when `PAYMENT_TEST_NOTICE=true`, a small muted line under the Pay button notes `"Test mode: no real money is charged."`).
- View the confirmation receipt (unique `PAY-...` reference, amount paid, date) and click **Start learning**.

### 3.3 My Courses (`/student/courses`), Course Video Player (`/learn/{courseId}`), & Certificates (`/certificate/{code}`)
`[screenshot here]`

**What the user can do:**
- View all enrolled courses with progress bars, pagination, and **Continue** buttons.
- Watch lessons on the two-column `/learn/{courseId}` player (`controlsList="nodownload"` with HTTP Range seeking), switch lessons via Previous/Next or the sidebar list, toggle **Mark as complete** (updating the progress bar in place), resume the last opened lesson automatically, and use the 3-second cancelable auto-advance countdown.
- Once at least 1 lesson is completed, post or edit a 1–5 star **Course Review** on `/courses/{id}` (visible in the 5–1 breakdown bars and **Top rated** catalog sort).
- Once 100% of lessons are completed, a completion certificate is issued automatically with a notification and a **Download certificate** button on both the player and `/student/courses`; anyone can verify the public `/certificate/{code}` link and save an A4 landscape PDF via **Download / Save as PDF**.

### 3.4 Saved Tutors & Courses (`/student/saved`), Calendar Export, & Booking Chat (`/messages`)
`[screenshot here]`

**What the user can do:**
- Click the heart icon on any tutor or course card/detail page to bookmark favorites (guests are redirected to `/login` and returned automatically) and manage them under **Tutors** and **Courses** tabs on `/student/saved`.
- On `/student/dashboard` (including the top **Next session** countdown hero card) and `/tutor/dashboard`, click **Add to calendar** on any confirmed session to download a `.ics` file with a 30-minute reminder.
- Click **Message tutor** on any pending, confirmed, or completed booking card to chat in `/messages/{id}` (auto-scrolling bubbles, 5-second visibility-aware polling, navbar unread count badge, and **Report** button on partner messages).
- Apply tutor or admin **Coupon codes** on `/checkout/{courseId}` to preview server-validated discounts or enroll for free with a 100%-off coupon.

---

## 4. Tutor Pages

### 4.1 Tutor Dashboard (`/tutor/dashboard`)
`[screenshot here]`

**What the user can do:**
- See an **Account Pending Verification** warning banner if not yet approved by an admin.
- Monitor 4 stat cards: **Pending Requests**, **Upcoming Sessions**, **Completed Sessions**, and **Total Earnings**.
- In **Pending Requests:** Click **Accept** (confirms booking, generates Jitsi link for online/both tutors, moves row to Upcoming) or **Reject** (declines booking and reopens the slot).
- In **Upcoming Sessions:** Click **Join** to open the Jitsi meeting link, or click **Mark Completed** once the session start time has passed (updating Completed Sessions and Total Earnings in place).
- Scroll to **Booking History** to filter all tutor bookings by status with pagination.

### 4.2 Tutor Profile Setup (`/tutor/profile`)
`[screenshot here]`

**What the user can do:**
- View current verification badge (`Pending verification` or `Verified Tutor`).
- Edit teaching bio, hourly rate, teaching mode (`Online`, `Offline`, `Both`), years of experience, education, and active subjects taught.

### 4.3 Manage Availability Slots (`/tutor/availability`)
`[screenshot here]`

**What the user can do:**
- Add new future availability slots (date, start time, end time in UTC; 30 min – 4 hr duration; overlapping slots blocked automatically).
- View paginated upcoming slots and click **Block**, **Unblock**, or **Delete** (for open slots) with in-place updates and toasts.

### 4.4 My Courses (`/tutor/courses`, `/tutor/courses/create`, `/tutor/courses/{id}/edit`)
`[screenshot here]`

**What the user can do:**
- Create and edit recorded courses with title, subject, description, Free/Paid toggle (`৳1–৳5,000`), and thumbnail upload (JPG/PNG/WEBP, max 2 MB).
- View status pills (`Draft`, `Pending review`, `Published`, `Rejected` with rejection reason), submit courses for admin review (requires verified account and at least 1 lesson), unpublish, or delete courses that have no paid enrollments.
- Track course sales on `/tutor/dashboard` in the **Course earnings** section (Courses, Students, Gross Revenue, Net Earnings after 10% platform fee, 14-day Chart.js bar chart, and per-course sales table).

### 4.5 Manage Course Lessons (`/tutor/courses/{id}/lessons`)
`[screenshot here]`

**What the user can do:**
- Upload MP4 video lessons (max 2K `2560x1440`, max 300 MB) with client-side resolution/duration detection, live XHR progress bar, and Cancel button.
- Drag-and-drop or click Up/Down arrows to reorder lessons, toggle **Free preview**, edit metadata or replace the video, and delete lessons (published courses must keep at least 1 lesson).

### 4.6 Tutor Verification Center (`/tutor/verification`)
`[screenshot here]`

**What the user can do:**
- Track overall progress (`"X of 5 steps done"`), view current `verification_status` (and any rejection reason), and see earned trust badges (**Email verified**, **Phone verified**, **Institution verified**, **Fully verified**).
- Complete **Step 1 (Profile type & institution)**, **Step 2 (Email verification link)**, **Step 3 (Phone verification (OTP) 6-box input)**, **Step 4 (Institution proof — Path A institutional email or Path B private ID card drag-drop upload with consent & XHR progress bar)**, and **Step 5 (Teaching areas & venues)**.
- Click **Submit for review** (or **Complete instant verification** for Path A) once all required steps are complete.

### 4.7 Teaching Areas & Venues (`/tutor/profile` & `/tutor/verification`)
`[screenshot here]`

**What the user can do:**
- For **In-person** or **Online & in-person** tutors, select accepted meeting venues (**Student's home**, **My place**, **Public place**, **Campus**).
- Pick 1 to 5 teaching areas using either the **Quick search** box or cascading **Division → District → Area** dropdowns, manage removable area chips (`"3 of 5"` counter), and save changes in place.

### 4.8 Area & Venue Filter on Find Tutors (`/tutors`)
`[screenshot here]`

**What the user can do:**
- Filter verified tutors by **District**, **Area** (with quick search), and **Meeting venue** in both the desktop sidebar and mobile offcanvas.
- See **Verified**, **Teacher / Student tutor**, institution name, area chips, and **"Teaches in your area"** highlights on matching tutor cards, and book in-person sessions with a public-place safety tip.

---

## 5. Administrator Pages

### 5.1 Admin Dashboard (`/admin`)
`[screenshot here]`

**What the user can do:**
- Navigate between **Dashboard**, **Tutors**, **Courses**, **Users**, and **Subjects** using the Admin Panel sidebar.
- Monitor live platform stat cards (**Total Students**, **Total Tutors**, **Pending Verifications**, **Active Bookings**, **Completed Bookings**, **Completed Revenue**, **Pending Courses**, and **Course Revenue / Enrollments**) with **Refresh Stats**.
- Inspect two responsive, dark-mode-compatible Chart.js charts: **Bookings per Day (Last 14 Days)** and **Bookings by Status**.

### 5.2 Course Moderation (`/admin/courses`)
`[screenshot here]`

**What the user can do:**
- Switch between **Pending**, **Published**, and **Rejected** course tabs and search by course title or tutor name.
- Open the **Review** modal to inspect course descriptions, stream any lesson directly via `/video/{id}`, **Approve & publish** or **Reject** (with a required 5–255 character reason sent to the tutor), or **Unpublish** live courses.

### 5.3 Tutor Verification (`/admin/tutors`)
`[screenshot here]`

**What the user can do:**
- Review unverified tutors in the **Pending Verification** tab with full profile details (bio, education, experience, hourly rate, mode, and subjects).
- Click **Approve** (marks tutor verified, moves card to Verified tab, notifies tutor) or **Reject** (opens modal for an optional feedback message, keeps tutor unverified, notifies tutor).
- Switch to the **Verified Tutors** tab and click **Unverify** to revoke public listing visibility and notify the tutor.

### 5.3 User Management (`/admin/users`)
`[screenshot here]`

**What the user can do:**
- Search all users by name or email, filter by Role (`Student`, `Tutor`, `Admin`) and Status (`Active`, `Suspended`), and browse 10 users per page.
- Click **Suspend** or **Reactivate** on student/tutor accounts via a confirmation modal (admin accounts are protected from suspension; suspended users are automatically logged out on their next request).

### 5.4 Subject Management (`/admin/subjects`) & Global Coupons (`/admin/coupons`, `/tutor/coupons`)
`[screenshot here]`

**What the user can do:**
- Add new subjects with case-insensitive unique-name validation.
- View how many tutors use each subject, **Rename** subjects via modal, **Enable / Disable** subjects in place, or **Delete** unused subjects (subjects currently assigned to tutors show *"Subject is in use, disable it instead"*).
- **Admins (`/admin/coupons`):** Create global (`Scope: Global`) or course-specific percentage/fixed coupons with optional max-use limits and expiry dates, toggle active status, or delete coupons.
- **Tutors (`/tutor/coupons`):** Create, toggle, and delete discount coupons scoped strictly to their own paid courses, and track completion steps in the **Profile strength** card on `/tutor/dashboard`.


---

## Monthly Plans & Pre-Sales Messaging Guide

### For Students
1. **Browse & Filter:** On `/tutors`, filter tutors by subject, maximum monthly plan price, rating, teaching mode, or area. Cards display **"From ৳X / month"** based on each tutor's cheapest active plan.
2. **Pre-Sales Questions:** Click **Message tutor** on any tutor's profile to ask up to **3 pre-sales questions** about their schedule before subscribing (unlimited once the tutor replies or you subscribe).
3. **Choose a Monthly Plan:** On `/tutors/{id}`, use the 4-step **Choose your monthly plan** card:
   - **Step 1 (Plan):** Pick 12 or 15 classes/month (shows total price, `= ৳X/class`, and session length).
   - **Step 2 (Weekly days):** Select 2–5 weekdays (Sat–Fri) and a GMT+6 start time for each day.
   - **Step 3 (Start date):** Pick a start date between tomorrow and 30 days ahead.
   - **Step 4 (Review):** Inspect the server-computed chronological class dates (all within 42 days), end date, total price, and cancellation policy, then click **Continue to payment**.
4. **Checkout:** Complete payment on `/subscribe/checkout/{id}` (held for 15 minutes; no card data is transmitted or charged; shows `"Test mode: no real money is charged."` when `PAYMENT_TEST_NOTICE=true`) to receive your `SUB-...` receipt and confirmed schedule.
5. **Manage Subscriptions:** Visit `/student/dashboard` (Monthly plan hero card) or `/student/subscriptions` to track progress (`X / Y classes`), join live classes, reschedule up to 2 classes (≥12 hours in advance, within the subscription period), cancel with a reason, renew via the 3-day reminder link, or leave a review once all classes are completed.

### For Tutors
1. **Set Monthly Plans:** Verified tutors configure 12 and 15 class monthly plans (BDT 500–50,000; 30/45/60/90 min) and optional 1-hour trial rate on `/tutor/plans`.
2. **Set Weekly Hours:** Define weekly recurring GMT+6 availability windows on `/tutor/availability` using the 7-column grid (coexists with one-off slots).
3. **Manage Students & Earnings:** View active monthly students, mark classes completed (after start time), reschedule, or message students on `/tutor/subscriptions`, and track gross/net earnings (after platform commission) and 14-day revenue charts on `/tutor/dashboard`.

### For Administrators
- Monitor **Subscription revenue**, **Active subscriptions**, and the **New monthly subscriptions per day (14 days)** chart directly on `/admin`.
- View AI health and metadata logs (enabled status, model name, daily requests, errors, average latency, last 20 requests — never API keys or prompt text) on `/admin/ai`.

---

## AI-Assisted Features (Optional Helper Only)

> **Important:** AI features on TutorConnect are strictly assistive. AI **never** books a session, processes a payment, verifies a tutor, approves a plan, deletes content, or modifies your account by itself.

### For Students & Guests
1. **Describe What You Need (Home & `/tutors`):** Enter a plain-English or Bangla request (up to 500 characters) or click an example chip, then click **Find with AI**. Review or remove the **AI-generated filters** chips above the results grid. If AI is disabled or unavailable, keyword search results are shown automatically.
2. **What Students Say (`/tutors/{id}` & `/courses/{id}`):** Courses and tutors with 3 or more reviews display an **AI-generated summary** box with 2–3 sentences and up to 3 **Most mentioned** topic tags.
3. **Create My Study Plan (`/student/subscriptions`):** On an active monthly subscription, enter your study goal (up to 300 characters) and an optional exam date to generate a class-by-class checklist labelled **AI draft, reviewed by your tutor**.

### For Tutors
1. **Improve With AI (`/tutor/profile` & `/tutor/courses/create|edit`):** Enter rough notes (10–500 characters) in your Teaching bio or Course description and click **Improve with AI**. Compare **Original** vs **AI-improved** side by side and click **Use this** or **Discard** — nothing is saved until you click **Save**.
2. **Review & Approve Study Plans (`/tutor/subscriptions`):** Edit any class topic, activity, or homework in a student's AI study plan draft and click **Approve study plan** to finalize it.
