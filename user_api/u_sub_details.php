<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require dirname(dirname(__FILE__)) . '/include/estate.php';
require_once dirname(dirname(__FILE__)) . '/include/subscriptions.php';
require_once dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: text/json');
$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$auth_uid = requireToken($data['uid'] ?? null);

if ($auth_uid <= 0) {
    $returnArr = array(
        "ResponseCode" => "401",
        "Result" => "false",
        "ResponseMsg" => "Something Went Wrong!"
    );
} else {
	
	$uid = $auth_uid;
	expireLapsedSubscription($rstate, $uid);
	$check = $rstate->query("select * from plan_purchase_history where uid=".$uid."");
$op = array();
while($row = $check->fetch_assoc())
{
		$op[] = $row;
}

	$getstatus = $rstate->query("select * from tbl_user where id=".$uid." and is_subscribe=1")->num_rows;
	
$returnArr = array("Subscribedetails"=>$op,"is_subscribe"=>$getstatus,"ResponseCode"=>"200","Result"=>"true","ResponseMsg"=>"Subscibe Information Get Successfully!!");
}

echo json_encode($returnArr);
?>