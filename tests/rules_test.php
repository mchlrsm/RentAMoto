<?php
// Logic audit — asserts business rules against D-003 / Blueprint, using the real code.
require_once __DIR__ . '/../includes/init.php';

$pass = $fail = 0;
function check(string $rule, bool $ok, string $detail = ''): void {
    global $pass, $fail;
    if ($ok) { $pass++; echo "  PASS  $rule\n"; }
    else     { $fail++; echo "  FAIL  $rule" . ($detail ? "  <- $detail" : '') . "\n"; }
}

echo "\n== D-003 #1 — blocking statuses ==\n";
$expected = ['PENDING','OWNER_APPROVED','PAYMENT_PENDING','PAID','CONFIRMED',
             'PICKUP_PENDING','ACTIVE','RETURN_PENDING','INSPECTION','DISPUTED'];
$nonBlocking = ['REJECTED','CANCELLED','EXPIRED','COMPLETED'];
check('10 blocking statuses, exactly as decided',
    BOOKING_BLOCKING_STATUSES === $expected,
    implode(',', array_diff($expected, BOOKING_BLOCKING_STATUSES)));
check('no non-blocking status leaks into the blocking list',
    empty(array_intersect($nonBlocking, BOOKING_BLOCKING_STATUSES)));
$enum = fetch_value("SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA='rentamoto' AND TABLE_NAME='bookings' AND COLUMN_NAME='status'");
$all = array_merge($expected, $nonBlocking);
$missing = array_filter($all, fn($s) => !str_contains($enum, "'$s'"));
check('every status exists in the bookings ENUM', empty($missing), implode(',', $missing));

echo "\n== D-003 #5 — pricing ==\n";
function price(float $hourly, float $daily, int $hours): array {
    if ($hours < 24 && $hourly > 0) return ['HOURLY', money_mul($hourly, $hours)];
    return ['DAILY', money_mul($daily, (int) ceil($hours / 24))];
}
check('blueprint example: 3 days x P700 = P2,100', price(150, 700, 72)[1] === '2100.00', price(150,700,72)[1]);
check('6 hours bills hourly',           price(350, 1800, 6)  === ['HOURLY', '2100.00']);
check('exactly 24h bills as 1 day',     price(150, 700, 24)  === ['DAILY', '700.00']);
check('25h rounds UP to 2 days',        price(150, 700, 25)  === ['DAILY', '1400.00']);
check('23h with no hourly rate -> 1 day', price(0, 700, 23)  === ['DAILY', '700.00']);
check('1h with no hourly rate -> 1 day', price(0, 700, 1)    === ['DAILY', '700.00']);

echo "\n== D-003 #6 — money is DECIMAL(10,2), never float ==\n";
$bad = fetch_all("SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA='rentamoto' AND DATA_TYPE IN ('float','double','real')");
check('no float/double column anywhere', empty($bad),
    implode(', ', array_map(fn($r) => $r['TABLE_NAME'].'.'.$r['COLUMN_NAME'], $bad)));
$money = fetch_all("SELECT TABLE_NAME, COLUMN_NAME, NUMERIC_PRECISION p, NUMERIC_SCALE s
                    FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA='rentamoto' AND DATA_TYPE='decimal'
                      AND COLUMN_NAME NOT IN ('latitude','longitude')");
$wrong = array_filter($money, fn($c) => (int)$c['p'] !== 10 || (int)$c['s'] !== 2);
check('every money column is DECIMAL(10,2) (' . count($money) . ' columns)', empty($wrong),
    implode(', ', array_map(fn($r) => $r['TABLE_NAME'].'.'.$r['COLUMN_NAME'], $wrong)));

echo "\n== money helpers ==\n";
check('money_short drops whole cents',    money_short('700.00') === '₱700');
check('money_short keeps real cents',     money_short('1500.50') === '₱1,500.50');
check('money_add is exact on decimals',   money_add('0.10', '0.20') === '0.30', money_add('0.10','0.20'));
check('money_sub deposit arithmetic',     money_sub('2000.00', '500.00') === '1500.00');

echo "\n== D-003 #9 — eligibility ==\n";
$rina = fetch_one("SELECT * FROM users WHERE email='rina@rentamoto.com'");
check('fully verified ACTIVE renter is eligible', renter_is_eligible($rina));
$fake = $rina; $fake['status'] = 'PENDING';
check('PENDING account is NOT eligible even with both docs', !renter_is_eligible($fake));
$fake2 = $rina; $fake2['id'] = 999999;
check('user with no verifications is NOT eligible', !renter_is_eligible($fake2));
$marco = fetch_one("SELECT * FROM users WHERE email='marco@rentamoto.com'");
check('owner with verified ID can list', owner_is_eligible($marco));
$admin = fetch_one("SELECT * FROM users WHERE email='admin@rentamoto.com'");
check('admin (no licence) is NOT a booking-eligible renter', !renter_is_eligible($admin));

echo "\n== D-003 #10 — capabilities, not role equality ==\n";
check('renter can rent',        can_rent(['role'=>'RENTER']));
check('owner can also rent',    can_rent(['role'=>'OWNER']));
check('admin cannot rent',      !can_rent(['role'=>'ADMIN']));
check('only owner can list',    can_list(['role'=>'OWNER']) && !can_list(['role'=>'RENTER']));
check('is_admin is exact',      is_admin(['role'=>'ADMIN']) && !is_admin(['role'=>'OWNER']));

echo "\n== D-003 #2 — availability is blackout-only ==\n";
$rows = fetch_all("SELECT DISTINCT status FROM motorcycle_availability");
check('no booking ever written into motorcycle_availability',
    empty(array_diff(array_column($rows,'status'), ['BLOCKED','MAINTENANCE'])));

echo "\n== Booking Rule 2 — only ACTIVE+VERIFIED is public ==\n";
$publicCount = (int) fetch_value("SELECT COUNT(*) FROM motorcycles WHERE status='ACTIVE' AND verification_status='VERIFIED'");
$total = (int) fetch_value("SELECT COUNT(*) FROM motorcycles");
check("public listings ($publicCount) are a strict subset of all ($total)", $publicCount < $total);

echo "\n== timezone (D-003 #7) ==\n";
$phpNow = date('Y-m-d H:i');
$dbNow  = substr(fetch_value('SELECT NOW()'), 0, 16);
check("PHP and MySQL agree on Manila time ($phpNow / $dbNow)",
    abs(strtotime($phpNow) - strtotime($dbNow)) <= 60);

echo "\n----------------------------------------\n";
echo "  $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
