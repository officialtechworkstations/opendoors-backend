<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require_once dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];

$uid = requireAuth($data['uid'] ?? null);

if ($uid <= 0) {
    $returnArr = [
        "ResponseCode" => "401",
        "Result"       => "false",
        "ResponseMsg"  => "Something went wrong. Try again!",
    ];
} else {
    $user_query = $rstate->query("SELECT * FROM tbl_user WHERE id = {$uid} LIMIT 1");

    if ($user_query && $user_query->num_rows != 0) {

        $user      = $user_query->fetch_assoc();
        $new_value = $user['accept_newsletter'] == 1 ? 0 : 1;

        $update_query = $rstate->query("UPDATE tbl_user SET accept_newsletter = {$new_value} WHERE id = {$uid}");

        if ($update_query) {
            oneSignalNewsLetterSubscription($uid, $new_value == 1, ['email' => trim($user['email'])]);

            $returnArr = [
                "ResponseCode"      => "200",
                "Result"            => "true",
                "ResponseMsg"       => "Newsletter preference updated successfully!",
                "accept_newsletter" => $new_value
            ];
        } else {
            $returnArr = [
                "ResponseCode" => "401",
                "Result"       => "false",
                "ResponseMsg"  => "Failed to update newsletter preference!",
            ];
        }
    } else {
        $returnArr = [
            "ResponseCode" => "401",
            "Result"       => "false",
            "ResponseMsg"  => "User does not exist!",
        ];
    }
}
echo json_encode($returnArr);
exit;
