# RentAMoto

Peer-to-peer motorcycle rental marketplace. Capstone project.
Runs under XAMPP at `http://localhost/RentAMoto/`.

## Read first

- **[BLUEPRINT.md](BLUEPRINT.md)** — master specification: scope, roles, modules,
  database tables, booking lifecycle, business rules, MVP scope, build order.
- **[DECISIONS.md](DECISIONS.md)** — amendments that supersede the blueprint. **D-003
  answers every open design question**; D-004 sets the stack. Read before designing
  anything.

Then pick the mode for the session:

- **[BUILD-FAST.md](BUILD-FAST.md)** — ship mode. Milestones M1–M12, definitions of done.
- **[LEARNING.md](LEARNING.md)** — teaching mode. 35 lessons, exercises, defense checks.

Never mix modes in one session. Don't redesign the project — work from the blueprint, and
log any change as a new `D-xxx` entry in DECISIONS.md.

## Stack

**Plain PHP + MySQL. No framework.** See [D-004](DECISIONS.md) — this supersedes the
earlier Laravel/Inertia/React decisions, because a working plain-PHP app already exists.

PHP · PDO · MySQL · vanilla JS · hand-written CSS ·
SweetAlert2 on the login page.

## Current state (2026-08-25) — M1 complete

Working: registration (renter/owner), login, logout, CSRF on every POST, PDO throughout,
`dashboard.php` routing by role to three real dashboards with live aggregate queries.

Database: the full schema — 23 tables from Blueprint §7 with every D-003 decision applied.
`schema.sql` rebuilds it from scratch; `seed.php` loads demo data and is idempotent.

Shared code lives in `includes/`: `init.php` (single entry point), `config.php`, `db.php`
(PDO + query helpers), `auth.php` (login, roles, capabilities, `require_owns()`,
eligibility), `csrf.php`, `validate.php`, `money.php`, `layout_top.php`,
`layout_bottom.php`. See [D-005](DECISIONS.md).

Next: **M2 — Profiles & verification** in BUILD-FAST.md.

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
