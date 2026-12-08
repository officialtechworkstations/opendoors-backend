<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require dirname(dirname(__FILE__)) . '/include/estate.php';
require dirname(dirname(__FILE__)) . '/include/auth.php';
require dirname(dirname(__FILE__)) . '/include/notifications.php';
header('Content-type: text/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$data = json_decode(file_get_contents('php://input'), true) ?? [];
$auth_uid = requireAuth($data['uid'] ?? null);
if (
    $data['prop_id'] == '' or $data['check_in'] == ''
    or $data['check_out'] == '' or $data['subtotal'] == '' or $data['total'] == '' or $data['tax'] == ''
    or $data['p_method_id'] == '' or $data['book_for'] == '' or $data['prop_price'] == ''
) {
    $returnArr = array(
        "ResponseCode" => "401",
        "Result" => "false",
        "ResponseMsg" => "Something Went Wrong!"
    );
} else {
    $prop_id = strip_tags(mysqli_real_escape_string($rstate, $data['prop_id']));
    $uid = (int) $auth_uid;
    $vp = $rstate->query("select * from tbl_user where id=" . $uid . "")->fetch_assoc();
    if ($vp['wallet'] >= $data['wall_amt']) {
        $total_day = strip_tags(mysqli_real_escape_string($rstate, $data['total_day']));
        $check_in = strip_tags(mysqli_real_escape_string($rstate, $data['check_in']));
        $check_out = strip_tags(mysqli_real_escape_string($rstate, $data['check_out']));
        $subtotal = strip_tags(mysqli_real_escape_string($rstate, $data['subtotal']));
        $total = strip_tags(mysqli_real_escape_string($rstate, $data['total']));
        $tax = strip_tags(mysqli_real_escape_string($rstate, $data['tax']));
        $noguest = strip_tags(mysqli_real_escape_string($rstate, $data['noguest']));
        $p_method_id = strip_tags(mysqli_real_escape_string($rstate, $data['p_method_id']));
        $book_for = strip_tags(mysqli_real_escape_string($rstate, $data['book_for']));
        $prop_price = strip_tags(mysqli_real_escape_string($rstate, $data['prop_price']));
        $add_note = strip_tags(mysqli_real_escape_string($rstate, $data['add_note']));
        $transaction_id = strip_tags(mysqli_real_escape_string($rstate, $data['transaction_id']));
        $cou_amt = strip_tags(mysqli_real_escape_string($rstate, $data['cou_amt']));
        $wall_amt = strip_tags(mysqli_real_escape_string($rstate, $data['wall_amt']));

        $check_date = $rstate->query("SELECT * FROM tbl_book WHERE (check_in BETWEEN '" . $check_in . "' and '" . $check_out . "' OR check_out BETWEEN '" . $check_in . "' and '" . $check_out . "') and prop_id=" . $prop_id . " and book_status!='Cancelled'");
        $properti = $rstate->query("select * from tbl_property where id=" . $prop_id . " and status=1 and deleted_at IS NULL")->fetch_assoc();
        if (empty($properti)) {
            echo json_encode(["ResponseCode" => "404", "Result" => "false", "ResponseMsg" => "Property is unavailable!"]);
            exit;
        }
        $prop_img = $properti['image'];
        $prop_title = $properti['title'];
        $add_user_id = $properti['add_user_id'];
        if ($check_date->num_rows != 0) {
            $returnArr = array(
                "ResponseCode" => "401",
                "Result" => "false",
                "ResponseMsg" => "That Date Range Already Booked!"
            );
        } else {
            if ($book_for == 'self') {
                $timestamp = date("Y-m-d");
                $table = "tbl_book";
                $field_values = array(
                    "prop_id",
                    "uid",
                    "check_in",
                    "check_out",
                    "subtotal",
                    "total",
                    "tax",
                    "p_method_id",
                    "book_for",
                    "prop_price",
                    "book_date",
                    "add_note",
                    "transaction_id",
                    "cou_amt",
                    "wall_amt",
                    "total_day",
                    "prop_title",
                    "prop_img",
                    "add_user_id",
                    "noguest"
                );
                $data_values = array(
                    "$prop_id",
                    "$uid",
                    "$check_in",
                    "$check_out",
                    "$subtotal",
                    "$total",
                    "$tax",
                    "$p_method_id",
                    "$book_for",
                    "$prop_price",
                    "$timestamp",
                    "$add_note",
                    "$transaction_id",
                    "$cou_amt",
                    "$wall_amt",
                    "$total_day",
                    "$prop_title",
                    "$prop_img",
                    "$add_user_id",
                    "$noguest"
                );

                $h = new Estate();
                $oid = $h->restateinsertdata_Api_Id($field_values, $data_values, $table);

                if ($wall_amt != 0) {
                    $mt = intval($vp['wallet']) - intval($wall_amt);
                    $table = "tbl_user";
                    $field = array(
                        'wallet' => "$mt"
                    );
                    $where = "where id=" . $uid . "";
                    $h = new Estate();
                    $check = $h->restateupdateData_Api($field, $table, $where);

                    $table = "wallet_report";
                    $field_values = array(
                        "uid",
                        "message",
                        "status",
                        "amt",
                        "tdate"
                    );
                    $data_values = array(
                        "$uid",
                        'Wallet Used in Booking Id#' . $oid,
                        'Debit',
                        "$wall_amt",
                        "$timestamp"
                    );

                    $h = new Estate();
                    $checks = $h->restateinsertdata_Api($field_values, $data_values, $table);
                }

                $tbwallet = $rstate->query("select * from tbl_user where id=" . $uid . "")->fetch_assoc();
                $returnArr = array(
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "ResponseMsg" => "Booking Confirmed Successfully!!!",
                    "wallet" => $tbwallet['wallet'],
                    "book_id" => $oid
                );
            } else if ($book_for == 'other') {
                $timestamp = date("Y-m-d");
                $table = "tbl_book";
                $field_values = array(
                    "prop_id",
                    "uid",
                    "check_in",
                    "check_out",
                    "subtotal",
                    "total",
                    "tax",
                    "p_method_id",
                    "book_for",
                    "prop_price",
                    "book_date",
                    "add_note",
                    "transaction_id",
                    "cou_amt",
                    "wall_amt",
                    "total_day",
                    "prop_title",
                    "prop_img",
                    "add_user_id",
                    "noguest"
                );
                $data_values = array(
                    "$prop_id",
                    "$uid",
                    "$check_in",
                    "$check_out",
                    "$subtotal",
                    "$total",
                    "$tax",
                    "$p_method_id",
                    "$book_for",
                    "$prop_price",
                    "$timestamp",
                    "$add_note",
                    "$transaction_id",
                    "$cou_amt",
                    "$wall_amt",
                    "$total_day",
                    "$prop_title",
                    "$prop_img",
                    "$add_user_id",
                    "$noguest"
                );

                $h = new Estate();
                $oid = $h->restateinsertdata_Api_Id($field_values, $data_values, $table);

                if ($wall_amt != 0) {
                    $mt = intval($vp['wallet']) - intval($wall_amt);
                    $table = "tbl_user";
                    $field = array(
                        'wallet' => "$mt"
                    );
                    $where = "where id=" . $uid . "";
                    $h = new Estate();
                    $check = $h->restateupdateData_Api($field, $table, $where);

                    $table = "wallet_report";
                    $field_values = array(
                        "uid",
                        "message",
                        "status",
                        "amt",
                        "tdate"
                    );
                    $data_values = array(
                        "$uid",
                        'Wallet Used in Booking Id#' . $oid,
                        'Debit',
                        "$wall_amt",
                        "$timestamp"
                    );

                    $h = new Estate();
                    $checks = $h->restateinsertdata_Api($field_values, $data_values, $table);
                }

                $fname = strip_tags(mysqli_real_escape_string($rstate, $data['fname']));
                $lname = strip_tags(mysqli_real_escape_string($rstate, $data['lname']));
                $gender = strip_tags(mysqli_real_escape_string($rstate, $data['gender']));
                $email = strip_tags(mysqli_real_escape_string($rstate, $data['email']));
                $mobile = strip_tags(mysqli_real_escape_string($rstate, $data['mobile']));
                $ccode = strip_tags(mysqli_real_escape_string($rstate, $data['ccode']));
                $country = strip_tags(mysqli_real_escape_string($rstate, $data['country']));
                $table = "tbl_person_record";
                $field_values = array(
                    "fname",
                    "lname",
                    "gender",
                    "email",
                    "mobile",
                    "ccode",
                    "country",
                    "book_id"

                );
                $data_values = array(
                    "$fname",
                    "$lname",
                    "$gender",
                    "$email",
                    "$mobile",
                    "$ccode",
                    "$country",
                    "$oid"

                );

                $h = new Estate();
                $vp = $h->restateinsertdata_Api($field_values, $data_values, $table);

                $tbwallet = $rstate->query("select * from tbl_user where id=" . $uid . "")->fetch_assoc();
                $returnArr = array(
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "ResponseMsg" => "Booking Confirmed Successfully!!!",
                    "wallet" => $tbwallet['wallet'],
                    "book_id" => $oid
                );
            } else {
                $returnArr = array(
                    "ResponseCode" => "401",
                    "Result" => "false",
                    "ResponseMsg" => "Not Try Other Options!!"
                );
            }
        }

        if (! empty($oid)) {
        $udata = $rstate->query("select * from tbl_user where id=" . $uid . "")->fetch_assoc();
        $name = $udata['name'];

        $content = array(
            "en" => $name . ', Your Booking #' . $oid . ' Has Been Received.'
        );
        $heading = array(
            "en" => "Booking Received!!"
        );

        $fields = array(
            'app_id' => $set['one_key'],
            'included_segments' => array(
                "Active Users"
            ),
            'data' => array(
                "order_id" => $oid,
                "type" => 'normal'
            ),
            'filters' => array(
                array(
                    'field' => 'tag',
                    'key' => 'user_id',
                    'relation' => '=',
                    'value' => $uid
                )
            ),
            'contents' => $content,
            'headings' => $heading
        );
        $fields = json_encode($fields);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "https://onesignal.com/api/v1/notifications");
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/json; charset=utf-8',
            'Authorization: Basic ' . $set['one_hash']
        ));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        $response = curl_exec($ch);

        $timestamp = date("Y-m-d H:i:s");

        $title_mains = "Booking Received!!";
        $descriptions = 'New Booking #' . $oid . ' Has Been Received.';

        $table = "tbl_notification";
        $field_values = array(
            "uid",
            "datetime",
            "title",
            "description",
            "type",
            "booking_id",
            "prop_id",
            "event_key"
        );
        $data_values = array(
            "$uid",
            "$timestamp",
            "$title_mains",
            "$descriptions",
            NOTIFICATION_TYPE_BOOKING,
            (int) $oid,
            (int) $prop_id,
            'booking_received:' . (int) $oid
        );

        $h = new Estate();
        $h->restateinsertdata_Api($field_values, $data_values, $table);

        $guest_name = trim((string) ($name ?? '')) ?: 'A guest';
        notifyPropertyHost(
            $rstate,
            (int) $prop_id,
            $uid,
            NOTIFICATION_TYPE_BOOKING,
            'New Booking',
            $guest_name . ' booked ' . $prop_title . ' (Booking #' . $oid . ').',
            'booking:' . $oid,
            ['booking_id' => (int) $oid]
        );
        }
    } else {
        $tbwallet = $rstate->query("select * from tbl_user where id=" . $uid . "")->fetch_assoc();
        $returnArr = array(
            "ResponseCode" => "200",
            "Result" => "false",
            "ResponseMsg" => "Wallet Balance Not There As Per Booking Amount Refresh One Time Screen!!!",
            "wallet" => $tbwallet['wallet']
        );
    }
}

echo json_encode($returnArr);
exit;
