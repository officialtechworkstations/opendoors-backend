<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require_once dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: text/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$changingPassword = (string) ($data['password'] ?? '') !== '';
$uid = $changingPassword ? requireAuth() : requireAuth($data['uid'] ?? null);

if ($changingPassword && isset($data['uid']) && (int) $data['uid'] > 0 && (int) $data['uid'] !== $uid) {
    errorResponse('The uid does not match the signed-in user.', 403, 'AUTH_UID_MISMATCH');
}

$name = trim(strip_tags((string) ($data['name'] ?? '')));

if ($name == '') {
    $returnArr = array("ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Something Went Wrong!");
} else {
    $stmt = $rstate->prepare('SELECT id FROM tbl_user WHERE id=? LIMIT 1');
    $stmt->bind_param('i', $uid);
    $stmt->execute();

    if (! $stmt->get_result()->fetch_assoc()) {
        $returnArr = array("ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "User Not Exist!!!!");
    } else {
        if ($changingPassword) {
            $password = password_hash(strip_tags((string) $data['password']), PASSWORD_BCRYPT);
            $stmt = $rstate->prepare('UPDATE tbl_user SET name=?, password=? WHERE id=?');
            $stmt->bind_param('ssi', $name, $password, $uid);
        } else {
            $stmt = $rstate->prepare('UPDATE tbl_user SET name=? WHERE id=?');
            $stmt->bind_param('si', $name, $uid);
        }
        $stmt->execute();

        $stmt = $rstate->prepare('SELECT * FROM tbl_user WHERE id=?');
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $c = $stmt->get_result()->fetch_assoc();

        $returnArr = array("UserLogin" => publicUserData($c), "ResponseCode" => "200", "Result" => "true", "ResponseMsg" => "Profile Update successfully!");
    }
}

echo json_encode($returnArr);
exit;
