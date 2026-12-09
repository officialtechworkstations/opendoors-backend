<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require_once dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: text/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$uid = requireToken($data['uid'] ?? null);

if (($data['img'] ?? '') == '') {
    $returnArr = array("ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Something Went Wrong!");
} else {
    $img = $data['img'];
    $img = str_replace('data:image/png;base64,', '', $img);
    $img = str_replace(' ', '+', $img);
    $path = 'images/profile/' . uniqid() . '.png';
    file_put_contents(dirname(dirname(__FILE__)) . '/' . $path, base64_decode($img));

    $stmt = $rstate->prepare('UPDATE tbl_user SET pro_pic=? WHERE id=?');
    $stmt->bind_param('si', $path, $uid);
    $stmt->execute();

    $stmt = $rstate->prepare('SELECT * FROM tbl_user WHERE id=?');
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $c = $stmt->get_result()->fetch_assoc();

    $returnArr = array("UserLogin" => publicUserData($c), "ResponseCode" => "200", "Result" => "true", "ResponseMsg" => "Profile Image Upload Successfully!!");
}
echo json_encode($returnArr);
