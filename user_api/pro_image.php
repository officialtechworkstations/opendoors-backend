<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require_once dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: text/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$uid = requireToken($data['uid'] ?? null);

$img = is_string($data['img'] ?? null) ? trim($data['img']) : '';

if ($img === '') {
    echo json_encode(["ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Something Went Wrong!"]);
    exit;
}

if (preg_match('/^data:image\/[a-z0-9.+-]+;base64,/i', $img, $prefix)) {
    $img = substr($img, strlen($prefix[0]));
}

$img = preg_replace('/\s+/', '', str_replace(' ', '+', $img));
$binary = base64_decode($img, true);

if ($binary === false || $binary === '') {
    errorResponse('The photo could not be read. Please choose another image.', 422, 'PROFILE_IMAGE_INVALID');
}

if (strlen($binary) > 5 * 1024 * 1024) {
    errorResponse('The photo must be 5 MB or smaller.', 422, 'PROFILE_IMAGE_TOO_LARGE');
}

$extensions = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
$info = @getimagesizefromstring($binary);

if (! $info || ! isset($extensions[$info[2]]) || $info[0] < 1 || $info[1] < 1) {
    errorResponse('The photo must be a PNG, JPEG or WebP image.', 422, 'PROFILE_IMAGE_INVALID');
}

$root = dirname(dirname(__FILE__));
$path = 'images/profile/' . bin2hex(random_bytes(8)) . '.' . $extensions[$info[2]];
$written = @file_put_contents($root . '/' . $path, $binary, LOCK_EX);

if ($written !== strlen($binary) || ! is_file($root . '/' . $path)) {
    error_log('pro_image could not write ' . $path . ' for user ' . $uid);
    @unlink($root . '/' . $path);
    errorResponse('The photo could not be saved. Please try again.', 500, 'PROFILE_IMAGE_SAVE_FAILED');
}

try {
    $stmt = $rstate->prepare('UPDATE tbl_user SET pro_pic=? WHERE id=?');
    $stmt->bind_param('si', $path, $uid);
    if (! $stmt->execute()) {
        throw new RuntimeException($stmt->error);
    }
} catch (Throwable $e) {
    error_log('pro_image update failed for user ' . $uid . ': ' . $e->getMessage());
    @unlink($root . '/' . $path);
    errorResponse('The photo could not be saved. Please try again.', 500, 'PROFILE_IMAGE_SAVE_FAILED');
}

$stmt = $rstate->prepare('SELECT * FROM tbl_user WHERE id=?');
$stmt->bind_param('i', $uid);
$stmt->execute();
$c = $stmt->get_result()->fetch_assoc();

echo json_encode(["UserLogin" => publicUserData($c), "ResponseCode" => "200", "Result" => "true", "ResponseMsg" => "Profile Image Upload Successfully!!"]);
exit;
