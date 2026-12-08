<?php
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

chdir(dirname(__DIR__));
require 'include/functions.php';

$env = parse_ini_file('.env', false, INI_SCANNER_RAW) ?: [];
$environment = strtolower((string) ($env['environment'] ?? ''));
if ($environment === 'production' && ! in_array('--allow-production', $argv, true)) {
    fwrite(STDERR, "Refusing to seed fixtures while environment=production.\n");
    exit(1);
}

$db = new mysqli(getConfig('DB_SERVER'), getConfig('DB_USER'), getConfig('DB_PASS'), getConfig('DB_NAME'));
$db->set_charset('utf8mb4');
date_default_timezone_set('Africa/Lagos');

$domain = 'opendoors.test';
foreach ($argv as $arg) {
    if (strpos($arg, '--email-domain=') === 0) {
        $domain = substr($arg, 15);
    }
}

function fixturePassword(): string
{
    return 'Od-' . bin2hex(random_bytes(6)) . '!';
}

function fixtureReferCode(mysqli $db): int
{
    do {
        $code = random_int(100000, 999999);
        $stmt = $db->prepare('SELECT id FROM tbl_user WHERE refercode = ?');
        $stmt->bind_param('i', $code);
        $stmt->execute();
    } while ($stmt->get_result()->fetch_assoc());
    return $code;
}

function fixtureUser(mysqli $db, string $name, string $email, string $mobile, ?int $parentCode = null): array
{
    $password = fixturePassword();
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $db->prepare('SELECT id, refercode FROM tbl_user WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
        $stmt = $db->prepare('UPDATE tbl_user SET name = ?, password = ?, status = 1, parentcode = ? WHERE id = ?');
        $id = (int) $row['id'];
        $stmt->bind_param('ssii', $name, $hash, $parentCode, $id);
        $stmt->execute();
        return ['id' => $id, 'email' => $email, 'mobile' => $mobile, 'ccode' => '+234', 'password' => $password, 'refercode' => (int) $row['refercode']];
    }
    $code = fixtureReferCode($db);
    $ccode = '+234';
    $now = date('Y-m-d H:i:s');
    $stmt = $db->prepare('INSERT INTO tbl_user (name, email, ccode, mobile, password, refercode, parentcode, reg_date, status, accept_privacy_policy, accept_terms_condition) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1)');
    $stmt->bind_param('sssssiis', $name, $email, $ccode, $mobile, $hash, $code, $parentCode, $now);
    $stmt->execute();
    return ['id' => (int) $db->insert_id, 'email' => $email, 'mobile' => $mobile, 'ccode' => $ccode, 'password' => $password, 'refercode' => $code];
}

function fixtureProperty(mysqli $db, int $hostId, string $title, float $price, int $countryId): int
{
    $stmt = $db->prepare('SELECT id FROM tbl_property WHERE add_user_id = ? AND title = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('is', $hostId, $title);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
        $id = (int) $row['id'];
        $stmt = $db->prepare('UPDATE tbl_property SET price = ?, status = 1, pbuysell = 1, is_sell = 0 WHERE id = ?');
        $stmt->bind_param('di', $price, $id);
        $stmt->execute();
        return $id;
    }
    $ptype = (int) ($db->query('SELECT id FROM tbl_category ORDER BY id LIMIT 1')->fetch_assoc()['id'] ?? 1);
    $now = date('Y-m-d H:i:s');
    $image = 'images/property/owner.jpg';
    $address = '1 Test Close, Lekki';
    $facility = (string) ($db->query('SELECT id FROM tbl_facility ORDER BY id LIMIT 1')->fetch_assoc()['id'] ?? '');
    $description = 'Fixture property for integration testing. Do not book for real.';
    $lat = '6.4474';
    $lng = '3.4723';
    $mobile = '+2340000000000';
    $city = 'Lagos';
    $stmt = $db->prepare('INSERT INTO tbl_property (title, image, price, status, address, facility, description, beds, bathroom, sqrft, rate, ptype, latitude, longtitude, mobile, city, listing_date, add_user_id, pbuysell, country_id, plimit) VALUES (?, ?, ?, 1, ?, ?, ?, 2, 2, 1200, 5, ?, ?, ?, ?, ?, ?, ?, 1, ?, 4)');
    $stmt->bind_param('ssdsssisssssii', $title, $image, $price, $address, $facility, $description, $ptype, $lat, $lng, $mobile, $city, $now, $hostId, $countryId);
    $stmt->execute();
    return (int) $db->insert_id;
}

$countryId = (int) ($db->query('SELECT id FROM tbl_country ORDER BY id LIMIT 1')->fetch_assoc()['id'] ?? 1);

$host = fixtureUser($db, 'OD Test Host', 'fixture-host@' . $domain, '8000000101');
$guest = fixtureUser($db, 'OD Test Guest', 'fixture-guest@' . $domain, '8000000102');
$referred = fixtureUser($db, 'OD Test Referred Guest', 'fixture-referred@' . $domain, '8000000103', $host['refercode']);
$freeHost = fixtureUser($db, 'OD Test Free Host', 'fixture-freehost@' . $domain, '8000000104');

$propertyId = fixtureProperty($db, $host['id'], 'Fixture Apartment (N50,000/night)', 50000, $countryId);
$freeHostProperties = [];
foreach ([1, 2, 3] as $n) {
    $freeHostProperties[] = fixtureProperty($db, $freeHost['id'], 'Fixture Free Listing ' . $n, 20000, $countryId);
}

$stmt = $db->prepare("SELECT id FROM tbl_package WHERE title = 'Fixture Host Plan' LIMIT 1");
$stmt->execute();
$package = $stmt->get_result()->fetch_assoc();
if ($package) {
    $packageId = (int) $package['id'];
    $db->query('UPDATE tbl_package SET status = 1, price = 5000, day = 30 WHERE id = ' . $packageId);
} else {
    $db->query("INSERT INTO tbl_package (title, image, description, status, day, price) VALUES ('Fixture Host Plan', 'images/package/default.png', 'Unlimited listings for 30 days (fixture).', 1, 30, 5000)");
    $packageId = (int) $db->insert_id;
}

$walletStart = 10000;
$stmt = $db->prepare('UPDATE tbl_user SET wallet = ? WHERE id = ?');
$stmt->bind_param('di', $walletStart, $guest['id']);
$stmt->execute();

$hostProps = [$propertyId];
$db->query('DELETE FROM tbl_book WHERE prop_id IN (' . implode(',', array_merge($hostProps, $freeHostProperties)) . ") AND payment_status IN ('pending','failed')");

$paystack = $db->query('SELECT status, attributes FROM tbl_payment_list WHERE id = 6')->fetch_assoc();
$paystackMode = 'not configured';
if ($paystack && (int) $paystack['status'] === 1) {
    $parts = explode(',', (string) $paystack['attributes']);
    $secret = trim((string) ($parts[1] ?? ''));
    $paystackMode = strpos($secret, 'sk_test_') === 0 ? 'test' : (strpos($secret, 'sk_live_') === 0 ? 'LIVE (do not use for testing)' : 'not configured');
}
$envSecret = (string) ($env[strtoupper($environment) . '_PAYSTACK_SECRET_KEY'] ?? ($env['PAYSTACK_SECRET_KEY'] ?? ''));
if ($envSecret !== '') {
    $paystackMode = strpos($envSecret, 'sk_test_') === 0 ? 'test (from .env)' : 'LIVE (from .env, do not use for testing)';
}

$checkIn = date('Y-m-d', strtotime('+14 days'));
$checkOut = date('Y-m-d', strtotime('+15 days'));

echo json_encode([
    'warning' => 'Share these credentials only through the approved secure channel. Passwords are reset on every run.',
    'environment' => $environment,
    'paystack_mode' => $paystackMode,
    'accounts' => [
        'guest' => $guest + ['wallet_start' => $walletStart],
        'host' => $host,
        'referred_guest' => $referred + ['referred_by' => $host['refercode']],
        'free_host_at_limit' => $freeHost + ['listings' => $freeHostProperties],
    ],
    'property' => ['id' => $propertyId, 'nightly_price' => 50000, 'max_guests' => 4, 'example_check_in' => $checkIn, 'example_check_out' => $checkOut],
    'package' => ['id' => $packageId, 'price' => 5000, 'days' => 30],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
