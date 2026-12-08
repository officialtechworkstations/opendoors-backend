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
$conversationId = is_string($data['conversation_id'] ?? null) ? $data['conversation_id'] : '';
$messageId = is_string($data['message_id'] ?? null) ? $data['message_id'] : '';
$idPattern = '/^[A-Za-z0-9_-]{1,128}$/';
if (! preg_match($idPattern, $conversationId) || ! preg_match($idPattern, $messageId)) {
    errorResponse('conversation_id and message_id are required.', 422, 'CHAT_REQUEST_INVALID');
}
if (! firebaseServiceAccount()) {
    errorResponse('Chat notifications are not available right now.', 503, 'FIREBASE_UNAVAILABLE');
}

$collection = (string) authConfig('FIREBASE_CHAT_COLLECTION', 'conversations');
$messages = (string) authConfig('FIREBASE_CHAT_MESSAGES_COLLECTION', 'messages');
$participantsField = (string) authConfig('FIREBASE_CHAT_PARTICIPANTS_FIELD', 'participants');
$senderField = (string) authConfig('FIREBASE_CHAT_SENDER_FIELD', 'senderId');
$textField = (string) authConfig('FIREBASE_CHAT_TEXT_FIELD', 'text');

$conversation = firestoreGetDocument($collection . '/' . $conversationId);
$message = firestoreGetDocument($collection . '/' . $conversationId . '/' . $messages . '/' . $messageId);
if ($conversation === null || $message === null) {
    errorResponse('Chat could not be checked right now. Try again.', 503, 'FIREBASE_UNAVAILABLE');
}
if (! $conversation || ! $message) {
    errorResponse('Message not found.', 404, 'CHAT_MESSAGE_NOT_FOUND');
}

$callerFirebaseUid = firebaseUidFor($uid);
$participants = array_values(array_filter(array_map('strval', (array) ($conversation[$participantsField] ?? []))));
if (! in_array($callerFirebaseUid, $participants, true) || (string) ($message[$senderField] ?? '') !== $callerFirebaseUid) {
    errorResponse('You can only send notifications for your own messages.', 403, 'CHAT_NOT_PARTICIPANT');
}

$senderName = 'New message';
$stmt = $rstate->prepare('SELECT name FROM tbl_user WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $uid);
$stmt->execute();
$sender = $stmt->get_result()->fetch_assoc();
if ($sender && trim((string) $sender['name']) !== '') {
    $senderName = trim((string) $sender['name']);
}
$text = is_string($message[$textField] ?? null) ? trim($message[$textField]) : '';
$preview = $text !== '' ? mb_substr($text, 0, 120) : 'Sent you a message';

$notified = 0;
$skipped = 0;
foreach ($participants as $participant) {
    if ($participant === $callerFirebaseUid) {
        continue;
    }
    $recipientUid = backendUidFromFirebase($participant);
    if ($recipientUid <= 0) {
        $skipped++;
        continue;
    }
    $eventKey = 'chat:' . sha1($conversationId . '/' . $messageId . '/' . $recipientUid);
    $id = notifyUser($rstate, $recipientUid, NOTIFICATION_TYPE_CHAT, $senderName, $preview, $eventKey, [], [
        'conversation_id' => $conversationId,
        'message_id' => $messageId,
        'sender_uid' => (string) $uid,
    ]);
    $id === null ? $skipped++ : $notified++;
}

successResponse('Chat notification processed.', ['notified' => $notified, 'duplicates_or_skipped' => $skipped]);
