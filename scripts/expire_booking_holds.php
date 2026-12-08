<?php
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

chdir(dirname(__DIR__));
require 'include/functions.php';

$db = new mysqli(getConfig('DB_SERVER'), getConfig('DB_USER'), getConfig('DB_PASS'), getConfig('DB_NAME'));
$db->set_charset('utf8mb4');
$timezone = $db->query('SELECT timezone FROM tbl_setting LIMIT 1')->fetch_assoc()['timezone'] ?? '';
date_default_timezone_set($timezone !== '' ? $timezone : 'UTC');

$cutoff = date('Y-m-d H:i:s', time() - 6 * 3600);
$stmt = $db->prepare("UPDATE tbl_book b SET b.payment_status = 'expired' WHERE b.payment_status = 'pending' AND b.hold_expires_at < ? AND NOT EXISTS (SELECT 1 FROM paystack_transactions p WHERE p.purpose = 'booking' AND p.resource_id = b.id AND p.status IN ('pending','paid','review') AND p.created_at > ?)");
$stmt->bind_param('ss', $cutoff, $cutoff);
$stmt->execute();
echo 'Expired ' . $stmt->affected_rows . " booking holds.\n";
