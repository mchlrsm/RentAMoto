# RentAMoto

Peer-to-peer motorcycle rental marketplace. Capstone project.
Runs under XAMPP at `http://localhost/RentAMoto/`.

## Read first

- **[BLUEPRINT.md](BLUEPRINT.md)** — master specification: scope, roles, modules,
  database tables, booking lifecycle, business rules, MVP scope, build order.
- **[DECISIONS.md](DECISIONS.md)** — amendments that supersede the blueprint. **D-003
  answers every open design question**; D-004 sets the stack; **D-006 makes the whole
  system event-driven**. Read before designing anything.
- **[LOGIN_EVENT_DRIVEN_GUIDE.md](LOGIN_EVENT_DRIVEN_GUIDE.md)** — §2 lists the six
  graded event-driven requirements this project is marked against.

Then pick the mode for the session:

- **[BUILD-FAST.md](BUILD-FAST.md)** — ship mode. Milestones M1–M12, definitions of done.
- **[LEARNING.md](LEARNING.md)** — teaching mode. 35 lessons, exercises, defense checks.

Never mix modes in one session. Don't redesign the project — work from the blueprint, and
log any change as a new `D-xxx` entry in DECISIONS.md.

## Stack

**Plain PHP + MySQL. No framework.** See [D-004](DECISIONS.md) — this supersedes the
earlier Laravel/Inertia/React decisions, because a working plain-PHP app already exists.

PHP · PDO · MySQL · vanilla JS · hand-written CSS · SweetAlert2 on the login page.

**This is an Event-Driven Programming subject.** The architecture is publish/subscribe on
both sides — `RAM.publish` / `RAM.subscribe` in `assets/app.js`, `emit()` / `on_event()`
in `includes/events.php`. See [D-006](DECISIONS.md) before writing any interactive page.

## Current state (2026-08-25) — M1 complete

Working: a **public marketplace home** at `index.php` (browse by area with no account —
D-007), registration (renter/owner), login at `login.php`, logout, CSRF on every POST, PDO
throughout, and `dashboard.php` routing by role to three real dashboards with live
aggregate queries.

Database: the full schema — 23 tables from Blueprint §7 with every D-003 decision applied.
`schema.sql` rebuilds it from scratch; `seed.php` loads demo data and is idempotent.

Shared code lives in `includes/`: `init.php` (single entry point), `config.php`, `db.php`
(PDO + query helpers), `auth.php` (login, roles, capabilities, `require_owns()`,
eligibility), `csrf.php`, `validate.php`, `money.php`, `events.php` (server-side
publish/subscribe), `notify.php`, `audit.php`, `layout_top.php`, `layout_bottom.php`.
See [D-005](DECISIONS.md).

The browser event core is `assets/app.js` (`RAM`), with `login.js`, `register.js`, and
`notifications.js` as subscriber modules. Async endpoints live in `api/`.

Next: **M3 — Motorcycles** (owner CRUD, photos, OR/CR, admin approval) in BUILD-FAST.md.

Demo logins: `admin@rentamoto.com` / `admin123` (admin), `marco@rentamoto.com` /
`Password123!` (owner), `jenny@rentamoto.com` / `Password123!` (renter).

## Non-negotiables

1. CSRF token verified on every POST.
2. Prepared statements on every query, admin pages included.
3. `htmlspecialchars()` on every output.
4. Every page taking an ID verifies the user may see **that row** — not just that they
   hold the right role.
5. Uploads validate MIME and size and generate their own filename.
6. Money is `DECIMAL(10,2)`, never float.
7. The booking conflict check runs inside a transaction with `SELECT ... FOR UPDATE`.
8. MVP scope only (Blueprint §15.1). Payments are simulated — no real gateway.
9. Interactive work goes through the event layer — delegated `data-action` triggers, a
   JSON endpoint in `api/`, and `emit()` for anything that notifies or is audited.
   No `onclick=` attributes, and no page writing `notifications` or `audit_logs` directly.
