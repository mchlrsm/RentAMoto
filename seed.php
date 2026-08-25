<?php
/**
 * Demo data for development and the defense. Idempotent — re-run it as often as you like.
 * CLI:     php seed.php
 * Browser: http://localhost/RentAMoto/seed.php   (blocked unless APP_DEBUG)
 */
require_once __DIR__ . '/includes/init.php';

if (!APP_DEBUG) {
    http_response_code(403);
    exit('Seeding is disabled outside debug mode.');
}

$isCli = PHP_SAPI === 'cli';
$out   = static function (string $line) use ($isCli) {
    echo $isCli ? $line . "\n" : '<p>' . e($line) . '</p>';
};

if (!$isCli) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<link rel="stylesheet" href="assets/style.css"><main class="login-page"><section class="login-card">';
}

$password = password_hash('Password123!', PASSWORD_DEFAULT);
$adminPw  = password_hash('admin123', PASSWORD_DEFAULT);

// ---------------------------------------------------------------- users

$people = [
    ['Admin User',     'admin@rentamoto.com',  '+639170000000', 'ADMIN',  'ACTIVE',  $adminPw],
    ['Marco Reyes',    'marco@rentamoto.com',  '+639170000101', 'OWNER',  'ACTIVE',  $password],
    ['Liza Domingo',   'liza@rentamoto.com',   '+639170000102', 'OWNER',  'ACTIVE',  $password],
    ['Jenny Cruz',     'jenny@rentamoto.com',  '+639170000201', 'RENTER', 'ACTIVE',  $password],
    ['Paolo Santos',   'paolo@rentamoto.com',  '+639170000202', 'RENTER', 'ACTIVE',  $password],
    ['Rina Villanueva','rina@rentamoto.com',   '+639170000203', 'RENTER', 'PENDING', $password],
];

$userId = [];

foreach ($people as [$name, $email, $phone, $role, $status, $hash]) {
    query(
        'INSERT INTO users (name, email, phone, password, role, status, email_verified_at)
         VALUES (:name, :email, :phone, :password, :role, :status, NOW())
         ON DUPLICATE KEY UPDATE
            name = VALUES(name), phone = VALUES(phone), password = VALUES(password),
            role = VALUES(role), status = VALUES(status)',
        ['name' => $name, 'email' => $email, 'phone' => $phone,
         'password' => $hash, 'role' => $role, 'status' => $status]
    );

    $id = (int) fetch_value('SELECT id FROM users WHERE email = ?', [$email]);
    $userId[$email] = $id;

    query('INSERT IGNORE INTO user_profiles (user_id, city, province) VALUES (?, ?, ?)',
        [$id, 'Cebu City', 'Cebu']);
}

$out(count($people) . ' users');

// verifications — everyone ACTIVE is fully verified; Rina is still pending
foreach ($userId as $email => $id) {
    $status = $email === 'rina@rentamoto.com' ? 'PENDING' : 'VERIFIED';
    $types  = $email === 'admin@rentamoto.com' ? ['IDENTITY'] : ['IDENTITY', 'DRIVERS_LICENSE'];

    foreach ($types as $type) {
        query(
            'INSERT INTO user_verifications (user_id, verification_type, document_type, document_number, status, reviewed_by, reviewed_at)
             VALUES (:user_id, :type, :doc_type, :doc_number, :status, :reviewer, NOW())
             ON DUPLICATE KEY UPDATE status = VALUES(status), reviewed_at = VALUES(reviewed_at)',
            [
                'user_id'    => $id,
                'type'       => $type,
                'doc_type'   => $type === 'IDENTITY' ? 'NATIONAL_ID' : 'LTO_LICENSE',
                'doc_number' => strtoupper(substr(md5($email . $type), 0, 10)),
                'status'     => $status,
                'reviewer'   => $status === 'VERIFIED' ? $userId['admin@rentamoto.com'] : null,
            ]
        );
    }
}

$out('verifications');

// ---------------------------------------------------------------- motorcycles

$fleet = [
    // owner email, brand, model, year, type, cc, transmission, plate, hourly, daily, deposit, location, status, verification
    ['marco@rentamoto.com', 'Yamaha',   'NMAX 155',    2024, 'SCOOTER',    155, 'AUTOMATIC', 'ABC 1234',  150.00,  700.00, 2000.00, 'Cebu City',   'ACTIVE',           'VERIFIED'],
    ['marco@rentamoto.com', 'Honda',    'Click 160',   2023, 'SCOOTER',    160, 'AUTOMATIC', 'ABC 2345',  140.00,  650.00, 2000.00, 'Cebu City',   'ACTIVE',           'VERIFIED'],
    ['marco@rentamoto.com', 'Kawasaki', 'Ninja 400',   2022, 'SPORT',      399, 'MANUAL',    'ABC 3456',  350.00, 1800.00, 5000.00, 'Mandaue City','ACTIVE',           'VERIFIED'],
    ['liza@rentamoto.com',  'Honda',    'XR 150L',     2023, 'DUAL_SPORT', 149, 'MANUAL',    'XYZ 1234',  130.00,  600.00, 1500.00, 'Lapu-Lapu',   'ACTIVE',           'VERIFIED'],
    ['liza@rentamoto.com',  'Yamaha',   'Mio Sporty',  2021, 'UNDERBONE',  125, 'AUTOMATIC', 'XYZ 2345',  100.00,  450.00, 1000.00, 'Cebu City',   'INACTIVE',         'VERIFIED'],
    ['liza@rentamoto.com',  'Suzuki',   'Raider R150', 2024, 'UNDERBONE',  147, 'MANUAL',    'XYZ 3456',  120.00,  550.00, 1500.00, 'Talisay City','PENDING_APPROVAL', 'PENDING'],
];

$motorcycleId = [];

foreach ($fleet as [$ownerEmail, $brand, $model, $year, $type, $cc, $trans, $plate, $hourly, $daily, $deposit, $location, $status, $verification]) {
    query(
        'INSERT INTO motorcycles
            (owner_id, brand, model, year, motorcycle_type, engine_cc, transmission, fuel_type, color,
             plate_number, description, rental_rules, hourly_rate, daily_rate, security_deposit,
             location, status, verification_status)
         VALUES (:owner_id, :brand, :model, :year, :type, :cc, :trans, "GASOLINE", "Black",
                 :plate, :description, :rules, :hourly, :daily, :deposit, :location, :status, :verification)
         ON DUPLICATE KEY UPDATE
            owner_id = VALUES(owner_id), brand = VALUES(brand), model = VALUES(model),
            hourly_rate = VALUES(hourly_rate), daily_rate = VALUES(daily_rate),
            security_deposit = VALUES(security_deposit), location = VALUES(location),
            status = VALUES(status), verification_status = VALUES(verification_status)',
        [
            'owner_id'     => $userId[$ownerEmail],
            'brand'        => $brand,
            'model'        => $model,
            'year'         => $year,
            'type'         => $type,
            'cc'           => $cc,
            'trans'        => $trans,
            'plate'        => $plate,
            'description'  => "Well-maintained $brand $model, serviced every 3,000 km. Helmet included.",
            'rules'        => "Valid driver's license required. No off-road use. Return with the same fuel level.",
            'hourly'       => $hourly,
            'daily'        => $daily,
            'deposit'      => $deposit,
            'location'     => $location,
            'status'       => $status,
            'verification' => $verification,
        ]
    );

    $id = (int) fetch_value('SELECT id FROM motorcycles WHERE plate_number = ?', [$plate]);
    $motorcycleId[$plate] = $id;

    foreach (['FRONT', 'BACK', 'LEFT', 'RIGHT'] as $i => $photoType) {
        query(
            'INSERT INTO motorcycle_photos (motorcycle_id, photo_path, photo_type, sort_order)
             SELECT :id, :path, :type, :sort FROM DUAL
             WHERE NOT EXISTS (SELECT 1 FROM motorcycle_photos WHERE motorcycle_id = :id2 AND photo_type = :type2)',
            ['id' => $id, 'path' => 'uploads/photos/demo-' . strtolower($photoType) . '.jpg',
             'type' => $photoType, 'sort' => $i, 'id2' => $id, 'type2' => $photoType]
        );
    }

    foreach (['OR', 'CR'] as $docType) {
        query(
            'INSERT INTO motorcycle_documents (motorcycle_id, document_type, document_number, file_path, status, verified_by, verified_at)
             SELECT :id, :type, :number, :path, :status, :verifier, NOW() FROM DUAL
             WHERE NOT EXISTS (SELECT 1 FROM motorcycle_documents WHERE motorcycle_id = :id2 AND document_type = :type2)',
            [
                'id' => $id, 'type' => $docType,
                'number' => strtoupper(substr(md5($plate . $docType), 0, 12)),
                'path' => 'uploads/documents/demo-' . strtolower($docType) . '.pdf',
                'status' => $verification === 'VERIFIED' ? 'VERIFIED' : 'PENDING',
                'verifier' => $verification === 'VERIFIED' ? $userId['admin@rentamoto.com'] : null,
                'id2' => $id, 'type2' => $docType,
            ]
        );
    }
}

$out(count($fleet) . ' motorcycles with photos and OR/CR');

// owner blackout window (D-003 #2 — declared unavailability, never a booking)
query(
    'INSERT INTO motorcycle_availability (motorcycle_id, start_datetime, end_datetime, status, reason)
     SELECT :id, :start, :end, "MAINTENANCE", "Scheduled servicing" FROM DUAL
     WHERE NOT EXISTS (SELECT 1 FROM motorcycle_availability WHERE motorcycle_id = :id2)',
    [
        'id'    => $motorcycleId['ABC 2345'],
        'start' => date('Y-m-d 08:00:00', strtotime('+10 days')),
        'end'   => date('Y-m-d 18:00:00', strtotime('+12 days')),
        'id2'   => $motorcycleId['ABC 2345'],
    ]
);

// ---------------------------------------------------------------- bookings

/** D-003 #5: <24h with an hourly rate bills hourly; otherwise whole days, partials rounded up. */
function seed_price(array $bike, int $hours): array
{
    if ($hours < 24 && $bike['hourly_rate'] !== null) {
        return ['HOURLY', money_round($bike['hourly_rate']), money_mul($bike['hourly_rate'], $hours)];
    }

    $days = (int) ceil($hours / 24);

    return ['DAILY', money_round($bike['daily_rate']), money_mul($bike['daily_rate'], $days)];
}

$demoBookings = [
    // ref, renter, plate, starts in (hours), length (hours), status, payment_status
    ['RAM-DEMO-001', 'jenny@rentamoto.com', 'ABC 1234',  -240, 72, 'COMPLETED',  'PAID'],
    ['RAM-DEMO-002', 'paolo@rentamoto.com', 'ABC 3456',   -48, 48, 'ACTIVE',     'PAID'],
    ['RAM-DEMO-003', 'jenny@rentamoto.com', 'XYZ 1234',    48, 24, 'CONFIRMED',  'PAID'],
    ['RAM-DEMO-004', 'paolo@rentamoto.com', 'ABC 2345',    96, 72, 'PENDING',    'UNPAID'],
    ['RAM-DEMO-005', 'jenny@rentamoto.com', 'ABC 3456',   168,  6, 'PENDING',    'UNPAID'],
    ['RAM-DEMO-006', 'paolo@rentamoto.com', 'XYZ 1234',  -600, 24, 'CANCELLED',  'UNPAID'],
];

foreach ($demoBookings as [$reference, $renterEmail, $plate, $offsetHours, $lengthHours, $status, $paymentStatus]) {
    $bike = fetch_one('SELECT id, owner_id, hourly_rate, daily_rate, security_deposit FROM motorcycles WHERE plate_number = ?', [$plate]);

    $start = date('Y-m-d H:00:00', strtotime("$offsetHours hours"));
    $end   = date('Y-m-d H:00:00', strtotime("$start +$lengthHours hours"));

    [$rateType, $rateSnapshot, $rentalFee] = seed_price($bike, $lengthHours);
    $deposit = money_round($bike['security_deposit']);
    $total   = money_add($rentalFee, $deposit);

    query(
        'INSERT INTO bookings
            (reference, renter_id, owner_id, motorcycle_id, start_datetime, end_datetime, rental_hours,
             rate_type, rate_snapshot, rental_fee, security_deposit, total_amount, status, payment_status,
             pickup_status, return_status)
         VALUES (:reference, :renter, :owner, :motorcycle, :start, :end, :hours,
                 :rate_type, :rate_snapshot, :rental_fee, :deposit, :total, :status, :payment_status,
                 :pickup, :return)
         ON DUPLICATE KEY UPDATE
            start_datetime = VALUES(start_datetime), end_datetime = VALUES(end_datetime),
            rental_hours = VALUES(rental_hours), rate_type = VALUES(rate_type),
            rate_snapshot = VALUES(rate_snapshot), rental_fee = VALUES(rental_fee),
            security_deposit = VALUES(security_deposit), total_amount = VALUES(total_amount),
            status = VALUES(status), payment_status = VALUES(payment_status)',
        [
            'reference'      => $reference,
            'renter'         => $userId[$renterEmail],
            'owner'          => (int) $bike['owner_id'],
            'motorcycle'     => (int) $bike['id'],
            'start'          => $start,
            'end'            => $end,
            'hours'          => $lengthHours,
            'rate_type'      => $rateType,
            'rate_snapshot'  => $rateSnapshot,
            'rental_fee'     => $rentalFee,
            'deposit'        => $deposit,
            'total'          => $total,
            'status'         => $status,
            'payment_status' => $paymentStatus,
            'pickup'         => in_array($status, ['ACTIVE', 'COMPLETED'], true) ? 'COMPLETED' : 'NOT_STARTED',
            'return'         => $status === 'COMPLETED' ? 'COMPLETED' : 'NOT_STARTED',
        ]
    );

    $bookingId = (int) fetch_value('SELECT id FROM bookings WHERE reference = ?', [$reference]);

    // status history (D-003 #4)
    query('DELETE FROM booking_status_history WHERE booking_id = ?', [$bookingId]);
    $trail = match ($status) {
        'COMPLETED' => ['PENDING', 'OWNER_APPROVED', 'PAYMENT_PENDING', 'PAID', 'CONFIRMED', 'PICKUP_PENDING', 'ACTIVE', 'RETURN_PENDING', 'INSPECTION', 'COMPLETED'],
        'ACTIVE'    => ['PENDING', 'OWNER_APPROVED', 'PAYMENT_PENDING', 'PAID', 'CONFIRMED', 'PICKUP_PENDING', 'ACTIVE'],
        'CONFIRMED' => ['PENDING', 'OWNER_APPROVED', 'PAYMENT_PENDING', 'PAID', 'CONFIRMED'],
        'CANCELLED' => ['PENDING', 'CANCELLED'],
        default     => ['PENDING'],
    };

    $from = null;
    foreach ($trail as $to) {
        query(
            'INSERT INTO booking_status_history (booking_id, from_status, to_status, actor_id, reason)
             VALUES (?, ?, ?, ?, ?)',
            [$bookingId, $from, $to, $userId[$renterEmail], 'Seeded demo history']
        );
        $from = $to;
    }

    // money for anything that reached PAID
    if ($paymentStatus === 'PAID') {
        foreach ([['RENTAL', $rentalFee], ['SECURITY_DEPOSIT', $deposit]] as [$type, $amount]) {
            query(
                'INSERT INTO payments (booking_id, user_id, amount, payment_type, payment_method, transaction_reference, status, paid_at)
                 VALUES (:booking, :user, :amount, :type, "SIMULATED", :ref, "PAID", :paid_at)
                 ON DUPLICATE KEY UPDATE amount = VALUES(amount), status = VALUES(status)',
                [
                    'booking' => $bookingId,
                    'user'    => $userId[$renterEmail],
                    'amount'  => $amount,
                    'type'    => $type,
                    'ref'     => $reference . '-' . substr($type, 0, 3),
                    'paid_at' => $start,
                ]
            );
        }

        $depositStatus = $status === 'COMPLETED' ? 'REFUNDED' : 'HELD';
        query(
            'INSERT INTO security_deposits (booking_id, amount, status, deduction_amount, refund_amount, processed_at)
             VALUES (:booking, :amount, :status, 0.00, :refund, :processed)
             ON DUPLICATE KEY UPDATE status = VALUES(status), refund_amount = VALUES(refund_amount)',
            [
                'booking'   => $bookingId,
                'amount'    => $deposit,
                'status'    => $depositStatus,
                'refund'    => $depositStatus === 'REFUNDED' ? $deposit : '0.00',
                'processed' => $depositStatus === 'REFUNDED' ? $end : null,
            ]
        );
    }
}

$out(count($demoBookings) . ' bookings with history, payments, and deposits');

// ---------------------------------------------------------------- notifications

query('DELETE FROM notifications WHERE type = "DEMO"');
foreach (['marco@rentamoto.com' => 'You have a new booking request.',
          'jenny@rentamoto.com' => 'Your booking RAM-DEMO-003 is confirmed.'] as $email => $body) {
    query(
        'INSERT INTO notifications (user_id, type, title, body, link) VALUES (?, "DEMO", ?, ?, ?)',
        [$userId[$email], 'RentAMoto', $body, 'dashboard.php']
    );
}

$out('notifications');
$out('');
$out('Done. Log in with any of:');
$out('  admin@rentamoto.com / admin123      (ADMIN)');
$out('  marco@rentamoto.com / Password123!  (OWNER)');
$out('  jenny@rentamoto.com / Password123!  (RENTER, verified)');
$out('  rina@rentamoto.com  / Password123!  (RENTER, not yet verified)');

if (!$isCli) {
    echo '<p class="helper-text"><a href="login.php">Go to login</a></p></section></main>';
}
