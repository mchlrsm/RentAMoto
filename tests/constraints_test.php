<?php
require_once __DIR__ . '/../includes/init.php';

$pass = $fail = $warn = 0;
function check(string $r, bool $ok, string $d = ''): void {
    global $pass,$fail; if ($ok) { $pass++; echo "  PASS  $r\n"; } else { $fail++; echo "  FAIL  $r".($d?"  <- $d":'')."\n"; }
}
function warn(string $r, string $d): void { global $warn; $warn++; echo "  WARN  $r\n        $d\n"; }
function rejects(callable $fn): bool { try { $fn(); return false; } catch (Throwable $e) { return true; } }

$bike   = fetch_one("SELECT id, owner_id FROM motorcycles LIMIT 1");
$renter = (int) fetch_value("SELECT id FROM users WHERE role='RENTER' LIMIT 1");

echo "\n== database refuses illegal data ==\n";
check('booking with end <= start is refused (CHECK constraint)', rejects(function () use ($bike,$renter) {
    query('INSERT INTO bookings (reference,renter_id,owner_id,motorcycle_id,start_datetime,end_datetime,
           rental_hours,rate_type,rate_snapshot,rental_fee,total_amount)
           VALUES ("CHK-1",?,?,?,"2026-09-10 10:00:00","2026-09-09 10:00:00",24,"DAILY",700,700,700)',
        [$renter, $bike['owner_id'], $bike['id']]);
}));
check('rating outside 1-5 is refused', rejects(function () use ($renter) {
    $b = (int) fetch_value("SELECT id FROM bookings LIMIT 1");
    query('INSERT INTO ratings (booking_id,rater_id,rating_type,overall_rating) VALUES (?,?,"OWNER",9)', [$b,$renter]);
}));
check('duplicate plate number is refused', rejects(function () use ($bike) {
    $p = fetch_value('SELECT plate_number FROM motorcycles WHERE id=?', [$bike['id']]);
    query('INSERT INTO motorcycles (owner_id,brand,model,year,engine_cc,plate_number,daily_rate,location)
           VALUES (?,"X","Y",2020,150,?,100,"Z")', [$bike['owner_id'], $p]);
}));
check('duplicate email is refused', rejects(function () {
    query('INSERT INTO users (name,email,password) VALUES ("Dup","admin@rentamoto.com","x")');
}));
check('two verifications of the same type for one user is refused', rejects(function () use ($renter) {
    query('INSERT INTO user_verifications (user_id,verification_type) VALUES (?,"IDENTITY")', [$renter]);
    query('INSERT INTO user_verifications (user_id,verification_type) VALUES (?,"IDENTITY")', [$renter]);
}));
check('a second deposit on one booking is refused', rejects(function () {
    $b = (int) fetch_value("SELECT id FROM bookings LIMIT 1");
    query('INSERT INTO security_deposits (booking_id,amount) VALUES (?,100)', [$b]);
    query('INSERT INTO security_deposits (booking_id,amount) VALUES (?,100)', [$b]);
}));
check('two pickup inspections on one booking is refused', rejects(function () use ($renter) {
    $b = (int) fetch_value("SELECT id FROM bookings LIMIT 1");
    query('INSERT INTO rental_inspections (booking_id,inspection_type,inspected_by) VALUES (?,"PICKUP",?)', [$b,$renter]);
    query('INSERT INTO rental_inspections (booking_id,inspection_type,inspected_by) VALUES (?,"PICKUP",?)', [$b,$renter]);
}));
check('rating the same booking twice as the same party is refused', rejects(function () use ($renter) {
    $b = (int) fetch_value("SELECT id FROM bookings LIMIT 1");
    query('INSERT INTO ratings (booking_id,rater_id,rating_type,overall_rating) VALUES (?,?,"OWNER",5)', [$b,$renter]);
    query('INSERT INTO ratings (booking_id,rater_id,rating_type,overall_rating) VALUES (?,?,"OWNER",4)', [$b,$renter]);
}));
check('duplicate payment reference is refused', rejects(function () use ($renter) {
    $b = (int) fetch_value("SELECT id FROM bookings LIMIT 1");
    query('INSERT INTO payments (booking_id,user_id,amount,payment_type,transaction_reference)
           VALUES (?,?,100,"RENTAL","DUP-REF-1")', [$b,$renter]);
    query('INSERT INTO payments (booking_id,user_id,amount,payment_type,transaction_reference)
           VALUES (?,?,100,"RENTAL","DUP-REF-1")', [$b,$renter]);
}));
check('booking against a non-existent motorcycle is refused', rejects(function () use ($renter) {
    query('INSERT INTO bookings (reference,renter_id,owner_id,motorcycle_id,start_datetime,end_datetime,
           rental_hours,rate_type,rate_snapshot,rental_fee,total_amount)
           VALUES ("FK-1",?,?,999999,"2026-09-10 10:00:00","2026-09-11 10:00:00",24,"DAILY",700,700,700)',
        [$renter,$renter]);
}));

echo "\n== the overlap test itself (D-003 #1) ==\n";
// start < other_end AND end > other_start
$overlaps = fn($s1,$e1,$s2,$e2) => strtotime($s1) < strtotime($e2) && strtotime($e1) > strtotime($s2);
check('identical windows overlap',        $overlaps('2026-09-01 09:00','2026-09-01 17:00','2026-09-01 09:00','2026-09-01 17:00'));
check('partial head overlap detected',    $overlaps('2026-09-01 08:00','2026-09-01 10:00','2026-09-01 09:00','2026-09-01 17:00'));
check('partial tail overlap detected',    $overlaps('2026-09-01 16:00','2026-09-01 20:00','2026-09-01 09:00','2026-09-01 17:00'));
check('fully contained overlap detected', $overlaps('2026-09-01 10:00','2026-09-01 12:00','2026-09-01 09:00','2026-09-01 17:00'));
check('back-to-back does NOT overlap',    !$overlaps('2026-09-01 17:00','2026-09-01 20:00','2026-09-01 09:00','2026-09-01 17:00'));
check('earlier separate window is free',  !$overlaps('2026-09-01 06:00','2026-09-01 09:00','2026-09-01 09:00','2026-09-01 17:00'));

echo "\n== delete behaviour on financial records ==\n";
$rules = fetch_all("SELECT TABLE_NAME t, COLUMN_NAME c, REFERENCED_TABLE_NAME rt, DELETE_RULE d
                    FROM information_schema.REFERENTIAL_CONSTRAINTS rc
                    JOIN information_schema.KEY_COLUMN_USAGE k ON k.CONSTRAINT_NAME = rc.CONSTRAINT_NAME
                     AND k.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA
                    WHERE rc.CONSTRAINT_SCHEMA='rentamoto'
                      AND k.TABLE_NAME IN ('bookings','payments','security_deposits','payouts')
                      AND k.REFERENCED_TABLE_NAME='users'");
foreach ($rules as $r) {
    if ($r['d'] === 'CASCADE') {
        warn("{$r['t']}.{$r['c']} -> users is ON DELETE CASCADE",
             'Deleting a user would erase their financial history. Ledgers should survive the account.');
    }
}
if (!$rules) { echo "  (no user FKs found)\n"; }

echo "\n----------------------------------------\n";
echo "  $pass passed, $fail failed, $warn warnings\n";
