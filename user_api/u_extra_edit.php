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
		$record_id = (int) $num('record_id');
		$is_panorama = $num('is_panorama');
if ($status === null or $prop_id <= 0 or $record_id <= 0 or $is_panorama === null) {
    $returnArr = array(
        "ResponseCode" => "401",
        "Result" => "false",
        "ResponseMsg" => "Something Went Wrong!"
    );
} else {
	$check_owner = $rstate->query("select * from tbl_property where id=" . $prop_id . " and add_user_id=".$user_id."")->num_rows;
if($check_owner !=0)
{
	$check_record = $rstate->query("select * from tbl_extra where pid=" . $prop_id . " and add_user_id=".$user_id." and id=" . $record_id . "")->num_rows;
	if($check_record !=0)
{
	if($data['img'] == '0')
	{
		
                $stmt = $rstate->prepare("UPDATE tbl_extra SET status=?, pid=?, pano=? WHERE id=? AND add_user_id=?");
                $stmt->bind_param("iiiii", $status, $prop_id, $is_panorama, $record_id, $user_id);
                $stmt->execute();
			$returnArr    = array(
                "ResponseCode" => "200",
                "Result" => "true",
                "ResponseMsg" => "Extra Image Update Successfully"
            );
	}
	else 
	{
	$img = $data['img'];
 $img = str_replace('data:image/png;base64,', '', $img);
$img = str_replace(' ', '+', $img);
$datavb = base64_decode($img);
$path = 'images/property/'.uniqid().'.png';
$fname = dirname( dirname(__FILE__) ).'/'.$path;
file_put_contents($fname, $datavb);
                $stmt = $rstate->prepare("UPDATE tbl_extra SET status=?, img=?, pid=?, pano=? WHERE id=? AND add_user_id=?");
                $stmt->bind_param("isiiii", $status, $path, $prop_id, $is_panorama, $record_id, $user_id);
                $stmt->execute();
			$returnArr    = array(
                "ResponseCode" => "200",
                "Result" => "true",
                "ResponseMsg" => "Extra Image Update Successfully"
            );
	}
			}

else 
{
	$returnArr = array(
        "ResponseCode" => "401",
        "Result" => "false",
        "ResponseMsg" => "Extra Image Update On Your Own Property!"
    );
}
}
else 
{
	$returnArr = array(
        "ResponseCode" => "401",
        "Result" => "false",
        "ResponseMsg" => "Extra Image Update On Your Own Property!"
    );
}
	}

echo json_encode($returnArr);
?>