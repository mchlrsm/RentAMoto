# Peer-to-Peer Motorcycle Rental Platform — Master Blueprint

**Version 1.0** · Source: consolidated from the initial planning conversation.

This document is the single source of truth for scope, roles, data model, and build order.
Update this file rather than adding features ad hoc. Any change to the architecture,
database, workflow, or stack is a new version — see [DECISIONS.md](DECISIONS.md) for
changes made after v1.0.

---

## 1. Project Overview

A peer-to-peer motorcycle rental platform connecting motorcycle owners who want to rent
out their motorcycles with people looking to rent one. The platform is a centralized
marketplace where users can:

- Register and create accounts
- Verify their identities
- List motorcycles for rent
- Search for available motorcycles and view their details
- Check availability and request rentals
- Approve or reject rental requests
- Process rental payments and manage security deposits
- Document motorcycle condition before and after rentals
- Complete rentals, submit ratings and reviews
- Report problems or raise disputes

An administrator manages users, listings, verification, bookings, transactions, disputes,
reports, and overall platform activity.

Conceptually: an Airbnb-style marketplace, specifically for motorcycles.

## 2. Objectives

The system should:

1. Give motorcycle owners a way to monetize unused motorcycles.
2. Let renters discover motorcycles available near a desired location.
3. Provide a structured rental-booking process.
4. Reduce risk through identity and motorcycle verification.
5. Prevent conflicting or overlapping bookings.
6. Record payments and security deposits.
7. Document motorcycle condition before and after every rental.
8. Provide a rating and review system.
9. Give administrators complete control over platform operations.
10. Maintain reliable records of users, motorcycles, bookings, payments, inspections, and disputes.

---

## 3. User Roles

### 3.1 Renter

Register · Log in · Manage profile · Submit identity verification · Submit driver's
license verification · Search and filter motorcycles · View listings and owner
information · Check availability · Request a booking · Make payment · View booking
status · Cancel eligible bookings · View rental history · Confirm pickup · Confirm
return · View inspection records · Report damage/issues · Rate motorcycles and owners ·
Submit disputes · Receive notifications

### 3.2 Motorcycle Owner

Register · Log in · Manage profile · Submit identity verification · Add motorcycles ·
Upload photos · Upload OR/CR documents · Provide specifications · Set rental prices ·
Set security deposit · Define rental rules · Manage availability · Submit listing for
approval · Accept/reject booking requests · View upcoming rentals · Confirm pickup and
return · Perform and view inspections · Report damage · View earnings · View rental
history · Rate renters · Handle disputes · Receive notifications

### 3.3 Administrator

Admin login · Dashboard · User management · Renter/owner/motorcycle verification ·
Document review · Listing approval and rejection · Booking management · Payment and
security deposit monitoring · Dispute management · Damage report management · Review
moderation · User suspension and banning · System, revenue, and rental reports · Audit
logs · Platform settings

---

## 4. Core System Modules

| #  | Module                      | #   | Module                |
|----|-----------------------------|-----|-----------------------|
| 1  | Authentication              | 11  | Rental Management     |
| 2  | User Management             | 12  | Inspection Management |
| 3  | Identity Verification       | 13  | Damage Management     |
| 4  | Motorcycle Management       | 14  | Rating & Review       |
| 5  | Motorcycle Verification     | 15  | Dispute Management    |
| 6  | Marketplace / Search        | 16  | Notification System   |
| 7  | Availability Management     | 17  | Admin Management      |
| 8  | Booking Management          | 18  | Reports & Analytics   |
| 9  | Payment Management          | 19  | Audit Logging         |
| 10 | Security Deposit Management | 20  | Security              |

---

## 5. Technology Stack

> The v1.0 blueprint specified a Laravel REST API with a separate React SPA. The current
> stack decision — and the reasoning for it — lives in [DECISIONS.md](DECISIONS.md).

**Backend — Laravel / PHP:** authentication, authorization, business logic, database
access, validation, file management, notifications, booking logic, payment records,
admin functionality.

**Frontend — React + Tailwind CSS:** marketplace UI, dashboards, search, filters,
booking interface, interactive calendars, forms, notifications.

**Database — MySQL** (XAMPP locally).

**Tooling:** VS Code · Git / GitHub · Composer · Node.js / npm · Postman · browser devtools.

---

## 6. Architecture

```
                    USER
                     │
          ┌──────────┴──────────┐
          │                     │
      Web Browser           Mobile App
          │                 (Future)
       React
          │
       Laravel Backend
          │
 ┌────────┼─────────────┐
 │        │             │
Auth   Business      Services
       Logic
 └────────┼─────────────┘
          │
        MySQL
          │
 ┌────────┼───────────────┐
 │        │               │
Users  Motorcycles     Bookings
Payments Inspections   Reviews
Disputes Notifications Reports
```

---

## 7. Database Architecture

Relational and normalized. Core tables:

```
users
user_profiles
user_verifications

motorcycles
motorcycle_photos
motorcycle_documents
motorcycle_availability

bookings
booking_status_history

payments
security_deposits
payouts

rental_inspections
inspection_photos
damage_reports

ratings
reviews

disputes
dispute_evidence

notifications

admin_actions
audit_logs
```

Relationship overview:

```
users
 ├── user_profiles
 ├── user_verifications
 ├── motorcycles
 │    ├── motorcycle_photos
 │    ├── motorcycle_documents
 │    └── motorcycle_availability
 ├── bookings
 │    ├── payments
 │    ├── inspections
 │    ├── damage_reports
 │    └── disputes
 ├── ratings
 └── notifications
```

### 7.1 users

```
id, name, email, phone, password, role, status,
email_verified_at, created_at, updated_at
```

- **Roles:** `RENTER`, `OWNER`, `ADMIN`
- **Statuses:** `PENDING`, `ACTIVE`, `SUSPENDED`, `BANNED`, `DEACTIVATED`

### 7.2 user_verifications

```
id, user_id, verification_type, document_type, document_number,
document_front, document_back, selfie, status, reviewed_by,
reviewed_at, rejection_reason, created_at, updated_at
```

- **Statuses:** `PENDING`, `UNDER_REVIEW`, `VERIFIED`, `REJECTED`, `EXPIRED`

### 7.3 motorcycles

```
id, owner_id, brand, model, year, engine_cc, transmission, fuel_type,
color, plate_number, description, hourly_rate, daily_rate,
security_deposit, location, latitude, longitude, status,
verification_status, created_at, updated_at
```

- **Listing statuses:** `DRAFT`, `PENDING_APPROVAL`, `ACTIVE`, `INACTIVE`, `RENTED`, `SUSPENDED`, `REJECTED`

### 7.4 motorcycle_photos

```
id, motorcycle_id, photo_path, photo_type, sort_order, created_at
```

- **Photo types:** `FRONT`, `BACK`, `LEFT`, `RIGHT`, `DASHBOARD`, `ENGINE`, `OTHER`

### 7.5 motorcycle_documents

```
id, motorcycle_id, document_type, document_number, file_path,
expiration_date, status, verified_by, verified_at, created_at, updated_at
```

- **Document types:** `OR`, `CR`, `INSURANCE`, `OTHER`

### 7.6 motorcycle_availability

```
id, motorcycle_id, start_datetime, end_datetime, status, created_at, updated_at
```

The system must prevent overlapping bookings:

```
Motorcycle A — August 20
9:00 AM ───────── 5:00 PM
       BOOKED

A second renter cannot book the same
motorcycle during this period.
```

### 7.7 bookings

```
id, renter_id, motorcycle_id, owner_id, start_datetime, end_datetime,
rental_duration, rental_fee, security_deposit, additional_fees,
total_amount, status, payment_status, pickup_status, return_status,
created_at, updated_at
```

### 7.8 payments

```
id, booking_id, user_id, amount, payment_type, payment_method,
transaction_reference, status, paid_at, created_at, updated_at
```

- **Types:** `RENTAL`, `SECURITY_DEPOSIT`, `ADDITIONAL_FEE`, `PENALTY`, `REFUND`
- **Statuses:** `PENDING`, `PAID`, `FAILED`, `REFUNDED`, `CANCELLED`

Payments are **simulated** for the initial version; a real gateway comes later.

### 7.9 security_deposits

```
id, booking_id, amount, status, deduction_amount, refund_amount,
reason, processed_at, created_at, updated_at
```

- **Statuses:** `HELD`, `PARTIALLY_REFUNDED`, `REFUNDED`, `FORFEITED`, `DISPUTED`

### 7.10 damage_reports

```
id, booking_id, reported_by, damage_type, description,
estimated_cost, photos, status, resolution, created_at, updated_at
```

- **Statuses:** `REPORTED`, `UNDER_REVIEW`, `ACCEPTED`, `REJECTED`, `RESOLVED`, `DISPUTED`

---

## 8. Booking Lifecycle

```
PENDING
   ↓
OWNER_APPROVED
   ↓
PAYMENT_PENDING
   ↓
PAID
   ↓
CONFIRMED
   ↓
PICKUP_PENDING
   ↓
ACTIVE
   ↓
RETURN_PENDING
   ↓
INSPECTION
   ↓
COMPLETED
```

Alternative paths:

- `PENDING → REJECTED`
- `PENDING → CANCELLED`
- `CONFIRMED → CANCELLED`
- `ACTIVE → DISPUTED`

### 8.1 Booking Rules

| Rule | Description |
|------|-------------|
| 1 | **No overlapping bookings.** A motorcycle cannot have two active bookings covering the same time period. |
| 2 | **Only approved motorcycles can be booked** — `verification_status = VERIFIED` and `status = ACTIVE`. |
| 3 | **Renter must be eligible** — required verifications must be approved. |
| 4 | **Owner must approve.** For the MVP, owners manually approve rental requests. |
| 5 | **Payment must be completed** before a booking is fully confirmed. |
| 6 | **Security deposit** is recorded separately from the rental fee. |

### 8.2 Rental Calculation

```
Rental Fee + Security Deposit + Additional Fees − Discounts = Total Required Amount
```

Example:

```
Daily rental      ₱700
Rental duration   3 days
-----------------------
Rental fee       ₱2,100
Security deposit ₱2,000
-----------------------
Total            ₱4,100
```

The security deposit is tracked separately because it may be refunded.

---

## 9. Rental Execution

### 9.1 Pickup — before-rental inspection

Record mileage, fuel level, exterior condition, existing scratches, dents, tires,
lights, mirrors, brakes, dashboard, accessories, and photos.

```
PICKUP INSPECTION

Mileage: 12,450 km
Fuel: 80%

Front: Good
Left side: Minor scratch
Right side: Good
Rear: Good
Tires: Good

Photos uploaded: 6
```

### 9.2 Active rental

On pickup confirmation the booking becomes `ACTIVE` and the system records pickup time,
pickup location, initial mileage, initial fuel, inspection photos, and both renter and
owner confirmations.

### 9.3 Return

```
Renter requests return
        ↓
Owner confirms
        ↓
After-rental inspection
        ↓
Compare before/after condition
        ↓
Calculate deductions
        ↓
Complete booking
```

---

## 10. Trust & Resolution

### 10.1 Ratings & Reviews

After a completed rental, the renter rates the **motorcycle** and the **owner**; the
owner rates the **renter**.

```
Overall: ★★★★★
Motorcycle condition: ★★★★★
Owner communication: ★★★★★
Pickup experience: ★★★★☆
Accuracy of listing: ★★★★★
```

### 10.2 Disputes

Disputes can involve motorcycle damage, security deposits, payments, cancellations, late
returns, misrepresentation, or user misconduct.

```
User submits dispute → Evidence uploaded → Admin reviews
→ Other party responds → Admin decision → Resolution
```

### 10.3 Notifications

New booking request · Booking approved · Booking rejected · Payment received · Payment
failed · Booking confirmed · Pickup reminder · Return reminder · Verification approved ·
Verification rejected · New review · Dispute update · Refund · Deposit update.

In-app notifications first; email and push come later.

---

## 11. Marketplace & Search

**Marketplace sections:** search · nearby · popular · lowest price · highest rated ·
recently added · available today.

**Filters:** location · price · brand · motorcycle type · engine displacement ·
transmission · fuel type · availability · rating.

**Sorting:** price low→high · price high→low · highest rated · newest · nearest.

**Motorcycle details page:**

```
[PHOTO GALLERY]

Yamaha NMAX 155        ★ 4.9  · Verified Motorcycle
₱700 / day

Location:   Cebu City
Specs:      155cc · Automatic · Gasoline · 2024
Description
Rental Rules
Owner:      Owner Name  ★ 4.9
Availability Calendar

[Book Now]
```

---

## 12. Pages

**Public:** Home · Browse Motorcycles · Motorcycle Details · About · How It Works ·
Login · Register · Terms · Privacy Policy

**Renter:** Dashboard · Profile · Verification · Browse · Favorites · Bookings · Booking
Details · Current Rental · Payments · Reviews · Disputes · Notifications

**Owner:** Dashboard · Profile · Verification · My Motorcycles · Add Motorcycle · Edit
Motorcycle · Availability · Booking Requests · Active Rentals · Completed Rentals ·
Earnings · Reviews · Disputes · Notifications

**Admin:** Dashboard · Users · Owners · Renters · Verification · Motorcycles · Bookings ·
Payments · Deposits · Damage Reports · Disputes · Reviews · Reports · Audit Logs ·
Settings

**Admin dashboard metrics:** total users · active owners · active renters · verified
motorcycles · pending verifications · active rentals · completed rentals · total
bookings · total rental value · pending disputes. Charts: bookings per month · revenue
per month · new users · new listings · completed rentals · cancellation rate.

---

## 13. API Structure

```
/api/auth            /api/deposits
/api/users           /api/inspections
/api/verifications   /api/damages
/api/motorcycles     /api/reviews
/api/availability    /api/disputes
/api/bookings        /api/notifications
/api/payments        /api/admin
                     /api/reports
```

Examples:

```
GET    /api/motorcycles
POST   /api/motorcycles
GET    /api/motorcycles/{id}
PUT    /api/motorcycles/{id}
DELETE /api/motorcycles/{id}

POST /api/bookings
GET  /api/bookings
GET  /api/bookings/{id}
PUT  /api/bookings/{id}/approve
PUT  /api/bookings/{id}/reject
PUT  /api/bookings/{id}/cancel
```

---

## 14. Security Requirements

Password hashing · authentication · role-based authorization · input validation · CSRF
protection · SQL injection prevention · XSS protection · file upload validation · file
type and size restrictions · rate limiting · secure API authentication · access control ·
audit logs · secure environment variables · database backups.

**Object-level authorization is mandatory.** A user must never reach another user's data
by changing an ID in a URL:

```
/user/bookings/25   →  must verify the authenticated user owns booking 25
```

**File uploads:** allow only `JPG`, `JPEG`, `PNG`, `PDF`. Restrict maximum file size,
MIME type, extension, and storage location. Generate filenames server-side — never trust
the original filename.

---

## 15. Scope

### 15.1 MVP

Registration · Login · Roles · User profiles · Owner verification · Renter verification ·
Motorcycle listings · Motorcycle photos · Admin approval · Search · Filters ·
Availability · Booking · Owner approval · Payment records · Security deposit records ·
Pickup inspection · Return inspection · Rental completion · Ratings · Notifications ·
Admin dashboard.

### 15.2 Future (do not let these delay the MVP)

Mobile application · real payment gateway · digital rental contracts · GPS tracking ·
real-time chat · push notifications · map-based search · AI recommendations · fraud
detection · automated identity verification · dynamic pricing · owner payout automation ·
referral system · promo codes · loyalty system · emergency assistance · maintenance
tracking · insurance integration.

---

## 16. Development Roadmap (16 weeks)

| Weeks | Focus | Deliverables |
|-------|-------|--------------|
| 1–2 | **Planning** | Scope, users, requirements, business rules, MVP definition, use cases, system flow, ERD, database design, statuses, architecture, git repo |
| 3–4 | **Foundation** | Laravel install, MySQL config, migrations, models, authentication, roles, registration/login/logout, profile, role-based dashboards, authorization middleware, basic UI |
| 5–6 | **Verification & Motorcycles** | ID/license/selfie upload, verification status, admin review, approve/reject; motorcycle CRUD, photos, documents, pricing, location, rules, availability |
| 7–8 | **Marketplace & Booking** | Browse, search, filters, sorting, details page, owner profile, availability calendar; booking request, owner approve/reject, status, history, conflict prevention, cancellation |
| 9–10 | **Payment & Rental** | Payment records, security deposits, payment status, transaction references, refunds; pickup, inspection, activation, return, damage report, deposit resolution, completion |
| 11–12 | **Trust System** | Ratings, reviews, notifications, damage reporting, disputes, evidence uploads, admin resolution |
| 13–14 | **Administration** | Admin dashboard, user management, motorcycle approval, verification management, booking management, payment monitoring, dispute management, reports, audit logs |
| 15–16 | **Testing & Deployment** | Auth, authorization, bookings, overlap, payments, cancellation, verification, file uploads, inspections, damage reports, reviews, disputes, admin permissions, mobile responsiveness; production DB, env vars, hosting, domain, SSL, migration, backups, error logging, final documentation |

---

## 17. Development Philosophy

Build **vertically**, one feature at a time — not all the UI first.

```
Don't:  Build all UI → database later → backend later

Do:     Database → Backend logic → API → Frontend → Testing
```

Per feature, complete the whole cycle before moving on:

```
Motorcycle Listing
Database → Model → Validation → Controller/API → UI → Photo Upload → Testing → DONE
```

### 17.1 Build Order

```
01. Project setup            13. Filters                    25. Booking completion
02. Git/GitHub               14. Availability               26. Ratings
03. Database                 15. Booking                    27. Reviews
04. Authentication           16. Booking conflict prevention 28. Notifications
05. Roles                    17. Owner approval             29. Disputes
06. User profiles            18. Payment records            30. Admin dashboard
07. Verification             19. Security deposit           31. Reports
08. Motorcycle CRUD          20. Pickup inspection          32. Audit logs
09. Motorcycle photos        21. Active rental              33. Security hardening
10. Motorcycle documents     22. Return inspection          34. Testing
11. Admin approval           23. Damage reports             35. Deployment
12. Search                   24. Deposit resolution
```

---

## 18. What Makes This Project Strong

The project is not simply "users book motorcycles." It is:

> A verified peer-to-peer motorcycle rental marketplace with controlled booking,
> transaction, inspection, trust, and dispute-management workflows.

The technically substantial parts, worth demonstrating in a defense:

1. **Availability logic** — preventing double bookings.
2. **Role-based authorization** — renters, owners, and admins with different permissions.
3. **Verification** — a review process for users and motorcycles.
4. **Transaction lifecycle** — tracking money as more than a number in a column.
5. **Rental lifecycle** — request → approval → payment → pickup → active → return → inspection → completion.
6. **Damage handling** — comparing condition before and after a rental.
7. **Dispute resolution** — administrators resolving disagreements with evidence.

These are what make it a real information system rather than a basic CRUD app.

---

## 19. Master Workflow

```
OWNER
  ├── Creates account
  ├── Verifies identity
  ├── Adds motorcycle
  ├── Uploads OR/CR
  ├── Uploads photos
  ├── Sets price
  └── Submits listing
          ▼
       ADMIN  ── Verification
          ▼
      LISTING LIVE
          ▼
        RENTER
     Searches bikes
     Selects motorcycle
     Checks availability
     Requests booking
          ▼
        OWNER  ── Approves
          ▼
        PAYMENT
          ▼
       CONFIRMED
          ▼
        PICKUP  ── Inspection #1
          ▼
     ACTIVE RENTAL
          ▼
        RETURN  ── Inspection #2
          ▼
   DAMAGE ASSESSMENT
          ▼
   DEPOSIT RESOLUTION
          ▼
      COMPLETED
          ▼
    RATINGS/REVIEWS
```

---

## 20. First Milestone

The first deliverable is **not** the homepage. It is:

```
PROJECT BLUEPRINT → Requirements → User Roles → Use Cases
→ System Flow → ERD → Database Schema → Architecture → Roadmap
```

**Next target:** finalize the requirements specification, use cases, and the complete
ERD / database schema before writing the first production feature.
