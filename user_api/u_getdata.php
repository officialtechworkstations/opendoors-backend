 <?php
	require dirname(dirname(__FILE__)) . '/include/reconfig.php';
	require_once dirname(dirname(__FILE__)) . '/include/auth.php';
	require_once dirname(dirname(__FILE__)) . '/include/bookings.php';
	header('Content-type: text/json');
	$data = json_decode(file_get_contents('php://input'), true);
	$data = is_array($data) ? $data : [];

	$uid = requireToken($data['uid'] ?? null);
	if ($uid <= 0) {
		$returnArr = ["ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Something Went wrong  try again !"];
	} else {
		$count = $rstate->query("select * from tbl_user where id=" . $uid . "")->num_rows;
		if ($count != 0) {
			$wallet    = $rstate->query("select * from tbl_user where id=" . $uid . "")->fetch_assoc();
			$referrals = referralsEnabled();
			$returnArr = ["ResponseCode" => "200", "Result" => "true", "ResponseMsg" => "Wallet Balance Get Successfully!", "code" => $wallet['refercode'], "signupcredit" => $referrals ? koboToNaira(referralRefereeDiscountKobo()) : "0", "refercredit" => $referrals ? koboToNaira(referralReferrerCreditKobo()) : "0", "referral_enabled" => $referrals, "tax" => "0"];
		} else {
			$returnArr = ["ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Not Exist User!"];
		}
	}
echo json_encode($returnArr);
exit;