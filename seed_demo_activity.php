<?php
// Demo activity for class presentations:  php seed.php && php seed_demo_activity.php
//
// Adds a handful of rentals, wallet movements and messages in every state the system has (out now,
// booked ahead, waiting on the second return confirmation, completed, cancelled). Every row is made
// by the same functions the website calls, so the ledger, balances and event_log are all consistent.
// Dates are relative to today. Safe to re-run: it does nothing once any rental exists.

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line: php seed_demo_activity.php');
}

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/simple_app.php';

ensure_simple_tables();

if ((int) fetch_value('SELECT COUNT(*) FROM rentals', [], 0) > 0) {
    exit("Rentals already exist — nothing added.\n");
}

$userId = fn (string $email): int => (int) fetch_value('SELECT id FROM users WHERE email = ?', [$email], 0);
$bikeId = fn (string $ownerEmail, string $model): int => (int) fetch_value(
    'SELECT id FROM motorcycles WHERE owner_id = ? AND model = ?',
    [$userId($ownerEmail), $model],
    0
);
$day = fn (int $offset): string => date('Y-m-d', strtotime("$offset day"));

$renter = $userId('renter@rentamoto.com');
$bikes = [
    'click'  => $bikeId('owner@rentamoto.com', 'Click 160'),
    'nmax'   => $bikeId('owner@rentamoto.com', 'NMAX 155'),
    'ninja'  => $bikeId('owner@rentamoto.com', 'Ninja 400'),
    'mio'    => $bikeId('juan@rentamoto.com', 'Mio i 125'),
    'raider' => $bikeId('juan@rentamoto.com', 'Raider 150'),
];

if (!$renter || in_array(0, $bikes, true)) {
    exit("Run php seed.php first — the demo users and motorcycles are missing.\n");
}

$_SESSION['user_id'] = $renter; // save_rental() books as the signed-in user

top_up_wallet($renter, 20000);

// Out now: picked up today, due back in 3 days.
save_rental($bikes['click'], 'Demo Renter', $day(0), $day(3));

// Booked ahead: a future pickup.
save_rental($bikes['nmax'], 'Demo Renter', $day(4), $day(6));

// Completed: it came back two days ago and both sides confirmed.
$done = save_rental($bikes['ninja'], 'Demo Renter', $day(0), $day(2));
query('UPDATE rentals SET rental_date = ?, return_date = ? WHERE id = ?', [$day(-4), $day(-2), $done]);
confirm_return($done, $renter);
confirm_return($done, $userId('owner@rentamoto.com'));

// Waiting on the second confirmation: due back today, only the owner has confirmed so far.
$waiting = save_rental($bikes['raider'], 'Demo Renter', $day(0), $day(2));
query('UPDATE rentals SET rental_date = ?, return_date = ? WHERE id = ?', [$day(-2), $day(0), $waiting]);
confirm_return($waiting, $userId('juan@rentamoto.com'));

// Cancelled before pickup: refunded in full.
$cancelled = save_rental($bikes['mio'], 'Demo Renter', $day(8), $day(10));
cancel_rental($cancelled, $renter);

// A conversation on the Click 160 (the rental that is out now).
$owner = $userId('owner@rentamoto.com');
$talk = [
    [$renter, 'Hi! I will pick it up this morning — is the helmet included?'],
    [$owner, 'Yes, two helmets in the top box. Please bring a valid license.'],
    [$renter, 'Perfect, thank you!'],
];
foreach ($talk as [$sender, $body]) {
    query(
        'INSERT INTO messages (motorcycle_id, renter_id, owner_id, sender_id, body) VALUES (?, ?, ?, ?, ?)',
        [$bikes['click'], $renter, $owner, $sender, $body]
    );
}

echo "Demo activity added: 5 rentals (out now, booked ahead, completed, awaiting return, cancelled), a wallet top-up and a chat.\n";
