<?php 
require dirname( dirname(__FILE__) ).'/include/reconfig.php';
require_once dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: text/json');
$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$uid = requireToken($data['uid'] ?? null);
$pol = array();
$c = array();
$book_id  = (int) ($data['book_id'] ?? 0);
if($book_id <= 0)
{
	$returnArr = array("ResponseCode"=>"401","Result"=>"false","ResponseMsg"=>"Something Went Wrong!");
}
else 
{
$fp = array();
$f = array();
$v = array();
$vr=array();
$po = array();
$sel = $rstate->query("select * from tbl_book where id=".$book_id." and (uid=".$uid." or (add_user_id=".$uid." and payment_status IN ('paid','legacy')))")->fetch_assoc();
if (! $sel) {
	http_response_code(404);
	echo json_encode(array("ResponseCode"=>"404","Result"=>"false","ResponseMsg"=>"Booking not found!"));
	exit;
}

		$fp['book_id'] = $book_id;
		$fp['prop_id'] = $sel['prop_id'];
		$fp['uid'] = $sel['uid'];
		$fp['book_date'] = $sel['book_date'];
		$fp['check_in'] = $sel['check_in'];
		$fp['check_out'] = $sel['check_out'];
		$prop = $rstate->query("select title from tbl_payment_list where id=".(int) $sel['p_method_id']."")->fetch_assoc();
		$fp['payment_title'] = $prop['title'];
		$fp['subtotal'] = $sel['subtotal'];
		$fp['total'] = $sel['total'];
		$fp['payment_status'] = $sel['payment_status'];
		$fp['hold_expires_at'] = $sel['hold_expires_at'];
		$fp['guest_payment'] = $sel['guest_payment'] ?? $sel['total'];
		$fp['referral_discount'] = $sel['referral_discount'];
		if ((int) $sel['add_user_id'] === (int) $uid) {
			$fp['commission_rate'] = $sel['commission_rate'];
			$fp['platform_commission'] = $sel['platform_commission'];
			$fp['host_earning'] = $sel['host_earning'] ?? $sel['total'];
		}
		$fp['tax'] = $sel['tax'];
		$fp['cou_amt'] = $sel['cou_amt'];
		$fp['wall_amt'] = $sel['wall_amt'];
		$fp['transaction_id'] = $sel['transaction_id'];
		$fp['p_method_id'] = $sel['p_method_id'];
		$fp['add_note'] = $sel['add_note'];
		$fp['book_status'] = $sel['book_status'];
		$fp['check_intime'] = $sel['check_intime'];
		$fp['noguest'] = $sel['noguest'];
		$fp['check_outtime'] = $sel['check_outtime'];
		$fp['book_for'] = $sel['book_for'];
		$fp['is_rate'] = $sel['is_rate'];
		$fp['total_rate'] = empty($sel['total_rate'])? '':$sel['total_rate'];
		$fp['rate_text'] = empty($sel['rate_text'])? '':$sel['rate_text'];
		$fp['prop_price'] = $sel['prop_price'];
		$fp['total_day'] = $sel['total_day'];
		$fp['cancle_reason'] = empty($sel['cancle_reason'])?'':$sel['cancle_reason'];
	if($sel['book_for'] == 'other')
	{
		$person_details = $rstate->query("select * from tbl_person_record where book_id=".$book_id."")->fetch_assoc();
		$fp['fname'] = $person_details['fname'];
		$fp['lname'] = $person_details['lname'];
		$fp['gender'] = $person_details['gender'];
		$fp['email'] = $person_details['email'];
		$fp['mobile'] = $person_details['mobile'];
		$fp['ccode'] = $person_details['ccode'];
		$fp['country'] = $person_details['country'];
	}
	else 
	{
	$fp['fname'] = '';
		$fp['lname'] = '';
		$fp['gender'] = '';
		$fp['email'] = '';
		$fp['mobile'] = '';
		$fp['ccode'] = '';
		$fp['country'] = '';
	}
$returnArr = array("bookdetails"=>$fp,"ResponseCode"=>"200","Result"=>"true","ResponseMsg"=>"Book Property Details Founded!");
}
echo json_encode($returnArr);
?>