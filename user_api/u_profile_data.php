<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require dirname(dirname(__FILE__)) . '/include/estate.php';
require_once dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: text/json');
$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$auth_uid = requireToken($data['uid'] ?? null);
if ($auth_uid <= 0) {
    $returnArr = [
        "ResponseCode" => "401",
        "Result" => "false",
        "ResponseMsg" => "User data not found",
    ];
} else {
    $uid = $auth_uid;
    $stmt = $rstate->prepare('SELECT * FROM tbl_user WHERE id=? LIMIT 1');
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $user_data = $stmt->get_result()->fetch_assoc();
    if (! $user_data) {
        $returnArr = [
            "ResponseCode" => "401",
            "Result" => "false",
            "ResponseMsg" => "User data not found",
        ];
    } else {
        $returnArr = [
            "ResponseCode" => "200",
            "Result" => "true",
            "ResponseMsg" => "User data found",
            "data" => [
                "name" => $user_data['name'],
                "ccode" => $user_data['ccode'],
                "mobile" => $user_data['mobile'],
                "email" => $user_data['email'],
                "gender" => ($user_data['gender'] ?? '') === '' ? null : $user_data['gender'],
                "refercode" => $user_data['refercode'],
                "pro_pic" => $user_data['pro_pic'] ?? '',
                "is_subscribe" => $user_data["is_subscribe"],
                "accept_newsletter" => $user_data["accept_newsletter"] ?? 0,
            ],
        ];
    }
}

echo json_encode($returnArr);
exit;
