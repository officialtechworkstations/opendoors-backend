<?php
require dirname(__DIR__, 2) . '/include/reconfig.php';
require_once dirname(__DIR__, 2) . '/include/auth.php';
require_once dirname(__DIR__, 2) . '/include/firebase.php';
require_once dirname(__DIR__, 2) . '/include/notifications.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$uid = requireAuth();
$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$chatId = is_string($data['chat_id'] ?? null) ? $data['chat_id'] : '';
$messageId = is_string($data['message_id'] ?? null) ? $data['message_id'] : '';
$idPattern = '/^[A-Za-z0-9_-]{1,128}$/';
if (! preg_match($idPattern, $chatId) || ! preg_match($idPattern, $messageId)) {
    errorResponse('chat_id and message_id are required.', 422, 'CHAT_REQUEST_INVALID');
}
if (! firebaseServiceAccount()) {
    errorResponse('Chat notifications are not available right now.', 503, 'FIREBASE_UNAVAILABLE');
}

$collection = (string) authConfig('FIREBASE_CHAT_COLLECTION', 'opendoors_chats');
$messages = (string) authConfig('FIREBASE_CHAT_MESSAGES_COLLECTION', 'message');
$senderField = (string) authConfig('FIREBASE_CHAT_SENDER_FIELD', 'senderid');
$receiverField = (string) authConfig('FIREBASE_CHAT_RECEIVER_FIELD', 'reciverId');
$textField = (string) authConfig('FIREBASE_CHAT_TEXT_FIELD', 'message');

$message = firestoreGetDocument($collection . '/' . $chatId . '/' . $messages . '/' . $messageId);
if ($message === null) {
    errorResponse('Chat could not be checked right now. Try again.', 503, 'FIREBASE_UNAVAILABLE');
}
if (! $message) {
    errorResponse('Message not found.', 404, 'CHAT_MESSAGE_NOT_FOUND');
}

$sender = is_scalar($message[$senderField] ?? null) ? trim((string) $message[$senderField]) : '';
$receiver = is_scalar($message[$receiverField] ?? null) ? trim((string) $message[$receiverField]) : '';
if ($sender !== firebaseUidFor($uid)) {
    errorResponse('You can only send notifications for your own messages.', 403, 'CHAT_NOT_PARTICIPANT');
}
$recipientUid = ctype_digit($receiver) ? (int) $receiver : 0;
if ($recipientUid <= 0 || $recipientUid === $uid) {
    successResponse('Chat notification processed.', ['notified' => 0, 'duplicates_or_skipped' => 1]);
}
$pair = [(string) $uid, (string) $recipientUid];
sort($pair, SORT_STRING);
if ($chatId !== implode('_', $pair)) {
    errorResponse('You can only send notifications for your own messages.', 403, 'CHAT_NOT_PARTICIPANT');
}

$senderName = 'New message';
$stmt = $rstate->prepare('SELECT name FROM tbl_user WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $uid);
$stmt->execute();
$senderRow = $stmt->get_result()->fetch_assoc();
if ($senderRow && trim((string) $senderRow['name']) !== '') {
    $senderName = trim((string) $senderRow['name']);
}
$text = is_string($message[$textField] ?? null) ? trim($message[$textField]) : '';
$preview = $text !== '' ? mb_substr($text, 0, 120) : 'Sent you a message';

$eventKey = 'chat:' . sha1($chatId . '/' . $messageId . '/' . $recipientUid);
$id = notifyUser($rstate, $recipientUid, NOTIFICATION_TYPE_CHAT, $senderName, $preview, $eventKey, [], [
    'chat_id' => $chatId,
    'message_id' => $messageId,
    'sender_uid' => (string) $uid,
]);

successResponse('Chat notification processed.', ['notified' => $id === null ? 0 : 1, 'duplicates_or_skipped' => $id === null ? 1 : 0]);
