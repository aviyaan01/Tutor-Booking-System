# TutorConnect — Project Proposal

## 1. Problem Statement

University students regularly struggle to find reliable 1-on-1 tutors for specific courses, verify a tutor's qualifications, and coordinate schedules without endless back-and-forth messaging. Meanwhile, independent tutors lose time manually tracking open hours, confirming requests over chat, sharing video meeting links, and preventing accidental double-bookings when two students request the same hour.

**TutorConnect** solves these coordination and trust gaps with a centralized, conflict-proof tutoring marketplace and booking platform where verified tutors publish real time slots, students search and book atomically, and administrators oversee platform quality.

---

## 2. Target Users

1. **Students** — Learners looking to discover verified tutors by subject, price, rating, and teaching mode (`online`, `offline`, or `both`), reserve open slots with instant confirmation feedback, join online sessions, track spending, and leave honest ratings after completed lessons.
2. **Tutors** — Qualified educators who create a searchable teaching profile (bio, education, experience, hourly rate, subjects), publish discrete bookable availability slots, accept/reject incoming requests, generate online meeting rooms automatically, and track earnings.
3. **Administrators** — Platform moderators responsible for verifying tutor credentials before tutors appear publicly, managing active/suspended user accounts, maintaining the subject catalog, and monitoring platform booking trends and revenue.

---

## 3. Core Features

- **Role-Based Accounts & Profiles:** Secure signup/login for Students and Tutors, profile editing, password changes, and persistent light/dark mode preference.
- **Public Tutor Search & Filtering:** Live search by name/bio, subject, minimum rating, maximum hourly rate, teaching mode, and sort order (`rating`, `price_asc`, `price_desc`, `newest`) with pagination.
- **Availability Slot Management:** Tutors publish future UTC time slots (30 min – 4 hr) with automatic overlap prevention, and can block, unblock, or delete open slots in place.
- **Conflict-Proof Booking Lifecycle:** Students request open slots; tutors accept (`confirmed`), decline (`rejected`), or mark past sessions `completed`; students can cancel with >12 hours' notice (and tutors anytime), automatically reopening the slot.
- **Auto-Generated Online Meeting Links:** Confirming a booking with an `online` or `both`-mode tutor automatically creates a unique Jitsi Meet room link visible exclusively to the student and tutor while the booking is `confirmed`.
- **Completed-Session Reviews & Ratings:** Students can submit one 1–5 star review per completed booking, updating the tutor's weighted average rating and review count.
- **Student & Tutor Dashboards:** Summary stat cards, categorized tabs/lists, in-place AJAX status updates, and a paginated, filterable **Booking History** view.

---

## 4. Advanced Features Built

- **Structured JSON API (`/api/*`):** Consistent JSON envelope (`{ success, message, data }`), strict HTTP status codes (`201`, `401`, `403`, `404`, `409`, `419`, `422`), debounced live filtering, and `AbortController` cancellation of stale requests.
- **CSRF Protection & Login Rate Limiting:** Constant-time CSRF token checks on every state-changing request (`_csrf` form field or `X-CSRF-Token` header) plus `LoginThrottle` (locking out after 5 failed attempts per `email + IP` within 15 minutes).
- **Hardened File Upload Pipeline:** Avatar uploads validated by file size (≤2 MB), real MIME type (`finfo`), decodable image dimensions (`getimagesize`), randomized filenames, old-file cleanup, and Apache `.htaccess` + `router.php` rules preventing PHP execution in `uploads/` and `assets/`.
- **Admin Area & Live Chart.js Analytics:** Dedicated `/admin` suite (Dashboard, Tutors, Users, Subjects) with loading placeholders and two responsive, dark-mode-aware Chart.js visualizations (14-day daily bookings line chart with zero-filled days and bookings-by-status doughnut chart).
- **In-App Notifications with Visibility-Aware Polling:** Navbar notification bell with unread badge polling `GET /api/notifications` every 20 seconds and automatically pausing when `document.hidden` is true; emits notifications on every booking lifecycle event and tutor verification decision.
- **Defense-in-Depth Security Hardening:** Strict `Content-Security-Policy` (zero inline scripts), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, hardened session cookies, and instant session invalidation on the next request when an admin suspends a user.

---

## 5. What Makes This Project Interesting

1. **Provable Concurrency Safety (Not Just "Hope It Works"):** Most student booking projects run a naive `SELECT` followed by `INSERT`, which breaks under concurrent requests. TutorConnect combines InnoDB row locking (`SELECT ... FOR UPDATE`), an explicit transaction, and a nullable `UNIQUE(active_slot_id)` constraint — verified by a 20-student `curl_multi` concurrency stress test (`tests/concurrency_test.php`) proving exactly 1 booking succeeds and 19 receive `409 Conflict`.
2. **Explicit Finite State Machine:** All booking status changes pass through a single transition map (`Booking::ALLOWED_TRANSITIONS`) with conditional atomic updates (`WHERE id = ? AND status = ?`), preventing illegal status jumps and double transitions.
3. **Zero-Framework Clean MVC Craftsmanship:** Built from scratch in pure PHP 8 OOP, PDO prepared statements, and vanilla Fetch JS without heavy framework scaffolding — making every security control, router rule, transaction boundary, and SQL query transparent, testable (167 automated tests), and easy to run on stock XAMPP.


---

## Pricing Model Update: Monthly Tutoring Plans

TutorConnect's primary 1-on-1 tutoring pricing model has been upgraded from per-hour single sessions to **Monthly Plans**:
- Verified tutors publish up to two monthly plans (**12 classes/month** and **15 classes/month**, 30/45/60/90 minutes per class, BDT 500–50,000) alongside weekly recurring GMT+6 availability windows.
- Students configure a 4-step monthly schedule (plan, 2–5 weekly days + open times, start date, server-verified 42-day preview) and reserve all sessions atomically in a single transaction (`SELECT ... FOR UPDATE` + `UNIQUE active_slot_id`) with 15-minute checkout holds, simulated payment receipts, up to 2 reschedules per subscription, 3-day renewal reminders, and pre-sales tutor messaging (max 3 messages until reply).
- An optional **1-hour trial session** remains available behind the `TRIAL_ENABLED` configuration flag, and the automated test suite now exceeds **270 passing checks** across unit, security, concurrency, and integration suites.

## AI Assistant Capabilities (Assistant-Only)

- **Smart Tutor Finder (`POST /api/ai/tutor-search`):** Natural-language search in English or Bangla that maps requests into validated, removable filter chips (with budget-first relaxation and keyword fallback).
- **Content & Review Helpers:** Tutor-only **Improve with AI** side-by-side editor for bios and course descriptions, plus cached **What students say** review summaries (`ai_review_summaries`, hidden under 3 reviews).
- **Subscription Study Plan (`subscription_study_plans`):** Per-class study checklist generated from a student's goal and reviewed/approved by the tutor.
- **Strict Safeguards:** AI never takes autonomous actions (no auto-booking, paying, verifying, or deleting); all calls go through `AiClient` + `AiGuard` with PII stripping, rate limits, daily budgets, strict JSON validation, and an admin read-only monitor (`/admin/ai`).
