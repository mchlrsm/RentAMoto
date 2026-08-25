# RentAMoto

Peer-to-peer motorcycle rental marketplace (capstone). Plain PHP + MySQL, no framework —
see [DECISIONS.md](DECISIONS.md) D-004.

## Setup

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

- `index.php` · `register.php` · `logout.php` — auth
- `dashboard.php` — router; redirects to the dashboard for the user's role
- `renter/` · `owner/` · `admin/` — role areas
- `includes/` — `init.php` (entry point), `config.php`, `db.php` (PDO), `auth.php`,
  `csrf.php`, `validate.php`, `money.php`, `layout_top.php`, `layout_bottom.php`
- `schema.sql` — the whole schema, re-runnable
- `seed.php` — demo data
- `uploads/` — user files; `.htaccess` denies execution
- `assets/` — `style.css`, `app.js`, `login.js`, `register.js`

Every page starts with `require_once __DIR__ . '/includes/init.php';`.

## Notes

- The app uses PDO and prepared statements throughout.
- Passwords are hashed with `password_hash()`.
- Every POST verifies a CSRF token (`csrf_field()` / `require_csrf()`).
- All output is escaped with `e()` (`htmlspecialchars`).
