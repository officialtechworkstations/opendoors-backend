<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require dirname(dirname(__FILE__)) . '/include/auth.php';
require dirname(dirname(__FILE__)) . '/include/notifications.php';
header('Content-type: text/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$data = json_decode(file_get_contents('php://input'), true) ?? [];
$uid = requireToken($data['uid'] ?? null);
$prop_id = (int) ($data['prop_id'] ?? 0);

if ($prop_id <= 0) {
    $returnArr = array("ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Something Went Wrong!");
    echo json_encode($returnArr);
    exit;
}

$stmt = $rstate->prepare('SELECT id, title, add_user_id FROM tbl_property WHERE id = ? AND deleted_at IS NULL LIMIT 1');
$stmt->bind_param('i', $prop_id);
$stmt->execute();
$property = $stmt->get_result()->fetch_assoc();

if (! $property) {
    $returnArr = array("ResponseCode" => "404", "Result" => "false", "ResponseMsg" => "Property is unavailable!");
    echo json_encode($returnArr);
    exit;
}

$stmt = $rstate->prepare('SELECT id FROM tbl_enquiry WHERE prop_id = ? AND uid = ? LIMIT 1');
$stmt->bind_param('ii', $prop_id, $uid);
$stmt->execute();

if ($stmt->get_result()->num_rows !== 0) {
    $returnArr = array("ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Enquiry Already Send!!");
    echo json_encode($returnArr);
    exit;
}

$host_uid = (int) $property['add_user_id'];
$stmt = $rstate->prepare('INSERT INTO tbl_enquiry (uid, prop_id, add_user_id) VALUES (?, ?, ?)');
$stmt->bind_param('iii', $uid, $prop_id, $host_uid);
$stmt->execute();
$enquiry_id = (int) $rstate->insert_id;

$stmt = $rstate->prepare('SELECT name FROM tbl_user WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $uid);
$stmt->execute();
$guest = $stmt->get_result()->fetch_assoc();
$guest_name = trim((string) ($guest['name'] ?? '')) ?: 'A guest';

notifyPropertyHost(
    $rstate,
    $prop_id,
    $uid,
    NOTIFICATION_TYPE_ENQUIRY,
    'New Enquiry',
    $guest_name . ' sent an enquiry about ' . $property['title'] . '.',
    'enquiry:' . $enquiry_id,
    ['enquiry_id' => $enquiry_id]
);

$returnArr = array("ResponseCode" => "200", "Result" => "true", "ResponseMsg" => "Enquiry Sent Successfully!!");
echo json_encode($returnArr);
