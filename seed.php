<?php
// Demo data for class presentations:  php seed.php
// Safe to re-run — it only adds what is missing and never deletes anything.

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line: php seed.php');
}

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/simple_app.php';

ensure_simple_tables();

$users = [
    ['Admin User',     'admin@rentamoto.com',  'admin123',     'ADMIN'],
    ['Demo Renter',    'renter@rentamoto.com', 'Password123!', 'RENTER'],
    ['Demo Owner',     'owner@rentamoto.com',  'Password123!', 'OWNER'],
    ['Juan Dela Cruz', 'juan@rentamoto.com',   'Password123!', 'OWNER'],
    ['Maria Santos',   'maria@rentamoto.com',  'Password123!', 'OWNER'],
];

foreach ($users as [$name, $email, $password, $role]) {
    if (!fetch_value('SELECT 1 FROM users WHERE email = ?', [$email], false)) {
        query(
            "INSERT INTO users (name, email, password, role, status) VALUES (?, ?, ?, ?, 'ACTIVE')",
            [$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]
        );
        echo "user    + $email\n";
    }
}

// owner email, brand, model, year, daily rate, motorcycle location, photo (assets/demo/<name>.jpg)
$motorcycles = [
    ['owner@rentamoto.com', 'Yamaha',   'NMAX 155',    2024,  700, 'Cebu City',                    'yamaha-nmax-155'],
    ['owner@rentamoto.com', 'Honda',    'Click 160',   2023,  650, 'Mandaue City',                 'honda-click-160'],
    ['owner@rentamoto.com', 'Kawasaki', 'Ninja 400',   2022, 1800, 'Lapu-Lapu City',               'kawasaki-ninja-400'],
    ['juan@rentamoto.com',  'Honda',    'Click 125i',  2022,  500, 'Sogod, Southern Leyte',        'honda-click-125i'],
    ['juan@rentamoto.com',  'Yamaha',   'Mio i 125',   2021,  450, 'Maasin City, Southern Leyte',  'yamaha-mio-i-125'],
    ['juan@rentamoto.com',  'Suzuki',   'Raider 150',  2023,  550, 'Sogod, Southern Leyte',        'suzuki-raider-150'],
    ['maria@rentamoto.com', 'Honda',    'TMX 155',     2022,  400, 'Tacloban City',                'honda-tmx-155'],
    ['maria@rentamoto.com', 'Kawasaki', 'W175 SE',      2021,  500, 'Ormoc City',                   'kawasaki-w175'],
    ['maria@rentamoto.com', 'Honda',    'ADV 160',     2024,  950, 'Cebu City',                    'honda-adv-160'],
];

$uploadDir = __DIR__ . '/uploads/motorcycles';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// An older seed listed the Kawasaki Barako 175; there is no free photo of one, so it became the W175 SE.
query(
    "UPDATE motorcycles SET model = 'W175 SE'
     WHERE brand = 'Kawasaki' AND model = 'Barako 175' AND owner_id = (SELECT id FROM users WHERE email = 'maria@rentamoto.com')"
);

foreach ($motorcycles as [$ownerEmail, $brand, $model, $year, $rate, $location, $photo]) {
    $ownerId = (int) fetch_value('SELECT id FROM users WHERE email = ?', [$ownerEmail], 0);
    $bike = fetch_one('SELECT id, image_path FROM motorcycles WHERE owner_id = ? AND brand = ? AND model = ?', [$ownerId, $brand, $model]);

    if (!$bike) {
        $id = insert_returning_id(
            "INSERT INTO motorcycles (owner_id, brand, model, year, daily_rate, location, status) VALUES (?, ?, ?, ?, ?, ?, 'ACTIVE')",
            [$ownerId, $brand, $model, $year, number_format($rate, 2, '.', ''), $location]
        );
        echo "bike    + $brand $model\n";
    } else {
        $id = (int) $bike['id'];
    }

    // Real photos (assets/demo/CREDITS.md). Replaces missing images and the old placeholder drawings,
    // but never an image an owner or admin uploaded themselves.
    $current = $bike['image_path'] ?? null;
    $isPlaceholder = $current === null || $current === '' || preg_match('#^uploads/motorcycles/[a-z0-9-]+\.png$#', $current);
    $source = __DIR__ . "/assets/demo/$photo.jpg";

    if ($isPlaceholder && is_file($source) && copy($source, "$uploadDir/$photo.jpg")) {
        query('UPDATE motorcycles SET image_path = ? WHERE id = ?', ["uploads/motorcycles/$photo.jpg", $id]);
        echo "photo   + $photo.jpg\n";
        if ($current) {
            delete_motorcycle_image($current);
        }
    }
}

echo "Done.\n";
