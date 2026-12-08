<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require_once dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: text/json');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(["ResponseCode" => "405", "Result" => "false", "ResponseMsg" => "Method not allowed."]);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];

$uid = requireAuth();

if (isset($data['uid']) && (string) $data['uid'] !== '' && (int) $data['uid'] !== $uid) {
    http_response_code(403);
    echo json_encode(["ResponseCode" => "403", "Result" => "false", "ResponseMsg" => "You can only delete your own account."]);
    exit;
}

$rstate->begin_transaction();
try {
    $stmt = $rstate->prepare('UPDATE tbl_user SET status=0 WHERE id=? LIMIT 1');
    $stmt->bind_param('i', $uid);
    $stmt->execute();

    $stmt = $rstate->prepare('DELETE FROM tbl_auth_tokens WHERE uid=?');
    $stmt->bind_param('i', $uid);
    $stmt->execute();

    $rstate->commit();
    $returnArr = ["ResponseCode" => "200", "Result" => "true", "ResponseMsg" => "Account Delete Successfully!!"];
} catch (Throwable $e) {
    $rstate->rollback();
    error_log('acc_delete failed for user ' . $uid . ': ' . $e->getMessage());
    http_response_code(500);
    $returnArr = ["ResponseCode" => "500", "Result" => "false", "ResponseMsg" => "Account could not be deleted. Please try again."];
}

echo json_encode($returnArr);
