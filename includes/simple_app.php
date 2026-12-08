<?php
// Marketplace logic. Money and availability are never changed by the function that causes them:
// each action publishes an event (see events.php) and the subscribers at the bottom of this file react.

require_once __DIR__ . '/events.php';

// ------------------------------------------------------------------ schema upkeep

/** Brings an older database up to the current schema.sql. Cheap and safe to run on every request. */
function ensure_simple_tables(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $columnType = fn(string $table, string $column): ?string => fetch_value(
        'SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$table, $column],
        null
    );
    $has = fn(string $table, string $column): bool => $columnType($table, $column) !== null;
    $enumLacks = fn(string $table, string $column, string $value): bool => ($type = $columnType($table, $column)) !== null
        && !str_contains($type, "'" . $value . "'");

    // users
    if ($enumLacks('users', 'role', 'OWNER')) {
        query("ALTER TABLE users MODIFY role ENUM('RENTER', 'OWNER', 'ADMIN') NOT NULL DEFAULT 'RENTER'");
    }
    if (!$has('users', 'wallet_balance')) {
        query('ALTER TABLE users ADD wallet_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00');
    }

    // motorcycles: ACTIVE = on the marketplace, INACTIVE = paused by owner/admin. Whether a bike is out on
    // rental is not a status: it comes from the dates of its CONFIRMED rentals (see with_booking_state()).
    $legacy = !$has('motorcycles', 'image_path');
    if ($legacy) {
        query('ALTER TABLE motorcycles ADD image_path VARCHAR(255) NULL');
        // Very old databases used INACTIVE to mean "rented out"; every such bike is simply listed now.
        query(
            "UPDATE motorcycles m SET m.status = 'ACTIVE'
             WHERE m.status = 'INACTIVE'
               AND EXISTS (SELECT 1 FROM rentals r WHERE r.motorcycle_id = m.id AND r.status = 'CONFIRMED')"
        );
    }
    if (!$enumLacks('motorcycles', 'status', 'BOOKED')) {
        // An earlier version flipped a bike to BOOKED on its first booking and hid it. Bookings are per date now.
        query("UPDATE motorcycles SET status = 'ACTIVE' WHERE status = 'BOOKED'");
        query("ALTER TABLE motorcycles MODIFY status ENUM('ACTIVE', 'INACTIVE') NOT NULL DEFAULT 'ACTIVE'");
    }

    // rentals
    query(
        "CREATE TABLE IF NOT EXISTS rentals (
            id INT AUTO_INCREMENT PRIMARY KEY,
            motorcycle_id INT NOT NULL,
            renter_id INT NULL,
            owner_id INT NULL,
            customer_name VARCHAR(100) NOT NULL,
            rental_date DATE NOT NULL,
            return_date DATE NOT NULL,
            total_price DECIMAL(10,2) NOT NULL,
            status ENUM('PENDING', 'CONFIRMED', 'CANCELLED', 'COMPLETED') NOT NULL DEFAULT 'PENDING',
            payment_method VARCHAR(20) NOT NULL DEFAULT 'WALLET',
            renter_returned_at DATETIME NULL,
            owner_received_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_rentals_motorcycle (motorcycle_id),
            INDEX idx_rentals_renter (renter_id),
            INDEX idx_rentals_owner (owner_id),
            CONSTRAINT fk_rentals_motorcycle FOREIGN KEY (motorcycle_id) REFERENCES motorcycles(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB"
    );
    if (!$has('rentals', 'renter_id')) {
        query('ALTER TABLE rentals ADD renter_id INT NULL AFTER motorcycle_id');
        query('ALTER TABLE rentals ADD owner_id INT NULL AFTER renter_id');
        query(
            'UPDATE rentals r JOIN motorcycles m ON m.id = r.motorcycle_id
             SET r.owner_id = m.owner_id WHERE r.owner_id IS NULL'
        );
    }
    if (!$has('rentals', 'payment_method')) {
        query("ALTER TABLE rentals ADD payment_method VARCHAR(20) NOT NULL DEFAULT 'WALLET'");
    }
    if (!$has('rentals', 'renter_returned_at')) {
        query('ALTER TABLE rentals ADD renter_returned_at DATETIME NULL, ADD owner_received_at DATETIME NULL');
        // Rentals closed before two-sided confirmation existed count as confirmed by both.
        query("UPDATE rentals SET renter_returned_at = created_at, owner_received_at = created_at WHERE status = 'COMPLETED'");
    }
    if ($enumLacks('rentals', 'status', 'COMPLETED')) {
        query("ALTER TABLE rentals MODIFY status ENUM('PENDING', 'CONFIRMED', 'CANCELLED', 'COMPLETED') NOT NULL DEFAULT 'PENDING'");
    }
    // A rented motorcycle's history must never be deleted along with the motorcycle.
    $fkRule = fetch_value(
        "SELECT DELETE_RULE FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'rentals' AND CONSTRAINT_NAME = 'fk_rentals_motorcycle'",
        [],
        null
    );
    if ($fkRule === 'CASCADE') {
        query('ALTER TABLE rentals DROP FOREIGN KEY fk_rentals_motorcycle');
        query('ALTER TABLE rentals ADD CONSTRAINT fk_rentals_motorcycle FOREIGN KEY (motorcycle_id) REFERENCES motorcycles(id) ON DELETE RESTRICT');
    }

    // wallet
    query(
        "CREATE TABLE IF NOT EXISTS wallet_transactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            type ENUM('TOPUP', 'BOOKING_PAYMENT', 'BOOKING_EARNING', 'REFUND') NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            rental_id INT NULL,
            note VARCHAR(150) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_wallet_user (user_id, id),
            CONSTRAINT fk_wallet_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB"
    );
    if ($enumLacks('wallet_transactions', 'type', 'REFUND')) {
        query("ALTER TABLE wallet_transactions MODIFY type ENUM('TOPUP', 'BOOKING_PAYMENT', 'BOOKING_EARNING', 'REFUND') NOT NULL");
    }

    query(
        "CREATE TABLE IF NOT EXISTS messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            motorcycle_id INT NOT NULL,
            renter_id INT NOT NULL,
            owner_id INT NOT NULL,
            sender_id INT NOT NULL,
            body VARCHAR(1000) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_messages_thread (motorcycle_id, renter_id, id),
            CONSTRAINT fk_messages_motorcycle FOREIGN KEY (motorcycle_id) REFERENCES motorcycles(id) ON DELETE CASCADE
        ) ENGINE=InnoDB"
    );

    // Every published event that committed, newest last. The admin page shows it.
    query(
        "CREATE TABLE IF NOT EXISTS event_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(60) NOT NULL,
            user_id INT NULL,
            payload TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_event_log_name (name, id)
        ) ENGINE=InnoDB"
    );
}

/** Friendly wording for a motorcycle's status chip. */
/**
 * Adds today's booking picture to listing rows, from their CONFIRMED rentals:
 *   out_until   return date of the rental that has started (the bike is out right now), else null
 *   next_pickup earliest pickup date still in the future, else null
 * A bike stays bookable for every other date; these only describe what the owner should expect.
 */
function with_booking_state(array $bikes, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    $ids = array_map(fn($b) => (int) $b['id'], $bikes);
    $byBike = [];

    if ($ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        foreach (fetch_all("SELECT motorcycle_id, rental_date, return_date FROM rentals WHERE status = 'CONFIRMED' AND motorcycle_id IN ($marks) ORDER BY rental_date", $ids) as $r) {
            $byBike[(int) $r['motorcycle_id']][] = $r;
        }
    }

    foreach ($bikes as &$bike) {
        $bike['out_until'] = $bike['next_pickup'] = null;
        foreach ($byBike[(int) $bike['id']] ?? [] as $r) {
            if ($r['rental_date'] <= $today) {
                $bike['out_until'] = max((string) $bike['out_until'], $r['return_date']);
            } elseif ($bike['next_pickup'] === null) {
                $bike['next_pickup'] = $r['rental_date'];
            }
        }
    }

    return $bikes;
}

/** What a listing is doing today: INACTIVE (paused), BOOKED (out now), RESERVED (booked ahead) or ACTIVE (free). Needs with_booking_state(). */
function bike_phase(array $bike): string
{
    if ($bike['status'] === 'INACTIVE') {
        return 'INACTIVE';
    }
    if (!empty($bike['out_until'])) {
        return 'BOOKED';
    }

    return !empty($bike['next_pickup']) ? 'RESERVED' : 'ACTIVE';
}

/** Chip text for a listing: Live, Paused, Rented out, or "Booked · Dec 9". */
function bike_status_label(array $bike): string
{
    return match (bike_phase($bike)) {
        'INACTIVE' => 'Paused',
        'BOOKED' => 'Rented out',
        'RESERVED' => 'Booked · ' . date('M j', strtotime($bike['next_pickup'])),
        default => 'Live',
    };
}

/** One line for the owner/admin: when the bike is out and what is coming. */
function bike_booking_note(array $bike): string
{
    $parts = [];
    if (!empty($bike['out_until'])) {
        $parts[] = $bike['out_until'] < date('Y-m-d')
            ? 'Due back ' . date('M j', strtotime($bike['out_until'])) . ' — waiting for return confirmation'
            : 'Out until ' . date('M j', strtotime($bike['out_until']));
    }
    if (!empty($bike['next_pickup'])) {
        $parts[] = 'next pickup ' . date('M j', strtotime($bike['next_pickup']));
    }

    return $parts ? ucfirst(implode(' · ', $parts)) : '';
}

/** Date ranges of a motorcycle's open bookings that have not ended yet, soonest first. */
function booked_ranges(int $motorcycleId, ?string $today = null): array
{
    return fetch_all(
        "SELECT rental_date AS start, return_date AS end FROM rentals
         WHERE motorcycle_id = ? AND status = 'CONFIRMED' AND return_date > ? ORDER BY rental_date",
        [$motorcycleId, $today ?? date('Y-m-d')]
    );
}

/** Is any night between pickup and return already paid for by someone else? The return day itself is free for the next pickup. */
function dates_overlap_booking(int $motorcycleId, string $startDate, string $endDate): bool
{
    return (bool) fetch_value(
        "SELECT 1 FROM rentals WHERE motorcycle_id = ? AND status = 'CONFIRMED' AND rental_date < ? AND return_date > ? LIMIT 1",
        [$motorcycleId, $endDate, $startDate],
        false
    );
}

// ------------------------------------------------------------------ wallet

function wallet_balance(int $userId): float
{
    return (float) fetch_value('SELECT wallet_balance FROM users WHERE id = ?', [$userId], 0);
}

/** Money as a fixed 2-decimal string, the only form that goes into SQL. */
function money(float|int|string $amount): string
{
    return number_format((float) $amount, 2, '.', '');
}

/** Fictional top-up: no gateway, the balance simply grows. */
function top_up_wallet(int $userId, float $amount): void
{
    if (!is_finite($amount) || $amount < 100 || $amount > 50000) {
        throw new InvalidArgumentException('Top-up must be between ₱100 and ₱50,000.');
    }
    if (fetch_value('SELECT role FROM users WHERE id = ?', [$userId], '') === 'ADMIN') {
        throw new InvalidArgumentException('Admins oversee transactions; they do not hold a wallet.');
    }

    transaction(function () use ($userId, $amount): void {
        publish('wallet:topped_up', ['user_id' => $userId, 'amount' => money($amount)]);
    });
}

/** Locks user rows in id order, so two bookings between the same people can never deadlock. */
function lock_users(int ...$ids): void
{
    $ids = array_values(array_unique($ids));
    sort($ids);
    query(
        'SELECT id FROM users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id FOR UPDATE',
        $ids
    );
}

function post_ledger(int $userId, string $type, string $amount, ?int $rentalId, string $note): void
{
    query('UPDATE users SET wallet_balance = wallet_balance + ? WHERE id = ?', [$amount, $userId]);
    query(
        'INSERT INTO wallet_transactions (user_id, type, amount, rental_id, note) VALUES (?, ?, ?, ?, ?)',
        [$userId, $type, $amount, $rentalId, $note]
    );
}

// ------------------------------------------------------------------ photos

/** Validates and stores an uploaded motorcycle photo. Returns a web path, or null if none was sent. */
function store_motorcycle_image(?array $file): ?string
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new InvalidArgumentException('The photo must be 3 MB or smaller.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('The photo could not be uploaded. Please try again.');
    }
    if ($file['size'] > 3 * 1024 * 1024) {
        throw new InvalidArgumentException('The photo must be 3 MB or smaller.');
    }

    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($types[$mime]) || @getimagesize($file['tmp_name']) === false) {
        throw new InvalidArgumentException('Upload a JPG, PNG, or WebP photo.');
    }

    $dir = __DIR__ . '/../uploads/motorcycles';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $name = bin2hex(random_bytes(12)) . '.' . $types[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        throw new InvalidArgumentException('The photo could not be saved. Please try again.');
    }

    return 'uploads/motorcycles/' . $name;
}

/** Removes a stored motorcycle photo. Refuses any path that is not inside uploads/motorcycles. */
function delete_motorcycle_image(?string $path): void
{
    if (!$path || !str_starts_with($path, 'uploads/motorcycles/')) {
        return;
    }
    $dir = realpath(__DIR__ . '/../uploads/motorcycles');
    $file = realpath(__DIR__ . '/../' . $path);
    if ($dir && $file && str_starts_with($file, $dir . DIRECTORY_SEPARATOR) && is_file($file)) {
        unlink($file);
    }
}

// ------------------------------------------------------------------ listings

function load_motorcycles(): array
{
    return fetch_all(
        "SELECT m.id, m.owner_id, m.brand, m.model, m.year, m.daily_rate, m.location, m.status, m.image_path,
            owner.name AS owner_name
         FROM motorcycles m
         LEFT JOIN users owner ON owner.id = m.owner_id
         WHERE m.status = 'ACTIVE'
         ORDER BY m.brand, m.model"
    );
}

/** Admin view: every listing whatever its status. */
function load_all_motorcycles(): array
{
    return with_booking_state(fetch_all(
        "SELECT m.id, m.owner_id, m.brand, m.model, m.year, m.daily_rate, m.location, m.status, m.image_path,
            owner.name AS owner_name,
            (SELECT COUNT(*) FROM rentals r WHERE r.motorcycle_id = m.id) AS rental_count
         FROM motorcycles m
         LEFT JOIN users owner ON owner.id = m.owner_id
         ORDER BY m.brand, m.model, m.id"
    ));
}

function add_motorcycle(int $ownerId, string $brand, string $model, string $location, float $dailyRate, ?string $imagePath = null): int
{
    $brand = trim($brand);
    $model = trim($model);
    $location = trim($location);

    if (!$ownerId || !fetch_value("SELECT 1 FROM users WHERE id = ? AND role = 'OWNER' AND status = 'ACTIVE'", [$ownerId], false)) {
        throw new InvalidArgumentException('Choose an active owner for the motorcycle.');
    }
    if ($brand === '' || $model === '' || $location === '' || !is_finite($dailyRate) || $dailyRate <= 0) {
        throw new InvalidArgumentException('Brand, model, location, and a positive daily rate are required.');
    }
    if (mb_strlen($brand) > 60 || mb_strlen($model) > 60 || mb_strlen($location) > 150) {
        throw new InvalidArgumentException('Brand and model can be up to 60 characters, location up to 150.');
    }
    if ($dailyRate > 100000) {
        throw new InvalidArgumentException('Daily rate cannot be more than ₱100,000.');
    }

    return transaction(function () use ($ownerId, $brand, $model, $location, $dailyRate, $imagePath): int {
        $id = insert_returning_id(
            "INSERT INTO motorcycles (owner_id, brand, model, year, daily_rate, location, status, image_path)
             VALUES (?, ?, ?, ?, ?, ?, 'ACTIVE', ?)",
            [$ownerId, $brand, $model, (int) date('Y'), money($dailyRate), $location, $imagePath]
        );
        publish('motorcycle:listed', ['motorcycle_id' => $id, 'owner_id' => $ownerId]);

        return $id;
    });
}

/** Owner or admin pauses a listing (hides it from new bookings; existing bookings stand) or puts it back on the marketplace. */
function set_motorcycle_paused(int $motorcycleId, int $actorId, bool $actorIsAdmin, bool $pause): void
{
    transaction(function () use ($motorcycleId, $actorId, $actorIsAdmin, $pause): void {
        $bike = fetch_one('SELECT owner_id, status FROM motorcycles WHERE id = ? FOR UPDATE', [$motorcycleId]);
        if (!$bike) {
            throw new InvalidArgumentException('Motorcycle not found.');
        }
        if (!$actorIsAdmin && (int) $bike['owner_id'] !== $actorId) {
            throw new InvalidArgumentException('You can only manage your own motorcycles.');
        }
        $to = $pause ? 'INACTIVE' : 'ACTIVE';
        if ($bike['status'] === $to) {
            return;
        }
        query('UPDATE motorcycles SET status = ? WHERE id = ?', [$to, $motorcycleId]);
        publish($pause ? 'motorcycle:paused' : 'motorcycle:resumed', ['motorcycle_id' => $motorcycleId, 'owner_id' => (int) $bike['owner_id']]);
    });
}

// ------------------------------------------------------------------ rentals

/** Validates the dates and prices the rental. Whole days between pickup and return, pickup not in the past. */
function quote_rental(float $dailyRate, string $startDate, string $endDate): array
{
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate);
    $end = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate);

    if (!$start || !$end || $start->format('Y-m-d') !== $startDate || $end->format('Y-m-d') !== $endDate) {
        throw new InvalidArgumentException('Choose a valid pickup and return date.');
    }
    if ($start < new DateTimeImmutable('today')) {
        throw new InvalidArgumentException('Pickup date cannot be in the past.');
    }
    if ($end <= $start) {
        throw new InvalidArgumentException('Return date must be after rental date.');
    }

    $days = (int) $start->diff($end)->days;
    if ($days > MAX_RENTAL_DAYS) {
        throw new InvalidArgumentException('A single rental can be up to ' . MAX_RENTAL_DAYS . ' days.');
    }

    $total = money(round($dailyRate * 100) * $days / 100);

    return ['days' => $days, 'total' => $total, 'total_text' => '₱' . number_format((float) $total, 2)];
}

function calculate_rental_total(int $motorcycleId, string $startDate, string $endDate): array
{
    $bike = fetch_one(
        "SELECT id, brand, model, daily_rate FROM motorcycles WHERE id = ? AND status = 'ACTIVE' LIMIT 1",
        [$motorcycleId]
    );
    if (!$bike) {
        throw new InvalidArgumentException('Selected motorcycle is not available.');
    }

    return ['bike' => $bike] + quote_rental((float) $bike['daily_rate'], $startDate, $endDate);
}

/** Creates a confirmed booking and publishes `rental:confirmed`; the subscribers take the payment. Only the booked dates are blocked; the motorcycle stays listed. */
function save_rental(int $motorcycleId, string $customerName, string $startDate, string $endDate): int
{
    $customerName = trim($customerName);
    if ($customerName === '' || mb_strlen($customerName) > 100) {
        throw new InvalidArgumentException('Enter your full name (up to 100 characters).');
    }
    $renterId = (int) current_user_id();
    if (fetch_value('SELECT role FROM users WHERE id = ?', [$renterId], '') === 'ADMIN') {
        throw new InvalidArgumentException('Admins oversee the platform and cannot book motorcycles.');
    }

    return transaction(function () use ($motorcycleId, $customerName, $startDate, $endDate, $renterId): int {
        $bike = fetch_one("SELECT owner_id, daily_rate FROM motorcycles WHERE id = ? AND status = 'ACTIVE' FOR UPDATE", [$motorcycleId]);
        if (!$bike) {
            throw new InvalidArgumentException('Selected motorcycle is no longer available.');
        }

        $ownerId = (int) $bike['owner_id'];
        if ($renterId === $ownerId) {
            throw new InvalidArgumentException('You cannot rent your own motorcycle.');
        }

        $quote = quote_rental((float) $bike['daily_rate'], $startDate, $endDate);

        // The bike row is locked, so two people cannot both slip into the same dates.
        if (dates_overlap_booking($motorcycleId, $startDate, $endDate)) {
            throw new InvalidArgumentException('Those dates are already booked for this motorcycle. Pick other dates — see the booked dates on this page.');
        }

        lock_users($renterId, $ownerId);

        $rentalId = insert_returning_id(
            "INSERT INTO rentals (motorcycle_id, renter_id, owner_id, customer_name, rental_date, return_date, total_price, status, payment_method)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'CONFIRMED', 'WALLET')",
            [$motorcycleId, $renterId, $ownerId, $customerName, $startDate, $endDate, $quote['total']]
        );

        publish('rental:confirmed', [
            'rental_id' => $rentalId, 'motorcycle_id' => $motorcycleId,
            'renter_id' => $renterId, 'owner_id' => $ownerId, 'amount' => $quote['total'],
        ]);

        return $rentalId;
    });
}

/** Loads a rental row under lock and checks who may act on it. $who is 'renter' or 'owner'. Admins have no say: they only oversee. */
function lock_rental_for(int $rentalId, int $actorId, string $who): array
{
    $rental = fetch_one('SELECT * FROM rentals WHERE id = ? FOR UPDATE', [$rentalId]);
    if (!$rental) {
        throw new InvalidArgumentException('Rental not found.');
    }

    $allowedId = (int) ($who === 'renter' ? $rental['renter_id'] : $rental['owner_id']);
    if ($actorId !== $allowedId) {
        throw new InvalidArgumentException($who === 'renter'
            ? 'You can only cancel your own bookings.'
            : 'You can only close out rentals of your own motorcycles.');
    }

    return $rental;
}

function rental_event_payload(array $rental): array
{
    return [
        'rental_id' => (int) $rental['id'], 'motorcycle_id' => (int) $rental['motorcycle_id'],
        'renter_id' => (int) $rental['renter_id'], 'owner_id' => (int) $rental['owner_id'],
        'amount' => money($rental['total_price']),
    ];
}

/** Renter cancels a confirmed booking until the day before pickup; the full amount is refunded. */
function cancel_rental(int $rentalId, int $actorId): void
{
    transaction(function () use ($rentalId, $actorId): void {
        $rental = lock_rental_for($rentalId, $actorId, 'renter');

        if ($rental['status'] !== 'CONFIRMED') {
            throw new InvalidArgumentException('Only confirmed bookings can be cancelled.');
        }
        if ($rental['rental_date'] <= date('Y-m-d')) {
            throw new InvalidArgumentException('Too late to cancel — pickup day has arrived. Contact the owner instead.');
        }

        lock_users((int) $rental['renter_id'], (int) $rental['owner_id']);
        query("UPDATE rentals SET status = 'CANCELLED' WHERE id = ?", [$rentalId]);
        publish('rental:cancelled', rental_event_payload($rental));
    });
}

/**
 * Either person confirms the motorcycle came back. It only works from the return date on, and the rental
 * becomes COMPLETED only once BOTH the renter ("I returned it") and the owner ("I got it back") have confirmed.
 * Returns 'completed' when this confirmation closed the rental, otherwise 'waiting' (for the other person).
 */
function confirm_return(int $rentalId, int $actorId): string
{
    return transaction(function () use ($rentalId, $actorId): string {
        $rental = fetch_one('SELECT * FROM rentals WHERE id = ? FOR UPDATE', [$rentalId]);
        if (!$rental) {
            throw new InvalidArgumentException('Rental not found.');
        }

        $isRenter = $actorId === (int) $rental['renter_id'];
        $isOwner = $actorId === (int) $rental['owner_id'];
        if (!$isRenter && !$isOwner) {
            throw new InvalidArgumentException('Only the renter or the owner can confirm a return.');
        }
        if ($rental['status'] !== 'CONFIRMED') {
            throw new InvalidArgumentException('Only an open booking can be confirmed as returned.');
        }
        if ($rental['return_date'] > date('Y-m-d')) {
            throw new InvalidArgumentException('This motorcycle is due back on ' . date('M j', strtotime($rental['return_date'])) . '. You can confirm the return from that day.');
        }

        $column = $isRenter ? 'renter_returned_at' : 'owner_received_at';
        if ($rental[$column] !== null) {
            throw new InvalidArgumentException('You already confirmed this return. Waiting for the ' . ($isRenter ? 'owner' : 'renter') . '.');
        }

        query("UPDATE rentals SET $column = NOW() WHERE id = ?", [$rentalId]);
        publish('rental:return-confirmed', rental_event_payload($rental) + ['by' => $isRenter ? 'renter' : 'owner']);

        $bothConfirmed = $isRenter ? $rental['owner_received_at'] !== null : $rental['renter_returned_at'] !== null;
        if (!$bothConfirmed) {
            return 'waiting';
        }

        query("UPDATE rentals SET status = 'COMPLETED' WHERE id = ?", [$rentalId]);
        publish('rental:completed', rental_event_payload($rental));

        return 'completed';
    });
}

/**
 * Where a rental stands in the return, from one person's point of view:
 *   none        not an open booking
 *   not_due     the return date has not arrived (text: "Due back Dec 8")
 *   can_confirm return date reached and this person has not confirmed yet
 *   waiting     this person confirmed, the other has not
 * `other_confirmed` is true when the other person already confirmed.
 */
function return_progress(array $rental, int $userId, ?string $today = null): array
{
    $isRenter = $userId === (int) $rental['renter_id'];
    $isOwner = $userId === (int) $rental['owner_id'];
    $role = $isRenter ? 'renter' : ($isOwner ? 'owner' : 'viewer');
    $mine = $isRenter ? $rental['renter_returned_at'] : ($isOwner ? $rental['owner_received_at'] : null);
    $theirs = $isRenter ? $rental['owner_received_at'] : ($isOwner ? $rental['renter_returned_at'] : null);

    $stage = 'none';
    if ($rental['status'] === 'CONFIRMED') {
        if ($rental['return_date'] > ($today ?? date('Y-m-d'))) {
            $stage = 'not_due';
        } elseif ($role === 'viewer') {
            $stage = 'not_due';
        } else {
            $stage = $mine === null ? 'can_confirm' : 'waiting';
        }
    }

    return ['stage' => $stage, 'role' => $role, 'other_confirmed' => $theirs !== null];
}

function get_rental_result(int $rentalId): ?array
{
    return fetch_one(
        "SELECT r.id, r.motorcycle_id, r.renter_id, r.owner_id, r.customer_name, r.rental_date, r.return_date, r.total_price, r.status, r.payment_method, r.renter_returned_at, r.owner_received_at,
            m.brand, m.model, m.location, m.daily_rate,
            owner.name AS owner_name, renter.name AS renter_name
         FROM rentals r
         JOIN motorcycles m ON m.id = r.motorcycle_id
         LEFT JOIN users owner ON owner.id = r.owner_id
         LEFT JOIN users renter ON renter.id = r.renter_id
         WHERE r.id = ?",
        [$rentalId]
    );
}

/** A rental is visible only to its renter, its owner, and admins. */
function can_view_rental(array $rental, array $user): bool
{
    return $user['role'] === 'ADMIN'
        || (int) $user['id'] === (int) $rental['renter_id']
        || (int) $user['id'] === (int) $rental['owner_id'];
}

function load_renter_rentals(int $renterId): array
{
    return fetch_all(
        'SELECT r.id, r.customer_name, r.rental_date, r.return_date, r.total_price, r.status,
                r.renter_id, r.owner_id, r.renter_returned_at, r.owner_received_at,
                m.id AS motorcycle_id, m.brand, m.model, m.location, m.image_path, owner.name AS owner_name
         FROM rentals r
         JOIN motorcycles m ON m.id = r.motorcycle_id
         LEFT JOIN users owner ON owner.id = r.owner_id
         WHERE r.renter_id = ?
         ORDER BY r.id DESC',
        [$renterId]
    );
}

// ------------------------------------------------------------------ subscribers
// One concern each. They run inside the publisher's transaction.

subscribe('wallet:topped_up', function (array $e): void {
    lock_users($e['user_id']);
    post_ledger($e['user_id'], 'TOPUP', $e['amount'], null, 'Wallet top-up');
});

// Payment: the booking only stands if the renter can pay for it.
subscribe('rental:confirmed', function (array $e): void {
    $balance = (float) fetch_value('SELECT wallet_balance FROM users WHERE id = ?', [$e['renter_id']], 0);
    if ($balance + 0.001 < (float) $e['amount']) {
        throw new InvalidArgumentException(
            'Insufficient wallet balance. Top up at least ₱' . number_format((float) $e['amount'] - $balance, 2) . ' to complete this booking.'
        );
    }

    post_ledger($e['renter_id'], 'BOOKING_PAYMENT', money('-' . $e['amount']), $e['rental_id'], 'Booking payment');
    post_ledger($e['owner_id'], 'BOOKING_EARNING', $e['amount'], $e['rental_id'], 'Booking earning');
});

// Refund: owner's earning is reversed (their balance may dip below zero if they already spent it).
subscribe('rental:cancelled', function (array $e): void {
    post_ledger($e['renter_id'], 'REFUND', $e['amount'], $e['rental_id'], 'Refund: booking cancelled');
    post_ledger($e['owner_id'], 'REFUND', money('-' . $e['amount']), $e['rental_id'], 'Refund issued: booking cancelled');
});

// Audit trail: every event that commits is recorded.
subscribe('*', function (array $e, string $name): void {
    query(
        'INSERT INTO event_log (name, user_id, payload) VALUES (?, ?, ?)',
        [$name, current_user_id(), json_encode($e)]
    );
});

require_once __DIR__ . '/topbar.php';
require_once __DIR__ . '/chat_box.php';
require_once __DIR__ . '/return_box.php';
require_once __DIR__ . '/admin_nav.php';
