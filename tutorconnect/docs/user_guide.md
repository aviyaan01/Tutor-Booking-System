# TutorConnect — User Guide

This guide walks through every page in TutorConnect by role, describing what users can do on each screen.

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

### 1.4 Sign Up (`/signup`) & Log In (`/login`)
`[screenshot here]`

**What the user can do:**
- Register as either a **Student** or **Tutor** with client-side and server-side validation (name, unique email, password ≥8 chars).
- Log in with email and password (demo accounts are listed on the login card for testing). After 5 failed login attempts within 15 minutes, the login form displays a temporary lockout timer.

---

## 2. Shared Account Features (All Logged-In Roles)

### 2.1 My Profile (`/profile`)
`[screenshot here]`

**What the user can do:**
- Upload or replace their profile photo (JPG, PNG, or WEBP up to 2 MB).
- Update their full name and email address.
- Change their password after verifying their current password.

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

---

## 5. Administrator Pages

### 5.1 Admin Dashboard (`/admin`)
`[screenshot here]`

**What the user can do:**
- Navigate between **Dashboard**, **Tutors**, **Users**, and **Subjects** using the Admin Panel sidebar.
- Monitor 6 live platform stat cards (**Total Students**, **Total Tutors**, **Pending Verifications**, **Active Bookings**, **Completed Bookings**, **Total Revenue**) with **Refresh Stats**.
- Inspect two responsive, dark-mode-compatible Chart.js charts: **Bookings per Day (Last 14 Days)** and **Bookings by Status**.

### 5.2 Tutor Verification (`/admin/tutors`)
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

### 5.4 Subject Management (`/admin/subjects`)
`[screenshot here]`

**What the user can do:**
- Add new subjects with case-insensitive unique-name validation.
- View how many tutors use each subject, **Rename** subjects via modal, **Enable / Disable** subjects in place, or **Delete** unused subjects (subjects currently assigned to tutors show *"Subject is in use, disable it instead"*).
