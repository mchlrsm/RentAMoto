# Lesson 01 — Relational Database Design

**Goal:** turn the blueprint's list of table names into a real, defensible schema.
**Why first:** every later decision is downstream of this. Changing a table in week 2
costs minutes. Changing it in week 10 means rewriting migrations, models, controllers,
views, and tests — and you will be doing that during finals week.

---

## 1. What a table actually is

A table is a set of **rows** that all describe the same kind of thing, with the same
**columns**. That sounds obvious, and it hides the single most common beginner mistake:
putting two kinds of thing in one table.

A tempting first design for this project:

```
motorcycles
-----------
id
owner_name
owner_email
owner_phone
brand
model
photo1
photo2
photo3
```

Every part of this is wrong, and each wrong part teaches a rule.

**`owner_name`, `owner_email`, `owner_phone`** — an owner is a *person*, not an attribute
of a motorcycle. If someone lists three motorcycles, their email is stored three times.
Change their email and you must remember to change three rows. Miss one and your data now
contradicts itself. That's called an **update anomaly**, and it's the reason we split
people into their own table.

**`photo1`, `photo2`, `photo3`** — numbered columns are always a sign that a row is
hiding inside a column. What happens with a fourth photo? You'd alter the table. What
does `WHERE photo2 IS NOT NULL` even mean? Whenever you want *many* of something, that
"many" becomes its own table.

The rule underneath both: **one fact, in one place, once.**

---

## 2. Primary keys — how a row is identified

Every table needs a column that uniquely identifies each row. Two motorcycles can share
every visible attribute — same brand, model, year, colour, owner — and still be two
different motorcycles. Names, emails, and plate numbers all change. So we use a
meaningless number that never changes:

```sql
id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY
```

- `BIGINT UNSIGNED` — a large, non-negative integer. Laravel's default. `INT` would be
  fine for a capstone, but there's no cost to matching the framework.
- `AUTO_INCREMENT` — MySQL assigns the next number itself, so you never generate IDs.
- `PRIMARY KEY` — enforces that it's unique and never NULL, and indexes it automatically.

**Why not use the email as the key?** Because people change their email, and a primary
key must be stable — every other table points at it. Changing a key means updating every
row that references it. A number that means nothing can never need to change.

This is called a **surrogate key**. Use one on every table.

---

## 3. Foreign keys — how tables connect

A foreign key is a column holding another table's primary key. It's how "this motorcycle
belongs to that user" is expressed:

```sql
owner_id BIGINT UNSIGNED NOT NULL,
FOREIGN KEY (owner_id) REFERENCES users(id)
```

The `FOREIGN KEY` line is the important part, and beginners often skip it because the
column "works" without it. What you lose by skipping it is **referential integrity** —
the database's guarantee that `owner_id` always points at a user who actually exists.
Without the constraint, a bug can write `owner_id = 9999` when no such user exists, and
MySQL accepts it silently. Now you have a motorcycle owned by nobody, and it will crash
a page months later, far from the code that caused it.

With the constraint, the bad write is rejected at the moment it happens.

### Naming

Singular table name + `_id`: `user_id`, `motorcycle_id`, `booking_id`. Laravel assumes
this convention and wires relationships automatically when you follow it.

Note that `bookings` has both `renter_id` and `owner_id`, and both point at `users`. When
the column name doesn't follow the convention, you tell Laravel explicitly — we'll cover
that in Lesson 08.

### What happens when the parent is deleted

You must decide, per foreign key, what happens if the referenced row is deleted:

| Behaviour | Meaning | Use when |
|-----------|---------|----------|
| `RESTRICT` | Refuse the delete | Deleting would destroy history — a user with bookings |
| `CASCADE` | Delete the children too | Children are meaningless alone — a motorcycle's photos |
| `SET NULL` | Blank the reference | The link is optional — `reviewed_by` on a verification |

For RentAMoto: `motorcycle_photos` cascades from `motorcycles` (a photo of a deleted
listing is garbage), but `bookings` restricts against `users` — you must never be able to
erase the financial record of a completed rental by deleting an account. That's a real
defense answer, so remember the reasoning, not just the keyword.

---

## 4. The three relationship shapes

Everything in this project is one of three shapes.

### One-to-many — the common one

One user has many motorcycles. One motorcycle belongs to one user.

**The foreign key goes on the "many" side.** `motorcycles.owner_id`, not a list of
motorcycles on the user. Always. If you find yourself wanting to store a list in a
column, the foreign key is on the wrong side.

```
users                    motorcycles
-----                    -----------
id  ◄──────────────────  owner_id
name                     brand
                         model
```

### One-to-one — rare, and usually a smell

One user has one profile. Technically you could merge `user_profiles` into `users`. It's
worth splitting when the extra columns are large, optional, or accessed rarely — you
don't want to load a bio and address on every single authentication check.

### Many-to-many — needs a third table

A booking involves one renter and one motorcycle, so that's not many-to-many. But
consider motorcycle features: one motorcycle has many features, and one feature (say,
"ABS") belongs to many motorcycles. Neither side can hold the foreign key.

The answer is a **pivot table** holding both:

```
motorcycles      motorcycle_feature       features
-----------      ------------------       --------
id  ◄──────────  motorcycle_id
                 feature_id  ──────────►  id
                                          name
```

You'll need this if you add dual roles (see DECISIONS.md, open question 10) — a user who
both owns and rents needs a `role_user` pivot rather than a single `role` column.

---

## 5. Choosing column types

Wrong types cause bugs that are painful to find. The ones that matter here:

| Kind of data | Type | Why |
|---|---|---|
| Money | `DECIMAL(10,2)` | **Never `FLOAT`.** See below. |
| Whole numbers | `INT` / `BIGINT UNSIGNED` | `UNSIGNED` when negative is meaningless |
| Short text | `VARCHAR(255)` | Names, emails, plate numbers |
| Long text | `TEXT` | Descriptions, rules, rejection reasons |
| Fixed choices | `ENUM` or `VARCHAR` + constant | Statuses, roles — see §6 |
| Date + time | `DATETIME` | Booking windows |
| Yes/no | `BOOLEAN` | Stored as `TINYINT(1)` |
| Coordinates | `DECIMAL(10,8)` / `DECIMAL(11,8)` | Latitude, longitude |
| File paths | `VARCHAR(255)` | The path — never the file itself |

### Why never FLOAT for money

`FLOAT` and `DOUBLE` store approximations in binary. Some decimal values have no exact
binary form — the classic being that `0.1 + 0.2` evaluates to `0.30000000000000004`.

Over one rental you'd never notice. Over a security deposit that gets partially deducted
and partially refunded, the numbers stop adding up, and you get a deposit that's off by
a centavo with no explanation. `DECIMAL(10,2)` stores the digits exactly: 10 total
digits, 2 after the point, so up to ₱99,999,999.99.

If a panel asks you one data-type question, it will be this one.

### Files are never stored in the database

`document_front`, `selfie`, `photo_path` all store a **path** like
`motorcycles/8/front-a1b2c3.jpg`. The actual file lives on disk in Laravel's storage
directory. Databases handle text and numbers well and binary blobs badly — storing images
in MySQL bloats the database, slows every backup, and makes serving images far harder.

---

## 6. Statuses: the columns that carry your business rules

Look at how many status columns the blueprint has — `users.status`,
`motorcycles.status`, `motorcycles.verification_status`, `bookings.status`,
`payments.status`, `security_deposits.status`. This is not clutter. **Status columns are
where a marketplace's business rules physically live.** "Only verified, active
motorcycles can be booked" is a rule enforced by reading two of them.

Two things to get right.

**Write down the complete list of allowed values, and never invent one later without
updating the list.** A typo'd `'Actve'` will sit in your database silently breaking a
query, because a plain `VARCHAR` accepts anything.

**Decide who enforces the list.** Two options:

- `ENUM('PENDING','ACTIVE','SUSPENDED')` — MySQL rejects anything else. Strong guarantee,
  but adding a value later requires altering the table.
- `VARCHAR(20)` plus a PHP enum class validating on the way in — more flexible, and the
  allowed values are visible in your code where you actually work.

For a capstone I'd use the second: a PHP `enum BookingStatus` gives you autocomplete,
catches typos before the query runs, and makes the lifecycle readable in one file. But
know both answers — "why not a database ENUM?" is a fair panel question.

---

## 7. Indexes — making lookups fast

An index is a lookup structure the database maintains so it doesn't have to scan every
row. Without one on `motorcycles.owner_id`, "show me this owner's motorcycles" reads the
entire table and checks each row.

With ten test records you'd never notice. It matters because indexes are **cheap to add
now and easy to forget forever** — and "did you index your foreign keys?" is exactly the
kind of thing a technical panelist asks to see whether you understand databases or just
made one.

Index these:

- Every foreign key (MySQL does this automatically with `InnoDB`, but be deliberate)
- Anything you filter or sort by often — `motorcycles.status`, `bookings.start_datetime`
- Anything unique — `users.email`, `motorcycles.plate_number` (use `UNIQUE`, which
  indexes *and* prevents duplicates)

The cost: each index makes writes slightly slower and takes disk. Irrelevant at your
scale. Don't index everything reflexively — index what you look things up by.

---

## 8. Worked example: `users` and `motorcycles`

Here is the blueprint's field list turned into a real schema, with the reasoning.

```sql
CREATE TABLE users (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name              VARCHAR(255)     NOT NULL,
    email             VARCHAR(255)     NOT NULL UNIQUE,
    phone             VARCHAR(20)      NULL,
    password          VARCHAR(255)     NOT NULL,
    role              VARCHAR(20)      NOT NULL DEFAULT 'RENTER',
    status            VARCHAR(20)      NOT NULL DEFAULT 'PENDING',
    email_verified_at DATETIME         NULL,
    remember_token    VARCHAR(100)     NULL,
    created_at        DATETIME         NULL,
    updated_at        DATETIME         NULL
);
```

Decisions worth being able to explain:

- **`email` is `UNIQUE`** — two accounts with one email would break login, which finds
  the user *by* email. The database enforces this so a race between two simultaneous
  signups can't slip through, which a PHP-side check alone cannot guarantee.
- **`phone` is `NULL`** — nullable means optional. Ask of every column: can this row
  exist meaningfully without it? Name and email, no. Phone, yes.
- **`password` is `VARCHAR(255)`, not 60** — it stores a bcrypt *hash*, currently 60
  characters. 255 leaves room for a future stronger algorithm. It never stores a
  password; we'll cover hashing in Lesson 11.
- **`status` defaults to `'PENDING'`** — a new account is not automatically active.
  Defaults are business rules too.
- **`created_at` / `updated_at`** — Laravel maintains these automatically on every model.
  You get "member since" and audit trails free.

```sql
CREATE TABLE motorcycles (
    id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_id            BIGINT UNSIGNED NOT NULL,
    brand               VARCHAR(100)    NOT NULL,
    model               VARCHAR(100)    NOT NULL,
    year                SMALLINT UNSIGNED NOT NULL,
    engine_cc           SMALLINT UNSIGNED NOT NULL,
    transmission        VARCHAR(20)     NOT NULL,
    fuel_type           VARCHAR(20)     NOT NULL,
    color               VARCHAR(50)     NULL,
    plate_number        VARCHAR(20)     NOT NULL UNIQUE,
    description         TEXT            NULL,
    rental_rules        TEXT            NULL,
    hourly_rate         DECIMAL(10,2)   NULL,
    daily_rate          DECIMAL(10,2)   NOT NULL,
    security_deposit    DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    location            VARCHAR(255)    NOT NULL,
    latitude            DECIMAL(10,8)   NULL,
    longitude           DECIMAL(11,8)   NULL,
    status              VARCHAR(20)     NOT NULL DEFAULT 'DRAFT',
    verification_status VARCHAR(20)     NOT NULL DEFAULT 'PENDING',
    created_at          DATETIME        NULL,
    updated_at          DATETIME        NULL,

    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX (status),
    INDEX (verification_status),
    INDEX (location)
);
```

- **`plate_number` is `UNIQUE`** — a plate identifies exactly one real motorcycle, so a
  duplicate means either a data-entry error or someone listing a bike that isn't theirs.
  The database catching this is a small anti-fraud feature you can point at in a defense.
- **`year` is `SMALLINT`** — holds up to 65,535. A `VARCHAR` would let `"twenty-ten"`
  through and sort wrongly.
- **`daily_rate` is `NOT NULL`, `hourly_rate` is `NULL`** — this encodes a rule: every
  listing must have a daily rate; hourly is optional. Blueprint §7.7 leaves this
  ambiguous, so this is a decision, and it belongs in DECISIONS.md.
- **`ON DELETE RESTRICT`** — you cannot delete a user who still has listings. Their
  listings have bookings, and those are financial records.
- **`status` and `verification_status` are separate** because they answer different
  questions: *is the owner offering it right now?* versus *has an admin approved it?* An
  owner can pause a verified listing without losing its approval. Merging them into one
  column would make that impossible — a good example of a design choice you can defend.

---

## 9. Your turn

Design these two tables yourself. Write actual `CREATE TABLE` statements in the same
style as above.

### Table A — `motorcycle_photos`

From Blueprint §7.4: `id, motorcycle_id, photo_path, photo_type, sort_order, created_at`
Photo types: `FRONT`, `BACK`, `LEFT`, `RIGHT`, `DASHBOARD`, `ENGINE`, `OTHER`

Decide and be ready to justify:

1. What type and length for each column?
2. Which columns are `NULL` and which are `NOT NULL`?
3. `ON DELETE` behaviour for the foreign key — and why that one?
4. What does `sort_order` do, and what type should it be?
5. Any indexes? Any `UNIQUE` constraints?
6. Why is there a `created_at` but no `updated_at`?

### Table B — `motorcycle_documents`

From Blueprint §7.5: `id, motorcycle_id, document_type, document_number, file_path,
expiration_date, status, verified_by, verified_at, created_at, updated_at`
Document types: `OR`, `CR`, `INSURANCE`, `OTHER`

Harder. Watch for:

1. `verified_by` refers to an admin user. Which table does it reference, and what
   `ON DELETE` behaviour makes sense for an audit field?
2. `expiration_date` — `DATE` or `DATETIME`? Does an OR expire at a time of day?
3. `verified_at` is `NULL` until reviewed. What does that imply for `verified_by`?
4. `status` — what are the allowed values? The blueprint doesn't say. Propose a list.
5. Should a motorcycle be allowed two OR documents? If not, how do you enforce that in
   the schema rather than in PHP?

Write both, send them to me, and I'll review line by line. Don't look at how Laravel
generates migrations yet — that's Lesson 07. Right now you're learning to *think* in
tables, and the SQL is how you show your thinking.

---

## Defense check

Can you answer these without notes?

1. Why does every table have an `id` instead of using email or plate number as the key?
2. What does a foreign key constraint actually prevent, and what goes wrong without one?
3. Why is money `DECIMAL(10,2)` and not `FLOAT`?
4. Why are photos in their own table instead of `photo1`, `photo2`, `photo3`?
5. Why can't a user with bookings be deleted?
6. Why do motorcycles have both `status` and `verification_status`?
7. What is an index, and which columns did you index — and why those?

If any answer is shaky, re-read that section before moving to Lesson 02.
