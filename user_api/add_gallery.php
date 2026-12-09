<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require dirname(dirname(__FILE__)) . '/include/estate.php';
require_once dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: text/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}
$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$num = function ($key) use ($data) {
    return (isset($data[$key]) && is_numeric($data[$key])) ? (int) $data[$key] : null;
};
     
	 $user_id = requireToken($data['uid'] ?? null);
	 $status = $num("status");
        $prop_id = (int) $num("prop_id");
		$cat_id = (int) $num("cat_id");
		
if ($status === null or $prop_id <= 0 or $cat_id <= 0) {
    $returnArr = array(
        "ResponseCode" => "401",
        "Result" => "false",
        "ResponseMsg" => "Something Went Wrong!"
    );
} else {
	$check_owner = $rstate->query("select p.id from tbl_property p inner join tbl_gal_cat g on g.pid=p.id and g.id=" . $cat_id . " and g.add_user_id=" . $user_id . " where p.id=" .$prop_id . " and p.add_user_id=".$user_id."")->num_rows;
if($check_owner !=0)
{
	$img = $data['img'];
 $img = str_replace('data:image/png;base64,', '', $img);
$img = str_replace(' ', '+', $img);
$datavb = base64_decode($img);
$path = 'images/gallery/'.uniqid().'.png';
$fname = dirname( dirname(__FILE__) ).'/'.$path;
file_put_contents($fname, $datavb);
$table = "tbl_gallery";
            $field_values = ["img", "status", "cat_id","pid","add_user_id"];
            $data_values = ["$path", "$status", "$cat_id","$prop_id","$user_id"];

            $h = new Estate();
            $check = $h->restateinsertdata_Api($field_values, $data_values, $table);
			$returnArr    = array(
                "ResponseCode" => "200",
                "Result" => "true",
                "ResponseMsg" => "Gallery Image Add Successfully"
            );
			}
else 
{
	$returnArr = array(
        "ResponseCode" => "401",
        "Result" => "false",
        "ResponseMsg" => "Gallery Image Add On Your Own Property!"
    );
}
	}

echo json_encode($returnArr);
?>