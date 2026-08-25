# RentAMoto

Peer-to-peer motorcycle rental marketplace (capstone). Plain PHP + MySQL, no framework —
see [DECISIONS.md](DECISIONS.md) D-004.

## Setup

> **One-time:** the upload folders must be writable by the web server (Apache runs as
> `daemon` under XAMPP, not as your user), or every upload fails with "could not be saved":
> ```
> chmod 777 uploads uploads/*/
> ```
> On a real host, give the folders to the web-server user instead of using 777.

1. Start Apache and MySQL in XAMPP.
2. Build the database (drops and rebuilds `rentamoto`):
   ```
   /Applications/XAMPP/xamppfiles/bin/mysql -u root < schema.sql
   ```
3. Load demo data (idempotent — re-run any time):
   ```
   /Applications/XAMPP/xamppfiles/bin/php seed.php
   ```
   or open http://localhost/RentAMoto/seed.php
4. Open http://localhost/RentAMoto/

## Demo logins

| Role   | Email                | Password       | Notes                    |
|--------|----------------------|----------------|--------------------------|
| Admin  | admin@rentamoto.com  | `admin123`     |                          |
| Owner  | marco@rentamoto.com  | `Password123!` | 3 verified motorcycles   |
| Owner  | liza@rentamoto.com   | `Password123!` | 3 motorcycles            |
| Renter | jenny@rentamoto.com  | `Password123!` | fully verified           |
| Renter | paolo@rentamoto.com  | `Password123!` | fully verified           |
| Renter | rina@rentamoto.com   | `Password123!` | verification still PENDING |

## Layout

- `index.php` — public marketplace home (no account needed) · D-007
- `login.php` · `register.php` · `logout.php` — auth
- `dashboard.php` — router; redirects to the dashboard for the user's role
- `renter/` · `owner/` · `admin/` — role areas
- `includes/` — `init.php` (entry point), `config.php`, `db.php` (PDO), `auth.php`,
  `csrf.php`, `validate.php`, `money.php`, `upload.php` (safe uploads), `nav.php`
  (role navigation), `events.php` (publish/subscribe), `notify.php`, `audit.php`,
  `layout_top.php`, `layout_bottom.php`
- `api/` — JSON endpoints for the asynchronous parts of the UI
- `includes/layout_public_top.php` / `_bottom.php` — the public (signed-out) shell
- `schema.sql` — the whole schema, re-runnable
- `seed.php` — demo data
- `uploads/` — user files; `.htaccess` denies execution
- `assets/` — `style.css`, `app.js` (browser event core), `login.js`, `register.js`,
  `notifications.js`, `browse.js`

## Tests

`tests/` holds assertions about the business rules — pricing, eligibility, blocking
statuses, what the database refuses, and that history survives deletion. See
[tests/README.md](../tests/README.md).

## Design

Marketplace calm: white surfaces, generous space, soft rounding, one warm accent
(`--accent`) used sparingly, and photos carrying the page. Type is Bricolage Grotesque for
headings and Plus Jakarta Sans for body. All tokens live at the top of `assets/style.css`;
change the palette there, not in components.

Every page starts with `require_once __DIR__ . '/includes/init.php';`.

## Event-driven architecture

This is an Event-Driven Programming project — see [DECISIONS.md](DECISIONS.md) D-006.

- **Browser:** `assets/app.js` exposes `RAM.publish` / `RAM.subscribe` and registers one
  delegated listener per event type on `document`. Pages mark triggers with `data-action`
  and forms with `data-async`; feature scripts subscribe rather than adding listeners.
- **Server:** `includes/events.php` exposes `emit()` / `on_event()`. Page code publishes a
  domain event (`emit('auth.login', …)`) and wildcard subscribers write the `audit_logs`
  and `notifications` rows.
- **Async:** `RAM.request()` wraps `fetch()` and publishes `request:start` /
  `request:success` / `request:error` / `request:end`. Endpoints live in `api/`.

## Notes

- The app uses PDO and prepared statements throughout.
- Passwords are hashed with `password_hash()`.
- Every POST verifies a CSRF token (`csrf_field()` / `require_csrf()`).
- All output is escaped with `e()` (`htmlspecialchars`).
