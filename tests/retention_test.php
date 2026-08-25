<?php
require_once __DIR__ . '/../includes/init.php';
$pass=$fail=0;
function check(string $r, bool $ok, string $d=''): void {
    global $pass,$fail; if($ok){$pass++;echo "  PASS  $r\n";}else{$fail++;echo "  FAIL  $r".($d?"  <- $d":'')."\n";}
}
function refused(callable $f): bool { try{$f();return false;}catch(Throwable $e){return true;} }

$bike = fetch_one('SELECT id, owner_id FROM motorcycles LIMIT 1');
$uid = insert_returning_id('INSERT INTO users (name,email,password,role,status) VALUES (?,?,?,?,?)',
    ['Ledger Test','ledger.test@x.local','x','RENTER','ACTIVE']);
$bid = insert_returning_id('INSERT INTO bookings (reference,renter_id,owner_id,motorcycle_id,start_datetime,
    end_datetime,rental_hours,rate_type,rate_snapshot,rental_fee,security_deposit,total_amount,status)
    VALUES ("LEDGER-TEST",?,?,?,"2026-01-01 09:00:00","2026-01-04 09:00:00",72,"DAILY",700,2100,2000,4100,"COMPLETED")',
    [$uid,$bike['owner_id'],$bike['id']]);
query('INSERT INTO payments (booking_id,user_id,amount,payment_type,transaction_reference,status)
       VALUES (?,?,2100,"RENTAL","LEDGER-TEST-PAY","PAID")',[$bid,$uid]);
query('INSERT INTO security_deposits (booking_id,amount,status) VALUES (?,2000,"REFUNDED")',[$bid]);

echo "== ledger now survives ==\n";
check('deleting a user with bookings is REFUSED', refused(fn() => query('DELETE FROM users WHERE id=?',[$uid])));
check('deleting a listing with bookings is REFUSED', refused(fn() => query('DELETE FROM motorcycles WHERE id=?',[$bike['id']])));
check('deleting a booking with payments is REFUSED', refused(fn() => query('DELETE FROM bookings WHERE id=?',[$bid])));
check('the completed rental is still there', (int) fetch_value('SELECT COUNT(*) FROM bookings WHERE id=?',[$bid]) === 1);
check('its payment is still there',          (int) fetch_value('SELECT COUNT(*) FROM payments WHERE booking_id=?',[$bid]) === 1);
check('its deposit is still there',          (int) fetch_value('SELECT COUNT(*) FROM security_deposits WHERE booking_id=?',[$bid]) === 1);

echo "\n== a user with no history can still be removed ==\n";
$clean = insert_returning_id('INSERT INTO users (name,email,password) VALUES ("Clean","clean.test@x.local","x")');
query('INSERT INTO user_profiles (user_id) VALUES (?)',[$clean]);
query('INSERT INTO notifications (user_id,type,title) VALUES (?,"T","T")',[$clean]);
query('DELETE FROM users WHERE id=?',[$clean]);
check('deleted, and dependent rows cascaded',
    (int) fetch_value('SELECT COUNT(*) FROM users WHERE id=?',[$clean]) === 0
    && (int) fetch_value('SELECT COUNT(*) FROM user_profiles WHERE user_id=?',[$clean]) === 0
    && (int) fetch_value('SELECT COUNT(*) FROM notifications WHERE user_id=?',[$clean]) === 0);

echo "\n== retiring, not deleting, is the supported path ==\n";
query("UPDATE users SET status='DEACTIVATED' WHERE id=?", [$uid]);
$u = fetch_one('SELECT * FROM users WHERE id=?',[$uid]);
check('a DEACTIVATED account keeps its history', (int) fetch_value('SELECT COUNT(*) FROM bookings WHERE renter_id=?',[$uid]) === 1);
check('and is no longer eligible to book', !renter_is_eligible($u));

// cleanup, in dependency order
query('DELETE FROM payments WHERE booking_id=?',[$bid]);
query('DELETE FROM security_deposits WHERE booking_id=?',[$bid]);
query('DELETE FROM bookings WHERE id=?',[$bid]);
query('DELETE FROM users WHERE id=?',[$uid]);
echo "\n  $pass passed, $fail failed\n";
