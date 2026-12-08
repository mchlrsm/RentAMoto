# RentAMoto File-to-File Flow

This document maps the active files in the simplified RentAMoto peer-to-peer motorcycle rental system.
Archived temporary files are stored in `archive/unused-development/` and are not part of the application flow.

## 1. Active File Map

```text
index.php
  ├── includes/init.php
  │     ├── includes/config.php
  │     ├── includes/db.php
  │     ├── includes/csrf.php
  │     ├── includes/auth.php
  │     └── includes/validate.php
  ├── includes/simple_app.php   (also loads includes/events.php + includes/topbar.php)
  ├── assets/style.css
  ├── assets/events.js          (shared browser event bus)
  └── assets/simple.js

login.php / register.php / logout.php / dashboard.php
  └── includes/init.php

rental.php
  ├── includes/init.php
  ├── includes/simple_app.php
  ├── assets/style.css
  └── assets/simple.js

my_rentals.php  /  wallet.php  /  chat.php
  ├── includes/init.php
  ├── includes/simple_app.php
  ├── includes/chat_box.php   (the message box shared by chat.php and rental_result.php)
  └── assets/events.js (+ assets/chat.js for chat.php)

rental_result.php   (renter and owner can message each other right on the rental; admins can only view)
  ├── includes/init.php
  ├── includes/simple_app.php
  └── assets/style.css

admin/motorcycles.php  /  admin/rentals.php  /  admin/transactions.php  /  admin/people.php   (read-only oversight)
  ├── includes/init.php
  ├── includes/simple_app.php
  ├── includes/admin_nav.php   (section tabs, page head/foot, filter chips)
  └── assets/style.css

owner/dashboard.php
  ├── includes/init.php
  ├── includes/simple_app.php
  └── assets/style.css
```

## 2. Common Bootstrap Flow

Every PHP page begins with `includes/init.php`.

```text
Any PHP page
    ↓ require_once
includes/init.php
    ↓
includes/config.php       Application and database constants
    ↓
Session starts
    ↓
includes/db.php           PDO database connection and query helpers
    ↓
includes/csrf.php         CSRF tokens for forms
    ↓
includes/auth.php         Login, session, role, and access checks
    ↓
includes/validate.php     Reusable validation functions
    ↓
Page-specific PHP logic
    ↓
HTML response to the browser
```

### Core support files

| File | Purpose | Used by |
|---|---|---|
| `includes/config.php` | Defines app URL, timezone, and MySQL settings | `init.php`, `db.php` |
| `includes/db.php` | Creates PDO connection and provides `query()`, `fetch_one()`, `fetch_all()`, `transaction()` | All database pages |
| `includes/csrf.php` | Creates and verifies form tokens | Login, registration, rental, admin forms |
| `includes/auth.php` | Reads the logged-in user and routes by role | Login, protected pages, dashboard |
| `includes/validate.php` | Validates names, email, phone, password, and values | Registration and form processing |
| `includes/simple_app.php` | Listings, pricing, rental lifecycle (book / cancel / return), wallet, uploads, schema upkeep, and the server-side event subscribers | All pages |
| `includes/events.php` | Server-side `subscribe()` / `publish()` — the publish/subscribe bus | `simple_app.php` |
| `assets/style.css` | Shared visual styling | All visible pages |
| `assets/events.js` | Browser-side `RentAMoto.on()` / `RentAMoto.emit()` bus, plus form events (`data-event`) | All pages with forms |
| `assets/simple.js` | Browser clicks, price calculation, async rental event | `index.php`, `rental.php` |
| `assets/demo/*.jpg` | Real motorcycle photos used by `seed.php` (credits in `assets/demo/CREDITS.md`) | `seed.php` |
| `tests/e2e.php` | End-to-end tests against a throwaway database | developers |

## 3. Public Home Flow

```text
Browser opens index.php
    ↓
index.php → includes/init.php
    ↓
index.php → includes/simple_app.php
    ↓
index.php calls load_motorcycles()
    ↓
includes/simple_app.php → includes/db.php
    ↓
MySQL motorcycles table
    ↓
Only motorcycles with status = ACTIVE are returned
    ↓
index.php displays motorcycle cards
    ↓
assets/simple.js handles "Rent this motorcycle"
    ↓
Browser opens rental.php?id={motorcycleId}
```

`index.php` also checks the current session:

```text
Not logged in  → Login / Create account buttons
Logged in      → Signed-in name / Log out
Admin          → Admin motorcycle link
```

## 4. Login Flow

```text
User opens login.php
    ↓
login.php → includes/init.php
    ↓
User submits the login form
    ↓
login.php → includes/csrf.php
    ↓
login.php queries users through includes/db.php
    ↓
password_verify() checks the password
    ↓
includes/auth.php → login_user()
    ↓
User ID, name, email, and role are stored in the session
    ↓
includes/auth.php → home_for_role()
    ├── ADMIN  → admin/motorcycles.php
    ├── OWNER  → owner/dashboard.php
    └── RENTER → index.php
```

## 5. Registration Flow

```text
User opens register.php
    ↓
register.php → includes/init.php
    ↓
User enters name, email, phone, role, and password
    ↓
register.php → includes/csrf.php
register.php → includes/validate.php
    ↓
register.php checks whether email already exists
    ↓
includes/db.php → transaction()
    ↓
New row inserted into users
    ↓
includes/auth.php → login_user()
    ↓
User is redirected to index.php or the role home page
```

A new user may register as:

```text
RENTER or OWNER
```

An `ADMIN` account is created only by seed/demo data, not by public registration.

## 6. Renter Motorcycle Request Flow

```text
index.php
    ↓ click: Rent this motorcycle
assets/simple.js
    ↓ window.location.href
rental.php?id={motorcycleId}
    ↓
rental.php → includes/init.php
rental.php → includes/simple_app.php
    ↓
Database loads motorcycle and owner
    ↓
Renter fills customer name and rental dates
    ↓ click: Calculate price
assets/simple.js calculates visible estimate
    ↓ click: Confirm rental
assets/simple.js submit listener
    ↓ event.preventDefault()
    ↓ creates event data
    ↓ triggerRentalRequested(data)
    ↓ runs all registered handlers
    ↓ fetch() sends POST to rental.php
rental.php validates CSRF and form values
    ↓
save_rental()   — re-prices the booking on the server (the browser's total is ignored)
    ↓ transaction()
    ├── INSERT one row into rentals (status CONFIRMED)
    └── publish('rental:confirmed')   → subscribers, see section 15
    ↓
rental.php returns JSON
    ↓
assets/simple.js receives JSON
    ├── updates visible request message
    ├── publishes wallet:changed → every wallet balance on the page updates
    ├── opens the confirmation popup
    └── keeps the browser on rental.php without refresh
```

## 7. Activity 3 Event Flow

The event code is in `assets/simple.js`.

```text
User submits rental form
    ↓
document.addEventListener('submit', ...)
    ↓
const data = { renterId, ownerId, motorcycleId, dates, total }
    ↓
triggerRentalRequested(data)
    ↓
rentalRequestHandlers.forEach(handler => handler(data))
    ├── Handler 1: initiates rental save and allows async request
    ├── Handler 2: updates availability feedback in the page
    ├── Handler 3: displays rental request feedback
    └── Lambda: writes console evidence
    ↓
fetch() → rental.php
    ↓
PHP save_rental() → MySQL
```

### Event data

The event carries:

```text
renterId
ownerId
motorcycleId
customerName
rentalDate
returnDate
totalAmount
```

### Activity 3 files

| File | Responsibility |
|---|---|
| `rental.php` | Provides the form, owner/renter IDs, and PHP POST/JSON endpoint |
| `assets/simple.js` | Creates the event, registers handlers, logs output, and calls `fetch()` |
| `includes/simple_app.php` | Saves the request and changes motorcycle availability in one transaction |
| `assets/style.css` | Styles the pending confirmation popup |

## 8. PHP Rental Database Flow

```text
rental.php
    ↓ calls
calculate_rental_total()
    ↓ reads
motorcycles.daily_rate
    ↓ returns
number of days + total price

rental.php
    ↓ calls
save_rental()
    ↓ calls
transaction()
    ├── SELECT motorcycle FOR UPDATE   (only one of two simultaneous bookings can win)
    ├── quote_rental()                 (dates valid, pickup not in the past, at most 30 days)
    ├── lock both users' wallets in id order
    ├── INSERT rentals row with status CONFIRMED
    └── publish('rental:confirmed')    (payment + availability subscribers run inside this transaction)
```

The transaction prevents the rental from being partly saved: if the renter cannot pay, the payment subscriber throws and the rental row is rolled back with everything else. The database work happens once on the server; JavaScript does not directly write to MySQL.

## 9. Rental Result Flow

There are two result paths:

### Async path used by the current form

```text
rental.php POST with XMLHttpRequest header
    ↓
PHP returns JSON
    ↓
assets/simple.js updates rental.php
    ↓
Pending popup appears without a page refresh
```

### Traditional result page

```text
rental_result.php?id={rentalId}
    ↓
rental_result.php → includes/init.php
rental_result.php → includes/simple_app.php
    ↓
get_rental_result($rentalId)
    ↓
MySQL rentals + motorcycles + users
    ↓
Rental result page displays customer, motorcycle, owner, dates, total, and status
```

## 10. Owner Flow

```text
Owner logs in through login.php
    ↓
includes/auth.php → home_for_role('OWNER')
    ↓
owner/dashboard.php
    ↓
require_role('OWNER')
    ↓
MySQL query: motorcycles WHERE owner_id = current owner
    ↓
MySQL query: rentals WHERE owner_id = current owner
    ↓
Owner sees owned motorcycles and rentals
    ↓
Owner can: list a motorcycle (with photo), Pause / Resume a listing,
           Confirm a return (on/after the return date; the renter confirms too) — see section 15
```

The owner relationship is:

```text
users.id where role = OWNER
    ↓ owner_id
motorcycles.owner_id
    ↓ motorcycle_id + owner_id
rentals
    ↑ renter_id
users.id where role = RENTER
```

## 11. Admin Flow

The admin is an **overseer**, not a participant: they do not rent, host, message or hold money.

```text
Admin logs in through login.php
    ↓
includes/auth.php → home_for_role('ADMIN')
    ↓
admin/motorcycles.php        (require_role('ADMIN'))
    ↓ section tabs (includes/admin_nav.php)
┌───────────────┬──────────────────┬─────────────────────────┬───────────────────┐
│ Motorcycles   │ Rentals          │ Transactions            │ People            │
│ every listing │ every booking +  │ the whole wallet ledger │ renters and owners│
│ and its state │ return progress  │ + "Balanced" check      │ + wallets (view)  │
└───────────────┴──────────────────┴─────────────────────────┴───────────────────┘
```

| Admin can | Admin cannot |
|---|---|
| See every motorcycle, rental, transaction, renter and owner | Add balance (`wallet.php` redirects to Transactions; `top_up_wallet()` refuses admins) |
| Open any rental's detail page (read-only) | Book a motorcycle (`rental.php` and `save_rental()` refuse admins) |
| Pause / Resume a listing (moderation) | Add or delete motorcycles (owners list their own) |
| Filter rentals by status, the ledger by type, people by role | Cancel a booking or confirm a return (only the renter / owner can) |
| | Join conversations (`chat.php` redirects away) |

The Transactions page reconciles the ledger: the sum of every wallet balance must equal the sum of every ledger row, and it says **Balanced** or **Mismatch**.

## 12. Logout Flow

```text
User clicks Log out
    ↓
logout.php → includes/init.php
    ↓
logout.php → includes/auth.php → logout_user()
    ↓
Session is cleared and destroyed
    ↓
redirect('login.php')
```

## 13. Database File Flow

```text
schema.sql
    ↓ import once
Creates users, motorcycles, rentals, wallet_transactions, messages, event_log
    ↓
seed.php
    ↓ uses includes/init.php + includes/simple_app.php
Inserts demo admin, owner, renter, and motorcycles
    ↓
Application pages
    ↓ use includes/db.php
MySQL database rentamoto
```

### Tables

```text
users
  ├── owns motorcycles through motorcycles.owner_id
  ├── rents through rentals.renter_id
  └── oversees through the ADMIN role

motorcycles
  ├── belongs to an owner
  ├── status ACTIVE   = on the marketplace (index.php), bookable for every date that is not already paid for
  └── status INACTIVE = paused by its owner or an admin
      ("out now" / "booked ahead" are not statuses: they come from the dates of its CONFIRMED rentals)

rentals
  ├── references motorcycle_id (ON DELETE RESTRICT — history is never deleted with a bike)
  ├── references renter_id
  ├── references owner_id
  └── stores dates, total, and status CONFIRMED → COMPLETED or CANCELLED

wallet_transactions  every balance change: TOPUP, BOOKING_PAYMENT, BOOKING_EARNING, REFUND
event_log            every published event that committed
```

## 14. One-Sentence Presentation Explanation

> The browser starts at `index.php`, loads shared helpers through `includes/init.php`, sends the renter to `rental.php`, uses `assets/simple.js` to trigger one rental-request event with real data and multiple handlers, uses `fetch()` to call the PHP rental logic in `includes/simple_app.php`, publishes `rental:confirmed` on the server so a separate subscriber takes the payment (the motorcycle stays listed; only the booked dates are blocked), and shows the confirmed result without refreshing the page.

## 15. Rental Lifecycle and Server Events

Code that causes a change publishes an event; separate subscribers (registered at the bottom of `includes/simple_app.php`) do the work inside the publisher's transaction. `subscribe('*', …)` records every event that commits in `event_log`.

```text
Booking        save_rental()      → rental:confirmed → [payment: renter −, owner +, 2 ledger rows]
Cancel         cancel_rental()    → rental:cancelled → [refund: renter +, owner −, REFUND rows]
Return         confirm_return()   → rental:return-confirmed (one per side)
                                    → rental:completed (when both sides have confirmed)
Top-up         top_up_wallet()    → wallet:topped_up → [credit + TOPUP ledger row]
Listing        add_motorcycle()   → motorcycle:listed
Pause/Resume   set_motorcycle_paused() → motorcycle:paused / motorcycle:resumed
```

Rules enforced:

| Action | Who | When |
|---|---|---|
| Book | any signed-in user except the motorcycle's owner | motorcycle ACTIVE; pickup today or later; 1–30 days; none of the nights already booked (the return day itself is free for the next pickup); wallet covers the total |
| Cancel (`my_rentals.php`) | the renter | CONFIRMED and pickup is after today; full refund. The owner's balance can dip below zero if they already spent the earning |
| Confirm return (`my_rentals.php`, `owner/dashboard.php`, `rental_result.php`) | the renter ("I returned it") and the owner ("I got it back") | CONFIRMED and the return date has arrived. The rental becomes COMPLETED only once **both** have confirmed |
| Pause / Resume | the owner, or an admin as moderation | any time; existing bookings stand |
| View a rental (`rental_result.php`) | its renter, its owner, admins (read-only) | — |

Browser side: `assets/events.js` is the matching bus. Forms with `data-event="…-requested"` publish that event on submit and a handler may call `event.cancel()` (confirm dialogs, the ₱100–₱50,000 top-up range, the 3 MB photo limit). `wallet:changed` updates every `[data-wallet-balance]` on the page.

## 16. Tests

`tests/e2e.php` makes real HTTP requests against a running copy of the app and checks the database after each step — access control, booking rules, refunds, uploads, chat, two simultaneous bookings, and that money is conserved. After the run it leaves the database holding the demo seed **plus** the demo rentals from `seed_demo_activity.php` (out now, booked ahead, awaiting return, completed, cancelled, with a wallet top-up and a chat), so the demo always has something to show. For a normal XAMPP database run `php seed.php` then `php seed_demo_activity.php`; both are safe to re-run. It rebuilds the database named by `RAM_DB_NAME` (default `rentamoto_test`) and refuses to touch `rentamoto`. The commands are at the top of the file.
