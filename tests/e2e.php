<?php
// End-to-end tests: real HTTP requests against a running copy of the app, checked against the database.
//
//   RAM_DB_PORT=3307 RAM_DB_NAME=rentamoto_test php -S 127.0.0.1:8099 -t <folder containing RentAMoto/>   (server)
//   RAM_DB_PORT=3307 RAM_DB_NAME=rentamoto_test php tests/e2e.php http://127.0.0.1:8099/RentAMoto           (tests)
//
// It DROPS and rebuilds the database named by RAM_DB_NAME (default rentamoto_test) — never point it at `rentamoto`.

if (PHP_SAPI !== 'cli') {
    exit('Run from the command line.');
}

date_default_timezone_set('Asia/Manila');

$root = dirname(__DIR__);
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8099/RentAMoto', '/');
$dbHost = getenv('RAM_DB_HOST') ?: '127.0.0.1';
$dbPort = (int) (getenv('RAM_DB_PORT') ?: 3306);
$dbName = getenv('RAM_DB_NAME') ?: 'rentamoto_test';
$dbUser = getenv('RAM_DB_USER') ?: 'root';
$dbPass = getenv('RAM_DB_PASS') ?: '';

if ($dbName === 'rentamoto') {
    exit("Refusing to run: this would wipe the real `rentamoto` database. Set RAM_DB_NAME=rentamoto_test.\n");
}

// ---------------------------------------------------------------- tiny test kit

$passed = 0;
$failed = [];

function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  \e[32m✓\e[0m $name\n";
    } else {
        $failed[] = $name . ($detail !== '' ? " — $detail" : '');
        echo "  \e[31m✗ $name\e[0m" . ($detail !== '' ? " — $detail" : '') . "\n";
    }
}

function section(string $title): void
{
    echo "\n\e[1m$title\e[0m\n";
}

function same($actual, $expected): string
{
    return 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true);
}

final class Client
{
    public string $jar;
    public ?string $token = null;
    public int $loginStatus = 0;

    public function __construct(public string $base)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'ram');
    }

    public function handle(string $method, string $path, array $fields = [], bool $ajax = false)
    {
        $ch = curl_init($this->base . $path);
        $opts = [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 60,
        ];
        if ($ajax) {
            $opts[CURLOPT_HTTPHEADER] = ['X-Requested-With: XMLHttpRequest'];
        }
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $hasFile = (bool) array_filter($fields, fn($v) => $v instanceof CURLFile);
            $opts[CURLOPT_POSTFIELDS] = $hasFile ? $fields : http_build_query($fields);
        }
        curl_setopt_array($ch, $opts);

        return $ch;
    }

    public static function result($ch): array
    {
        $raw = (string) curl_multi_getcontent($ch) ?: (string) '';
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $size = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);

        return self::parse($raw, $status, $size, (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
    }

    private static function parse(string $raw, int $status, int $headerSize, string $type): array
    {
        $headers = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);
        preg_match('/^Location:\s*(\S+)/mi', $headers, $m);

        return [
            'status' => $status, 'body' => $body, 'type' => $type, 'location' => $m[1] ?? null,
            'json' => json_decode($body, true),
        ];
    }

    public function request(string $method, string $path, array $fields = [], bool $ajax = false): array
    {
        $ch = $this->handle($method, $path, $fields, $ajax);
        $raw = (string) curl_exec($ch);
        $out = self::parse($raw, (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE), (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));

        return $out;
    }

    public function get(string $path, bool $ajax = false): array
    {
        return $this->request('GET', $path, [], $ajax);
    }

    /** Fetches a page to read this session's CSRF token (it stays the same for the whole session). */
    public function token(bool $fresh = false): string
    {
        if ($this->token === null || $fresh) {
            $page = $this->get('/login.php');
            if (!preg_match('/name="csrf_token" value="([^"]+)"/', $page['body'], $m)) {
                $page = $this->get('/index.php'); // logged in: login.php redirects, so use a page with a form
                $page = $this->get('/wallet.php');
                if (!preg_match('/name="csrf_token" value="([^"]+)"/', $page['body'], $m)) {
                    $page = $this->get('/admin/motorcycles.php'); // admins have no wallet; this page carries their forms
                    preg_match('/name="csrf_token" value="([^"]+)"/', $page['body'], $m);
                }
            }
            $this->token = $m[1] ?? '';
        }

        return $this->token;
    }

    public function post(string $path, array $fields = [], bool $ajax = false, bool $csrf = true): array
    {
        if ($csrf) {
            $fields += ['csrf_token' => $this->token()];
        }

        return $this->request('POST', $path, $fields, $ajax);
    }

    /** Follows a redirect response and returns the page it lands on. */
    public function follow(array $response): array
    {
        $location = $response['location'] ?? '';
        $path = preg_replace('#^https?://[^/]+#', '', $location);
        $path = preg_replace('#^' . preg_quote(parse_url($this->base, PHP_URL_PATH) ?? '', '#') . '#', '', $path);

        return $this->get($path === '' ? '/index.php' : $path);
    }

    /** Text of the flash/alert messages on a page. */
    public static function alerts(string $html): string
    {
        preg_match_all('#<div class="alert alert-(?:error|success)"[^>]*>(.*?)</div>#s', $html, $m);

        return html_entity_decode(trim(preg_replace('/\s+/', ' ', implode(' | ', $m[1]))), ENT_QUOTES);
    }
}

function parallel(array $jobs): array
{
    // $jobs: [[Client, method, path, fields, ajax], ...] run at the same instant.
    $multi = curl_multi_init();
    $handles = [];
    foreach ($jobs as $i => [$client, $method, $path, $fields, $ajax]) {
        $handles[$i] = $client->handle($method, $path, $fields, $ajax);
        curl_multi_add_handle($multi, $handles[$i]);
    }
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.1);
    } while ($running > 0);

    $results = [];
    foreach ($handles as $i => $ch) {
        $results[$i] = Client::result($ch);
        curl_multi_remove_handle($multi, $ch);
    }
    curl_multi_close($multi);

    return $results;
}

// ---------------------------------------------------------------- database access

$serverPdo = new PDO("mysql:host=$dbHost;port=$dbPort;charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

function rebuild_database(PDO $server, string $name, string $root): PDO
{
    $schema = preg_replace('/\brentamoto\b/', $name, (string) file_get_contents($root . '/schema.sql'));
    $server->exec($schema);
    global $dbHost, $dbPort, $dbUser, $dbPass;

    return new PDO("mysql:host=$dbHost;port=$dbPort;dbname=$name;charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

function val(string $sql, array $params = [])
{
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
}

function rows(string $sql, array $params = []): array
{
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function balance(string $email): string
{
    return number_format((float) val('SELECT wallet_balance FROM users WHERE email = ?', [$email]), 2, '.', '');
}

function bike_id(string $brand, string $model): int
{
    return (int) val('SELECT id FROM motorcycles WHERE brand = ? AND model = ?', [$brand, $model]);
}

function bike_status(int $id): ?string
{
    $s = val('SELECT status FROM motorcycles WHERE id = ?', [$id]);

    return $s === false ? null : $s;
}

function user_id(string $email): int
{
    return (int) val('SELECT id FROM users WHERE email = ?', [$email]);
}

function day(int $offset): string
{
    return date('Y-m-d', strtotime("$offset day"));
}

function listed_on_home(Client $c): array
{
    preg_match_all('#<h3>([^<]+)</h3>#', $c->get('/index.php')['body'], $m);

    return array_map(fn($t) => html_entity_decode($t, ENT_QUOTES), $m[1]);
}

function login(string $email, string $password): Client
{
    global $base;
    $c = new Client($base);
    $r = $c->post('/login.php', ['email' => $email, 'password' => $password]);
    $c->token(true);
    $c->loginStatus = $r['status'];

    return $c;
}

function book(Client $c, int $bike, string $from, string $to, array $over = []): array
{
    return $c->post("/rental.php?id=$bike", $over + [
        'motorcycle_id' => $bike, 'customer_name' => 'Test Renter', 'rental_date' => $from, 'return_date' => $to, 'total_price' => '0.00',
    ], true);
}

// ================================================================= setup

section('Setup — rebuild test database, seed demo data');
$pdo = rebuild_database($serverPdo, $dbName, $root);
$envPrefix = sprintf('RAM_DB_HOST=%s RAM_DB_PORT=%d RAM_DB_NAME=%s RAM_DB_USER=%s RAM_DB_PASS=%s', escapeshellarg($dbHost), $dbPort, escapeshellarg($dbName), escapeshellarg($dbUser), escapeshellarg($dbPass));
shell_exec("$envPrefix " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/seed.php') . ' 2>&1');

check('seed created 5 users', (int) val('SELECT COUNT(*) FROM users') === 5);
check('seed created 9 motorcycles', (int) val('SELECT COUNT(*) FROM motorcycles') === 9);
check('every seeded motorcycle has a .jpg photo', (int) val("SELECT COUNT(*) FROM motorcycles WHERE image_path LIKE 'uploads/motorcycles/%.jpg'") === 9);

shell_exec("$envPrefix " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/seed.php') . ' 2>&1');
check('re-running the seed adds nothing (idempotent)', (int) val('SELECT COUNT(*) FROM motorcycles') === 9 && (int) val('SELECT COUNT(*) FROM users') === 5);

$anon = new Client($base);

// ================================================================= public pages & photos

section('Public marketplace and real photos');
$home = $anon->get('/index.php');
check('home page loads', $home['status'] === 200, "status {$home['status']}");
check('home lists all 9 motorcycles', count(listed_on_home($anon)) === 9, same(count(listed_on_home($anon)), 9));

foreach (rows('SELECT brand, model, image_path FROM motorcycles ORDER BY id') as $bike) {
    $img = $anon->get('/' . $bike['image_path']);
    $info = @getimagesizefromstring($img['body']);
    check(
        "photo served as a real JPEG: {$bike['brand']} {$bike['model']}",
        $img['status'] === 200 && str_starts_with($img['type'], 'image/jpeg') && $info !== false && $info[0] >= 500 && strlen($img['body']) > 50000,
        "status {$img['status']}, type {$img['type']}, bytes " . strlen($img['body'])
    );
}
check('placeholder .png drawings are gone', count(glob($root . '/uploads/motorcycles/*.png')) === 0 && count(glob($root . '/assets/demo/*.png')) === 0);

// ================================================================= access control

section('Access control');
foreach (['/rental.php?id=1', '/wallet.php', '/my_rentals.php', '/owner/dashboard.php', '/rental_result.php?id=1', '/chat.php', '/admin/motorcycles.php'] as $path) {
    $r = $anon->get($path);
    check("anonymous is sent to log in: $path", $r['status'] === 302 && str_contains((string) $r['location'], 'login.php'), "status {$r['status']} → {$r['location']}");
}

$renter1 = login('renter@rentamoto.com', 'Password123!');
check('renter can log in', $renter1->loginStatus === 302);
check('renter blocked from admin page (403)', $renter1->get('/admin/motorcycles.php')['status'] === 403);
$r = $renter1->get('/owner/dashboard.php');
check('renter without owner role cannot open owner dashboard', $r['status'] === 302 && str_contains((string) $r['location'], 'index.php'));

$bad = $anon->post('/login.php', ['email' => 'renter@rentamoto.com', 'password' => 'wrong']);
check('wrong password rejected', str_contains($bad['body'], 'Invalid email or password'));
check('login without CSRF token is refused (403)', $anon->post('/login.php', ['email' => 'renter@rentamoto.com', 'password' => 'Password123!'], false, false)['status'] === 403);
check('wallet top-up without CSRF token is refused (403)', $renter1->post('/wallet.php', ['amount' => 500], false, false)['status'] === 403);
check('booking without CSRF token is refused (403)', $renter1->post('/rental.php?id=' . bike_id('Honda', 'Click 160'), ['customer_name' => 'x', 'rental_date' => day(2), 'return_date' => day(4)], true, false)['status'] === 403);

// inactive accounts
$pdo->exec("INSERT INTO users (name, email, password, role, status) VALUES ('Dormant', 'dormant@example.test', '" . password_hash('Password123!', PASSWORD_DEFAULT) . "', 'RENTER', 'INACTIVE')");
$dormant = login('dormant@example.test', 'Password123!');
check('INACTIVE account cannot log in', $dormant->loginStatus === 200 && !str_contains($dormant->get('/wallet.php')['body'], 'Balance Wallet'));
$pdo->exec("UPDATE users SET status = 'ACTIVE' WHERE email = 'dormant@example.test'");
$dormant = login('dormant@example.test', 'Password123!');
check('...but can once re-activated', $dormant->get('/wallet.php')['status'] === 200);
$pdo->exec("UPDATE users SET status = 'INACTIVE' WHERE email = 'dormant@example.test'");
$r = $dormant->get('/wallet.php');
check('deactivating an account kicks out its live session', $r['status'] === 302 && str_contains((string) $r['location'], 'login.php'));

// registration
section('Registration');
$reg = new Client($base);
$r = $reg->post('/register.php', ['name' => 'Zed Renter', 'email' => 'zed@example.test', 'phone' => '09171234567', 'password' => 'Str0ng!Pass1', 'confirm_password' => 'Str0ng!Pass1']);
check('valid registration signs the user in', $r['status'] === 302 && (int) val("SELECT COUNT(*) FROM users WHERE email = 'zed@example.test'") === 1);
check('registered user starts as RENTER with ₱0.00', val("SELECT role FROM users WHERE email = 'zed@example.test'") === 'RENTER' && balance('zed@example.test') === '0.00');
$dup = (new Client($base))->post('/register.php', ['name' => 'Zed Two', 'email' => 'zed@example.test', 'phone' => '', 'password' => 'Str0ng!Pass1', 'confirm_password' => 'Str0ng!Pass1']);
check('duplicate email rejected', str_contains($dup['body'], 'already exists'));
$weak = (new Client($base))->post('/register.php', ['name' => 'Weak', 'email' => 'weak@example.test', 'phone' => '', 'password' => 'abc', 'confirm_password' => 'abc']);
check('weak password rejected', (int) val("SELECT COUNT(*) FROM users WHERE email = 'weak@example.test'") === 0);
$mismatch = (new Client($base))->post('/register.php', ['name' => 'Mismatch', 'email' => 'mm@example.test', 'phone' => '', 'password' => 'Str0ng!Pass1', 'confirm_password' => 'different']);
check('mismatched confirmation rejected', (int) val("SELECT COUNT(*) FROM users WHERE email = 'mm@example.test'") === 0);
$noRole = (new Client($base))->post('/register.php', ['name' => 'Sneaky', 'email' => 'sneaky@example.test', 'phone' => '', 'role' => 'ADMIN', 'password' => 'Str0ng!Pass1', 'confirm_password' => 'Str0ng!Pass1']);
check('registering cannot pick the ADMIN role', val("SELECT role FROM users WHERE email = 'sneaky@example.test'") === 'RENTER');
$zed = login('zed@example.test', 'Str0ng!Pass1');

// ================================================================= wallet

section('Wallet');
$before = balance('renter@rentamoto.com');
$r = $renter1->post('/wallet.php', ['amount' => 5000]);
check('top-up ₱5,000 credits exactly ₱5,000', balance('renter@rentamoto.com') === number_format((float) $before + 5000, 2, '.', ''), balance('renter@rentamoto.com'));
check('top-up writes one TOPUP ledger row', (int) val("SELECT COUNT(*) FROM wallet_transactions t JOIN users u ON u.id = t.user_id WHERE u.email = 'renter@rentamoto.com' AND t.type = 'TOPUP' AND t.amount = 5000") === 1);
foreach ([['50', 'below minimum'], ['99.99', 'just below minimum'], ['50001', 'above maximum'], ['-500', 'negative'], ['0', 'zero'], ['abc', 'not a number'], ['', 'empty'], ['1e9', 'scientific notation']] as [$amount, $why]) {
    $b = balance('renter@rentamoto.com');
    $renter1->post('/wallet.php', ['amount' => $amount]);
    check("top-up rejected ($why)", balance('renter@rentamoto.com') === $b, balance('renter@rentamoto.com') . " vs $b");
}

// ================================================================= booking

section('Booking rules');
$click160 = bike_id('Honda', 'Click 160');   // owner@rentamoto.com, ₱650/day
$ownerA = login('owner@rentamoto.com', 'Password123!');

$r = book($zed, $click160, day(2), day(4));
check('renter with ₱0 cannot book (insufficient wallet)', ($r['json']['success'] ?? true) === false && str_contains($r['json']['message'] ?? '', 'Insufficient wallet balance'), json_encode($r['json']));
check('...nothing saved, bike still ACTIVE, balance untouched', (int) val('SELECT COUNT(*) FROM rentals') === 0 && bike_status($click160) === 'ACTIVE' && balance('zed@example.test') === '0.00');

$r = book($ownerA, $click160, day(2), day(4));
check('owner cannot rent their own motorcycle', ($r['json']['success'] ?? true) === false && str_contains($r['json']['message'] ?? '', 'your own') && (int) val('SELECT COUNT(*) FROM rentals') === 0, json_encode($r['json']));

$badDates = [
    'pickup in the past' => [day(-2), day(1)],
    'return before pickup' => [day(5), day(3)],
    'same-day return' => [day(3), day(3)],
    'garbage dates' => ['not-a-date', 'also-not'],
    'impossible date (Feb 30)' => ['2027-02-30', '2027-03-02'],
    'wrong format' => [date('d/m/Y', strtotime('+2 day')), date('d/m/Y', strtotime('+4 day'))],
    'over the 30-day limit' => [day(2), day(40)],
    'empty dates' => ['', ''],
];
foreach ($badDates as $why => [$from, $to]) {
    $r = book($renter1, $click160, $from, $to);
    check("booking rejected ($why)", ($r['json']['success'] ?? true) === false && $r['status'] !== 500, "status {$r['status']} " . substr($r['body'], 0, 120));
}
$r = book($renter1, $click160, day(2), day(4), ['customer_name' => '']);
check('booking rejected (empty name)', ($r['json']['success'] ?? true) === false);
$r = book($renter1, $click160, day(2), day(4), ['customer_name' => str_repeat('A', 101)]);
check('booking rejected (101-character name)', ($r['json']['success'] ?? true) === false && $r['status'] !== 500, "status {$r['status']}");
$r = book($renter1, 999999, day(2), day(4));
check('booking rejected (motorcycle does not exist)', ($r['json']['success'] ?? true) === false || $r['status'] === 302);
check('none of the rejected attempts saved a rental or moved money', (int) val('SELECT COUNT(*) FROM rentals') === 0 && balance('renter@rentamoto.com') === '5000.00' && balance('owner@rentamoto.com') === '0.00');
check('rejected attempts left no events behind (rolled back)', (int) val("SELECT COUNT(*) FROM event_log WHERE name = 'rental:confirmed'") === 0);

section('Successful booking');
$r = book($renter1, $click160, day(3), day(6), ['total_price' => '1.00']); // client lies about the price: 3 days × ₱650
check('booking succeeds', ($r['json']['success'] ?? false) === true, json_encode($r['json']));
$rental = rows('SELECT * FROM rentals ORDER BY id DESC LIMIT 1')[0] ?? [];
$rid1 = (int) ($rental['id'] ?? 0);
check('server charges the real price (₱1,950), ignoring the client\'s ₱1.00', ($rental['total_price'] ?? '') === '1950.00', $rental['total_price'] ?? 'none');
check('rental is CONFIRMED for the right renter and owner', ($rental['status'] ?? '') === 'CONFIRMED' && (int) $rental['renter_id'] === user_id('renter@rentamoto.com') && (int) $rental['owner_id'] === user_id('owner@rentamoto.com'));
check('renter paid ₱1,950 exactly', balance('renter@rentamoto.com') === '3050.00', balance('renter@rentamoto.com'));
check('owner earned ₱1,950 exactly', balance('owner@rentamoto.com') === '1950.00', balance('owner@rentamoto.com'));
check('two ledger rows written for the booking', (int) val("SELECT COUNT(*) FROM wallet_transactions WHERE rental_id = ? AND type IN ('BOOKING_PAYMENT','BOOKING_EARNING')", [$rid1]) === 2);
check('a booking blocks only its dates: the motorcycle stays ACTIVE and listed', bike_status($click160) === 'ACTIVE' && in_array('Honda Click 160', listed_on_home($anon), true));
check('rental:confirmed event was logged exactly once', (int) val("SELECT COUNT(*) FROM event_log WHERE name = 'rental:confirmed'") === 1);

$r = book($zed, $click160, day(3), day(6));
check('a second renter cannot book the same dates', ($r['json']['success'] ?? true) === false && str_contains($r['json']['message'] ?? '', 'already booked'), json_encode($r['json']));
$r = book($zed, $click160, day(5), day(8));
check('...nor dates that overlap the end of the booking', ($r['json']['success'] ?? true) === false && str_contains($r['json']['message'] ?? '', 'already booked'));
$r = book($zed, $click160, day(1), day(4));
check('...nor dates that overlap the start of it', ($r['json']['success'] ?? true) === false && str_contains($r['json']['message'] ?? '', 'already booked'));
$r = book($zed, $click160, day(4), day(5));
check('...nor dates inside it', ($r['json']['success'] ?? true) === false && str_contains($r['json']['message'] ?? '', 'already booked'));
check('refused overlaps charged nothing and saved nothing', balance('zed@example.test') === '0.00' && (int) val('SELECT COUNT(*) FROM rentals') === 1);
$page = $zed->get("/rental.php?id=$click160");
check('the booking page of a booked motorcycle still opens', $page['status'] === 200);
check('...and lists the dates that are taken', str_contains($page['body'], 'Already booked') && str_contains($page['body'], date('M j', strtotime(day(3)))) && str_contains($page['body'], 'data-booked='));

section('Who can see a rental (object-level access)');
$ownerB = login('juan@rentamoto.com', 'Password123!');
$admin = login('admin@rentamoto.com', 'admin123');
$pickup = (string) val('SELECT rental_date FROM rentals WHERE id = ?', [$rid1]);
$ownerDash = $ownerA->get('/owner/dashboard.php')['body'];
$adminList = $admin->get('/admin/motorcycles.php')['body'];
if ($pickup > date('Y-m-d')) {
    check('a bike booked for a future pickup shows "Booked · <date>", not "Rented out", and says it is still open', str_contains($ownerDash, 'Booked · ') && !str_contains($ownerDash, 'Rented out') && str_contains($ownerDash, 'still open for other dates') && str_contains($adminList, 'Booked · '));
} else {
    check('a bike whose rental has started shows "Rented out" with its return date', str_contains($ownerDash, 'Out until') && str_contains($adminList, 'Rented out'));
}
check('renter sees own rental', $renter1->get("/rental_result.php?id=$rid1")['status'] === 200);
check('owner sees the rental on their bike', $ownerA->get("/rental_result.php?id=$rid1")['status'] === 200);
check('admin sees any rental', $admin->get("/rental_result.php?id=$rid1")['status'] === 200);
$r = $zed->get("/rental_result.php?id=$rid1");
check('a stranger cannot read someone else\'s rental', $r['status'] === 302 && !str_contains($r['body'], 'Test Renter'), "status {$r['status']}");
$r = $ownerB->get("/rental_result.php?id=$rid1");
check('another owner cannot read it either', $r['status'] === 302 && !str_contains($r['body'], 'Test Renter'));
check('owner dashboard lists the rental', str_contains($ownerA->get('/account.php')['body'] . $ownerA->post('/account.php', ['action' => 'switch_view', 'view' => 'owner'])['body'] . $ownerA->get('/owner/dashboard.php')['body'], 'Test Renter'));

// ================================================================= cancellation

section('Cancellation and refunds');
$r = $zed->post('/my_rentals.php', ['action' => 'cancel', 'rental_id' => $rid1]);
check('a stranger cannot cancel someone else\'s booking', str_contains(Client::alerts($zed->follow($r)['body']), 'only cancel your own') && val('SELECT status FROM rentals WHERE id = ?', [$rid1]) === 'CONFIRMED');
$r = $ownerA->post('/my_rentals.php', ['action' => 'cancel', 'rental_id' => $rid1]);
check('the owner cannot cancel the renter\'s booking either', val('SELECT status FROM rentals WHERE id = ?', [$rid1]) === 'CONFIRMED');
check('my_rentals page offers a Cancel button for a future booking', str_contains($renter1->get('/my_rentals.php')['body'], 'rental:cancel-requested'));

$r = $renter1->post('/my_rentals.php', ['action' => 'cancel', 'rental_id' => $rid1]);
check('renter cancels a future booking', val('SELECT status FROM rentals WHERE id = ?', [$rid1]) === 'CANCELLED', Client::alerts($renter1->follow($r)['body']));
check('refund returns the renter to exactly ₱5,000.00', balance('renter@rentamoto.com') === '5000.00', balance('renter@rentamoto.com'));
check('refund takes the earning back from the owner (₱0.00)', balance('owner@rentamoto.com') === '0.00', balance('owner@rentamoto.com'));
check('two REFUND ledger rows (+1950 / −1950)', (int) val("SELECT COUNT(*) FROM wallet_transactions WHERE rental_id = ? AND type = 'REFUND'", [$rid1]) === 2 && (float) val("SELECT SUM(amount) FROM wallet_transactions WHERE rental_id = ? AND type = 'REFUND'", [$rid1]) === 0.0);
check('cancelling frees the dates: the booking page no longer lists them', !str_contains($zed->get("/rental.php?id=$click160")['body'], 'Already booked') && bike_status($click160) === 'ACTIVE');

$renter1->post('/my_rentals.php', ['action' => 'cancel', 'rental_id' => $rid1]);
check('cancelling twice does not refund twice', balance('renter@rentamoto.com') === '5000.00' && balance('owner@rentamoto.com') === '0.00');

$r = book($renter1, $click160, day(0), day(2)); // pickup today: too late to cancel
$rid2 = (int) val('SELECT MAX(id) FROM rentals');
check('booking with pickup today succeeds', ($r['json']['success'] ?? false) === true, json_encode($r['json']));
$r = $renter1->post('/my_rentals.php', ['action' => 'cancel', 'rental_id' => $rid2]);
check('a booking cannot be cancelled once pickup day has arrived', val('SELECT status FROM rentals WHERE id = ?', [$rid2]) === 'CONFIRMED' && str_contains(Client::alerts($renter1->follow($r)['body']), 'Too late'));
check('my_rentals hides the Cancel button on a same-day pickup', !preg_match('#name="rental_id" value="' . $rid2 . '"#', $renter1->get('/my_rentals.php')['body']));
$r = $renter1->post('/my_rentals.php', ['action' => 'cancel', 'rental_id' => 987654]);
check('cancelling a rental that does not exist is handled', $r['status'] === 302 && str_contains(Client::alerts($renter1->follow($r)['body']), 'not found'));

// ================================================================= returning

section('Returning: both people confirm, on or after the return date');
$ownerB->post('/account.php', ['action' => 'switch_view', 'view' => 'owner']);
$msg = fn(Client $c, string $page, int $id) => Client::alerts($c->follow($c->post($page, ['action' => 'return', 'rental_id' => $id]))['body']);
$status = fn(int $id) => val('SELECT status FROM rentals WHERE id = ?', [$id]);
$stamp = fn(int $id, string $col) => val("SELECT $col FROM rentals WHERE id = ?", [$id]);

// rid2 is due back day(2): confirming is too early for both sides
check('the renter cannot confirm a return before the return date', str_contains($msg($renter1, '/my_rentals.php', $rid2), 'due back') && $stamp($rid2, 'renter_returned_at') === null);
check('the owner cannot confirm before the return date either', str_contains($msg($ownerA, '/owner/dashboard.php', $rid2), 'due back') && $stamp($rid2, 'owner_received_at') === null);
check('no confirm button is offered before the return date', !str_contains($ownerA->get('/owner/dashboard.php')['body'], 'rental:return-requested') && !str_contains($renter1->get('/my_rentals.php')['body'], 'rental:return-requested'));
check('...and the rental stays CONFIRMED', $status($rid2) === 'CONFIRMED');

// simulate time passing: the rental started two days ago and is due back today
$pdo->exec("UPDATE rentals SET rental_date = '" . day(-2) . "', return_date = '" . day(0) . "' WHERE id = $rid2");
check('once due, both people are offered a confirm button', str_contains($ownerA->get('/owner/dashboard.php')['body'], 'Got it back') && str_contains($renter1->get('/my_rentals.php')['body'], 'I returned it'));
check('a stranger cannot confirm someone else\'s return', str_contains($msg($zed, '/my_rentals.php', $rid2), 'Only the renter or the owner') && $status($rid2) === 'CONFIRMED');
check('another owner cannot confirm it either', str_contains($msg($ownerB, '/owner/dashboard.php', $rid2), 'Only the renter or the owner') && $status($rid2) === 'CONFIRMED');

$r = $ownerA->post('/owner/dashboard.php', ['action' => 'return', 'rental_id' => $rid2]);
check('owner confirms receiving it: saved, but the rental is NOT complete yet', $stamp($rid2, 'owner_received_at') !== null && $stamp($rid2, 'renter_returned_at') === null && $status($rid2) === 'CONFIRMED', Client::alerts($ownerA->follow($r)['body']));
check('the owner is told it is waiting for the renter', str_contains(Client::alerts($ownerA->follow($r)['body']), 'Waiting for the renter') || str_contains($ownerA->get('/owner/dashboard.php')['body'], 'Waiting for the renter'));
check('the owner cannot confirm twice', str_contains($msg($ownerA, '/owner/dashboard.php', $rid2), 'already confirmed') && $status($rid2) === 'CONFIRMED');
check('a rental page shows who has confirmed', str_contains($ownerA->get("/rental_result.php?id=$rid2")['body'], 'got it back'));
check('the renter\'s page shows the owner already confirmed (button still offered)', str_contains($renter1->get('/my_rentals.php')['body'], 'I returned it'));
$r = $renter1->post('/my_rentals.php', ['action' => 'return', 'rental_id' => $rid2]);
check('renter confirms too → now COMPLETED', $status($rid2) === 'COMPLETED' && $stamp($rid2, 'renter_returned_at') !== null, Client::alerts($renter1->follow($r)['body']));
check('motorcycle is still ACTIVE and listed', bike_status($click160) === 'ACTIVE' && in_array('Honda Click 160', listed_on_home($anon), true));
check('returning does not move money (owner keeps the earning)', balance('owner@rentamoto.com') === '1300.00' && balance('renter@rentamoto.com') === '3700.00', balance('owner@rentamoto.com') . ' / ' . balance('renter@rentamoto.com'));
check('a completed rental cannot be confirmed again', str_contains($msg($renter1, '/my_rentals.php', $rid2), 'open booking') && $status($rid2) === 'COMPLETED');
$r = $renter1->post("/my_rentals.php", ['action' => 'cancel', 'rental_id' => $rid2]);
check('a completed rental cannot be cancelled afterwards', balance('renter@rentamoto.com') === '3700.00');
check('exactly one return-confirmed event per confirmation, one completed event', (int) val("SELECT COUNT(*) FROM event_log WHERE name = 'rental:return-confirmed' AND JSON_EXTRACT(payload, '$.rental_id') = $rid2") === 2 && (int) val("SELECT COUNT(*) FROM event_log WHERE name = 'rental:completed' AND JSON_EXTRACT(payload, '$.rental_id') = $rid2") === 1);

// the other order: renter first, then owner, using the buttons on the rental page itself
book($renter1, $click160, day(3), day(5));
$ridX = (int) val('SELECT MAX(id) FROM rentals');
$pdo->exec("UPDATE rentals SET rental_date = '" . day(-3) . "', return_date = '" . day(-1) . "' WHERE id = $ridX"); // overdue by a day
check('an overdue bike is flagged to the owner', str_contains($ownerA->get('/owner/dashboard.php')['body'], 'waiting for return confirmation'));
$renter1->post("/rental_result.php?id=$ridX", ['action' => 'return', 'rental_id' => $ridX]);
check('renter confirms first, from the rental page: still CONFIRMED', $status($ridX) === 'CONFIRMED' && $stamp($ridX, 'renter_returned_at') !== null && $stamp($ridX, 'owner_received_at') === null);
check('the owner then sees the renter already said it was returned', str_contains($ownerA->get("/rental_result.php?id=$ridX")['body'], 'returned it'));
$ownerA->post("/rental_result.php?id=$ridX", ['action' => 'return', 'rental_id' => $ridX]);
check('owner confirms second: COMPLETED', $status($ridX) === 'COMPLETED');
check('an admin can see the return status but has no confirm button', !str_contains($admin->get("/rental_result.php?id=$ridX")['body'], 'name="action" value="return"'));

$beforeRid3 = balance('renter@rentamoto.com');
book($renter1, $click160, day(5), day(7));
$rid3 = (int) val('SELECT MAX(id) FROM rentals');
check('a future rental cannot be confirmed as returned', str_contains($msg($ownerA, '/owner/dashboard.php', $rid3), 'due back') && $status($rid3) === 'CONFIRMED');
$renter1->post('/my_rentals.php', ['action' => 'cancel', 'rental_id' => $rid3]);
check('...and the booking can still be cancelled with a full refund', $status($rid3) === 'CANCELLED' && balance('renter@rentamoto.com') === $beforeRid3);

// ================================================================= pause / resume

section('Pausing and resuming a listing');
$ninja = bike_id('Kawasaki', 'Ninja 400');
$ownerA->post('/owner/dashboard.php', ['action' => 'pause', 'motorcycle_id' => $ninja]);
check('owner pauses a listing → INACTIVE and hidden', bike_status($ninja) === 'INACTIVE' && !in_array('Kawasaki Ninja 400', listed_on_home($anon), true));
$r = book($renter1, $ninja, day(2), day(3));
check('a paused motorcycle cannot be booked', ($r['json']['success'] ?? true) === false || $r['status'] === 302);
$ownerB->post('/owner/dashboard.php', ['action' => 'resume', 'motorcycle_id' => $ninja]);
check('another owner cannot resume someone else\'s listing', bike_status($ninja) === 'INACTIVE');
$ownerA->post('/owner/dashboard.php', ['action' => 'resume', 'motorcycle_id' => $ninja]);
check('owner resumes → ACTIVE and listed', bike_status($ninja) === 'ACTIVE' && in_array('Kawasaki Ninja 400', listed_on_home($anon), true));
book($renter1, $ninja, day(4), day(5));
$ridN = (int) val('SELECT MAX(id) FROM rentals');
check('a booked motorcycle shows its pickup date on the owner dashboard', str_contains($ownerA->get('/owner/dashboard.php')['body'], 'Booked · ' . date('M j', strtotime(day(4)))));
$ownerA->post('/owner/dashboard.php', ['action' => 'pause', 'motorcycle_id' => $ninja]);
check('an owner can pause a motorcycle that has a booking; the booking stands', bike_status($ninja) === 'INACTIVE' && val('SELECT status FROM rentals WHERE id = ?', [$ridN]) === 'CONFIRMED');
$ownerA->post('/owner/dashboard.php', ['action' => 'resume', 'motorcycle_id' => $ninja]);
$renter1->post('/my_rentals.php', ['action' => 'cancel', 'rental_id' => $ridN]);
check('cancelling leaves the bike ACTIVE', bike_status($ninja) === 'ACTIVE');

// ================================================================= admin

section('Owner listings: uploads and validation');
$ownerA->post('/account.php', ['action' => 'switch_view', 'view' => 'owner']);
$jpg = $root . '/assets/demo/honda-tmx-155.jpg';
$add = fn(array $over = [], ?CURLFile $file = null) => $ownerA->post('/owner/dashboard.php', $over + array_filter([
    'action' => 'add', 'brand' => 'Honda', 'model' => 'XRM 125', 'location' => 'Cebu City', 'daily_rate' => '400', 'photo' => $file,
]));
// Test clean-up: removes a throwaway listing and its photo (admins cannot delete listings any more).
$remove = function (int $id) use ($pdo, $root): void {
    $img = (string) val('SELECT image_path FROM motorcycles WHERE id = ?', [$id]);
    $pdo->prepare('DELETE FROM motorcycles WHERE id = ?')->execute([$id]);
    if ($img !== '' && is_file("$root/$img")) {
        unlink("$root/$img");
    }
};

$before = (int) val('SELECT COUNT(*) FROM motorcycles');
$add([], new CURLFile($jpg, 'image/jpeg', 'bike.jpg'));
$xrm = bike_id('Honda', 'XRM 125');
$path = (string) val('SELECT image_path FROM motorcycles WHERE id = ?', [$xrm]);
check('an owner lists a motorcycle with a real photo, under their own name', (int) val('SELECT COUNT(*) FROM motorcycles') === $before + 1 && str_starts_with($path, 'uploads/motorcycles/') && is_file("$root/$path") && (int) val('SELECT owner_id FROM motorcycles WHERE id = ?', [$xrm]) === user_id('owner@rentamoto.com'), $path);
check('the uploaded photo is served as an image', str_starts_with($anon->get('/' . $path)['type'], 'image/jpeg'));

$uploadsBefore = count(glob($root . '/uploads/motorcycles/*'));
$php = tempnam(sys_get_temp_dir(), 'x'); file_put_contents($php, '<?php echo "pwned"; ?>');
$add(['model' => 'Shell 1'], new CURLFile($php, 'image/jpeg', 'shell.jpg'));
check('a PHP script renamed .jpg is rejected', bike_id('Honda', 'Shell 1') === 0 && count(glob($root . '/uploads/motorcycles/*')) === $uploadsBefore);
$add(['model' => 'Shell 2'], new CURLFile($php, 'image/jpeg', 'shell.php'));
check('a .php upload is rejected', bike_id('Honda', 'Shell 2') === 0 && count(glob($root . '/uploads/motorcycles/*')) === $uploadsBefore);
$gif = tempnam(sys_get_temp_dir(), 'g'); file_put_contents($gif, "GIF89a\x01\x00\x01\x00\x00\x00\x00;<?php echo 1; ?>");
$add(['model' => 'Gif'], new CURLFile($gif, 'image/gif', 'a.gif'));
check('an image type that is not allowed (GIF) is rejected', bike_id('Honda', 'Gif') === 0);
$big = tempnam(sys_get_temp_dir(), 'b'); file_put_contents($big, file_get_contents($jpg) . str_repeat("\0", 3 * 1024 * 1024 + 10));
$add(['model' => 'Big'], new CURLFile($big, 'image/jpeg', 'big.jpg'));
check('a photo over 3 MB is rejected', bike_id('Honda', 'Big') === 0 && count(glob($root . '/uploads/motorcycles/*')) === $uploadsBefore);
$poly = tempnam(sys_get_temp_dir(), 'p'); file_put_contents($poly, file_get_contents($jpg) . "\n<?php echo 'pwned-by-polyglot'; ?>");
$add(['model' => 'Poly'], new CURLFile($poly, 'image/jpeg', 'poly.jpg'));
$polyPath = (string) val("SELECT image_path FROM motorcycles WHERE model = 'Poly'");
if ($polyPath !== '') {
    $served = $anon->get('/' . $polyPath);
    check('a JPEG with PHP appended is stored as .jpg and served as an image — never executed', str_ends_with($polyPath, '.jpg') && str_starts_with($served['type'], 'image/jpeg'));
    $remove(bike_id('Honda', 'Poly'));
} else {
    check('a JPEG with PHP appended is rejected or stored inert', true);
}
$ht = (string) @file_get_contents($root . '/uploads/motorcycles/.htaccess');
check('uploads folder has an .htaccess that blocks script execution', stripos($ht, 'php') !== false, trim($ht));

$add(['model' => 'Free', 'daily_rate' => '0']);
$add(['model' => 'Negative', 'daily_rate' => '-5']);
$add(['model' => 'Huge', 'daily_rate' => '1000000']);
check('zero, negative and absurd daily rates are rejected', bike_id('Honda', 'Free') + bike_id('Honda', 'Negative') + bike_id('Honda', 'Huge') === 0);
$add(['model' => str_repeat('M', 61)]);
check('an over-long model name is rejected cleanly', (int) val('SELECT COUNT(*) FROM motorcycles WHERE LENGTH(model) > 60') === 0);

$add(['brand' => '<script>alert(1)</script>', 'model' => 'XSS']);
$homeHtml = $anon->get('/index.php')['body'];
check('markup in a brand name is escaped on the home page', !str_contains($homeHtml, '<script>alert(1)</script>') && str_contains($homeHtml, '&lt;script&gt;alert(1)&lt;/script&gt;'));
$remove((int) val("SELECT id FROM motorcycles WHERE model = 'XSS'"));

$ownerA->post('/owner/dashboard.php', ['action' => 'add', 'brand' => 'Yamaha', 'model' => 'Bad', 'location' => 'x', 'daily_rate' => '-1', 'photo' => new CURLFile($jpg, 'image/jpeg', 'a.jpg')]);
check('a rejected listing leaves no orphan photo behind', bike_id('Yamaha', 'Bad') === 0 && count(glob($root . '/uploads/motorcycles/*')) === count(rows("SELECT image_path FROM motorcycles WHERE image_path LIKE 'uploads/%'")));

// ================================================================= admin: oversight only

section('Admin: oversight only');
$adminId = user_id('admin@rentamoto.com');
$ledgerRows = (int) val('SELECT COUNT(*) FROM wallet_transactions');
$bikesNow = (int) val('SELECT COUNT(*) FROM motorcycles');
$rentalsNow = (int) val('SELECT COUNT(*) FROM rentals');

$admin->post('/admin/motorcycles.php', ['action' => 'pause', 'id' => $xrm]);
check('admin pauses a listing (moderation)', bike_status($xrm) === 'INACTIVE');
check('admin page still lists paused motorcycles', str_contains($admin->get('/admin/motorcycles.php')['body'], 'XRM 125'));
$admin->post('/admin/motorcycles.php', ['action' => 'resume', 'id' => $xrm]);
check('admin resumes it', bike_status($xrm) === 'ACTIVE');

$admin->post('/admin/motorcycles.php', ['action' => 'add', 'owner_id' => user_id('owner@rentamoto.com'), 'brand' => 'Honda', 'model' => 'AdminAdded', 'location' => 'Cebu', 'daily_rate' => '400']);
$admin->post('/admin/motorcycles.php', ['action' => 'delete', 'id' => $xrm]);
check('admin can neither add nor delete a motorcycle', (int) val('SELECT COUNT(*) FROM motorcycles') === $bikesNow && bike_id('Honda', 'AdminAdded') === 0 && bike_status($xrm) === 'ACTIVE');
$adminMotos = $admin->get('/admin/motorcycles.php')['body'];
check('the admin motorcycles page has no add form and no delete button', !str_contains($adminMotos, 'name="owner_id"') && !str_contains($adminMotos, 'value="delete"') && !str_contains($adminMotos, 'Add a motorcycle'));

$r = $admin->get('/wallet.php');
check('admin cannot open a wallet: redirected to the transactions overview', $r['status'] === 302 && str_contains((string) $r['location'], 'admin/transactions.php'));
$admin->post('/wallet.php', ['amount' => 5000]);
check('admin cannot add balance: no ledger row, balance stays ₱0.00', (int) val('SELECT COUNT(*) FROM wallet_transactions') === $ledgerRows && balance('admin@rentamoto.com') === '0.00');
book($admin, $xrm, day(30), day(32));
check('admin cannot book a motorcycle', (int) val('SELECT COUNT(*) FROM rentals') === $rentalsNow && (int) val('SELECT COUNT(*) FROM rentals WHERE renter_id = ?', [$adminId]) === 0);
$r = $admin->get('/chat.php');
check('admin does not join renter/owner conversations', $r['status'] === 302 && str_contains((string) $r['location'], 'admin/rentals.php'));
check('admin top bar has no Wallet or Messages link', !str_contains($adminMotos, 'wallet.php') && !str_contains($adminMotos, 'chat.php'));

$adminRentals = $admin->get('/admin/rentals.php');
check('admin sees every rental, linked to its details', $adminRentals['status'] === 200 && str_contains($adminRentals['body'], "rental_result.php?id=$rid1") && str_contains($adminRentals['body'], 'Return'));
check('the rentals filter works (Cancelled only)', ($f = $admin->get('/admin/rentals.php?status=CANCELLED')['body']) && substr_count($f, 'status-chip status-cancelled') >= 1 && !str_contains($f, 'status-chip status-completed'));
$adminLedger = $admin->get('/admin/transactions.php');
check('admin sees every transaction and the ledger reconciles', $adminLedger['status'] === 200 && str_contains($adminLedger['body'], 'Wallet top-up') && str_contains($adminLedger['body'], 'Balanced'));
check('the transactions page has no way to add money', !str_contains($adminLedger['body'], 'name="amount"') && !str_contains($adminLedger['body'], '<form'));
check('the transactions filter works (Refunds only)', ($f = $admin->get('/admin/transactions.php?type=REFUND')['body']) && !str_contains($f, 'Wallet top-up'));
$adminPeople = $admin->get('/admin/people.php');
check('admin sees renters and owners with their wallets, but no password data', $adminPeople['status'] === 200 && str_contains($adminPeople['body'], 'maria@rentamoto.com') && str_contains($adminPeople['body'], 'renter@rentamoto.com') && !str_contains($adminPeople['body'], '$2y$') && !str_contains($adminPeople['body'], 'admin@rentamoto.com'));
foreach (['/admin/rentals.php', '/admin/transactions.php', '/admin/people.php'] as $path) {
    check("renter and owner cannot open $path (403)", $renter1->get($path)['status'] === 403 && $ownerA->get($path)['status'] === 403);
    check("anonymous visitors are sent to login from $path", str_contains((string) $anon->get($path)['location'], 'login.php'));
}
check('renter cannot POST admin actions', $renter1->post('/admin/motorcycles.php', ['action' => 'pause', 'id' => $ninja])['status'] === 403 && bike_status($ninja) === 'ACTIVE');
$remove($xrm);

// ================================================================= chat

section('Chat');
$ownerAHome = $ownerA->get('/chat.php');
$r1 = user_id('renter@rentamoto.com');
// Messaging from inside the rental page: both people in a booking get the chat; nobody else does.
$ownerRentalPage = $ownerA->get("/rental_result.php?id=$rid1")['body'];
check('owner sees a message box on the rental page', str_contains($ownerRentalPage, 'data-chat') && str_contains($ownerRentalPage, 'Message ' . val('SELECT name FROM users WHERE id = ?', [$r1])));
$renterRentalPage = $renter1->get("/rental_result.php?id=$rid1")['body'];
check('renter sees a message box on the rental page', str_contains($renterRentalPage, 'data-chat') && str_contains($renterRentalPage, 'Message Demo Owner'));
check('admin can view the rental but has no chat box', !str_contains($admin->get("/rental_result.php?id=$rid1")['body'], 'data-chat'));
check('the rental page shows no event log', !str_contains($renterRentalPage, 'event-log') && !str_contains($renterRentalPage, 'Event log'));
$r = $ownerA->post("/chat.php?b=$click160&r=$r1", ['b' => $click160, 'r' => $r1, 'body' => 'Hello — pickup details coming soon.'], true);
check('owner can start the conversation with a renter who booked their bike', ($r['json']['success'] ?? false) === true, json_encode($r['json']));
check('renter sees the owner\'s first message on the rental page', str_contains($renter1->get("/rental_result.php?id=$rid1")['body'], 'pickup details coming soon'));
check('my rentals and the owner dashboard link to the rental chat', str_contains($renter1->get('/my_rentals.php')['body'], "rental_result.php?id=$rid1#chat") && str_contains($ownerA->get('/owner/dashboard.php')['body'], "rental_result.php?id=$rid1#chat"));
$r = $renter1->post("/chat.php?b=$click160", ['b' => $click160, 'body' => 'Is it still available?'], true);
check('renter sends a message', ($r['json']['success'] ?? false) === true, json_encode($r['json']));
$r1 = user_id('renter@rentamoto.com');
$thread = $ownerA->get("/chat.php?b=$click160&r=$r1");
check('owner opens the thread and sees the message', $thread['status'] === 200 && str_contains($thread['body'], 'Is it still available?'));
$r = $ownerA->post("/chat.php?b=$click160&r=$r1", ['b' => $click160, 'r' => $r1, 'body' => 'Yes — <b>pickup</b> any time.'], true);
check('owner replies in the same thread', ($r['json']['success'] ?? false) === true);
$lastId = (int) val('SELECT MAX(id) FROM messages');
$poll = $renter1->get("/chat.php?b=$click160&r=$r1&poll=1&after=" . ($lastId - 1), true);
check('polling returns only newer messages', count($poll['json']['messages'] ?? []) === 1 && ($poll['json']['messages'][0]['id'] ?? 0) === $lastId);
$poll = $renter1->get("/chat.php?b=$click160&poll=1&after=$lastId", true);
check('polling with nothing new returns an empty list', ($poll['json']['messages'] ?? null) === []);
$stranger = $zed->get("/chat.php?b=$click160");
check('a different renter does not see renter 1\'s messages', !str_contains($stranger['body'], 'Is it still available?'));
$r = $ownerB->get("/chat.php?b=$click160&r=$r1");
check('an unrelated owner cannot read the thread by guessing ids', !str_contains($r['body'], 'Is it still available?'));
$r = $ownerA->get("/chat.php?b=$click160&r=" . user_id('zed@example.test'));
check('an owner cannot open a thread nobody started with them', $r['status'] === 302);
$r = $renter1->post("/chat.php?b=$click160", ['b' => $click160, 'body' => '   '], true);
check('empty message rejected', ($r['json']['success'] ?? true) === false && $r['status'] === 422);
$r = $renter1->post("/chat.php?b=$click160", ['b' => $click160, 'body' => str_repeat('x', 1001)], true);
check('over-long message (1,001 chars) rejected', ($r['json']['success'] ?? true) === false && $r['status'] === 422);
$r = $renter1->post("/chat.php?b=$click160", ['b' => $click160, 'body' => 'hi'], true, false);
check('chat message without CSRF token refused', $r['status'] === 403);
$threadHtml = $ownerA->get("/chat.php?b=$click160&r=$r1")['body'];
check('message markup is escaped when the page renders', !str_contains($threadHtml, '<b>pickup</b>') && str_contains($threadHtml, '&lt;b&gt;pickup&lt;/b&gt;'));
check('messages page lists the conversation', str_contains($renter1->get('/chat.php')['body'], 'Honda Click 160'));

// ================================================================= several bookings on different dates

section('One motorcycle, several bookings on different dates');
$mio = bike_id('Yamaha', 'Mio i 125'); // juan@, ₱450/day
$zed->post('/wallet.php', ['amount' => 5000]);
$zedStart = balance('zed@example.test');
$r = book($zed, $mio, day(3), day(6));
$ridA = (int) val('SELECT MAX(id) FROM rentals');
check('first booking on the motorcycle succeeds', ($r['json']['success'] ?? false) === true, json_encode($r['json']));
check('same dates again are refused', (book($zed, $mio, day(3), day(6))['json']['success'] ?? true) === false);
check('dates overlapping the end are refused', (book($zed, $mio, day(5), day(7))['json']['success'] ?? true) === false);
check('dates overlapping the start are refused', (book($zed, $mio, day(2), day(4))['json']['success'] ?? true) === false);
$r = book($zed, $mio, day(1), day(3));
check('a booking that ends on the pickup day of another is allowed (the return day is free)', ($r['json']['success'] ?? false) === true, json_encode($r['json']));
$r = book($zed, $mio, day(6), day(8));
check('a booking that starts on the return day of another is allowed', ($r['json']['success'] ?? false) === true, json_encode($r['json']));
check('the motorcycle is still ACTIVE and on the marketplace with three bookings', bike_status($mio) === 'ACTIVE' && in_array('Yamaha Mio i 125', listed_on_home($anon), true));
check('three CONFIRMED rentals, none overlapping', (int) val("SELECT COUNT(*) FROM rentals WHERE motorcycle_id = ? AND status = 'CONFIRMED'", [$mio]) === 3);
check('each booking was charged its own price (₱1,350 + ₱900 + ₱900)', abs((float) $zedStart - (float) balance('zed@example.test') - 3150) < 0.001, balance('zed@example.test'));
$zed->post('/my_rentals.php', ['action' => 'cancel', 'rental_id' => $ridA]);
$r = book($zed, $mio, day(4), day(5));
check('after the middle booking is cancelled its dates can be booked again', ($r['json']['success'] ?? false) === true, json_encode($r['json']));
$ridB = (int) val('SELECT MAX(id) FROM rentals');
foreach (rows("SELECT id FROM rentals WHERE motorcycle_id = $mio AND status = 'CONFIRMED'") as $row) {
    $zed->post('/my_rentals.php', ['action' => 'cancel', 'rental_id' => $row['id']]);
}
check('zed is fully refunded after cancelling everything', balance('zed@example.test') === $zedStart, balance('zed@example.test') . " vs $zedStart");

// ================================================================= concurrency

section('Concurrency');
$raider = bike_id('Suzuki', 'Raider 150'); // juan@, ₱550/day
$zed->post('/wallet.php', ['amount' => 3000]);
$renter1Before = balance('renter@rentamoto.com');
$zedBefore = balance('zed@example.test');
$ownerJBefore = balance('juan@rentamoto.com');
$results = parallel([
    [$renter1, 'POST', "/rental.php?id=$raider", ['csrf_token' => $renter1->token(), 'motorcycle_id' => $raider, 'customer_name' => 'Race One', 'rental_date' => day(2), 'return_date' => day(4)], true],
    [$zed, 'POST', "/rental.php?id=$raider", ['csrf_token' => $zed->token(), 'motorcycle_id' => $raider, 'customer_name' => 'Race Two', 'rental_date' => day(2), 'return_date' => day(4)], true],
]);
$wins = count(array_filter($results, fn($x) => ($x['json']['success'] ?? false) === true));
check('two simultaneous bookings of one motorcycle → exactly one wins', $wins === 1, "wins: $wins; " . json_encode(array_column($results, 'json')));
check('exactly one CONFIRMED rental exists for it', (int) val("SELECT COUNT(*) FROM rentals WHERE motorcycle_id = ? AND status = 'CONFIRMED'", [$raider]) === 1);
$moved = (float) $renter1Before - (float) balance('renter@rentamoto.com') + (float) $zedBefore - (float) balance('zed@example.test');
check('only one renter was charged (₱1,100), the owner earned the same', abs($moved - 1100) < 0.001 && abs((float) balance('juan@rentamoto.com') - (float) $ownerJBefore - 1100) < 0.001, "charged $moved");
$ridR = (int) val('SELECT MAX(id) FROM rentals');

$sessions = [];
for ($i = 0; $i < 6; $i++) {
    $sessions[] = login('renter@rentamoto.com', 'Password123!');
}
$b0 = balance('renter@rentamoto.com');
$ups = parallel(array_map(fn($s) => [$s, 'POST', '/wallet.php', ['amount' => 100, 'csrf_token' => $s->token()], false], $sessions));
check('six simultaneous ₱100 top-ups add exactly ₱600', abs((float) balance('renter@rentamoto.com') - (float) $b0 - 600) < 0.001, balance('renter@rentamoto.com') . " from $b0");
check('...with six ledger rows', (int) val("SELECT COUNT(*) FROM wallet_transactions t JOIN users u ON u.id = t.user_id WHERE u.email = 'renter@rentamoto.com' AND t.type = 'TOPUP' AND t.amount = 100") === 6);

$ownerJ = login('juan@rentamoto.com', 'Password123!');
$ownerJ->post('/account.php', ['action' => 'switch_view', 'view' => 'owner']);
$ridMine = (int) val("SELECT id FROM rentals WHERE motorcycle_id = ? AND status = 'CONFIRMED'", [$raider]);
$winner = (int) val('SELECT renter_id FROM rentals WHERE id = ?', [$ridMine]) === user_id('renter@rentamoto.com') ? $renter1 : $zed;
$both = parallel([
    [$winner, 'POST', '/my_rentals.php', ['action' => 'cancel', 'rental_id' => $ridMine, 'csrf_token' => $winner->token()], false],
    [$winner, 'POST', '/my_rentals.php', ['action' => 'cancel', 'rental_id' => $ridMine, 'csrf_token' => $winner->token()], false],
]);
check('two simultaneous cancellations refund only once', (int) val("SELECT COUNT(*) FROM wallet_transactions WHERE rental_id = ? AND type = 'REFUND' AND amount > 0", [$ridMine]) === 1);
check('...owner back to where they started', abs((float) balance('juan@rentamoto.com') - (float) $ownerJBefore) < 0.001, balance('juan@rentamoto.com') . " vs $ownerJBefore");

// ================================================================= invariants

section('Whole-system invariants');
check('money is conserved: all balances sum to all top-ups', abs((float) val('SELECT SUM(wallet_balance) FROM users') - (float) val("SELECT SUM(amount) FROM wallet_transactions WHERE type = 'TOPUP'")) < 0.001, val('SELECT SUM(wallet_balance) FROM users') . ' vs ' . val("SELECT SUM(amount) FROM wallet_transactions WHERE type = 'TOPUP'"));
check('every wallet balance equals the sum of that user\'s ledger', (int) val('SELECT COUNT(*) FROM users u WHERE ABS(u.wallet_balance - COALESCE((SELECT SUM(amount) FROM wallet_transactions t WHERE t.user_id = u.id), 0)) > 0.001') === 0);
check('no two CONFIRMED rentals of one motorcycle overlap in dates', (int) val("SELECT COUNT(*) FROM rentals a JOIN rentals b ON a.motorcycle_id = b.motorcycle_id AND a.id < b.id WHERE a.status = 'CONFIRMED' AND b.status = 'CONFIRMED' AND a.rental_date < b.return_date AND b.rental_date < a.return_date") === 0);
check('motorcycle status is only ever ACTIVE or INACTIVE', (int) val("SELECT COUNT(*) FROM motorcycles WHERE status NOT IN ('ACTIVE', 'INACTIVE')") === 0);
check('every rental has exactly one rental:confirmed event', (int) val("SELECT COUNT(*) FROM event_log WHERE name = 'rental:confirmed'") === (int) val('SELECT COUNT(*) FROM rentals'));
check('every cancelled rental has one rental:cancelled event', (int) val("SELECT COUNT(*) FROM event_log WHERE name = 'rental:cancelled'") === (int) val("SELECT COUNT(*) FROM rentals WHERE status = 'CANCELLED'"));
check('every COMPLETED rental was confirmed by both people', (int) val("SELECT COUNT(*) FROM rentals WHERE status = 'COMPLETED' AND (renter_returned_at IS NULL OR owner_received_at IS NULL)") === 0);
check('no rental is COMPLETED before its return date', (int) val("SELECT COUNT(*) FROM rentals WHERE status = 'COMPLETED' AND DATE(GREATEST(renter_returned_at, owner_received_at)) < return_date") === 0);
check('every completed rental has one rental:completed event', (int) val("SELECT COUNT(*) FROM event_log WHERE name = 'rental:completed'") === (int) val("SELECT COUNT(*) FROM rentals WHERE status = 'COMPLETED'"));
foreach (['wallet:topped_up', 'motorcycle:listed', 'motorcycle:paused', 'motorcycle:resumed'] as $event) {
    check("event logged: $event", (int) val('SELECT COUNT(*) FROM event_log WHERE name = ?', [$event]) > 0);
}
check('admin page no longer displays the event feed', !str_contains($admin->get('/admin/motorcycles.php')['body'], 'data-event-feed') && !str_contains($admin->get('/admin/motorcycles.php')['body'], 'Recent events'));

// ================================================================= migration of an older database

section('Upgrading an older database');
$old = $dbName . '_old';
$serverPdo->exec("DROP DATABASE IF EXISTS `$old`; CREATE DATABASE `$old` CHARACTER SET utf8mb4;");
$oldPdo = new PDO("mysql:host=$dbHost;port=$dbPort;dbname=$old;charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$oldPdo->exec("
CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, email VARCHAR(150) NOT NULL UNIQUE, phone VARCHAR(30) NULL,
  password VARCHAR(255) NOT NULL, role ENUM('RENTER','ADMIN') NOT NULL DEFAULT 'RENTER', status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE motorcycles (id INT AUTO_INCREMENT PRIMARY KEY, owner_id INT NOT NULL, brand VARCHAR(60) NOT NULL, model VARCHAR(60) NOT NULL, year SMALLINT NOT NULL,
  daily_rate DECIMAL(10,2) NOT NULL, location VARCHAR(150) NOT NULL, status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE rentals (id INT AUTO_INCREMENT PRIMARY KEY, motorcycle_id INT NOT NULL, customer_name VARCHAR(100) NOT NULL, rental_date DATE NOT NULL, return_date DATE NOT NULL,
  total_price DECIMAL(10,2) NOT NULL, status ENUM('PENDING','CONFIRMED','CANCELLED') NOT NULL DEFAULT 'PENDING', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_rentals_motorcycle FOREIGN KEY (motorcycle_id) REFERENCES motorcycles(id) ON DELETE CASCADE) ENGINE=InnoDB;
INSERT INTO users (name,email,password,role) VALUES ('Old Owner','oo@example.test','x','RENTER');
INSERT INTO motorcycles (owner_id,brand,model,year,daily_rate,location,status) VALUES (1,'Honda','Click',2020,500,'Cebu','INACTIVE'),(1,'Yamaha','Mio',2020,400,'Cebu','INACTIVE');
INSERT INTO rentals (motorcycle_id,customer_name,rental_date,return_date,total_price,status) VALUES (1,'Old Renter','2020-01-01','2020-01-03',1000,'CONFIRMED');
");
$out = shell_exec("RAM_DB_HOST=" . escapeshellarg($dbHost) . " RAM_DB_PORT=$dbPort RAM_DB_NAME=" . escapeshellarg($old) . " RAM_DB_USER=" . escapeshellarg($dbUser) . ' ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg("require '$root/includes/init.php'; require '$root/includes/simple_app.php'; ensure_simple_tables(); echo 'migrated';") . ' 2>&1');
check('migration runs without errors', trim((string) $out) === 'migrated', substr((string) $out, 0, 300));
$col = fn(string $t, string $c) => (string) $oldPdo->query("SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = '$old' AND TABLE_NAME = '$t' AND COLUMN_NAME = '$c'")->fetchColumn();
check('users.role gained OWNER', str_contains($col('users', 'role'), 'OWNER'));
check('users gained wallet_balance', $col('users', 'wallet_balance') !== '');
check('motorcycles.status is just ACTIVE / INACTIVE', !str_contains($col('motorcycles', 'status'), 'BOOKED'));
check('motorcycles gained image_path', $col('motorcycles', 'image_path') !== '');
check('rentals.status gained COMPLETED', str_contains($col('rentals', 'status'), 'COMPLETED'));
check('rentals gained renter_id, owner_id, payment_method', $col('rentals', 'renter_id') !== '' && $col('rentals', 'owner_id') !== '' && $col('rentals', 'payment_method') !== '');
check('wallet_transactions, messages and event_log exist', (int) $oldPdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = '$old' AND TABLE_NAME IN ('wallet_transactions','messages','event_log')")->fetchColumn() === 3);
check('wallet_transactions.type gained REFUND', str_contains($col('wallet_transactions', 'type'), 'REFUND'));
check('old rented-out bike became ACTIVE (bookings are per date now), the idle paused one stayed INACTIVE', $oldPdo->query('SELECT GROUP_CONCAT(status ORDER BY id) FROM motorcycles')->fetchColumn() === 'ACTIVE,INACTIVE');
check('rentals→motorcycles foreign key is now RESTRICT (history survives deletes)', $oldPdo->query("SELECT DELETE_RULE FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = '$old' AND CONSTRAINT_NAME = 'fk_rentals_motorcycle'")->fetchColumn() === 'RESTRICT');
check('owner_id was back-filled on old rentals', (int) $oldPdo->query('SELECT owner_id FROM rentals WHERE id = 1')->fetchColumn() === 1);
$del = false;
try {
    $oldPdo->exec('DELETE FROM motorcycles WHERE id = 1');
} catch (PDOException $e) {
    $del = true;
}
check('the database itself now refuses to delete a motorcycle that has rentals', $del);
$serverPdo->exec("DROP DATABASE IF EXISTS `$old`");

// seed upgrade path: old placeholder + Barako row
$pdo->exec("INSERT INTO motorcycles (owner_id, brand, model, year, daily_rate, location, status, image_path) SELECT id, 'Kawasaki', 'Barako 175', 2021, 500, 'Ormoc City', 'ACTIVE', 'uploads/motorcycles/kawasaki-barako-175.png' FROM users WHERE email = 'maria@rentamoto.com'");
$pdo->exec("DELETE FROM motorcycles WHERE brand = 'Kawasaki' AND model = 'W175 SE'");
shell_exec("$envPrefix " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/seed.php') . ' 2>&1');
$w = rows("SELECT model, image_path FROM motorcycles WHERE brand = 'Kawasaki' AND owner_id = " . user_id('maria@rentamoto.com'));
check('seed renames the old Barako 175 to W175 SE and swaps its placeholder for the real photo', count($w) === 1 && $w[0]['model'] === 'W175 SE' && $w[0]['image_path'] === 'uploads/motorcycles/kawasaki-w175.jpg', json_encode($w));

// ================================================================= leave the database clean

// The tests create throwaway users, bookings and ledger rows. Rebuild and re-seed so the database is
// left holding only the demo data, never test leftovers.
$pdo = rebuild_database($serverPdo, $dbName, $root);
shell_exec("$envPrefix " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/seed.php') . ' 2>&1');
shell_exec("$envPrefix " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/seed_demo_activity.php') . ' 2>&1');
section('Cleanup');
check('database restored to the demo seed (users, motorcycles) plus the demo rentals', (int) val('SELECT COUNT(*) FROM users') === 5 && (int) val('SELECT COUNT(*) FROM motorcycles') === 9 && (int) val('SELECT COUNT(*) FROM rentals') === 5);
check('demo rentals cover every state', (int) val("SELECT COUNT(*) FROM rentals WHERE status = 'CONFIRMED'") === 3 && (int) val("SELECT COUNT(*) FROM rentals WHERE status = 'COMPLETED'") === 1 && (int) val("SELECT COUNT(*) FROM rentals WHERE status = 'CANCELLED'") === 1);
check('demo ledger adds up: every balance equals the sum of its ledger rows', (int) val('SELECT COUNT(*) FROM users u WHERE u.wallet_balance <> COALESCE((SELECT SUM(amount) FROM wallet_transactions t WHERE t.user_id = u.id), 0)') === 0);

// ================================================================= summary

echo "\n";
$total = $passed + count($failed);
if ($failed) {
    echo "\e[31m" . count($failed) . " of $total checks FAILED:\e[0m\n";
    foreach ($failed as $f) {
        echo "  - $f\n";
    }
    exit(1);
}
echo "\e[32mAll $total checks passed.\e[0m\n";
