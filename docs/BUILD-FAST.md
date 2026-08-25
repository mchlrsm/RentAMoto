# Build-Fast Playbook

**Mode: ship, not teach.** For the learning track see [LEARNING.md](LEARNING.md) — the two
are alternative ways to work the same project. Do not mix them in one session.

Read [DECISIONS.md](DECISIONS.md) first. Every design question is already answered there
(D-003). Nothing in this plan requires a new design decision — if you hit one, pick the
option that ships and log it as a new `D-xxx` entry rather than stopping.

---

## Working rules for this track

- **No lessons, no line-by-line explanations.** Write the code, state what changed in one
  or two lines, move on.
- **Ship whole vertical slices.** Schema → query → page → guard → manual test. A slice is
  not done until it works in the browser.
- **Don't gold-plate.** MVP scope only (Blueprint §15.1). §15.2 is out.
- **Commit per milestone**, message = milestone name.
- **Reuse the existing patterns** in `index.php` and `register.php`. They're sound —
  prepared statements, `password_hash()`, `htmlspecialchars()` on output. Match that style
  rather than inventing a new one.
- **Never regress security to save time.** CSRF on every POST, prepared statements on
  every query, object-level authorization on every page that takes an ID.
- **Ship it event-driven.** This is an Event-Driven Programming subject ([D-006]
  (DECISIONS.md)). Interactive pieces use delegated `data-action` triggers and a JSON
  endpoint under `api/`; anything that should notify or be audited calls `emit()`. Do not
  hand-roll a second click handler when `RAM.subscribe('action', …)` already exists.

---

## Current state (2026-08-25) — M1 + M2 done, M3 next

Working: registration with password rules and a renter/owner choice, login (AJAX path +
SweetAlert2), logout, CSRF on every POST, role-routing `dashboard.php`, and three role
dashboards driven by real aggregate queries.

Stack: PHP + PDO + vanilla JS + hand-written CSS in `assets/style.css`. XAMPP at
`http://localhost/RentAMoto/`.

Database: all 23 tables from Blueprint §7 with D-003 applied. `schema.sql` rebuilds it,
`seed.php` fills it (idempotent). Conventions logged as [D-005](DECISIONS.md).

M2 shipped: `includes/upload.php` (real MIME check, size cap, server-generated
filename), renter verification submit/resubmit, profile edit, the admin review queue
(approve/reject with reason, approving an ID activates the account), plus signed-in
browse and the motorcycle details page the listing cards point at.

**No page ever shows a dead link** — `includes/nav.php` checks whether a page exists and
renders unbuilt entries as a disabled "Soon" chip. Milestones light up their own nav
entries as they land.

Demo accounts: `admin@rentamoto.com` / `admin123`, plus five seeded users on
`Password123!` — see `docs/README.md`.

---

## Target file layout

```
/
├── index.php              login
├── register.php           registration
├── logout.php
├── dashboard.php          role-routing entry — redirects by role
├── schema.sql             the whole schema, re-runnable
├── seed.php               demo data for the defense
│
├── includes/
│   ├── config.php         constants only
│   ├── db.php             PDO connection + query helpers
│   ├── auth.php           require_login(), current_user(), require_role()
│   ├── csrf.php           csrf_field(), verify_csrf()
│   ├── validate.php       reusable field validators
│   ├── upload.php         safe file upload handling
│   ├── booking.php        booking rules — the important one
│   ├── money.php          formatting and rounding
│   ├── notify.php         write notification rows
│   ├── audit.php          write audit_logs rows
│   ├── layout_top.php     <head>, nav, opens <main>
│   └── layout_bottom.php  closes, scripts
│
├── renter/    browse.php  motorcycle.php  book.php  bookings.php  booking.php
│              payment.php  verification.php  profile.php  reviews.php
├── owner/     dashboard.php  motorcycles.php  motorcycle_form.php  photos.php
│              documents.php  availability.php  requests.php  rentals.php
│              inspection.php  earnings.php
├── admin/     dashboard.php  users.php  verifications.php  motorcycles.php
│              bookings.php  payments.php  deposits.php  damages.php
│              disputes.php  reviews.php  reports.php  audit.php
│
├── api/       notifications.php  availability.php  search.php  bookings.php
│              JSON endpoints for the asynchronous parts of each milestone
│
├── uploads/   .htaccess (deny direct execution) — ids, licenses, photos, documents
└── assets/    style.css  app.js (event core)  login.js  register.js  notifications.js
```

---

## Milestones

Each has a **definition of done**. Do not start the next until the current one works in a
browser.

### M1 — Foundation
The whole rest of the project depends on this, so it is the one milestone worth doing
carefully.

1. Rewrite `schema.sql` with **all** tables from Blueprint §7, applying every D-003
   decision. Include `DROP DATABASE IF EXISTS` at the top so it's re-runnable.
2. Create `includes/` and move `config.php` into it. Switch MySQLi → **PDO**.
3. Write `csrf.php`, `auth.php`, `validate.php`, `layout_top.php`, `layout_bottom.php`.
4. Extend `users`: `phone`, `role` (default `RENTER`), `status` (default `PENDING`),
   `email_verified_at`, `updated_at`. Rename `full_name` → `name` for consistency, or
   keep it — decide once and be consistent everywhere.
5. Retrofit existing pages: CSRF tokens on both forms, PDO queries, shared layout.
6. `dashboard.php` becomes a router: redirect to `renter/`, `owner/`, or `admin/` by role.
7. `seed.php` — one admin, two owners, three renters, six motorcycles, a few bookings in
   assorted statuses. You will re-run this constantly; make it idempotent.

**Done when:** `schema.sql` builds the full database clean, `seed.php` populates it,
login routes each of the three roles to a different dashboard, and both forms reject a
request with a missing or wrong CSRF token.

### Event-driven work per milestone

Every milestone from here ships its interactive parts through the event layer. The
recurring shape is: a `data-action` trigger → the delegated listener publishes `action` →
a subscriber calls `RAM.request()` → a JSON endpoint in `api/` → PHP validates, writes,
and `emit()`s a domain event → subscribers write the notification and audit rows.

| Milestone | Async endpoint | Domain events to `emit()` |
|---|---|---|
| M2 | `api/verifications.php` | `verification.submitted`, `verification.approved`, `verification.rejected` |
| M3 | `api/motorcycles.php` | `motorcycle.submitted`, `motorcycle.approved`, `motorcycle.rejected` |
| M4 | `api/search.php` | — (live filtering, `input` + debounce) |
| M5 | `api/availability.php` | `booking.requested`, `booking.conflict` |
| M6 | `api/bookings.php` | `booking.approved`, `booking.rejected`, `booking.cancelled`, `booking.expired` |
| M7 | `api/payments.php` | `payment.recorded`, `deposit.held`, `booking.confirmed` |
| M8 | `api/inspections.php` | `pickup.confirmed`, `rental.activated`, `return.requested` |
| M9 | `api/damages.php` | `damage.reported`, `damage.resolved`, `deposit.resolved` |
| M10 | `api/ratings.php` | `rating.submitted` |
| M11 | `api/disputes.php` | `dispute.raised`, `dispute.responded`, `dispute.resolved` |

### M2 — Profiles & verification
Profile edit with photo. ID + driver's-license upload via `includes/upload.php` (MIME
check, size cap, server-generated filename, stored under `uploads/`, never the original
name). Admin review queue: approve / reject with reason. Verification status visible to
the user.

**Done when:** a renter uploads both documents, an admin approves them, and
`renter_is_eligible($user)` (D-003 #9) returns true.

### M3 — Motorcycles
Owner CRUD — note that "delete" means setting `status = INACTIVE`, not a SQL `DELETE`;
the database refuses to delete a listing that has bookings (D-008). Multi-photo upload with `photo_type` and `sort_order`. OR/CR document upload.
Submit for approval → `PENDING_APPROVAL`. Admin approves → `verification_status =
VERIFIED`. Owner toggles `ACTIVE` / `INACTIVE`.

**Done when:** an owner creates a listing with 4 photos and OR/CR, an admin approves it,
and only then does it appear in browse.

### M4 — Marketplace
Browse grid, keyword search, filters (location, price range, brand, type, engine cc,
transmission, fuel), sorting, pagination. Details page with photo gallery, specs, rules,
owner card, rating. Build the WHERE clause dynamically but **always with bound
parameters** — never string-concatenate user input.

**Done when:** filters combine correctly, pagination preserves them in the query string,
and only `ACTIVE` + `VERIFIED` listings appear.

### M5 — Booking engine
**The single most important milestone.** Availability calendar showing blocked windows.
Booking form → price calculation (D-003 #5) → conflict check inside a transaction with
`SELECT ... FOR UPDATE` (D-003 #1) → `PENDING`. Owner blackout windows.

**Done when:** two overlapping bookings cannot both exist — prove it, and keep the proof.
Open the same booking form in two browser tabs, submit both, and show the second
rejected. That demo is worth marks at the defense.

### M6 — Booking lifecycle
Owner approve/reject. Renter cancel. `booking_status_history` written on every
transition. A `transition_to()` guard rejecting illegal moves (D-003 #4). An expiry
script for stale `PENDING` / `PAYMENT_PENDING` bookings.

**Done when:** an illegal transition (e.g. `COMPLETED` → `ACTIVE`) is refused, and every
legal one leaves a history row naming the actor.

### M7 — Payments & deposits (simulated)
Payment form writing `payments` rows with a generated reference. Deposit `HELD` on
payment. Booking → `CONFIRMED`. Owner earnings view.

**Done when:** paying a booking creates a `RENTAL` payment, a `SECURITY_DEPOSIT` payment,
a `HELD` deposit row, and moves the booking to `CONFIRMED`.

### M8 — Rental execution
Pickup inspection form: mileage, fuel, per-area condition, photos. Both parties confirm →
`ACTIVE`. Return request → owner confirms → return inspection. Side-by-side before/after
comparison view.

**Done when:** a full rental runs from pickup through return with both inspections stored
and comparable on one screen.

### M9 — Damage & completion
Damage reports with photos (`damage_report_photos`). Owner/admin sets `final_cost`.
Deposit resolution per D-003 #3. Booking → `COMPLETED`.

**Done when:** an accepted ₱500 damage on a ₱2,000 deposit yields `deduction_amount`
500.00 and `refund_amount` 1500.00, and the arithmetic is visible to both parties.

### M10 — Trust
Ratings after completion — renter rates motorcycle and owner, owner rates renter. Average
rating on listings and profiles, computed with a JOIN, not a query per row. In-app
notifications with an unread count.

**Done when:** ratings only become possible on `COMPLETED` bookings, once per party.

### M11 — Disputes
Raise a dispute against a booking, upload evidence, other party responds, admin decides
and records a resolution. Full audit trail.

### M12 — Admin, hardening, defense prep
Admin dashboard with real aggregate counts (replacing the hardcoded numbers still sitting
in `dashboard.php`), monthly booking/revenue charts, reports, audit log viewer. Then a
security pass against Blueprint §14, a rich demo seed, and a written walkthrough of the
happy path for the defense.

---

## Non-negotiables

Speed does not buy exceptions to these:

1. **Every POST verifies a CSRF token.**
2. **Every query is a prepared statement.** No exceptions, including admin pages.
3. **Every output is escaped** with `htmlspecialchars()`.
4. **Every page taking an ID checks ownership** — that the logged-in user may actually see
   *that* row, not merely that they hold the right role.
5. **Every upload validates MIME and size, and generates its own filename.**
6. **Money is `DECIMAL(10,2)`.**
7. **The booking conflict check runs inside a transaction with a row lock.**

Items 4 and 7 are the two most likely sources of a defense question, and the two most
likely to be quietly wrong.
