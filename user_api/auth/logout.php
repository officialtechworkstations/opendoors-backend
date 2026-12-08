<?php
require dirname(dirname(__DIR__)) . '/include/reconfig.php';
require dirname(dirname(__DIR__)) . '/include/auth.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$accessToken = bearerTokenFromRequest();
$refreshToken = trim((string) ($data['refresh_token'] ?? ''));
$allDevices = filter_var($data['all_devices'] ?? false, FILTER_VALIDATE_BOOLEAN);

if ($accessToken === '' && $refreshToken === '') {
    errorResponse('Provide a Bearer token or a refresh token.', 401, 'AUTH_MISSING');
}

$uid = 0;
$sessionIds = [];

if ($accessToken !== '') {
    $hash = hash('sha256', $accessToken);
    $stmt = $rstate->prepare('SELECT uid, session_id FROM tbl_auth_tokens WHERE token_hash=? LIMIT 1');
    $stmt->bind_param('s', $hash);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if ($row) {
        $uid = (int) $row['uid'];
        if ($row['session_id'] !== null) {
            $sessionIds[] = $row['session_id'];
        }
    }
}

if ($refreshToken !== '') {
    $hash = hash('sha256', $refreshToken);
    $stmt = $rstate->prepare('SELECT uid, session_id FROM tbl_refresh_tokens WHERE token_hash=? AND revoked_at IS NULL LIMIT 1');
    $stmt->bind_param('s', $hash);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if ($row) {
        if ($uid !== 0 && $uid !== (int) $row['uid']) {
            errorResponse('The tokens belong to different users.', 403, 'AUTH_UID_MISMATCH');
        }
        $uid = (int) $row['uid'];
        $sessionIds[] = $row['session_id'];
    }
}

if ($accessToken !== '') {
    invalidateToken($accessToken);
}

if ($allDevices) {
    if ($uid <= 0) {
        errorResponse('Your session is no longer valid. Please log in again.', 401, 'AUTH_TOKEN_REVOKED');
    }
    revokeAllUserTokens($uid);
} else {
    foreach (array_unique($sessionIds) as $sessionId) {
        revokeAuthSession($sessionId);
    }
}

successResponse('Logged out successfully.');
