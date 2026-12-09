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
$book_id = (int) ($data['book_id'] ?? 0);

if ($book_id <= 0) {
    $returnArr = array("ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Something Went Wrong!");
} else {
    $cancle_reason = strip_tags((string) ($data['cancle_reason'] ?? ''));
    $stmt = $rstate->prepare("UPDATE tbl_book SET book_status='Cancelled', cancle_reason=? WHERE id=? AND add_user_id=? AND book_status='Booked'");
    $stmt->bind_param('sii', $cancle_reason, $book_id, $uid);
    $stmt->execute();

    if ($stmt->affected_rows === 1) {
        $returnArr = array("ResponseCode" => "200", "Result" => "true", "ResponseMsg" => "Booking  Cancelled Successfully!");
    } else {
        http_response_code(404);
        $returnArr = array("ResponseCode" => "404", "Result" => "false", "ResponseMsg" => "Booking not found or can no longer be cancelled!");
    }
}
echo json_encode($returnArr);
