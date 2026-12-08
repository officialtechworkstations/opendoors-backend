<?php 
require dirname( dirname(__FILE__) ).'/include/reconfig.php';
require_once dirname( dirname(__FILE__) ).'/include/bookings.php';
header('Content-type: text/json');
$data = json_decode(file_get_contents('php://input'), true);
$pol = array();
$c = array();
$pro_id  = (int) ($data['pro_id'] ?? 0);
$check_in = (string) ($data['check_in'] ?? '');
$check_out = (string) ($data['check_out'] ?? '');
$validDate = function ($value) {
	$date = DateTime::createFromFormat('Y-m-d', $value);
	return $date && $date->format('Y-m-d') === $value;
};
if($pro_id <= 0 or ! $validDate($check_in) or ! $validDate($check_out))
{
	$returnArr = array("ResponseCode"=>"401","Result"=>"false","ResponseMsg"=>"Something Went Wrong!");
}
else 
{
	
 if ($check_out <= $check_in || bookingConflictExists($rstate, $pro_id, $check_in, $check_out)) {
        $returnArr = array(
            "ResponseCode" => "401",
            "Result" => "false",
            "ResponseMsg" => "That Date Range Already Booked!"
        );
    }
else 
{
	$returnArr = array(
            "ResponseCode" => "200",
            "Result" => "true",
            "ResponseMsg" => "That Date Range Available!"
        );
}	
}
echo json_encode($returnArr);
?>