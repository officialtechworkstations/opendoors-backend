<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require_once dirname(dirname(__FILE__)) . '/include/public_input.php';
require_once dirname(dirname(__FILE__)) . '/include/locations.php';
header('Content-type: text/json');
$data = json_decode(file_get_contents('php://input') , true);
$data = publicBrowseInput($data, $rstate);
$pol = array();
$c = array();
$pro_id = $data['pro_id'] ?? '';
$uid = $data['uid'];
if ($pro_id == '' or $uid == '') {
    $returnArr = array(
        "ResponseCode" => "401",
        "Result" => "false",
        "ResponseMsg" => "Something Went Wrong!"
    );
} else {
    $fp = array();
    $f = array();
    $v = array();
    $vr = array();
    $po = array();
    $sel = $rstate->query("select * from tbl_property where id=" . $pro_id . " and deleted_at IS NULL")->fetch_assoc();
    if (empty($sel)) {
        echo json_encode(["ResponseCode" => "404", "Result" => "false", "ResponseMsg" => "Property not found!"]);
        exit;
    }

    $vr[] = array(
        'image' => $sel['image'],
        'is_panorama' => "0"
    );

    $get_extra = $rstate->query("select img,pano from tbl_extra where pid=" . $sel['id'] . "");

	if ($get_extra->num_rows > 0) {
		while ($rk = $get_extra->fetch_assoc()) {
			array_push($vr, array(
				'image' => $rk['img'],
				'is_panorama' => $rk['pano']
			));
		}
	}

    $fp['id'] = $sel['id'];
    $fp['user_id'] = $sel['add_user_id'];
    $fp['title'] = $sel['title'];
    $checkrate = $rstate->query("SELECT *  FROM tbl_book where prop_id=" . $sel['id'] . " and book_status='Completed' and total_rate !=0")->num_rows;

    if ($checkrate > 0) {
        $rdata_rest = $rstate->query("SELECT sum(total_rate)/count(*) as rate_rest FROM tbl_book where prop_id=" . $sel['id'] . " and book_status='Completed' and total_rate !=0")->fetch_assoc();
        $fp['rate'] = number_format((float)$rdata_rest['rate_rest'], 2, '.', '');
    } else {
        $fp['rate'] = $sel['rate'];
    }

    $fp['city'] = $sel['city'];
    $fp['image'] = $vr;
    $fp['property_type'] = $sel['ptype'];
    $prop = $rstate->query("select title from tbl_category where id=" . $sel['ptype'] . "")->fetch_assoc();
    $fp['property_title'] = $prop['title'];
    $fp['price'] = $sel['price'];
    $fp['buyorrent'] = $sel['pbuysell'];
    $fp['is_enquiry'] = $rstate->query("select * from tbl_enquiry where prop_id=" . $sel['id'] . " and uid=" . $uid . "")->num_rows;
    $fp['address'] = $sel['address'];
    $fp['beds'] = $sel['beds'];

    if ($sel['add_user_id'] == 0) {
        $fp['owner_image'] = 'images/property/owner.jpg';
        $fp['owner_name'] = 'Host';
    } else {
        $udata = $rstate->query("select pro_pic,name from tbl_user where id=" . $sel['add_user_id'] . "")->fetch_assoc();
        $fp['owner_image'] = (empty($udata['pro_pic'])) ? 'images/property/owner.jpg' : $udata['pro_pic'];
        $fp['owner_name'] = $udata['name'];
    }

    $fp['bathroom'] = $sel['bathroom'];
    $fp['sqrft'] = $sel['sqrft'];
    $fp['description'] = $sel['description'];
    $fp['location'] = locationForProperty($rstate, $sel);
    $fp['latitude'] = $sel['latitude'];
    // Host phone visibility: the owner always sees their own number; other
    // users see it per the admin-configured mode (full / partial / hidden).
    if ($sel['add_user_id'] == $uid) {
        $fp['mobile'] = $sel['mobile'];
    } else {
        $fp['mobile'] = maskHostMobile($sel['mobile'], $set['host_mobile_display'] ?? 'full');
    }
    $fp['plimit'] = $sel['plimit'];
    $fp['longtitude'] = $sel['longtitude'];
    $fp['party_allowed'] = $sel['party_allowed'];
    $fp['party_cost'] = $sel['party_cost'];
    $fp['caution_fee'] = $sel['caution_fee'];
    $fp['IS_FAVOURITE'] = $rstate->query("select * from tbl_fav where uid=" . $uid . " and property_id=" . $sel['id'] . "")->num_rows;

    $facilityIds = implode(',', array_filter(array_map('intval', explode(',', (string) $sel['facility']))));
    $fac = $rstate->query("select img,title from tbl_facility where id IN(" . ($facilityIds !== '' ? $facilityIds : '0') . ")");

	if ($fac->num_rows) {
		while ($row = $fac->fetch_assoc()) {
			$f[] = $row;
		}
	}

    $gal = $rstate->query("select img from tbl_gallery where pid=" . $sel['id'] . " limit 5");

	if ($gal->num_rows) {
		while ($rows = $gal->fetch_assoc()) {
			$v[] = $rows['img'];
		}
	}

    $reel_data = null;
    $is_owner   = ((int)$sel['add_user_id'] === (int)$uid);

    if ($is_owner) {
        // Property owner sees the reel at any processing status
        $reel_q = $rstate->query(
            "SELECT id, prop_id, video_path, thumbnail_path, status, processing_error
             FROM tbl_reels
             WHERE prop_id = " . intval($sel['id']) . "
             LIMIT 1"
        );
    } else {
        // Public users only see ready reels
        $reel_q = $rstate->query(
            "SELECT id, prop_id, video_path, thumbnail_path, status, processing_error
             FROM tbl_reels
             WHERE prop_id = " . intval($sel['id']) . " AND status = 1
             LIMIT 1"
        );
    }

    if ($reel_q && $reel_q->num_rows > 0) {
        $reel_data = reelToArray($reel_q->fetch_assoc());
    }
    $fp['reel'] = $reel_data;

    $count_review = $rstate->query("select * from tbl_book where prop_id=" . $pro_id . " and book_status='Completed' and is_rate=1 order by id desc")->num_rows;
    $bov = array();
    $kol = array();
    $rev = $rstate->query("select * from tbl_book where prop_id=" . $pro_id . " and book_status='Completed' and is_rate=1 order by id desc limit 3");
	if ($rev->num_rows) {
		while ($k = $rev->fetch_assoc()) {
			$udata = $rstate->query("select * from tbl_user where id=" . $k['uid'] . "")->fetch_assoc();
			$bov['user_img'] = $udata['pro_pic'];
			$bov['user_title'] = $udata['name'];
			$bov['user_rate'] = $k['total_rate'];
			$bov['user_desc'] = $k['rate_text'];
			$kol[] = $bov;
	
		}
	}

    $returnArr = array(
        "share_url" => "https://links.opendoorsapp.com/properties/" . $pro_id,
        "propetydetails" => $fp,
        "facility" => $f,
        "gallery" => $v,
        "reviewlist" => $kol,
        "total_review" => $count_review,
        "ResponseCode" => "200",
        "Result" => "true",
        "ResponseMsg" => "Property Details Founded!"
    );
}
echo json_encode($returnArr);
exit;
