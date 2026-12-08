<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require dirname(dirname(__FILE__)) . '/include/estate.php';
require dirname(dirname(__FILE__)) . '/include/auth.php';
require_once __DIR__ . '/registration_otp.php';
header('Content-type: text/json');
$data = json_decode(file_get_contents('php://input'), true);
function generate_random()
{
    require dirname(dirname(__FILE__)) . '/include/reconfig.php';
    $six_digit_random_number = mt_rand(100000, 999999);
    $c_refer                 = $rstate->query("select * from tbl_user where refercode=" . $six_digit_random_number . "")->num_rows;
    if ($c_refer != 0) {
        generate_random();
    } else {
        return $six_digit_random_number;
    }
}

if (! is_array($data) || trim((string) ($data['name'] ?? '')) === '' || trim((string) ($data['mobile'] ?? '')) === '' || (string) ($data['password'] ?? '') === '' || trim((string) ($data['ccode'] ?? '')) === '' || trim((string) ($data['email'] ?? '')) === '') {
    $returnArr = array(
        "ResponseCode" => "422",
        "Result" => "false",
        "ResponseMsg" => "Name, email, mobile, country code, and password are required."
    );
} else {
    
    $name     = trim(strip_tags(mysqli_real_escape_string($rstate, $data['name'])));
    $email     = trim(strip_tags(mysqli_real_escape_string($rstate, $data['email'])));
    $phone     = normalizePhoneIdentity($data['mobile'], $data['ccode']);
    $mobile    = $rstate->real_escape_string($phone['mobile']);
    $ccode     = $rstate->real_escape_string($phone['ccode']);
    $password  = password_hash(trim(strip_tags($data['password'])), PASSWORD_BCRYPT);
    $refercode = trim(strip_tags(mysqli_real_escape_string($rstate, (string) ($data['refercode'] ?? ''))));
    $accept_newsletter = ! empty($data['accept_newsletter']) ? 1 : 0;
    $accept_privacy_policy  = ! empty($data['accept_privacy_policy']) ? 1 : 0;
    $accept_terms_condition = ! empty($data['accept_terms_condition']) ? 1 : 0;
    
    
    $existingMobile = findUserByPhone($rstate, $data['mobile'], $data['ccode']);
    $checkemail = $rstate->query("select * from tbl_user where email='" . $email . "'");
    
    if ($existingMobile) {
        $returnArr = array(
            "ResponseCode" => "401",
            "Result" => "false",
            "ResponseMsg" => "Mobile Number Already Used!"
        );
    } else if ($checkemail->num_rows != 0) {
        $returnArr = array(
            "ResponseCode" => "401",
            "Result" => "false",
            "ResponseMsg" => "Email Address Already Used!"
        );
    } else {
        try {
            $verified = registrationOtpConsume($rstate, (string) ($data['challenge_id'] ?? ''), (string) ($data['otp'] ?? ''), $phone['mobile'], $phone['ccode'], 'standard');
        } catch (Throwable $e) { $verified = false; }
        if (! $verified) {
            $returnArr = ['ResponseCode'=>'422','Result'=>'false','ResponseMsg'=>'Invalid, expired, or already used verification code. Please request a new OTP.'];
        } else {
        
        if ($refercode != '') {
            $c_refer = $rstate->query("select * from tbl_user where refercode=" . $refercode . "")->num_rows;
            if ($c_refer != 0) {
                
                $timestamp    = date("Y-m-d H:i:s");
                $prentcode    = generate_random();
                $wallet       = $rstate->query("select * from tbl_setting")->fetch_assoc();
                $fin          = '0';
                $table        = "tbl_user";
                $field_values = array(
                    "name",
                    "email",
                    "mobile",
                    "reg_date",
                    "password",
                    "ccode",
                    "refercode",
                    "wallet",
                    "parentcode",
                    "accept_newsletter",
                    "accept_privacy_policy",
                    "accept_terms_condition",
                );
                $data_values  = array(
                    "$name",
                    "$email",
                    "$mobile",
                    "$timestamp",
                    "$password",
                    "$ccode",
                    "$prentcode",
                    "$fin",
                    "$refercode",
                    "$accept_newsletter",
                    "$accept_privacy_policy",
                    "$accept_terms_condition",
                );
                
                $h     = new Estate();
                $check = $h->restateinsertdata_Api_Id($field_values, $data_values, $table);
                
                $table        = "wallet_report";
                $field_values = array(
                    "uid",
                    "message",
                    "status",
                    "amt",
                    "tdate"
                );
                $data_values  = array(
                    "$check",
                    'Sign up Credit Added!!',
                    'Credit',
                    "$fin",
                    "$timestamp"
                );
                
                if ((float) $fin > 0) {
                    $h      = new Estate();
                    $checks = $h->restateinsertdata_Api($field_values, $data_values, $table);
                }
                
                $c = $rstate->query("select * from tbl_user where id=" . $check . "")->fetch_assoc();
                
                // Update OneSignal tags if newsletter accepted
                if ($accept_newsletter == 1) {
                    oneSignalNewsLetterSubscription($check, true, ['email' => trim($email)]);
                }
                $tokenData = issueToken((int)$c['id']);
                
                $returnArr = array(
                    "UserLogin" => publicUserData($c),
                    "access_token" => $tokenData['token'],
                    "expires_in" => $tokenData['expires_in'],
                    "refresh_token" => $tokenData['refresh_token'],
                    "refresh_expires_in" => $tokenData['refresh_expires_in'],
                    "ResponseCode" => "200",
                    "Result" => "true",
                    "ResponseMsg" => "Sign Up Done Successfully!"
                );
            } else {
                $returnArr = array(
                    "ResponseCode" => "401",
                    "Result" => "false",
                    "ResponseMsg" => "Refer Code Not Found Please Try Again!!"
                );
            }
        } else {
            $timestamp    = date("Y-m-d H:i:s");
            $prentcode    = generate_random();
            $table        = "tbl_user";
            $field_values = array(
                "name",
                "email",
                "mobile",
                "reg_date",
                "password",
                "ccode",
                "refercode",
                "accept_newsletter",
                "accept_privacy_policy",
                "accept_terms_condition",
            );
            $data_values  = array(
                "$name",
                "$email",
                "$mobile",
                "$timestamp",
                "$password",
                "$ccode",
                "$prentcode",
                "$accept_newsletter",
                "$accept_privacy_policy",
                "$accept_terms_condition",
            );
            $h            = new Estate();
            $check        = $h->restateinsertdata_Api_Id($field_values, $data_values, $table);
            $c            = $rstate->query("select * from tbl_user where id=" . $check . "")->fetch_assoc();
            
            // Update OneSignal tags if newsletter accepted
            if ($accept_newsletter == 1) {
                oneSignalNewsLetterSubscription($check, true, ['email' => trim($email)]);
            }
            $tokenData = issueToken((int)$c['id']);
            
            $returnArr    = array(
                "UserLogin" => publicUserData($c),
                "access_token" => $tokenData['token'],
                "expires_in" => $tokenData['expires_in'],
                "refresh_token" => $tokenData['refresh_token'],
                "refresh_expires_in" => $tokenData['refresh_expires_in'],
                "ResponseCode" => "200",
                "Result" => "true",
                "ResponseMsg" => "Sign Up Done Successfully!"
            );
            
        }
        
        }
    }
}

http_response_code((int) $returnArr['ResponseCode']);
echo json_encode($returnArr);
