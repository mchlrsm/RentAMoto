# Logic tests

Assertions about the **business rules**, not the wiring — each one names the decision it
protects. Run them after any change to the schema, pricing, or eligibility:

```
/Applications/XAMPP/xamppfiles/bin/php tests/rules_test.php
/Applications/XAMPP/xamppfiles/bin/php tests/constraints_test.php
/Applications/XAMPP/xamppfiles/bin/php tests/retention_test.php
```

- **rules_test.php** — blocking statuses, the pricing rule and its edges, money types and
  arithmetic, eligibility, capabilities, blackout-only availability, timezone agreement.
- **constraints_test.php** — what the database itself refuses (bad windows, out-of-range
  ratings, duplicate plate/email/reference, double deposits, double inspections, rating
  twice), plus the interval-overlap test that M5's conflict check depends on.
- **retention_test.php** — a user or listing can never be deleted out from under its own
  history (D-008); accounts are retired with `status`, not deleted.

They write and clean up their own rows, so run them against the demo database, not one
that matters. Re-run `seed.php` afterwards to restore the demo state.
