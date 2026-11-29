# TutorConnect — Code Walkthrough & Design Decisions

This document highlights three representative files across the backend service, model, and frontend layers, explains two core architectural decisions, and documents a real engineering bug encountered during development.

---

## 1. Three Key Files to Screenshot

### 1.1 `app/Services/BookingService.php`
`[screenshot here — highlight book() (lines 34–144) and confirm() (lines 185–230)]`

**What it does:**
- Orchestrates all atomic booking operations (`book`, `confirm`, `reject`, `cancel`, `complete`) inside PDO transactions (`beginTransaction()` / `commit()` / `rollBack()`).
- In `book()`: locks the target slot row (`SELECT ... FOR UPDATE`), validates that the slot is `'open'`, starts in the future, does not belong to the booking student, and belongs to an active, verified tutor; calculates `price = hourly_rate * duration_hours`; inserts the `'pending'` booking with `active_slot_id = slot_id`; updates `availability_slots.status = 'booked'`; and translates SQLSTATE `23000` unique-constraint conflicts into a friendly `SlotUnavailableException` (HTTP `409`).
- In `confirm()`: transitions `pending -> confirmed`, generates a random Jitsi Meet link (`https://meet.jit.si/TutorConnect-` + 12 hex chars via `random_bytes(6)`) for `online`/`both` tutors inside the same transaction, and notifies the student via `Notifier`.
- In `cancel()` / `reject()` / `complete()`: enforces ownership (`403`), the 12-hour student cancellation window (`422`), post-start-time completion (`422`), reopens slots on cancel/reject, and dispatches in-app notifications after commit.

### 1.2 `app/Models/Booking.php`
`[screenshot here — highlight ALLOWED_TRANSITIONS + transition() (lines 16–98)]`

**What it does:**
- Defines the authoritative booking finite state machine (`ALLOWED_TRANSITIONS`, `canTransition()`, and `transition()`).
- Guarantees that moving to `'cancelled'`, `'rejected'`, or `'completed'` atomically clears `active_slot_id = NULL` while verifying `WHERE id = ? AND status = ?` so concurrent status updates cannot overwrite each other.
- Provides parameterized queries for student/tutor dashboards (`getDashboardForStudent`, `getDashboardForTutor`), paginated booking history (`forStudent`, `forTutor`), and admin analytics (`getAdminStats`, including the zero-filled 14-day daily series and status breakdown).
- Masks `meeting_link` in SQL (`CASE WHEN b.status = 'confirmed' THEN b.meeting_link ELSE NULL END`) so cancelled, rejected, pending, or completed bookings never expose meeting URLs.

### 1.3 `public/assets/js/tutors.js`
`[screenshot here — highlight loadTutors() with AbortController, debounce, and safe DOM card builder]`

**What it does:**
- Drives the live `/tutors` directory by querying `GET /api/tutors` on page load, filter/sort changes, and pagination clicks.
- Debounces keyword input by 300 ms and cancels in-flight stale requests using `AbortController` so slow responses never overwrite newer filter states.
- Synchronizes active filters and page number into the browser URL via `history.replaceState` so refreshing or sharing a link preserves the exact view.
- Renders loading skeleton cards, empty states (with **Clear filters**), error states (with **Retry**), Bootstrap pagination, and tutor cards strictly via DOM nodes (`document.createElement` + `textContent`) rather than raw `innerHTML`, preventing DOM-based XSS.

---

## 2. Two Key Design Decisions

### 2.1 Atomic Double-Booking Prevention: Transaction (`FOR UPDATE`) + Nullable `UNIQUE(active_slot_id)`

**The Problem:**
Checking `SELECT status FROM availability_slots WHERE id = ?` in PHP and then running `INSERT INTO bookings` has a classic TOCTOU (Time-of-Check to Time-of-Use) race condition: if two students click **Book** at the same millisecond, both read `status = 'open'` and both insert a booking for the same slot.

**The Solution (Two Layers Working Together):**
1. **Pessimistic Row Locking:** `BookingService::book()` wraps the entire booking flow in an InnoDB transaction and reads the slot with `SELECT ... FOR UPDATE`, serializing concurrent requests targeting the same slot.
2. **Database-Enforced Uniqueness with Rebooking Support:** `bookings` has a nullable `active_slot_id` column with `UNIQUE KEY uniq_bookings_active_slot (active_slot_id)`.
   - When a booking is created (`pending`), `active_slot_id` is set to `slot_id`.
   - When a booking is `cancelled`, `rejected`, or `completed`, `Booking::transition()` sets `active_slot_id = NULL`.
   - Because SQL `UNIQUE` indexes reject duplicate non-`NULL` integers while allowing multiple `NULL` rows, **at most one active booking can ever lock a given slot**, yet a cancelled or rejected slot can cleanly be rebooked later without deleting historical booking records.
   - If two transactions ever collide at the database layer, MySQL raises `SQLSTATE 23000`, which `BookingService` rolls back and converts into a `SlotUnavailableException` (HTTP `409`).

### 2.2 Centralized Booking State Machine Map (`Booking::ALLOWED_TRANSITIONS`)

**The Problem:**
Scattering `if ($status === 'pending')` checks across multiple controllers makes it easy to accidentally allow illegal transitions (e.g., completing a `pending` booking that was never confirmed, or confirming an already `cancelled` booking) and creates race windows when two actors act on the same booking simultaneously.

**The Solution:**
`Booking` defines one immutable transition table:

```php
public const ALLOWED_TRANSITIONS = [
    'pending'   => ['confirmed', 'rejected', 'cancelled'],
    'confirmed' => ['completed', 'cancelled'],
];
```

- Every state change must go through `Booking::transition($bookingId, $newStatus)`.
- Any transition absent from the map (such as `pending -> completed`, `confirmed -> rejected`, or any transition out of terminal states `completed`, `cancelled`, `rejected`) immediately throws `InvalidTransitionException`, which the API maps to HTTP `409 Conflict`.
- The `UPDATE` statement includes `WHERE id = ? AND status = ?` and checks `rowCount() === 1`, ensuring atomic optimistic verification even under concurrent tutor/student actions.

---

## 3. Real Bug I Hit and How I Fixed It

*(Left intentionally empty — fill in with a real bug you encountered while building or testing TutorConnect, what caused it, how you diagnosed it, and how you fixed it.)*
