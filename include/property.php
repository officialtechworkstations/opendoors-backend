<?php
require_once "reconfig.php";
require "estate.php";
require_once __DIR__ . "/admin_auth.php";
require_once __DIR__ . "/locations.php";

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && empty($_POST) && empty($_FILES) && (int) ($_SERVER["CONTENT_LENGTH"] ?? 0) > 0) {
    http_response_code(413);
    echo json_encode([
        "ResponseCode" => "413",
        "Result" => "false",
        "title" => "The upload is larger than this server accepts (" . ini_get("post_max_size") . "). Ask the server admin to raise the upload limit to at least 6MB.",
        "message" => "",
        "action" => "",
    ]);
    exit;
}

if (isset($_POST["type"]) && $_POST["type"] !== "login") {
    requireAdminSessionJson();
}

if (isset($_POST["type"])) {
    if ($_POST["type"] == "login") {
        $username = $_POST["username"];
        $password = $_POST["password"];
        $stype = $_POST["stype"];

        if ($stype == "Admin") {
            $h = new Estate();

            $count = $h->restatelogin($username, $password, "admin");
            if ($count != 0) {
                session_regenerate_id(true);
                $_SESSION["restatename"] = $username;
                $_SESSION["stype"] = "Admin";
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Login Successfully!",
                    "message" => "welcome admin!!",
                    "action" => "dashboard.php",
                ];
            } else {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "false",
                    "title" => "Please Use Valid Data!!",
                    "message" => "welcome admin!!",
                    "action" => "index.php",
                ];
            }
        } else {
            $h = new Estate();

            $count = $h->restatelogin($username, $password, "tbl_staff");
            if ($count != 0) {
                session_regenerate_id(true);
                $_SESSION["restatename"] = $username;
                $_SESSION["stype"] = "Staff";
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Login Successfully!",
                    "message" => "welcome admin!!",
                    "action" => "dashboard.php",
                ];
            } else {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "false",
                    "title" => "Please Use Valid Data!!",
                    "message" => "welcome admin!!",
                    "action" => "index.php",
                ];
            }
        }
    } elseif ($_POST["type"] == "add_code") {
        $okey = $_POST["status"];
        $title = $rstate->real_escape_string($_POST["title"]);

        $table = "tbl_code";
        $field_values = ["ccode", "status"];
        $data_values = ["$title", "$okey"];

        $h = new Estate();
        $check = $h->restateinsertdata($field_values, $data_values, $table);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Country Code Add Successfully!!",
                "message" => "Country Code section!",
                "action" => "list_code.php",
            ];
        }
    } elseif ($_POST["type"] == "edit_code") {
        $okey = $_POST["status"];
        $title = $rstate->real_escape_string($_POST["title"]);
        $id = $_POST["id"];
        $table = "tbl_code";
        $field = ["status" => $okey, "ccode" => $title];
        $where = "where id=" . $id . "";
        $h = new Estate();
        $check = $h->restateupdateData($field, $table, $where);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Country Code Update Successfully!!",
                "message" => "Country Code section!",
                "action" => "list_code.php",
            ];
        }
    } elseif ($_POST["type"] == "add_page") {
        $ctitle = $rstate->real_escape_string($_POST["ctitle"]);
        $cstatus = $_POST["cstatus"];
        $cdesc = $rstate->real_escape_string($_POST["cdesc"]);
        $table = "tbl_page";

        $field_values = ["description", "status", "title"];
        $data_values = ["$cdesc", "$cstatus", "$ctitle"];

        $h = new Estate();
        $check = $h->restateinsertdata($field_values, $data_values, $table);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Page Add Successfully!!",
                "message" => "Page section!",
                "action" => "list_page.php",
            ];
        }
    } elseif ($_POST["type"] == "edit_page") {
        $id = $_POST["id"];
        $ctitle = $rstate->real_escape_string($_POST["ctitle"]);
        $cstatus = $_POST["cstatus"];
        $cdesc = $rstate->real_escape_string($_POST["cdesc"]);

        $table = "tbl_page";
        $field = [
            "description" => $cdesc,
            "status" => $cstatus,
            "title" => $ctitle,
        ];
        $where = "where id=" . $id . "";
        $h = new Estate();
        $check = $h->restateupdateData($field, $table, $where);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Page Update Successfully!!",
                "message" => "Page section!",
                "action" => "list_page.php",
            ];
        }
    } elseif ($_POST["type"] == "edit_payment") {
        $attributes = mysqli_real_escape_string($rstate, $_POST["p_attr"]);
        $ptitle = mysqli_real_escape_string($rstate, $_POST["ptitle"]);
        $okey = $_POST["status"];
        $id = $_POST["id"];
        $p_show = $_POST["p_show"];
        $s_show = $_POST["s_show"];
        $target_dir = dirname(dirname(__FILE__)) . "/images/payment/";
        $url = "images/payment/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);
        if ($_FILES["cat_img"]["name"] != "") {
            move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
            $table = "tbl_payment_list";
            $field = [
                "status" => $okey,
                "img" => $url,
                "attributes" => $attributes,
                "subtitle" => $ptitle,
                "p_show" => $p_show,
                "s_show" => $s_show,
            ];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);

            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Payment Gateway Update Successfully!!",
                    "message" => "Payment Gateway section!",
                    "action" => "paymentlist.php",
                ];
            }
        } else {
            $table = "tbl_payment_list";
            $field = [
                "status" => $okey,
                "attributes" => $attributes,
                "subtitle" => $ptitle,
                "p_show" => $p_show,
                "s_show" => $s_show,
            ];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Payment Gateway Update Successfully!!",
                    "message" => "Payment Gateway section!",
                    "action" => "paymentlist.php",
                ];
            }
        }
    } elseif ($_POST["type"] == "add_coupon") {
        $ccode = $rstate->real_escape_string($_POST["coupon_code"]);

        $cdate = $_POST["expire_date"];
        $minamt = $_POST["min_amt"];
        $ctitle = $rstate->real_escape_string($_POST["title"]);
        $subtitle = $rstate->real_escape_string($_POST["subtitle"]);
        $cstatus = $_POST["status"];
        $cvalue = $_POST["coupon_val"];
        $cdesc = $rstate->real_escape_string($_POST["description"]);

        $target_dir = dirname(dirname(__FILE__)) . "/images/offer/";
        $url = "images/offer/";
        $temp = explode(".", $_FILES["coupon_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);

        move_uploaded_file($_FILES["coupon_img"]["tmp_name"], $target_file);
        $table = "tbl_coupon";
        $store_id = $sdata["id"];
        $field_values = [
            "c_img",
            "c_desc",
            "c_value",
            "c_title",
            "status",
            "cdate",
            "ctitle",
            "min_amt",
            "subtitle",
        ];
        $data_values = [
            "$url",
            "$cdesc",
            "$cvalue",
            "$ccode",
            "$cstatus",
            "$cdate",
            "$ctitle",
            "$minamt",
            "$subtitle",
        ];

        $h = new Estate();
        $check = $h->restateinsertdata($field_values, $data_values, $table);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Coupon Add Successfully!!",
                "message" => "Coupon section!",
                "action" => "list_coupon.php",
            ];
        }
    } elseif ($_POST["type"] == "edit_coupon") {
        $ccode = $rstate->real_escape_string($_POST["coupon_code"]);
        $id = $_POST["id"];
        $cdate = $_POST["expire_date"];
        $minamt = $_POST["min_amt"];
        $ctitle = $rstate->real_escape_string($_POST["title"]);
        $subtitle = $rstate->real_escape_string($_POST["subtitle"]);
        $cstatus = $_POST["status"];
        $cvalue = $_POST["coupon_val"];
        $cdesc = $rstate->real_escape_string($_POST["description"]);

        $target_dir = dirname(dirname(__FILE__)) . "/images/offer/";
        $url = "images/offer/";
        $temp = explode(".", $_FILES["coupon_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);
        if ($_FILES["coupon_img"]["name"] != "") {
            move_uploaded_file($_FILES["coupon_img"]["tmp_name"], $target_file);
            $table = "tbl_coupon";
            $field = [
                "c_img" => $url,
                "c_desc" => $cdesc,
                "c_value" => $cvalue,
                "c_title" => $ccode,
                "status" => $cstatus,
                "cdate" => $cdate,
                "ctitle" => $ctitle,
                "min_amt" => $minamt,
                "subtitle" => $subtitle,
            ];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);

            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Offer Update Successfully!!",
                    "message" => "Offer section!",
                    "action" => "list_coupon.php",
                ];
            }
        } else {
            $table = "tbl_coupon";
            $field = [
                "c_desc" => $cdesc,
                "c_value" => $cvalue,
                "c_title" => $ccode,
                "status" => $cstatus,
                "cdate" => $cdate,
                "ctitle" => $ctitle,
                "min_amt" => $minamt,
                "subtitle" => $subtitle,
            ];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Offer Update Successfully!!",
                    "message" => "Offer section!",
                    "action" => "list_coupon.php",
                ];
            }
        }
    } elseif ($_POST["type"] == "add_gal_category") {
        $property = mysqli_real_escape_string($rstate, $_POST["property"]);
        $title = mysqli_real_escape_string($rstate, $_POST["title"]);
        $status = $_POST["status"];

        $table = "tbl_gal_cat";
        $field_values = ["pid", "title", "status"];
        $data_values = ["$property", "$title", "$status"];

        $h = new Estate();
        $check = $h->restateinsertdata($field_values, $data_values, $table);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Gallery Category Add Successfully!!",
                "message" => "Gallery Category section!",
                "action" => "list_gal_cat.php",
            ];
        }
    } elseif ($_POST["type"] == "edit_gal_category") {
        $property = mysqli_real_escape_string($rstate, $_POST["property"]);
        $title = mysqli_real_escape_string($rstate, $_POST["title"]);
        $status = $_POST["status"];
        $id = $_POST["id"];

        $id = $_POST["id"];

        $table = "tbl_gal_cat";
        $field = ["pid" => $property, "status" => $status, "title" => $title];
        $where = "where id=" . $id . "";
        $h = new Estate();
        $check = $h->restateupdateData($field, $table, $where);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Gallery Category Update Successfully!!",
                "message" => "Gallery Category section!",
                "action" => "list_gal_cat.php",
            ];
        }
    } elseif ($_POST["type"] == "add_faq") {
        $question = mysqli_real_escape_string($rstate, $_POST["question"]);
        $answer = mysqli_real_escape_string($rstate, $_POST["answer"]);
        $okey = $_POST["status"];

        $table = "tbl_faq";
        $field_values = ["question", "answer", "status"];
        $data_values = ["$question", "$answer", "$okey"];

        $h = new Estate();
        $check = $h->restateinsertdata($field_values, $data_values, $table);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Faq Add Successfully!!",
                "message" => "Faq section!",
                "action" => "list_faq.php",
            ];
        }
    } elseif ($_POST["type"] == "edit_faq") {
        $question = mysqli_real_escape_string($rstate, $_POST["question"]);
        $answer = mysqli_real_escape_string($rstate, $_POST["answer"]);
        $okey = $_POST["status"];
        $id = $_POST["id"];

        $table = "tbl_faq";
        $field = [
            "question" => $question,
            "status" => $okey,
            "answer" => $answer,
        ];
        $where = "where id=" . $id . "";
        $h = new Estate();
        $check = $h->restateupdateData($field, $table, $where);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Faq Update Successfully!!",
                "message" => "Faq section!",
                "action" => "list_faq.php",
            ];
        }
    } elseif ($_POST["type"] == "update_reason") {
        $reason = mysqli_real_escape_string($rstate, $_POST["reason"]);

        $id = $_POST["id"];

        $table = "tbl_book";
        $field = ["cancle_reason" => $reason, "book_status" => "Cancelled"];
        $where = "where id=" . $id . "";
        $h = new Estate();
        $check = $h->restateupdateData($field, $table, $where);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Booking Cancelled Successfully!!",
                "message" => "Booking section!",
                "action" => "pending.php",
            ];
        }
    } elseif ($_POST["type"] == "edit_commission") {
        $commission = $_POST["commission"];
        $id = $_POST["id"];
        $table = "tbl_rider";
        $field = "commission=" . $commission . "";
        $where = "where id=" . $id . "";
        $h = new Estate();
        $check = $h->restateupdateData_single($field, $table, $where);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Commission Update Successfully!!",
                "message" => "Commission section!",
                "action" => "riderlist.php",
            ];
        }
    } elseif ($_POST["type"] == "edit_profile") {
        $dname = $_POST["username"];
        $dsname = $_POST["password"];
        $mobile = $_POST["mobile"];
        $id = $_POST["id"];
        $table = "admin";
        $field = [
            "username" => $dname,
            "mobile" => $mobile,
        ];
        if ($dsname != "") {
            $field["password"] = password_hash(strip_tags($dsname), PASSWORD_BCRYPT);
        }
        $where = "where id=" . $id . "";
        $h = new Estate();
        $check = $h->restateupdateData($field, $table, $where);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Profile Update Successfully!!",
                "message" => "Profile  section!",
                "action" => "profile.php",
            ];
        }
    } elseif ($_POST["type"] == "save_search_bg") {
        requireAdminSessionJson(true);
        require_once __DIR__ . "/search_background.php";
        $result = searchBackgroundSave($rstate, $_FILES["image"] ?? [], [
            "x" => $_POST["crop_x"] ?? null,
            "y" => $_POST["crop_y"] ?? null,
            "width" => $_POST["crop_width"] ?? null,
            "height" => $_POST["crop_height"] ?? null,
        ]);
        http_response_code($result["status"]);
        $returnArr = [
            "ResponseCode" => (string) $result["status"],
            "Result" => $result["ok"] ? "true" : "false",
            "title" => $result["message"],
            "message" => $result["message"],
            "action" => "home_search_image.php",
            "image" => $result["image"] ?? null,
            "width" => $result["width"] ?? null,
            "height" => $result["height"] ?? null,
        ];
    } elseif ($_POST["type"] == "edit_setting") {
        $webname = mysqli_real_escape_string($rstate, $_POST["webname"]);
        $timezone = $_POST["timezone"];
        $currency = $_POST["currency"];
        $id = $_POST["id"];
        $sms_type = $_POST["sms_type"];
        $auth_key = $_POST["auth_key"];
        $otp_id = $_POST["otp_id"];
        $acc_id = $_POST["acc_id"];
        $auth_token = $_POST["auth_token"];
        $twilio_number = $_POST["twilio_number"];
        $termii_base_url = $_POST["termii_base_url"];
        $termii_sender_id = $_POST["termii_sender_id"];
        $termii_api_key = $_POST["termii_api_key"];
        $wlimit = $_POST["wlimit"];
        $free_listing_limit = (string) max(0, (int) ($_POST["free_listing_limit"] ?? 3));
        $one_key = $_POST["one_key"];
        $one_hash = $_POST["one_hash"];
        $otp_auth = $_POST["otp_auth"];
        $scredit = $_POST["scredit"];
        $rcredit = $_POST["rcredit"];
        $notice_message = $_POST["notice_message"];

        $package_name = $_POST["package_name"];
        $playstore_url = $_POST["playstore_url"];
        $playstore_version = $_POST["playstore_version"];
        $playstore_buildnumber = $_POST["playstore_buildnumber"];
        $appstore_url = $_POST["appstore_url"];
        $appstore_version = $_POST["appstore_version"];
        $appstore_buildnumber = $_POST["appstore_buildnumber"];
        $app_force_update = $_POST["app_force_update"] ? "1" : "0";
        $host_mobile_display = $_POST["host_mobile_display"];
        $google_client_id = $_POST["google_client_id"];
        $apple_bundle_id = $_POST["apple_bundle_id"];

        $target_dir = dirname(dirname(__FILE__)) . "/images/website/";
        $url = "images/website/";
        $temp = explode(".", $_FILES["weblogo"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);
        $h = new Estate();
        if ($_FILES["weblogo"]["name"] != "") {
            move_uploaded_file($_FILES["weblogo"]["tmp_name"], $target_file);
            $table = "tbl_setting";
            $field = [
                "timezone" => $timezone,
                "otp_auth" => $otp_auth,
                "twilio_number" => $twilio_number,
                "auth_token" => $auth_token,
                "acc_id" => $acc_id,
                "termii_base_url" => $termii_base_url,
                "termii_sender_id" => $termii_sender_id,
                "termii_api_key" => $termii_api_key,
                "otp_id" => $otp_id,
                "auth_key" => $auth_key,
                "sms_type" => $sms_type,
                "weblogo" => $url,
                "webname" => $webname,
                "currency" => $currency,
                "one_key" => $one_key,
                "one_hash" => $one_hash,
                "scredit" => $scredit,
                "rcredit" => $rcredit,
                "wlimit" => $wlimit,
                "free_listing_limit" => $free_listing_limit,
                "notice_message" => $notice_message,
                "package_name" => $package_name,
                "playstore_url" => $playstore_url,
                "playstore_version" => $playstore_version,
                "playstore_buildnumber" => $playstore_buildnumber,
                "appstore_url" => $appstore_url,
                "appstore_version" => $appstore_version,
                "appstore_buildnumber" => $appstore_buildnumber,
                "app_force_update" => $app_force_update,
                "host_mobile_display" => $host_mobile_display,
                "google_client_id" => $google_client_id,
                "apple_bundle_id" => $apple_bundle_id,
            ];

            $where = "where id=" . $id . "";
            $check = $h->restateupdateData($field, $table, $where);

            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Setting Update Successfully!!",
                    "message" => "Setting section!",
                    "action" => "setting.php",
                ];
            }
        } else {
            $table = "tbl_setting";
            $field = [
                "timezone" => $timezone,
                "otp_auth" => $otp_auth,
                "twilio_number" => $twilio_number,
                "auth_token" => $auth_token,
                "acc_id" => $acc_id,
                "termii_base_url" => $termii_base_url,
                "termii_sender_id" => $termii_sender_id,
                "termii_api_key" => $termii_api_key,
                "otp_id" => $otp_id,
                "auth_key" => $auth_key,
                "sms_type" => $sms_type,
                "webname" => $webname,
                "currency" => $currency,
                "one_key" => $one_key,
                "one_hash" => $one_hash,
                "scredit" => $scredit,
                "rcredit" => $rcredit,
                "wlimit" => $wlimit,
                "free_listing_limit" => $free_listing_limit,
                "notice_message" => $notice_message,
                "package_name" => $package_name,
                "playstore_url" => $playstore_url,
                "playstore_version" => $playstore_version,
                "playstore_buildnumber" => $playstore_buildnumber,
                "appstore_url" => $appstore_url,
                "appstore_version" => $appstore_version,
                "appstore_buildnumber" => $appstore_buildnumber,
                "app_force_update" => $app_force_update,
                "host_mobile_display" => $host_mobile_display,
                "google_client_id" => $google_client_id,
                "apple_bundle_id" => $apple_bundle_id,
            ];
            $where = "where id=" . $id . "";
            $check = $h->restateupdateData($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Setting Update Successfully!!",
                    "message" => "Offer section!",
                    "action" => "setting.php",
                ];
            }
        }
    } elseif ($_POST["type"] == "save_commission") {
        $comm_id = $_POST["comm_id"];
        $user_type = $_POST["user_type"];
        $amount = $_POST["amount"];
        $amount_type = $_POST["amount_type"];
        $max_amount = $_POST["max_amount"] ? $_POST["max_amount"] : 0;
        $range_from = $_POST["range_from"] ? $_POST["range_from"] : 0;
        $range_to = $_POST["range_to"] ? $_POST["range_to"] : 0;
        $is_active = $_POST["is_active"] ? 1 : 0;

        try {
            $h = new Estate();

            if ($comm_id) {
                $db_rate = $rstate->query("SELECT * FROM `tbl_booking_commission` WHERE `id` = '$comm_id' LIMIT 1");

                if ($db_rate->num_rows) {
                    // Update the rows 
                    $h->restateupdateData([
                        'amount' => $amount,
                        'amount_type' => $amount_type,
                        'max_amount' => $max_amount,
                        'range_from' => $range_from,
                        'range_to' => $range_to,
                        'is_active' => $is_active,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ], 'tbl_booking_commission', "WHERE `id` = '$comm_id'");
                } 
            } else {
                $h->restateinsertdata_Api_Id([
                    'user_type',
                    'amount',
                    'amount_type',
                    'max_amount',
                    'range_from',
                    'range_to',
                    'is_active',
                    'created_at',
                ], [
                    $user_type,
                    $amount,
                    $amount_type,
                    $max_amount,
                    $range_from,
                    $range_to,
                    $is_active,
                    date('Y-m-d H:i:s'),
                ], 'tbl_booking_commission');
            }
        } catch (\Throwable $th) {
            var_dump($th->getMessage()); exit;
        }

        $returnArr = [
            "comm_id" => $comm_id,
            "ResponseCode" => "200",
            "Result" => "true",
            "title" => "Booking commission saved successfully!",
            "message" => "Booking Commission section!",
            "action" => "booking-commission.php",
        ];
    } elseif ($_POST["type"] == "save_required_doc") {
        $doc_id = $_POST["doc_id"];
        $user_type = $_POST["user_type"];
        $doc_name = $_POST["doc_name"];
        $doc_desc = $_POST["doc_desc"];
        $upload_type = $_POST["upload_type"];
        $file_type = $_POST["file_type"];

        if ((!$user_type && !$doc_id) || !$doc_name || !$upload_type || !is_array($file_type) || empty($file_type)) {
            $returnArr = [
                "ResponseCode" => "422",
                "Result" => "false",
                "title" => "Valdation error! Please check your input and try again",
                "message" => "Error! All fields required",
            ];
        } else {
            try {
                $h = new Estate();

                if ($doc_id) {
                    $db_rate = $rstate->query("SELECT * FROM `tbl_required_documents` WHERE `id` = '$doc_id' LIMIT 1");

                    if ($db_rate->num_rows) {
                        // Update the rows 
                        $h->restateupdateData([
                            'user_type' => $user_type,
                            'name' => $doc_name,
                            'description' => $doc_desc ?? null,
                            'upload_type' => $upload_type,
                            'accpetable_file_types' => implode(',', $file_type),
                            'updated_at' => date('Y-m-d H:i:s'),
                        ], 'tbl_required_documents', "WHERE `id` = '$doc_id'");
                    } 
                } else {
                    $h->restateinsertdata_Api_Id([
                        'user_type',
                        'name',
                        'description',
                        'upload_type',
                        'accpetable_file_types',
                    ], [
                        $user_type,
                        $doc_name,
                        $doc_desc ?? null,
                        $upload_type,
                        implode(',', $file_type),
                    ], 'tbl_required_documents');
                }
            } catch (\Throwable $th) {
                var_dump($th->getMessage()); exit;
            }

            $returnArr = [
                "comm_id" => $comm_id,
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Required document saved successfully!",
                "message" => "Required Document section!",
                "action" => "required-documents.php",
            ];
        }
    } elseif ($_POST["type"] == "add_category") {
        $okey = $_POST["status"];
        $title = $rstate->real_escape_string($_POST["title"]);
        $target_dir = dirname(dirname(__FILE__)) . "/images/category/";
        $url = "images/category/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);

        move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
        $table = "tbl_category";
        $field_values = ["img", "status", "title"];
        $data_values = ["$url", "$okey", "$title"];

        $h = new Estate();
        $check = $h->restateinsertdata($field_values, $data_values, $table);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Category Add Successfully!!",
                "message" => "Category section!",
                "action" => "list_category.php",
            ];
        }
    } elseif ($_POST["type"] == "add_country") {
        $okey = $_POST["status"];
        $title = $rstate->real_escape_string($_POST["title"]);
        $isoCode = strtoupper(trim((string) ($_POST["iso_code"] ?? "")));
        $isoCode = preg_match('/^[A-Z]{2}$/', $isoCode) ? $isoCode : "";
        $target_dir = dirname(dirname(__FILE__)) . "/images/country/";
        $url = "images/country/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);

        move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
        $table = "tbl_country";
        $field_values = ["img", "status", "title", "iso_code"];
        $data_values = ["$url", "$okey", "$title", "$isoCode"];

        $h = new Estate();
        $check = $h->restateinsertdata($field_values, $data_values, $table);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Country Add Successfully!!",
                "message" => "Country section!",
                "action" => "list_country.php",
            ];
        }
    } elseif ($_POST["type"] == "add_package") {
        $status = $_POST["status"];
        $day = $_POST["day"];
        $price = $_POST["price"];
        $title = $rstate->real_escape_string($_POST["title"]);
        $description = $rstate->real_escape_string($_POST["description"]);
        $target_dir = dirname(dirname(__FILE__)) . "/images/package/";
        $url = "images/package/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);

        move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
        $table = "tbl_package";
        $field_values = [
            "image",
            "status",
            "title",
            "day",
            "description",
            "price",
        ];
        $data_values = [
            "$url",
            "$status",
            "$title",
            "$day",
            "$description",
            "$price",
        ];

        $h = new Estate();
        $check = $h->restateinsertdata($field_values, $data_values, $table);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Package Add Successfully!!",
                "message" => "Package section!",
                "action" => "list_package.php",
            ];
        }
    } elseif ($_POST["type"] == "edit_package") {
        $status = $_POST["status"];
        $day = $_POST["day"];
        $price = $_POST["price"];
        $id = $_POST["id"];
        $title = $rstate->real_escape_string($_POST["title"]);
        $description = $rstate->real_escape_string($_POST["description"]);
        $target_dir = dirname(dirname(__FILE__)) . "/images/package/";
        $url = "images/package/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);
        if ($_FILES["cat_img"]["name"] != "") {
            move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
            $table = "tbl_package";
            $field = [
                "status" => $status,
                "image" => $url,
                "title" => $title,
                "description" => $description,
                "day" => $day,
                "price" => $price,
            ];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);

            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Package Update Successfully!!",
                    "message" => "Package section!",
                    "action" => "list_package.php",
                ];
            }
        } else {
            $table = "tbl_package";
            $field = [
                "status" => $status,
                "title" => $title,
                "description" => $description,
                "day" => $day,
                "price" => $price,
            ];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Package Update Successfully!!",
                    "message" => "Package section!",
                    "action" => "list_package.php",
                ];
            }
        }
    } elseif ($_POST["type"] == "add_extra") {
        $status = $_POST["status"];
        $pid = $_POST["property"];
        $pano = $_POST["pano"];
        $target_dir = dirname(dirname(__FILE__)) . "/images/property/";
        $url = "images/property/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = uniqid() . round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);

        move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
        $table = "tbl_extra";
        $field_values = ["img", "status", "pid", "pano"];
        $data_values = ["$url", "$status", "$pid", "$pano"];

        $h = new Estate();
        $check = $h->restateinsertdata($field_values, $data_values, $table);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Extra Image Add Successfully!!",
                "message" => "Extra Image section!",
                "action" => "list_extra.php",
            ];
        }
    } elseif ($_POST["type"] == "edit_extra") {
        $status = $_POST["status"];
        $pid = $_POST["property"];
        $id = $_POST["id"];
        $pano = $_POST["pano"];
        $target_dir = dirname(dirname(__FILE__)) . "/images/property/";
        $url = "images/property/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = uniqid() . round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);
        if ($_FILES["cat_img"]["name"] != "") {
            move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
            $table = "tbl_extra";
            $field = [
                "status" => $status,
                "img" => $url,
                "pid" => $pid,
                "pano" => $pano,
            ];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);

            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Extra Image Update Successfully!!",
                    "message" => "Extra Image section!",
                    "action" => "list_extra.php",
                ];
            }
        } else {
            $table = "tbl_extra";
            $field = ["status" => $status, "pid" => $pid, "pano" => $pano];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Extra Image Update Successfully!!",
                    "message" => "Extra Image section!",
                    "action" => "list_extra.php",
                ];
            }
        }
    } elseif ($_POST["type"] == "add_gal") {
        $status = $_POST["status"];
        $pid = $_POST["property"];
        $cid = $_POST["galcat"];
        $title = $rstate->real_escape_string($_POST["title"]);
        $target_dir = dirname(dirname(__FILE__)) . "/images/gallery/";
        $url = "images/gallery/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);

        move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
        $table = "tbl_gallery";
        $field_values = ["img", "status", "cat_id", "pid"];
        $data_values = ["$url", "$status", "$cid", "$pid"];

        $h = new Estate();
        $check = $h->restateinsertdata($field_values, $data_values, $table);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Gallery Add Successfully!!",
                "message" => "Gallery section!",
                "action" => "list_gal.php",
            ];
        }
    } elseif ($_POST["type"] == "edit_gal") {
        $status = $_POST["status"];
        $pid = $_POST["property"];
        $cid = $_POST["galcat"];
        $id = $_POST["id"];
        $target_dir = dirname(dirname(__FILE__)) . "/images/gallery/";
        $url = "images/gallery/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);
        if ($_FILES["cat_img"]["name"] != "") {
            move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
            $table = "tbl_gallery";
            $field = [
                "status" => $status,
                "img" => $url,
                "cat_id" => $cid,
                "pid" => $pid,
            ];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);

            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Gallery Update Successfully!!",
                    "message" => "Gallery section!",
                    "action" => "list_gal.php",
                ];
            }
        } else {
            $table = "tbl_gallery";
            $field = ["status" => $status, "cat_id" => $cid, "pid" => $pid];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Gallery Update Successfully!!",
                    "message" => "Gallery section!",
                    "action" => "list_gal.php",
                ];
            }
        }
    } elseif ($_POST["type"] == "add_property") {
        $status = $_POST["status"];
        $title = $rstate->real_escape_string($_POST["title"]);
        $address = $rstate->real_escape_string($_POST["address"]);
        $description = $rstate->real_escape_string($_POST["description"]);
        $ccount = $rstate->real_escape_string($_POST["ccount"]);
        $plimit = $_POST["plimit"];
        $country_id = $_POST["country_id"];
        $pbuysell = $_POST["pbuysell"];
        $facility = implode(",", $_POST["facility"]);
        $ptype = $_POST["ptype"];
        $beds = $_POST["beds"];
        $bathroom = $_POST["bathroom"];
        $sqft = $_POST["sqft"];
        $rate = $_POST["rate"];
        $latitude = $_POST["latitude"];
        $longtitude = $_POST["longtitude"];
        $mobile = $_POST["mobile"];
        $party_allowed = $_POST["party_allowed"];
        $party_cost = $_POST["party_cost"];
        // Unchecked checkboxes are omitted from POST entirely.
        $is_featured = isset($_POST["featured_property"]) && $_POST["featured_property"] === "1" ? "1" : "0";
        $caution_fee = $_POST["caution_fee"];
        $target_dir = dirname(dirname(__FILE__)) . "/images/property/";
        $url = "images/property/";
        $user_id = "0";

        $listing_date = date("Y-m-d H:i:s");
        $price = $_POST["price"];
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);

        move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
        $table = "tbl_property";
        $field_values = [
            "image",
            "status",
            "title",
            "price",
            "address",
            "facility",
            "description",
            "beds",
            "bathroom",
            "sqrft",
            "rate",
            "ptype",
            "latitude",
            "longtitude",
            "mobile",
            "city",
            "listing_date",
            "add_user_id",
            "pbuysell",
            "country_id",
            "plimit",
            "party_allowed",
            "party_cost",
            "is_featured",
            "caution_fee",
        ];
        $data_values = [
            "$url",
            "$status",
            "$title",
            "$price",
            "$address",
            "$facility",
            "$description",
            "$beds",
            "$bathroom",
            "$sqft",
            "$rate",
            "$ptype",
            "$latitude",
            "$longtitude",
            "$mobile",
            "$ccount",
            "$listing_date",
            "$user_id",
            "$pbuysell",
            "$country_id",
            "$plimit",
            "$party_allowed",
            "$party_cost",
            "$is_featured",
            "$caution_fee",
        ];

        $h = new Estate();
        $check = $h->restateinsertdata($field_values, $data_values, $table);

        if ($check == 1) {
            locationRefreshProperty($rstate, (int) $rstate->insert_id, $_POST);
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Property Add Successfully!!",
                "message" => "Property section!",
                "action" => "list_properties.php",
            ];
        }
    } elseif ($_POST["type"] == "edit_property") {
        $status = $_POST["status"];
        $plimit = $_POST["plimit"];
        $country_id = $_POST["country_id"];
        $pbuysell = $_POST["pbuysell"];
        $title = $rstate->real_escape_string($_POST["title"]);
        $address = $rstate->real_escape_string($_POST["address"]);
        $description = $rstate->real_escape_string($_POST["description"]);
        $ccount = $rstate->real_escape_string($_POST["ccount"]);
        $facility = implode(",", $_POST["facility"]);
        $ptype = $_POST["ptype"];
        $beds = $_POST["beds"];
        $bathroom = $_POST["bathroom"];
        $sqft = $_POST["sqft"];
        $rate = $_POST["rate"];
        $latitude = $_POST["latitude"];
        $longtitude = $_POST["longtitude"];
        $mobile = $_POST["mobile"];
        $party_allowed = $_POST["party_allowed"];
        $party_cost = $_POST["party_cost"];
        // Unchecked checkboxes are omitted from POST entirely.
        $is_featured = isset($_POST["featured_property"]) && $_POST["featured_property"] === "1" ? "1" : "0";

        $caution_fee = $_POST["caution_fee"];
        $target_dir = dirname(dirname(__FILE__)) . "/images/property/";
        $url = "images/property/";
        $user_id = "0";
        $id = (int) $_POST["id"];
        $listing_date = date("Y-m-d H:i:s");
        $price = $_POST["price"];
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);
        if ($_FILES["cat_img"]["name"] != "") {
            move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
            $table = "tbl_property";
            $field = [
                "plimit" => $plimit,
                "country_id" => $country_id,
                "pbuysell" => $pbuysell,
                "status" => $status,
                "image" => $url,
                "title" => $title,
                "price" => $price,
                "address" => $address,
                "facility" => $facility,
                "description" => $description,
                "beds" => $beds,
                "bathroom" => $bathroom,
                "sqrft" => $sqft,
                "rate" => $rate,
                "ptype" => $ptype,
                "latitude" => $latitude,
                "longtitude" => $longtitude,
                "mobile" => $mobile,
                "city" => $ccount,
                "listing_date" => $listing_date,
                "party_allowed" => $party_allowed,
                "party_cost" => $party_cost,
                "is_featured" => $is_featured,
                "caution_fee" => $caution_fee,
            ];
            // This is the admin editor and it lists properties from every
            // owner. Restricting this update to add_user_id=0 silently skipped
            // host-created properties while still returning query success.
            $where = "where id=" . $id;
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);
            if ($check == 1) {
                locationRefreshProperty($rstate, $id, $_POST);
            }

            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Property Update Successfully!!",
                    "message" => "Property section!",
                    "action" => "list_properties.php",
                ];
            }
        } else {
            $table = "tbl_property";
            $field = [
                "plimit" => $plimit,
                "country_id" => $country_id,
                "pbuysell" => $pbuysell,
                "status" => $status,
                "title" => $title,
                "price" => $price,
                "address" => $address,
                "facility" => $facility,
                "description" => $description,
                "beds" => $beds,
                "bathroom" => $bathroom,
                "sqrft" => $sqft,
                "rate" => $rate,
                "ptype" => $ptype,
                "latitude" => $latitude,
                "longtitude" => $longtitude,
                "mobile" => $mobile,
                "city" => $ccount,
                "listing_date" => $listing_date,
                "party_allowed" => $party_allowed,
                "party_cost" => $party_cost,
                "is_featured" => $is_featured,
                "caution_fee" => $caution_fee,
            ];
            $where = "where id=" . $id;
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);
            if ($check == 1) {
                locationRefreshProperty($rstate, $id, $_POST);
            }
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Property Update Successfully!!",
                    "message" => "Property section!",
                    "action" => "list_properties.php",
                ];
            }
        }
    } elseif ($_POST["type"] == "add_facility") {
        $okey = $_POST["status"];
        $title = $rstate->real_escape_string($_POST["title"]);
        $target_dir = dirname(dirname(__FILE__)) . "/images/facility/";
        $url = "images/facility/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);

        move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
        $table = "tbl_facility";
        $field_values = ["img", "status", "title"];
        $data_values = ["$url", "$okey", "$title"];

        $h = new Estate();
        $check = $h->restateinsertdata($field_values, $data_values, $table);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Facility Add Successfully!!",
                "message" => "Facility section!",
                "action" => "list_facility.php",
            ];
        }
    } elseif ($_POST["type"] == "edit_category") {
        $okey = $_POST["status"];
        $id = $_POST["id"];
        $title = $rstate->real_escape_string($_POST["title"]);
        $target_dir = dirname(dirname(__FILE__)) . "/images/category/";
        $url = "images/category/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);
        if ($_FILES["cat_img"]["name"] != "") {
            move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
            $table = "tbl_category";
            $field = ["status" => $okey, "img" => $url, "title" => $title];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);

            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Category Update Successfully!!",
                    "message" => "Category section!",
                    "action" => "list_category.php",
                ];
            }
        } else {
            $table = "tbl_category";
            $field = ["status" => $okey, "title" => $title];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Category Update Successfully!!",
                    "message" => "Category section!",
                    "action" => "list_category.php",
                ];
            }
        }
    } elseif ($_POST["type"] == "edit_country") {
        $okey = $_POST["status"];
        $id = $_POST["id"];
        $title = $rstate->real_escape_string($_POST["title"]);
        $isoCode = strtoupper(trim((string) ($_POST["iso_code"] ?? "")));
        $isoCode = preg_match('/^[A-Z]{2}$/', $isoCode) ? $isoCode : "";
        $target_dir = dirname(dirname(__FILE__)) . "/images/country/";
        $url = "images/country/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);
        if ($_FILES["cat_img"]["name"] != "") {
            move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
            $table = "tbl_country";
            $field = ["status" => $okey, "img" => $url, "title" => $title, "iso_code" => $isoCode];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);

            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Country Update Successfully!!",
                    "message" => "Country section!",
                    "action" => "list_country.php",
                ];
            }
        } else {
            $table = "tbl_country";
            $field = ["status" => $okey, "title" => $title, "iso_code" => $isoCode];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Country Update Successfully!!",
                    "message" => "Country section!",
                    "action" => "list_country.php",
                ];
            }
        }
    } elseif ($_POST["type"] == "edit_facility") {
        $okey = $_POST["status"];
        $id = $_POST["id"];
        $title = $rstate->real_escape_string($_POST["title"]);
        $target_dir = dirname(dirname(__FILE__)) . "/images/facility/";
        $url = "images/facility/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);
        if ($_FILES["cat_img"]["name"] != "") {
            move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
            $table = "tbl_facility";
            $field = ["status" => $okey, "img" => $url, "title" => $title];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);

            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Facility Update Successfully!!",
                    "message" => "Facility section!",
                    "action" => "list_facility.php",
                ];
            }
        } else {
            $table = "tbl_facility";
            $field = ["status" => $okey, "title" => $title];
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Facility Update Successfully!!",
                    "message" => "Facility section!",
                    "action" => "list_category.php",
                ];
            }
        }
    } elseif ($_POST["type"] == "coupon_delete") {
        $id = $_POST["id"];
        $table = "tbl_coupon";
        $where = "where id=" . $id . "";
        $h = new Estate();
        $check = $h->restateDeleteData($where, $table);
        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Coupon Code Delete Successfully!!",
                "message" => "Coupon Code section!",
                "action" => "list_coupon.php",
            ];
        }
    } elseif ($_POST["type"] == "com_payout") {
        $payout_id = $_POST["payout_id"];
        $target_dir = dirname(dirname(__FILE__)) . "/images/proof/";
        $url = "images/proof/";
        $temp = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url = $url . basename($newfilename);

        move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);
        $table = "payout_setting";
        $field = ["proof" => $url, "status" => "completed"];
        $where = "where id=" . $payout_id . "";
        $h = new Estate();
        $check = $h->restateupdateData($field, $table, $where);

        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Payout Update Successfully!!",
                "message" => "Payout section!",
                "action" => "list_payout.php",
            ];
        }
    } elseif ($_POST["type"] == "manual_payout") {
        // Admin records an off-platform payment: date, amount, optional txn id,
        // and a required receipt/evidence image.
        $payout_id      = (int) $_POST["payout_id"];
        $paid_date      = $_POST["paid_date"];
        $paid_amount    = $_POST["paid_amount"];
        $transaction_id = isset($_POST["transaction_id"]) ? mysqli_real_escape_string($rstate, $_POST["transaction_id"]) : "";

        $target_dir  = dirname(dirname(__FILE__)) . "/images/proof/";
        $url         = "images/proof/";
        $temp        = explode(".", $_FILES["cat_img"]["name"]);
        $newfilename = round(microtime(true)) . "." . end($temp);
        $target_file = $target_dir . basename($newfilename);
        $url         = $url . basename($newfilename);

        move_uploaded_file($_FILES["cat_img"]["tmp_name"], $target_file);

        $table = "payout_setting";
        $field = [
            "proof"          => $url,
            "status"         => "completed",
            "payout_mode"    => "manual",
            "paid_date"      => $paid_date,
            "paid_amount"    => $paid_amount,
            "transaction_id" => $transaction_id,
        ];
        $where = "where id=" . $payout_id . "";
        $h     = new Estate();
        $check = $h->restateupdateData($field, $table, $where);

        if ($check == 1) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "true",
                "title" => "Payout Recorded Successfully!!",
                "message" => "Payout section!",
                "action" => "list_payout.php",
            ];
        }
    } elseif (in_array($_POST["type"], ["property_delete", "property_bulk_delete", "property_restore", "property_bulk_restore"], true)) {
        $isBulkAction = in_array($_POST["type"], ["property_bulk_delete", "property_bulk_restore"], true);
        $isRestore = in_array($_POST["type"], ["property_restore", "property_bulk_restore"], true);
        $requestedIds = $isBulkAction
            ? ($_POST["ids"] ?? [])
            : [$_POST["id"] ?? 0];
        $propertyIds = array_values(array_unique(array_filter(array_map("intval", (array) $requestedIds))));
        $isAdmin = isset($_SESSION["stype"]) && $_SESSION["stype"] === "Admin";

        if (! $isAdmin) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "false",
                "title" => "You are not authorized to manage deleted properties.",
                "message" => "Property section!",
                "action" => "list_properties.php",
            ];
        } elseif (! $propertyIds) {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "false",
                "title" => "Invalid property selected.",
                "message" => "Property section!",
                "action" => "list_properties.php",
            ];
        } else {
            $requestedSql = implode(",", $propertyIds);
            $stateCondition = $isRestore ? "deleted_at IS NOT NULL" : "deleted_at IS NULL";
            $fieldValues = $isRestore
                ? "deleted_at=NULL, status=0, is_featured=0"
                : "deleted_at=NOW(), status=0, is_featured=0";

            $updated = $rstate->query(
                "UPDATE tbl_property SET " . $fieldValues .
                " WHERE id IN (" . $requestedSql . ") AND " . $stateCondition
            );
            $affectedCount = $updated ? $rstate->affected_rows : 0;
            $actionWord = $isRestore ? "restored" : "moved to deleted properties";

            $returnArr = [
                "ResponseCode" => "200",
                "Result" => $updated && $affectedCount > 0 ? "true" : "false",
                "title" => $updated && $affectedCount > 0
                    ? $affectedCount . " " . ($affectedCount === 1 ? "property" : "properties") . " " . $actionWord . " successfully!"
                    : "No matching properties were updated.",
                "message" => "Property section!",
                "action" => $isRestore ? "list_properties.php?deleted=1" : "list_properties.php",
            ];
        }
    } elseif ($_POST["type"] == "update_status") {
        $id = $_POST["id"];
        $status = $_POST["status"];
        $coll_type = $_POST["coll_type"];
        $page_name = $_POST["page_name"];
        if ($coll_type == "userstatus") {
            $table = "tbl_user";
            $field = "status=" . $status . "";
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData_single($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "User Status Change Successfully!!",
                    "message" => "User section!",
                    "action" => "userlist.php",
                ];
            }
        } elseif ($coll_type == "proper_sell") {
            $table = "tbl_property";
            $field = "is_sell=" . $status . "";
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData_single($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Property Selled Successfully!!",
                    "message" => "User section!",
                    "action" => "list_properties.php",
                ];
            }
        } elseif ($coll_type == "delete_reel") {
            $table = "tbl_reels";
            $where = "where id=" . $id . "";
            
            // Delete physical files first
            $reel_q = $rstate->query("SELECT video_path, thumbnail_path FROM tbl_reels WHERE id=" . $id);
            if ($reel_q && $reel_q->num_rows > 0) {
                $reel_data = $reel_q->fetch_assoc();
                if (!empty($reel_data['video_path']) && file_exists("../" . $reel_data['video_path'])) {
                    unlink("../" . $reel_data['video_path']);
                }
                if (!empty($reel_data['thumbnail_path']) && file_exists("../" . $reel_data['thumbnail_path'])) {
                    unlink("../" . $reel_data['thumbnail_path']);
                }
            }
            
            $h = new Estate();
            $check = $h->restateDeleteData($where, $table);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Reel Removed Successfully!!",
                    "message" => "Property section!",
                    "action" => "list_properties.php",
                ];
            }
        } elseif ($coll_type == "confirmed_book") {
            $table = "tbl_book";
            $field = "book_status='" . $status . "'";
            $where = "where id=" . (int) $id . " and payment_status IN ('paid','legacy')";
            $h = new Estate();
            $check = $h->restateupdateData_single($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Booking Confirmed  Successfully!!",
                    "message" => "Booking section!",
                    "action" => "approved.php",
                ];
            }

            $bdata = $rstate
                ->query("select * from tbl_book where id=" . $id . "")
                ->fetch_assoc();
            $udata = $rstate
                ->query("select * from tbl_user where id=" . $bdata["uid"] . "")
                ->fetch_assoc();
            $name = $udata["name"];
            $uid = $bdata["uid"];

            $content = [
                "en" =>
                    $name .
                    ", Your Booking #" .
                    $id .
                    " Has Been Confirmed Successfully.",
            ];
            $heading = [
                "en" => "Confirmed Successfully!!",
            ];

            $fields = [
                "app_id" => $set["one_key"],
                "included_segments" => ["Active Users"],
                "data" => ["order_id" => $id, "type" => "normal"],
                "filters" => [
                    [
                        "field" => "tag",
                        "key" => "user_id",
                        "relation" => "=",
                        "value" => $bdata["uid"],
                    ],
                ],
                "contents" => $content,
                "headings" => $heading,
            ];
            $fields = json_encode($fields);

            $ch = curl_init();
            curl_setopt(
                $ch,
                CURLOPT_URL,
                "https://onesignal.com/api/v1/notifications"
            );
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                "Content-Type: application/json; charset=utf-8",
                "Authorization: Basic " . $set["one_hash"],
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HEADER, false);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

            $response = curl_exec($ch);
            curl_close($ch);

            $timestamp = date("Y-m-d H:i:s");

            $title_mains = "Confirmed Successfully!!";
            $descriptions =
                "Booking #" . $id . " Has Been Confirmed Successfully.";

            $table = "tbl_notification";
            $field_values = ["uid", "datetime", "title", "description"];
            $data_values = [
                "$uid",
                "$timestamp",
                "$title_mains",
                "$descriptions",
            ];

            $h = new Estate();
            $h->restateinsertdata_Api($field_values, $data_values, $table);
        } elseif ($coll_type == "Check_in") {
            $table = "tbl_book";
            $field = "book_status='" . $status . "'";
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData_single($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Booking Check In  Successfully!!",
                    "message" => "Booking section!",
                    "action" => "check_in.php",
                ];
            }
            $bdata = $rstate
                ->query("select * from tbl_book where id=" . $id . "")
                ->fetch_assoc();
            $udata = $rstate
                ->query("select * from tbl_user where id=" . $bdata["uid"] . "")
                ->fetch_assoc();
            $name = $udata["name"];
            $uid = $bdata["uid"];

            $content = [
                "en" =>
                    $name .
                    ", Your Booking #" .
                    $id .
                    " Has Been Check In Successfully.",
            ];
            $heading = [
                "en" => "Check In Successfully!!",
            ];

            $fields = [
                "app_id" => $set["one_key"],
                "included_segments" => ["Active Users"],
                "data" => ["order_id" => $id, "type" => "normal"],
                "filters" => [
                    [
                        "field" => "tag",
                        "key" => "user_id",
                        "relation" => "=",
                        "value" => $uid,
                    ],
                ],
                "contents" => $content,
                "headings" => $heading,
            ];
            $fields = json_encode($fields);

            $ch = curl_init();
            curl_setopt(
                $ch,
                CURLOPT_URL,
                "https://onesignal.com/api/v1/notifications"
            );
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                "Content-Type: application/json; charset=utf-8",
                "Authorization: Basic " . $set["one_hash"],
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HEADER, false);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

            $response = curl_exec($ch);
            curl_close($ch);

            $timestamp = date("Y-m-d H:i:s");

            $title_mains = "Check In Successfully!!";
            $descriptions =
                "Booking #" . $id . " Has Been Check In Successfully.";

            $table = "tbl_notification";
            $field_values = ["uid", "datetime", "title", "description"];
            $data_values = [
                "$uid",
                "$timestamp",
                "$title_mains",
                "$descriptions",
            ];

            $h = new Estate();
            $h->restateinsertdata_Api($field_values, $data_values, $table);
        } elseif ($coll_type == "Check_out") {
            $table = "tbl_book";
            $field = "book_status='" . $status . "'";
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData_single($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Booking Check Out  Successfully!!",
                    "message" => "Booking section!",
                    "action" => "completed.php",
                ];
            }
            $bdata = $rstate
                ->query("select * from tbl_book where id=" . $id . "")
                ->fetch_assoc();
            $udata = $rstate
                ->query("select * from tbl_user where id=" . $bdata["uid"] . "")
                ->fetch_assoc();
            $name = $udata["name"];
            $uid = $bdata["uid"];

            $content = [
                "en" =>
                    $name .
                    ", Your Booking #" .
                    $id .
                    " Has Been Check Out Successfully.",
            ];
            $heading = [
                "en" => "Check Out Successfully!!",
            ];

            $fields = [
                "app_id" => $set["one_key"],
                "included_segments" => ["Active Users"],
                "data" => ["order_id" => $id, "type" => "normal"],
                "filters" => [
                    [
                        "field" => "tag",
                        "key" => "user_id",
                        "relation" => "=",
                        "value" => $uid,
                    ],
                ],
                "contents" => $content,
                "headings" => $heading,
            ];
            $fields = json_encode($fields);

            $ch = curl_init();
            curl_setopt(
                $ch,
                CURLOPT_URL,
                "https://onesignal.com/api/v1/notifications"
            );
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                "Content-Type: application/json; charset=utf-8",
                "Authorization: Basic " . $set["one_hash"],
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HEADER, false);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

            $response = curl_exec($ch);
            curl_close($ch);

            $timestamp = date("Y-m-d H:i:s");

            $title_mains = "Check Out Successfully!!";
            $descriptions =
                "Booking #" . $id . " Has Been Check Out Successfully.";

            $table = "tbl_notification";
            $field_values = ["uid", "datetime", "title", "description"];
            $data_values = [
                "$uid",
                "$timestamp",
                "$title_mains",
                "$descriptions",
            ];

            $h = new Estate();
            $h->restateinsertdata_Api($field_values, $data_values, $table);
        } elseif ($coll_type == "dark_mode") {
            $table = "tbl_setting";
            $field = "show_dark=" . $status . "";
            $where = "where id=" . $id . "";
            $h = new Estate();
            $check = $h->restateupdateData_single($field, $table, $where);
            if ($check == 1) {
                $returnArr = [
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "title" => "Dark Mode Status Change Successfully!!",
                    "message" => "Dark Mode section!",
                    "action" => $page_name,
                ];
            }
        } else {
            $returnArr = [
                "ResponseCode" => "200",
                "Result" => "false",
                "title" => "Option Not There!!",
                "message" => "Error!!",
                "action" => "dashboard.php",
            ];
        }
    } else {
        $returnArr = [
            "ResponseCode" => "200",
            "Result" => "false",
            "title" => "Don't Try New Function!",
            "message" => "welcome admin!!",
            "action" => "dashboard.php",
        ];
    }
} else {
    $returnArr = [
        "ResponseCode" => "200",
        "Result" => "false",
        "title" => "Don't Try New Function!",
        "message" => "welcome admin!!",
        "action" => "dashboard.php",
    ];
}
echo json_encode($returnArr); 
http_response_code($returnArr['ResponseCode']);
exit;
