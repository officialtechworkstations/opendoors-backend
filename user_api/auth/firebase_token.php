<?php
require dirname(__DIR__, 2) . '/include/reconfig.php';
require_once dirname(__DIR__, 2) . '/include/auth.php';
require_once dirname(__DIR__, 2) . '/include/firebase.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$uid = requireAuth();
$token = firebaseCustomToken($uid);
if ($token === null) {
    errorResponse('Chat sign-in is not available right now.', 503, 'FIREBASE_UNAVAILABLE');
}

successResponse('Firebase token issued.', [
    'firebase_token' => $token,
    'firebase_uid' => firebaseUidFor($uid),
    'expires_in' => 3600,
]);
