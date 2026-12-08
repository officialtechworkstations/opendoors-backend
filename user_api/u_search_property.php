<?php
require dirname(dirname(__FILE__)) . "/include/reconfig.php";
require_once dirname(dirname(__FILE__)) . '/include/public_input.php';
header("Content-type: text/json");
$data        = json_decode(file_get_contents("php://input"), true);
$data = publicBrowseInput($data, $rstate);
$pol         = [];
$c           = [];
$uid         = $data["uid"];
$keyword     = $data["keyword"] ?? "";
$country_id  = $data["country_id"] ?? "";
$facility    = $data['facility'] ?? [];
$price       = $data['price'] ?? '';
$is_featured = $data['is_featured'] ?? '';

if (($keyword == "" && $price == "" && empty($facility)) or $uid == "" or $country_id == "") {
    $returnArr = [
        "ResponseCode" => "401",
        "Result"       => "false",
        "data"         => $data,
        "ResponseMsg"  => "Something Went Wrong!",
        "search_data"  => [
            "keyword"    => $keyword,
            "price"      => $price,
            "facility"   => $facility,
            "uid"        => $uid,
            "country_id" => $country_id,
        ],
    ];
} else {
    try {
        $fp = [];
        $f  = [];

        $additional_query = '';
        if (is_array($facility)) {
            foreach ($facility as $value) {
                if ($value) {
                    $additional_query .= ' AND FIND_IN_SET(' . ($value) . ', facility) > 0';
                }
            }
        } elseif (is_string($facility) && $facility !== '') {
            $additional_query .= ' AND FIND_IN_SET(' . ($facility) . ', facility) > 0';
        }

        if ($price) {
            $additional_query .= ' AND price <= ' . $price;
        }

        if ($is_featured) {
            $additional_query .= ' AND `is_featured` = 1';
        }
        if ($uid != 0) {
            $additional_query .= ' AND `add_user_id` != ' . $uid;
        }

        $facility_search_query = "";
        if (!empty($keyword)) {
            $fac_esc = $keyword;
            $fac_sel = $rstate->query("SELECT id FROM `tbl_facility` WHERE `title` COLLATE utf8mb4_general_ci LIKE '%" . $fac_esc . "%'");
            if ($fac_sel && $fac_sel->num_rows > 0) {
                while ($fac_row = $fac_sel->fetch_assoc()) {
                    $facility_search_query .= " OR FIND_IN_SET(" . $fac_row['id'] . ", `facility`) > 0";
                }
            }
        }

        $sel = $rstate->query($property_query = "SELECT * FROM `tbl_property`
                            WHERE (
                                    `title` COLLATE utf8mb4_general_ci LIKE '%" . $keyword . "%'
                                    OR `city` LIKE '%" . $keyword . "%'
                                    OR `address` LIKE '%" . $keyword . "%'
                                    " . $facility_search_query . "
                                )
                                AND `country_id`= " . $country_id . "
                                AND `status` = 1
								AND `deleted_at` IS NULL
                                AND `is_sell` = 0 "
            . $additional_query
        );

        if ($sel->num_rows > 0) {
            $row = $sel->fetch_assoc();

            do {
                $fp["id"]    = $row["id"];
                $fp["title"] = $row["title"];
                $checkrate   = $rstate->query("SELECT *  FROM tbl_book where prop_id=" . $row["id"] . " and book_status='Completed' and total_rate !=0")->num_rows;
                if ($checkrate != 0) {
                    $rdata_rest = $rstate->query("SELECT sum(total_rate)/count(*) as rate_rest FROM tbl_book where prop_id=" . $row["id"] . " and book_status='Completed' and total_rate !=0")->fetch_assoc();
                    $fp["rate"] = number_format((float) $rdata_rest["rate_rest"], 0, ".", "");
                } else {
                    $fp["rate"] = $row["rate"];
                }
                $fp["buyorrent"]     = $row["pbuysell"];
                $fp["plimit"]        = $row["plimit"];
                $fp["city"]          = $row["city"];
                $fp["image"]         = $row["image"];
                $fp["property_type"] = $row["ptype"];
                $fp["price"]         = $row["price"];
                $fp["address"]       = $row["address"];
                $fp["IS_FAVOURITE"]  = $rstate->query(
                    "select * from tbl_fav where uid=" .
                    $uid .
                    " and property_id=" .
                    $row["id"] .
                    ""
                )->num_rows;
                $f[] = $fp;
            } while ($row = $sel->fetch_assoc());
        }
    } catch (\Throwable $th) {
        //throw $th;
        echo json_encode([
            "search_propety" => $f,
            "ResponseCode"   => "200",
            "Result"         => "false",
            "ResponseMsg"    => "Search Property Not Founded!",
        ]);
        exit;
    }

    if (empty($f)) {
        $returnArr = [
            "search_propety" => $f,
            "ResponseCode"   => "200",
            "Result"         => "false",
            "ResponseMsg"    => "Search Property Not Founded!",
        ];
    } else {
        $returnArr = [
            "search_propety" => $f,
            "ResponseCode"   => "200",
            "Result"         => "true",
            "ResponseMsg"    => "Property List Founded!",
        ];
    }
}
echo json_encode($returnArr);
exit;
