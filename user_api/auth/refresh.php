<?php
require dirname(dirname(__DIR__)) . '/include/reconfig.php';
require dirname(dirname(__DIR__)) . '/include/auth.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$refreshToken = trim((string) ($data['refresh_token'] ?? ''));

if (! preg_match('/^[a-f0-9]{64}$/', $refreshToken)) {
    errorResponse('A valid refresh token is required.', 401, 'AUTH_REFRESH_INVALID');
}

$hash = hash('sha256', $refreshToken);
$failure = null;
$issued = null;

$rstate->begin_transaction();
try {
    $stmt = $rstate->prepare('SELECT r.id, r.uid, r.session_id, r.expires_at, r.used_at, r.revoked_at, u.status FROM tbl_refresh_tokens r LEFT JOIN tbl_user u ON u.id = r.uid WHERE r.token_hash=? LIMIT 1 FOR UPDATE');
    $stmt->bind_param('s', $hash);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (! $row) {
        $failure = ['Invalid refresh token.', 'AUTH_REFRESH_INVALID'];
    } elseif ($row['used_at'] !== null || $row['revoked_at'] !== null) {
        revokeAuthSession($row['session_id']);
        $failure = ['This refresh token has already been used. Please log in again.', 'AUTH_REFRESH_REUSED'];
    } elseif (strtotime($row['expires_at']) <= time()) {
        revokeAuthSession($row['session_id']);
        $failure = ['Refresh token has expired. Please log in again.', 'AUTH_REFRESH_EXPIRED'];
    } elseif ((int) $row['status'] !== 1) {
        revokeAuthSession($row['session_id']);
        $failure = ['Your account is inactive. Please contact support.', 'AUTH_ACCOUNT_INACTIVE'];
    } else {
        $id = (int) $row['id'];
        $stmt = $rstate->prepare('UPDATE tbl_refresh_tokens SET used_at=NOW() WHERE id=?');
        $stmt->bind_param('i', $id);
        $stmt->execute();

        $stmt = $rstate->prepare('DELETE FROM tbl_auth_tokens WHERE session_id=?');
        $stmt->bind_param('s', $row['session_id']);
        $stmt->execute();

        $issued = issueToken((int) $row['uid'], $row['session_id']);
    }

    $rstate->commit();
} catch (Throwable $e) {
    $rstate->rollback();
    error_log('Token refresh failed: ' . $e->getMessage());
    errorResponse('Could not refresh the session. Please try again.', 500, 'AUTH_REFRESH_FAILED');
}

if ($failure !== null) {
    errorResponse($failure[0], 401, $failure[1]);
}

successResponse('Token refreshed successfully.', [
    'access_token' => $issued['token'],
    'expires_in' => $issued['expires_in'],
    'refresh_token' => $issued['refresh_token'],
    'refresh_expires_in' => $issued['refresh_expires_in'],
]);
