<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require_once dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: text/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	errorResponse('Method Not Allowed. Expected POST.', 405);
}

$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$owner_id = requireAuth();

if (isset($data['owner_id']) && (int) $data['owner_id'] > 0 && (int) $data['owner_id'] !== $owner_id) {
	errorResponse('The owner_id does not match the signed-in user.', 403, 'AUTH_UID_MISMATCH');
}

$field = function ($key) use ($data) {
	return trim(strip_tags((string) ($data[$key] ?? '')));
};

$amt = $data['amt'] ?? '';
$r_type = $field('r_type');

if ($amt === '' || $r_type === '') {
	$returnArr = array("ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Something Went Wrong!");
} elseif (! in_array($r_type, ['UPI', 'BANK Transfer', 'Paypal'], true)) {
	$returnArr = array("ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Select a valid withdrawal method!");
} elseif (! is_numeric($amt) || (float) $amt <= 0 || floor((float) $amt) != (float) $amt) {
	$returnArr = array("ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Enter a valid withdrawal amount in whole naira!");
} else {
	$amount = (int) $amt;
	$acc_number = $field('acc_number');
	$bank_name = $field('bank_name');
	$bank_code = $field('bank_code');
	$acc_name = $field('acc_name');
	$upi_id = $field('upi_id');
	$paypal_id = $field('paypal_id');

	$rstate->begin_transaction();
	try {
		$stmt = $rstate->prepare('SELECT id FROM tbl_user WHERE id=? FOR UPDATE');
		$stmt->bind_param('i', $owner_id);
		$stmt->execute();
		$stmt->get_result();

		$stmt = $rstate->prepare("SELECT COALESCE(SUM(COALESCE(host_earning, total)), 0) AS full_total FROM tbl_book WHERE book_status='Completed' AND add_user_id=? AND p_method_id!=2 AND payment_status IN ('paid','legacy')");
		$stmt->bind_param('i', $owner_id);
		$stmt->execute();
		$sales = (float) $stmt->get_result()->fetch_assoc()['full_total'];

		$stmt = $rstate->prepare('SELECT COALESCE(SUM(amt), 0) AS full_payout FROM payout_setting WHERE owner_id=?');
		$stmt->bind_param('i', $owner_id);
		$stmt->execute();
		$payout = (float) $stmt->get_result()->fetch_assoc()['full_payout'];

		$bs = round($sales - $payout, 2);

		if ($amount > floatval($set['wlimit'])) {
			$returnArr = array("ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "You can't Withdraw Above Your Withdraw Limit!");
		} elseif ($amount > $bs) {
			$returnArr = array("ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "You can't Withdraw Above Your Earning!");
		} else {
			$timestamp = date("Y-m-d H:i:s");
			$status = 'pending';
			$stmt = $rstate->prepare('INSERT INTO payout_setting (owner_id, amt, status, r_date, r_type, acc_number, bank_name, bank_code, acc_name, upi_id, paypal_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
			$stmt->bind_param('iisssssssss', $owner_id, $amount, $status, $timestamp, $r_type, $acc_number, $bank_name, $bank_code, $acc_name, $upi_id, $paypal_id);
			$stmt->execute();
			$returnArr = array("ResponseCode" => "200", "Result" => "true", "ResponseMsg" => "Payout Request Submit Successfully!!");
		}

		$rstate->commit();
	} catch (Throwable $e) {
		$rstate->rollback();
		error_log('request_withdraw failed for user ' . $owner_id . ': ' . $e->getMessage());
		http_response_code(500);
		$returnArr = array("ResponseCode" => "500", "Result" => "false", "ResponseMsg" => "Payout request could not be submitted. Please try again.");
	}
}
echo json_encode($returnArr);
