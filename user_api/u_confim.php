<?php 
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require dirname(dirname(__FILE__)) . '/include/estate.php';
require dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: text/json');
$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$authenticatedUid = requireAuth();
if (isset($data['uid']) && (int) $data['uid'] > 0 && (int) $data['uid'] !== $authenticatedUid) {
    errorResponse('The uid does not match the signed-in user.', 403, 'AUTH_UID_MISMATCH');
}
if((int) ($data['book_id'] ?? 0) <= 0)
{
 $returnArr = array("ResponseCode"=>"401","Result"=>"false","ResponseMsg"=>"Something Went Wrong!");    
}
else
{
	 $book_id = (int) $data['book_id'];
 $uid = $authenticatedUid;
$check_status = $rstate->query("select * from tbl_book where add_user_id=".$uid." and id=".$book_id." and book_status='Booked'")->num_rows;
if ($check_status != 0) {
    $paymentCheck = $rstate->query("SELECT b.p_method_id, p.status AS payment_status FROM tbl_book b LEFT JOIN paystack_transactions p ON p.reference=b.transaction_id AND p.uid=b.uid AND p.purpose='booking' AND p.resource_id=b.id WHERE b.id=" . (int) $book_id . " AND b.add_user_id=" . (int) $uid . " LIMIT 1")->fetch_assoc();
    if ($paymentCheck && (int) $paymentCheck['p_method_id'] === 6 && $paymentCheck['payment_status'] !== 'paid') {
        http_response_code(409);
        echo json_encode(['ResponseCode'=>'409','Result'=>'false','ResponseMsg'=>'Payment must be verified before confirming this booking.']);
        exit;
    }
}
if($check_status != 0)
{
 $table="tbl_book";
  $field = array('book_status'=>'Confirmed');
  $where = "where add_user_id=".$uid." and id=".$book_id."";
$h = new Estate();
	  $check = $h->restateupdateData_Api($field,$table,$where);
 $returnArr = array("ResponseCode"=>"200","Result"=>"true","ResponseMsg"=>"Property Booking Confirmed Successfully!");
 
 $bdata = $rstate->query("select uid from tbl_book where id=".$book_id."")->fetch_assoc();
			$udata = $rstate->query("select name from tbl_user where id=".(int) $bdata['uid']."")->fetch_assoc();
$name = $udata['name'];
$uid = $bdata['uid'];
	   


$content = array(
       "en" => $name.', Your Booking #'.$book_id.' Has Been Confirmed Successfully.'
   );
$heading = array(
   "en" => "Confirmed Successfully!!"
);

$fields = array(
'app_id' => $set['one_key'],
'included_segments' =>  array("Active Users"),
'data' => array("order_id" =>$book_id,"type"=>'normal'),
'filters' => array(array('field' => 'tag', 'key' => 'user_id', 'relation' => '=', 'value' => $bdata['uid'])),
'contents' => $content,
'headings' => $heading
);
$fields = json_encode($fields);

 
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, "https://onesignal.com/api/v1/notifications");
curl_setopt($ch, CURLOPT_HTTPHEADER, 
array('Content-Type: application/json; charset=utf-8',
'Authorization: Basic '.$set['one_hash']));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, TRUE);
curl_setopt($ch, CURLOPT_HEADER, FALSE);
curl_setopt($ch, CURLOPT_POST, TRUE);
curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, FALSE);
 
$response = curl_exec($ch);

$timestamp = date("Y-m-d H:i:s");

$title_mains = "Confirmed Successfully!!";
$descriptions = 'Booking #'.$book_id.' Has Been Confirmed Successfully.';

	   $table="tbl_notification";
  $field_values=array("uid","datetime","title","description");
  $data_values=array("$uid","$timestamp","$title_mains","$descriptions");
  
    $h = new Estate();
	   $h->restateinsertdata_Api($field_values,$data_values,$table);
	   
}
else 
{
	 $returnArr = array("ResponseCode"=>"401","Result"=>"false","ResponseMsg"=>"Property Booked Status First Required!!");    
}
}
echo json_encode($returnArr);
?>
