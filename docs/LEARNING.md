# Learning Track

A teaching curriculum running alongside [BLUEPRINT.md](BLUEPRINT.md)'s build order.

**Starting point:** HTML/CSS, PHP, and SQL — rusty on syntax. No JavaScript.
**Budget:** 10–20 hours/week over 16 weeks.

---

## How we work

1. **I explain the concept** — what it is, why it exists, what breaks without it.
2. **I build the first example** completely, line by line, with the reasoning.
3. **You build the next similar one.** This is the part that actually teaches.
4. **I review your code** — what's right, what's wrong, and why.
5. **Defense check.** Every lesson ends with the questions a panel could ask about that
   code. If you can't answer them, we go back.

Rules that make this work:

- **Never paste code you can't explain.** If you don't understand a line, stop and ask.
  A panel will find exactly that line.
- **Type it out; don't copy-paste.** Muscle memory for syntax is what "rusty" is missing.
- **Break it on purpose.** Delete a foreign key, submit a bad form, book an occupied
  slot. Seeing the error teaches more than the working path.
- **Ask "why this way?"** whenever I make a choice. The reasoning is what gets defended,
  not the code.

Lessons live in `docs/lessons/`. They're written to be re-read — you're rusty, so
reference material matters more than a live explanation you'll forget.

---

## Curriculum

Lessons are ordered so each one lands just before you need it. Track A is learning;
Track B is the blueprint's build order.

### Weeks 1–2 — Planning & refresher
*Build order: 01–03 (setup, git, database)*

| Lesson | Topic | Produces |
|--------|-------|----------|
| 01 | **Relational database design** — keys, foreign keys, normalization, data types, indexes | The RentAMoto ERD |
| 02 | **SQL refresher** — SELECT, WHERE, JOIN, GROUP BY, transactions | Confidence reading any query Laravel generates |
| 03 | **Modern PHP** — PHP 8 syntax, types, arrays, classes, namespaces, Composer | The language floor for everything after |
| 04 | **How MVC and Laravel work** — the request lifecycle, front controller, routing | Understanding *where* code goes and why |
| 05 | **Git basics** — commit, branch, .gitignore, pushing to GitHub | Version-controlled project |

### Weeks 3–4 — Foundation
*Build order: 04–06 (auth, roles, profiles)*

| Lesson | Topic |
|--------|-------|
| 06 | Laravel install, directory tour, `.env`, Artisan, XAMPP config |
| 07 | Migrations — schema as versioned code |
| 08 | Eloquent models & relationships — `hasMany`, `belongsTo`, and the SQL underneath |
| 09 | Routes, controllers, Blade views — the full request path |
| 10 | Forms, validation, and CSRF |
| 11 | Authentication — sessions, hashing, Laravel Breeze |
| 12 | Authorization — middleware, gates, policies, roles |

### Weeks 5–6 — Verification & Motorcycles
*Build order: 07–11 (verification, motorcycle CRUD, photos, documents, admin approval)*

| Lesson | Topic |
|--------|-------|
| 13 | File uploads done safely — storage, MIME validation, generated filenames |
| 14 | CRUD end to end — the pattern you'll repeat all project |
| 15 | Tailwind CSS — utility classes, responsive design, layouts |
| 16 | Admin review workflows — status columns and state changes |

### Weeks 7–8 — Marketplace & Booking
*Build order: 12–17 (search, filters, availability, booking, conflict prevention)*

| Lesson | Topic |
|--------|-------|
| 17 | Query builder — dynamic filters, sorting, pagination |
| 18 | Dates and times in PHP/MySQL — Carbon, timezones, ranges |
| 19 | **Overlap prevention** — the interval query, race conditions, locking, transactions |
| 20 | State machines — enforcing the booking lifecycle |
| 21 | Alpine.js — just enough interactivity for the calendar and filters |

### Weeks 9–10 — Payment & Rental
*Build order: 18–25 (payments, deposits, inspections, damage, completion)*

| Lesson | Topic |
|--------|-------|
| 22 | Money in software — why never float, DECIMAL, integer centavos |
| 23 | Service classes — where business logic belongs and why |
| 24 | Transactions & data integrity — all-or-nothing operations |
| 25 | Modelling a ledger — payments, deposits, deductions, refunds |

### Weeks 11–12 — Trust system
*Build order: 26–29 (ratings, reviews, notifications, disputes)*

| Lesson | Topic |
|--------|-------|
| 26 | Polymorphic relationships — one ratings table, many rateable things |
| 27 | Aggregates — average ratings without N+1 queries |
| 28 | Notifications & events — decoupling side effects |

### Weeks 13–14 — Administration
*Build order: 30–32 (admin dashboard, reports, audit logs)*

| Lesson | Topic |
|--------|-------|
| 29 | Dashboard aggregate queries |
| 30 | Charts without a JS framework |
| 31 | Audit logging — observers and model events |

### Weeks 15–16 — Testing, hardening, defense
*Build order: 33–35*

| Lesson | Topic |
|--------|-------|
| 32 | Automated testing — PHPUnit, feature tests, testing the booking conflict |
| 33 | Security hardening pass against Blueprint §14 |
| 34 | Deployment |
| 35 | **Defense preparation** — explaining your own architecture under questioning |

---

## Progress

| Lesson | Status | Notes |
|--------|--------|-------|
| 01 — Database design | **In progress** | Read the lesson, then do the two-table exercise in §9 |

Update this table as we go.
