# RentAMoto

A peer-to-peer motorcycle rental marketplace, built for **IT 307 – Event-Driven Programming**.

Owners list motorcycles they are not using. Renters book them for specific dates and pay from an in-app Balance Wallet. The system blocks double bookings, refunds cancellations, and closes a rental only when both the renter and the owner confirm the return. An administrator oversees everything through a read-only console.

## Event-driven design

Every important action **publishes an event**, and separate **subscribers** react to it.

- **Server (PHP):** `includes/events.php` provides `subscribe()` and `publish()`. Business functions in `includes/simple_app.php` publish events such as `rental:confirmed`, `rental:cancelled`, `rental:return-confirmed`, `rental:completed` and `wallet:topped_up`. Subscribers move the money and write every event to the `event_log` table. They run inside the publisher's database transaction, so a failing subscriber rolls the whole action back.
- **Browser (JavaScript):** `assets/events.js` provides the `RentAMoto.on()` / `RentAMoto.emit()` bus. Forms with a `data-event` attribute publish `*-requested` events that handlers can cancel. The booking page (`assets/simple.js`) and the chat (`assets/chat.js`) are built on the same bus.

`FLOW.md` describes every flow and event in detail.

## Features

- Marketplace with booked-date checks and price calculation (1–30 days)
- Balance Wallet with a full ledger (top-up, booking payment, booking earning, refund)
- Cancellation with full refund until the day before pickup
- Two-party return confirmation ("I returned it" / "I got it back")
- Owner dashboard (Hosting mode) and renter trips (My rentals)
- Renter–owner chat per motorcycle
- Read-only admin console: motorcycles, rentals, transactions (with a ledger balance check) and people

## Tech stack

PHP 8 (no framework) · MariaDB/MySQL with PDO · Apache (XAMPP) · HTML, CSS and vanilla JavaScript

## Running it on XAMPP

1. Put the project in `xamppfiles/htdocs/RentAMoto` (Windows: `C:\xampp\htdocs\RentAMoto`).
2. Start **Apache** and **MySQL** in the XAMPP control panel.
3. Create the database (this replaces any existing `rentamoto` database):
   ```bash
   mysql -u root < schema.sql
   ```
   Or import `schema.sql` in phpMyAdmin.
4. Load the demo accounts, motorcycles and demo rentals:
   ```bash
   php seed.php
   php seed_demo_activity.php
   ```
5. Open <http://localhost/RentAMoto/>.

The database settings are in `includes/config.php` (XAMPP defaults: `root`, no password, port 3306).

### Demo accounts

| Role   | Email                | Password     |
| ------ | -------------------- | ------------ |
| Renter | renter@rentamoto.com | Password123! |
| Owner  | owner@rentamoto.com  | Password123! |
| Admin  | admin@rentamoto.com  | admin123     |

These are demo-only credentials for a local classroom setup.

## Tests

`tests/e2e.php` runs 236 end-to-end checks over HTTP against a separate test database. It covers booking, double-booking, insufficient balance, cancellation and refund, the two-party return, the admin restrictions, ledger balance and the published events.

The app and the tests must both point at the throwaway database, so start a separate PHP server for it (run from the folder that contains `RentAMoto/`, i.e. `htdocs`):

```bash
RAM_DB_NAME=rentamoto_test php -S 127.0.0.1:8099 -t .
```

Then, in a second terminal inside `RentAMoto/`:

```bash
RAM_DB_NAME=rentamoto_test php tests/e2e.php http://127.0.0.1:8099/RentAMoto
```

The test drops and rebuilds `rentamoto_test` and refuses to run against the real `rentamoto` database.

## Project files

| Path | Contents |
| --- | --- |
| `includes/events.php` | Server publish/subscribe |
| `includes/simple_app.php` | Marketplace logic, publishers and subscribers |
| `assets/events.js` | Browser event bus |
| `admin/` | Read-only admin console |
| `schema.sql`, `seed.php`, `seed_demo_activity.php` | Database and demo data |
| `*.pdf`, `*.pptx` | Proposal and prototype presentations |
