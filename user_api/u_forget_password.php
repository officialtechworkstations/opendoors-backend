<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require_once __DIR__ . '/registration_otp.php';
header('Content-type: text/json');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(["ResponseCode" => "405", "Result" => "false", "ResponseMsg" => "Method not allowed."]);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];

$ccode       = trim((string) ($data['ccode'] ?? ''));
$mobile      = trim((string) ($data['mobile'] ?? ''));
$password    = strip_tags((string) ($data['password'] ?? ''));
$challengeId = (string) ($data['challenge_id'] ?? '');
$otp         = (string) ($data['otp'] ?? '');

if ($ccode === '' || $mobile === '' || $password === '' || $challengeId === '' || $otp === '') {
    $returnArr = ["ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "The country code, mobile, password and code fields are required. Please check and try again!"];
} else {
    $phone = normalizePhoneIdentity($mobile, $ccode);
    $user  = findUserByPhone($rstate, $mobile, $ccode);

    if (! $user) {
        $returnArr = ["ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "mobile Not Matched!!!!"];
    } else {
        try {
            $verified = registrationOtpConsume($rstate, $challengeId, $otp, $phone['mobile'], $phone['ccode'], 'standard');
        } catch (Throwable $e) {
            $verified = false;
        }

        if (! $verified) {
            $returnArr = ["ResponseCode" => "422", "Result" => "false", "ResponseMsg" => "Invalid, expired, or already used verification code. Please request a new OTP."];
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $uid  = (int) $user['id'];

            $stmt = $rstate->prepare('UPDATE tbl_user SET password=?, mobile=?, ccode=? WHERE id=? LIMIT 1');
            $stmt->bind_param('sssi', $hash, $phone['mobile'], $phone['ccode'], $uid);
            $changed = $stmt->execute();

            if ($changed) {
                $revoke = $rstate->prepare('DELETE FROM tbl_auth_tokens WHERE uid=?');
                $revoke->bind_param('i', $uid);
                $revoke->execute();
            }

            $returnArr = $changed
                ? ["ResponseCode" => "200", "Result" => "true", "ResponseMsg" => "Password Changed Successfully!"]
                : ["ResponseCode" => "500", "Result" => "false", "ResponseMsg" => "Password could not be changed. Please try again."];
        }
    }
}

echo json_encode($returnArr);
