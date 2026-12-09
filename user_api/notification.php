<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: text/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$data = json_decode(file_get_contents('php://input'), true) ?? [];
$uid = requireToken($data['uid'] ?? null);

$stmt = $rstate->prepare('SELECT id, uid, datetime, title, description, type, booking_id, prop_id, enquiry_id FROM tbl_notification WHERE uid = ? AND type <> "chat"');
$stmt->bind_param('i', $uid);
$stmt->execute();
$result = $stmt->get_result();

$op = array();
while ($row = $result->fetch_assoc()) {
    $op[] = array_map(static fn ($value) => $value === null ? null : (string) $value, $row);
}

$returnArr = array("NotificationData" => $op, "ResponseCode" => "200", "Result" => "true", "ResponseMsg" => "Notification List Get Successfully!!");
echo json_encode($returnArr);
