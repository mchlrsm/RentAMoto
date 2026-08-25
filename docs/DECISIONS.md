# Decisions & Open Questions

Amendments to [BLUEPRINT.md](BLUEPRINT.md) v1.0. Newest first.

---

## D-008 — History outlives the account; retire, never delete

**Status:** Decided (2026-08-25) · **Amends:** Blueprint §7 · **Found by:** the logic audit

The original foreign keys made every history table `ON DELETE CASCADE` from `users` and
`motorcycles`. Deleting one user erased their bookings, and the cascade continued into
`payments`, `security_deposits`, `damage_reports`, `disputes`, and `ratings`. Deleting a
listing did the same to its completed rentals. This was proven, not theorised: a COMPLETED
rental with a PAID payment and a REFUNDED deposit vanished on a single `DELETE FROM users`.

That contradicts D-003 #3 — the ledger is append-only — and it would destroy the evidence
a dispute depends on.

**Decision:** rows that record *what happened* are `ON DELETE RESTRICT`:

`bookings` (renter, owner, motorcycle) · `payments` · `security_deposits` · `payouts` ·
`damage_reports` · `disputes` · `ratings`

Rows that are genuinely *part of* their parent still cascade: `user_profiles`,
`user_verifications`, `notifications`, `motorcycle_photos`, `motorcycle_documents`,
`motorcycle_availability`, `booking_status_history`, `rental_inspections`,
`inspection_photos`, `damage_report_photos`, `dispute_evidence`.

**Consequence:** the database now refuses to delete a user or a listing that has history.
That is the intended answer, not an obstacle to work around:

- Retire an account with `users.status` — `DEACTIVATED`, `SUSPENDED`, `BANNED`.
- Retire a listing with `motorcycles.status` — `INACTIVE`. **M3's owner "delete" must set
  `INACTIVE`, not issue a `DELETE`.**
- A user who never transacted can still be deleted outright, and their profile,
  verifications, and notifications go with them.

**Also fixed in the same pass:**

1. **Revoking a verified ID left the account reading `ACTIVE`.** Booking was correctly
   blocked (eligibility checks the verification rows, not the status column), but
   `users.status` claimed otherwise. Rejecting a previously `VERIFIED` identity now stands
   an `ACTIVE` account back down to `PENDING` and says so in the notification.
   `SUSPENDED` / `BANNED` are separate admin decisions and are left alone.
2. **A failed second upload could destroy the first.** `renter/verification.php` deleted
   the old file before storing the new one, so a mid-way `UploadError` left the user with
   neither. New files are now stored first, the row is written, and only then are the
   superseded files removed; a failure cleans up what it wrote and leaves the submission
   exactly as it was.

**Regression cover:** `tests/` holds the audit as runnable assertions — `rules_test.php`,
`constraints_test.php`, `retention_test.php`. 53 assertions, all naming the decision they
protect.

---

## D-007 — The front door is the marketplace, not the login form

**Status:** Decided (2026-08-25) · **Implements:** Blueprint §12 · **Supersedes:** the
login-at-`index.php` arrangement from the original build

A renter's first encounter should be the machines available near them. Blueprint §12
already says so — it lists **Public: Home · Browse Motorcycles · Motorcycle Details** —
but the app opened on a login form, which is a marketplace with its shop window boarded up.

**Decision:**

- `index.php` is the **public** home: available motorcycles, grouped by area, browsable
  with no account.
- `login.php` holds the login page (moved). `require_login()` and `logout.php` redirect
  there.
- Signing in is required to **book**, not to look. Listing cards link to the details page
  when signed in and to `login.php` when not.

**Public visibility rule:** only `status = ACTIVE` **and** `verification_status = VERIFIED`
listings are ever queried on the public page — Booking Rule 2, enforced in the WHERE clause
rather than in the template.

**What shipped now vs. M4.** This is the discovery path and the listing grid: area chips
built from the locations that actually have stock, a keyword search that filters
server-side (shareable URL, works with JavaScript off) and narrows in place client-side via
the `field:input` event (D-006), and an owner call-to-action for the supply side. The full
M4 scope — price/brand/type/cc/transmission/fuel filters, sorting, pagination, and the
motorcycle details page — is unchanged and still M4.

---

## D-006 — The system is event-driven end to end

**Status:** Decided (2026-08-25) · **Amends:** Blueprint §5, §6 · **Applies to:** every milestone

This is an **Event-Driven Programming** subject, and
[LOGIN_EVENT_DRIVEN_GUIDE.md](LOGIN_EVENT_DRIVEN_GUIDE.md) §2 lists the six graded
requirements. Those requirements are not a property of the login page — the whole
system is built on them.

**One vocabulary on both sides of the wire.** The browser and PHP use the same
publish/subscribe model, so the same explanation covers the whole system at the defense:

| Concept | Browser (`assets/app.js`) | Server (`includes/events.php`) |
|---|---|---|
| Publisher | `RAM.publish('action', …)` | `emit('booking.approved', …)` |
| Subscriber | `RAM.subscribe('action', fn)` | `on_event('booking.approved', fn)` |
| Wildcard | — | `on_event('*', fn)` — audit, notifications |
| Loose coupling | subscribers never know the publisher | booking code never writes `notifications` or `audit_logs` |

**How the six requirements are met system-wide:**

1. **Event sources** — forms, buttons, inputs, and the notification bell. Marked with
   `data-action` / `data-async` so they need no per-page wiring.
2. **Listeners and handlers** — `app.js` registers *one* listener per event type on
   `document`. No `onclick=` attributes anywhere; behaviour stays in JavaScript.
3. **Propagation** — that single listener works because clicks bubble from the target up
   to `document`, so elements rendered later are handled with no extra code. The
   `data-confirm` guard is registered in the **capture** phase (`addEventListener(…, true)`)
   so it can stop a destructive click *before* the bubbling handler runs. Both phases are
   used for a real reason, not as a demonstration.
4. **Synchronous vs asynchronous** — `RAM.request()` wraps `fetch()` and publishes
   `request:start` → `request:success` | `request:error` → `request:end`. The page keeps
   responding to events while PHP works. JSON endpoints live in `api/`.
5. **Common event types** — mouse (delegated `click`), keyboard (`keydown`; Escape closes
   panels, Enter submits through the form's `submit` event), form (`submit`), focus/blur
   (`focusin` / `focusout`), input (`input` clears errors and drives live checklists).
6. **Observer / subscriber** — `RAM.subscribe` / `RAM.publish` in the browser,
   `on_event` / `emit` in PHP. Toasts, the notification badge, the audit trail, and the
   notification rows are all subscribers.

**Cancellable custom events.** `form:validate` receives a payload with `cancel(reason)`,
and `form:success` / `form:error` receive a `handled` flag. This mirrors the DOM's own
`preventDefault()`, and it is how `login.js` runs its SweetAlert sequence instead of the
default redirect without either file knowing about the other.

**PHP remains the authority.** Every event-driven convenience in the browser is repeated
server-side: validation, CSRF, prepared statements, and object-level authorization run on
every request regardless of what JavaScript did.

**Consequence for the remaining milestones.** Each one ships its interactive parts through
this layer — a JSON endpoint under `api/`, delegated `data-action` triggers, and `emit()`
for anything that should notify or be audited. Booking approval, payment, inspections, and
dispute updates are domain events, not just table updates.

---

## D-005 — M1 foundation conventions

**Status:** Decided (2026-08-25) · **Implements:** BUILD-FAST M1

Small choices made while building the foundation, logged so they are not re-litigated:

1. **`users.full_name` → `users.name`.** Matches Blueprint §7.1. The session key stays
   `$_SESSION['user_name']`.
2. **`includes/init.php` is the single entry point.** It boots the session, timezone, and
   error handling, defines the small helpers (`e()`, `url()`, `redirect()`, `flash()`,
   `json_response()`), then loads `db.php`, `csrf.php`, `auth.php`, `validate.php`,
   `money.php`. Every page starts with one `require_once`, and `config.php` stays
   constants-only as the target file layout specifies.
3. **Statuses are MySQL `ENUM`s, not lookup tables.** The value sets are fixed by the
   blueprint and never edited at runtime, so an ENUM enforces them at the database level
   with no join. `booking_status_history.from_status` / `to_status` are `VARCHAR` so the
   history survives a future enum change.
4. **`bookings.reference`** — a unique human-quotable booking code, needed for payment
   references and for the defense demo. Additive to Blueprint §7.7.
5. **Registration picks `RENTER` or `OWNER`**; `ADMIN` is never self-assignable. New
   accounts are `PENDING` and become `ACTIVE` when an admin approves their verification
   (M2), which is exactly what `renter_is_eligible()` / `owner_is_eligible()` check
   (D-003 #9).
6. **`require_owns(...$ownerIds)`** is the object-level authorization guard
   (non-negotiable #4). Admins pass it; everyone else must match a row-owning id.
7. **`setup_db.php` deleted.** `schema.sql` + `seed.php` replace it — a third schema
   definition would only drift.
8. **Uploads are non-executable** — `uploads/.htaccess` turns the PHP engine off and
   denies script extensions, ahead of the upload handling in M2.

---

## D-004 — Ship on plain PHP + MySQL, not Laravel

**Status:** Decided (2026-08-25) · **Supersedes:** D-001, D-002

A working plain-PHP application already exists — `config.php`, `index.php` (login),
`register.php`, `dashboard.php`, `logout.php`, `assets/`, with sessions, prepared
statements, and `password_hash()`. Auth is done and correct.

Moving to Laravel now means discarding that, installing a framework, and learning
migrations, Eloquent, routing, Blade, middleware, and policies before the next feature
ships. On a finish-fast track that trade does not pay.

**Decision:** continue in plain PHP + MySQL. No framework.

**What this costs, and how it's covered:**

| Laravel would give | Hand-rolled replacement |
|---|---|
| CSRF protection | `includes/csrf.php` — `csrf_field()` / `verify_csrf()`, on every POST |
| Auth middleware | `includes/auth.php` — `require_login()`, `require_role()` |
| Policies | `can_access_booking($user, $booking)` style guards, called in every page |
| Migrations | `schema.sql` as the single versioned schema file, re-runnable |
| Eloquent | `includes/db.php` query helpers + prepared statements |
| Validation | `includes/validate.php` — reusable field validators |
| Blade layouts | `includes/layout_top.php` / `layout_bottom.php` includes |

**Database access switches from MySQLi to PDO** in M1. Named parameters and `fetchAll()`
cut roughly a third of the lines off every query, and there are ~100 queries ahead. It's
a 30-minute change across four existing files.

**Blocking check (same as D-002):** if the approved proposal names Laravel or React,
confirm with the adviser first. The database design, business rules, and every decision
in D-003 are framework-independent and hold either way.

**Note:** `docs/README.md` says the app uses PDO. It currently uses MySQLi. Fix that line
when M1 lands.

---

## D-003 — All ten open questions resolved

**Status:** Decided (2026-08-25) · **Closes:** the "Open questions" section below

Every open question is answered here so implementation never stalls on a design
decision. Each answer is the one to implement; the reasoning is the defense answer.

### 1. Overlap prevention

Application-level checks race. Use a database transaction with a row lock:

```php
DB::transaction(function () use ($data) {
    Motorcycle::where('id', $data['motorcycle_id'])->lockForUpdate()->firstOrFail();

    $conflict = Booking::where('motorcycle_id', $data['motorcycle_id'])
        ->whereIn('status', BookingStatus::blocking())
        ->where('start_datetime', '<', $data['end_datetime'])
        ->where('end_datetime',   '>', $data['start_datetime'])
        ->exists();

    if ($conflict) throw new BookingConflictException();

    return Booking::create($data);
});
```

`lockForUpdate()` issues `SELECT ... FOR UPDATE`, so a second concurrent request blocks
until the first commits, then sees the new booking. The overlap test is
`start < other_end AND end > other_start` — two intervals overlap unless one ends before
the other starts.

**Blocking statuses** (hold the slot): `PENDING`, `OWNER_APPROVED`, `PAYMENT_PENDING`,
`PAID`, `CONFIRMED`, `PICKUP_PENDING`, `ACTIVE`, `RETURN_PENDING`, `INSPECTION`,
`DISPUTED`.
**Non-blocking** (release it): `REJECTED`, `CANCELLED`, `EXPIRED`, `COMPLETED`.

`PENDING` holds the slot so a renter isn't outbid while awaiting owner approval. A
scheduled command expires `PENDING` after 24h and `PAYMENT_PENDING` after 1h.

### 2. `motorcycle_availability` semantics

Rows are **owner-declared blackout windows only** — bookings are never written here.
`status` ∈ `BLOCKED`, `MAINTENANCE`. A motorcycle is available for a window when there
is no blocking booking *and* no blackout row overlapping it. One source of truth per
fact; no synchronisation to get wrong.

### 3. Deposit ↔ damage reconciliation

`security_deposits.deduction_amount` is a **stored snapshot**, written once at
resolution: the sum of `final_cost` across that booking's `ACCEPTED` damage reports.
`refund_amount = amount - deduction_amount`. `damage_reports` gains `final_cost`
(admin/owner-agreed) alongside `estimated_cost` (reporter's claim).

Stored, not computed, because the figure must not change if a report is edited later.
A dispute that reverses a deduction writes a new `REFUND` payment row rather than
mutating the deposit — the ledger is append-only.

### 4. Status transition guards

A PHP `enum BookingStatus` holds the transition map; `Booking::transitionTo()` is the
only way status changes and rejects illegal moves. Every transition writes a
`booking_status_history` row: `from_status`, `to_status`, `actor_id`, `reason`,
`created_at`.

### 5. Duration and pricing

`bookings.rental_hours` (`INT`). Billing: under 24h and `hourly_rate` set → hourly;
otherwise per 24h block, any partial block rounding **up** to a full day.

Rates are **frozen at booking creation** — `bookings` stores `rate_type`,
`rate_snapshot`, and the computed `rental_fee` and `security_deposit`. An owner editing
their price must never alter a confirmed booking's total.

### 6. Money

`DECIMAL(10,2)` on every monetary column. Cast to `decimal:2` on models. Never `FLOAT`.

### 7. Timezone

`config/app.php` → `'timezone' => 'Asia/Manila'`. All `DATETIME` columns store Manila
local time. Single-country platform, so UTC conversion buys nothing and introduces
off-by-8 bugs in the availability calendar. Documented so it is a decision, not an
accident.

### 8. Damage photos

A proper `damage_report_photos` table (`id`, `damage_report_id`, `photo_path`,
`caption`, `created_at`), not a JSON column — photos must be referenceable as dispute
evidence.

### 9. Verification granularity

`user_verifications.verification_type` ∈ `IDENTITY`, `DRIVERS_LICENSE`.

- **Renter eligible to book:** `users.status = ACTIVE` and a `VERIFIED` `IDENTITY` and a
  `VERIFIED` `DRIVERS_LICENSE`.
- **Owner eligible to list:** `users.status = ACTIVE` and a `VERIFIED` `IDENTITY`.
- **Listing bookable:** `status = ACTIVE` and `verification_status = VERIFIED`, which
  requires `VERIFIED` OR and CR documents.

### 10. Dual roles

Keep the single `users.role` column — no pivot table. `OWNER` is a superset of `RENTER`:
an owner can rent, a renter who completes owner verification is promoted to `OWNER`.
Authorization checks **capability, not equality**:

```php
public function canRent(): bool  { return in_array($this->role, ['RENTER', 'OWNER']); }
public function canList(): bool  { return $this->role === 'OWNER'; }
public function isAdmin(): bool  { return $this->role === 'ADMIN'; }
```

Policies call these, never `$user->role === 'RENTER'`. If true many-to-many roles are
ever needed, only these three methods change.

---

## D-002 — Frontend: Blade + Tailwind + Alpine.js instead of React

**Status:** Proposed, pending confirmation (2026-08-16) · **Amends:** D-001

The developer knows PHP, SQL, and HTML/CSS but has never written JavaScript. React would
require learning JS syntax, ES modules, JSX, components, props, state, hooks, and the
npm/Vite toolchain *before* the first page renders — roughly 3–4 weeks of a 16-week
schedule, spent on the layer they are least able to defend at a panel.

**Blade** is HTML with PHP embedded — directly buildable with existing knowledge.
**Tailwind** stays (it is CSS classes). **Alpine.js** covers the few genuinely
interactive pieces — availability calendar, live search filters, image gallery — in HTML
attributes, learnable in an afternoon.

Nothing technically substantial is lost. Blueprint §18 lists the parts that make this
project defensible — overlap prevention, role-based authorization, verification,
transaction lifecycle, rental lifecycle, damage handling, disputes. All of them are
backend work, identical under either choice.

**Blocking check:** if the approved capstone proposal or title defense document names
React specifically, confirm with the adviser before adopting this. Until then, weeks 1–4
(planning, ERD, database, Laravel foundation, auth) are identical under both options, so
work proceeds without the answer.

---

## D-001 — Stack: Laravel + Inertia + React, not a separate API + SPA

**Status:** Decided (2026-08-16) · **Supersedes:** Blueprint §5 / §13

The blueprint specifies a Laravel REST API with a standalone React SPA consuming it.
For a solo capstone this is the wrong trade. Use **Laravel + Inertia.js + React +
Tailwind** as one integrated application instead.

**Why:**

- A separate SPA means building and maintaining two auth systems (Sanctum tokens or
  cookie/CORS setup), two routers, two deploy targets, and a hand-written API client for
  every one of the ~35 build-order items. That is weeks of plumbing that earns no marks.
- Inertia keeps React components and Tailwind exactly as the blueprint intends — the
  frontend still *is* React. What disappears is the HTTP layer between controller and
  component: controllers return `Inertia::render('Bookings/Show', [...])` and the React
  page receives typed props. No `fetch`, no loading states for page data, no token refresh.
- Laravel's session auth, CSRF protection, validation error bag, and authorization
  policies work out of the box. Blueprint §14 (object-level authorization, CSRF) is then
  mostly configuration rather than custom middleware.
- It deploys as a single app under XAMPP's `htdocs`, matching the existing local setup.

**Cost of this choice:** no ready-made public API for a future mobile app (Blueprint §6
lists mobile as *Future*). If mobile ships later, add a versioned `/api/v1` layer over
the same service classes then — the business logic lives in services, not controllers,
specifically so this stays cheap.

**Consequence for §13:** routes become Inertia page routes plus a small number of true
JSON endpoints for genuinely async interactions — availability calendar lookups, search
filtering, and notification polling.

---

## Open questions to settle during ERD design — CLOSED by D-003

> **All ten are answered in D-003 above.** Kept here as the record of what was asked and
> why it mattered; do not re-open these during implementation.

1. **Overlap prevention (Rule 1).** A `WHERE NOT (end <= :start OR start >= :end)` check
   in application code is racy — two simultaneous requests both pass, both insert. Decide
   the mechanism: a transaction with `SELECT ... FOR UPDATE` on the motorcycle row, a
   generated-column unique constraint, or an explicit lock table. Also define which
   booking statuses count as blocking (`PENDING` holds the slot, or only `CONFIRMED`?),
   and whether an unpaid booking expires automatically.

2. **`motorcycle_availability` semantics.** Is a row an *available* window, a *blocked*
   window, or both via `status`? Blueprint §7.6 lists a `status` column but never defines
   its values, and the answer changes every availability query. Also: do confirmed
   bookings write rows into this table, or is availability derived by joining bookings?

3. **Deposit ↔ damage reconciliation.** `security_deposits.deduction_amount` is a single
   number, but a booking can have several `damage_reports` each with an
   `estimated_cost`. Define whether deduction is the accepted-reports sum (computed) or
   an admin-entered figure (stored), and what happens when a report is later disputed.

4. **Status transition guards.** §8 draws the lifecycle but nothing enforces it. Decide
   where legal transitions live (a state machine on the Booking model) and confirm every
   transition writes a `booking_status_history` row with actor and reason.

5. **Duration and pricing.** `bookings.rental_duration` — hours or days? Both rates
   exist on `motorcycles`. Define the rule that picks between them, how partial days
   round, and whether `rental_fee` is frozen at booking time (it must be — an owner
   editing their rate cannot retroactively change a confirmed booking's price).

6. **Money type.** Never `FLOAT`. Use `DECIMAL(10,2)`, or integer centavos, consistently
   across `bookings`, `payments`, `security_deposits`, and `damage_reports`.

7. **Timezone.** Store UTC and render in `Asia/Manila`, or store local throughout?
   Booking windows and overlap comparisons both depend on this being consistent.

8. **`damage_reports.photos`.** Listed as a single column, but §7 also defines
   `inspection_photos`. Make damage photos a proper related table rather than a JSON blob
   so they can be referenced as dispute evidence.

9. **Verification granularity.** A renter needs a license; an owner needs an ID plus per-
   motorcycle OR/CR. Confirm `user_verifications.verification_type` covers this, and
   define what "renter is eligible" (Rule 3) checks exactly.

10. **Dual roles.** `users.role` is singular, but a real user may both own and rent. Decide
    now: a single role, or a pivot table. Retrofitting this later touches every policy.
