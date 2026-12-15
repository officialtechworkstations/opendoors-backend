<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require_once dirname(dirname(__FILE__)) . '/include/auth.php';
header('Content-type: text/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$changingPassword = (string) ($data['password'] ?? '') !== '';
$uid = requireToken($data['uid'] ?? null);

if ($changingPassword && isset($data['uid']) && (int) $data['uid'] > 0 && (int) $data['uid'] !== $uid) {
    errorResponse('The uid does not match the signed-in user.', 403, 'AUTH_UID_MISMATCH');
}

$profileText = static function ($value): string {
    return is_scalar($value) ? trim(strip_tags((string) $value)) : '';
};

$name = $profileText($data['name'] ?? '');
$email = strtolower($profileText($data['email'] ?? ''));
$gender = strtolower($profileText($data['gender'] ?? ''));

if ($name === '' && $email === '' && $gender === '' && ! $changingPassword) {
    echo json_encode(["ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "Something Went Wrong!"]);
    exit;
}

if (mb_strlen($name) > 191) {
    errorResponse('Name must be 191 characters or fewer.', 422, 'PROFILE_INVALID_NAME');
}

if ($email !== '' && (strlen($email) > 191 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
    errorResponse('Enter a valid email address.', 422, 'PROFILE_INVALID_EMAIL');
}

if ($gender !== '' && ! in_array($gender, ['male', 'female'], true)) {
    errorResponse('Gender must be male or female.', 422, 'PROFILE_INVALID_GENDER');
}

$stmt = $rstate->prepare('SELECT id, email FROM tbl_user WHERE id=? LIMIT 1');
$stmt->bind_param('i', $uid);
$stmt->execute();
$current = $stmt->get_result()->fetch_assoc();

if (! $current) {
    echo json_encode(["ResponseCode" => "401", "Result" => "false", "ResponseMsg" => "User Not Exist!!!!"]);
    exit;
}

if ($email !== '' && $email !== strtolower(trim((string) $current['email']))) {
    $stmt = $rstate->prepare('SELECT id FROM tbl_user WHERE LOWER(email)=? AND id<>? LIMIT 1');
    $stmt->bind_param('si', $email, $uid);
    $stmt->execute();

    if ($stmt->get_result()->fetch_assoc()) {
        errorResponse('Email Address Already Used!', 409, 'PROFILE_EMAIL_TAKEN');
    }
}

$sets = [];
$types = '';
$params = [];

if ($name !== '') {
    $sets[] = 'name=?';
    $types .= 's';
    $params[] = $name;
}

if ($email !== '') {
    $sets[] = 'email=?';
    $types .= 's';
    $params[] = $email;
}

if ($gender !== '') {
    $sets[] = 'gender=?';
    $types .= 's';
    $params[] = $gender;
}

if ($changingPassword) {
    $sets[] = 'password=?';
    $types .= 's';
    $params[] = password_hash(strip_tags((string) $data['password']), PASSWORD_BCRYPT);
}

$types .= 'i';
$params[] = $uid;

try {
    $stmt = $rstate->prepare('UPDATE tbl_user SET ' . implode(', ', $sets) . ' WHERE id=?');
    $stmt->bind_param($types, ...$params);
    if (! $stmt->execute()) {
        throw new RuntimeException($stmt->error);
    }
} catch (Throwable $e) {
    error_log('u_profile_edit update failed for user ' . $uid . ': ' . $e->getMessage());
    errorResponse('Profile could not be saved. Please try again.', 500, 'PROFILE_UPDATE_FAILED');
}

$stmt = $rstate->prepare('SELECT * FROM tbl_user WHERE id=?');
$stmt->bind_param('i', $uid);
$stmt->execute();
$c = $stmt->get_result()->fetch_assoc();

echo json_encode(["UserLogin" => publicUserData($c), "ResponseCode" => "200", "Result" => "true", "ResponseMsg" => "Profile Update successfully!"]);
exit;
