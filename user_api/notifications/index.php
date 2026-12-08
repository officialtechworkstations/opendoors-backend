<?php
require dirname(dirname(__DIR__)) . '/include/reconfig.php';
require dirname(dirname(__DIR__)) . '/include/auth.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    errorResponse('Method Not Allowed. Expected GET.', 405);
}

$uid = requireAuth();

$lastId = max(0, (int) ($_GET['last_id'] ?? 0));
$limit = (int) ($_GET['limit'] ?? 20);
$limit = $limit < 1 || $limit > 50 ? 20 : $limit;
$fetch = $limit + 1;

if ($lastId > 0) {
    $stmt = $rstate->prepare(
        'SELECT id, uid, datetime, title, description, type, booking_id, prop_id, enquiry_id
         FROM tbl_notification WHERE uid = ? AND type <> "chat" AND id < ? ORDER BY id DESC LIMIT ?'
    );
    $stmt->bind_param('iii', $uid, $lastId, $fetch);
} else {
    $stmt = $rstate->prepare(
        'SELECT id, uid, datetime, title, description, type, booking_id, prop_id, enquiry_id
         FROM tbl_notification WHERE uid = ? AND type <> "chat" ORDER BY id DESC LIMIT ?'
    );
    $stmt->bind_param('ii', $uid, $fetch);
}
$stmt->execute();
$result = $stmt->get_result();

$notifications = [];
while ($row = $result->fetch_assoc()) {
    $notifications[] = array_map(static fn ($value) => $value === null ? null : (string) $value, $row);
}

$hasMore = count($notifications) > $limit;
if ($hasMore) {
    array_pop($notifications);
}
$last = end($notifications);

successResponse('Notifications fetched successfully.', [
    'NotificationData' => $notifications,
    'pagination' => [
        'next_cursor' => $hasMore && $last ? (int) $last['id'] : null,
        'has_more' => $hasMore,
        'limit' => $limit,
    ],
]);
