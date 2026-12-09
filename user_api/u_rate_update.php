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
$total_rate = $data['total_rate'] ?? '';
$rate_text = strip_tags((string) ($data['rate_text'] ?? ''));

if ($book_id <= 0 || $total_rate === '' || $rate_text === '') {
    $returnArr = array("ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Something Went Wrong!");
} elseif (! is_numeric($total_rate) || (float) $total_rate < 1 || (float) $total_rate > 5) {
    $returnArr = array("ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Rating must be between 1 and 5!");
} else {
    $rate = (float) $total_rate;
    $stmt = $rstate->prepare("UPDATE tbl_book SET total_rate=?, rate_text=?, is_rate=1 WHERE id=? AND uid=?");
    $stmt->bind_param('dsii', $rate, $rate_text, $book_id, $uid);
    $stmt->execute();

    $stmt = $rstate->prepare("SELECT id FROM tbl_book WHERE id=? AND uid=? LIMIT 1");
    $stmt->bind_param('ii', $book_id, $uid);
    $stmt->execute();

    if ($stmt->get_result()->fetch_assoc()) {
        $returnArr = array("ResponseCode" => "200", "Result" => "true", "ResponseMsg" => "Rate Updated Successfully!!!");
    } else {
        http_response_code(404);
        $returnArr = array("ResponseCode" => "404", "Result" => "false", "ResponseMsg" => "Booking not found!");
    }
}
echo json_encode($returnArr);
