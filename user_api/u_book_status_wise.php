<?php 
require dirname( dirname(__FILE__) ).'/include/reconfig.php';
require_once dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: text/json');
$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$uid = requireToken($data['uid'] ?? null);
$pol = array();
$c = array();
$status = $data['status'] ?? '';
if($status == '')
{
	$returnArr = array("ResponseCode"=>"401","Result"=>"false","ResponseMsg"=>"Something Went Wrong!");
}
else 
{
	$fp = array();
	$wow = array();
	if($status == 'active')
	{
		$bd = $rstate->query("select * from tbl_book where uid=".$uid." and book_status!='Completed' and book_status!='Cancelled' and payment_status IN ('paid','legacy') order by id desc");
	}
	else 
	{
		$bd = $rstate->query("select * from tbl_book where uid=".$uid." and (book_status='Completed' or book_status='Cancelled') and payment_status IN ('paid','legacy') order by id desc");
	}
	while($row = $bd->fetch_assoc())
	{
	$fp['book_id'] = $row['id'];
	$fp['prop_id'] = $row['prop_id'];
$fp['prop_img'] = $row['prop_img'];
$fp['prop_title'] = $row['prop_title'];	
$fp['book_status'] = $row['book_status'];
$fp['prop_price'] = $row['prop_price'];
$fp['p_method_id'] = $row['p_method_id'];
		$fp['total_day'] = $row['total_day'];
		
		$checkrate = $rstate->query("SELECT *  FROM tbl_book where prop_id=".(int) $row['prop_id']." and book_status='Completed' and total_rate !=0")->num_rows;
		if($checkrate !=0)
		{
			$rdata_rest = $rstate->query("SELECT sum(total_rate)/count(*) as rate_rest FROM tbl_book where prop_id=".(int) $row['prop_id']." and book_status='Completed' and total_rate !=0")->fetch_assoc();
			$fp['total_rate'] = number_format((float)$rdata_rest['rate_rest'], 0, '.', '');
		}
		else 
		{
		$fp['total_rate'] = "5";
		}
		$fp['book_status'] = $row['book_status'];
		$wow[] = $fp;
	}
	$returnArr = array("statuswise"=>$wow,"ResponseCode"=>"200","Result"=>"true","ResponseMsg"=>"Status Wise Property Details Founded!");
}
echo json_encode($returnArr);
?>