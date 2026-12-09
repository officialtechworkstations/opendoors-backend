<?php
require dirname(__DIR__, 2) . '/include/reconfig.php';
require_once dirname(__DIR__, 2) . '/include/auth.php';
require_once dirname(__DIR__, 2) . '/include/bookings.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : [];
$uid = requireToken($data['uid'] ?? null);

if (! bookingPaymentsEnabled()) {
    errorResponse('Booking payments are not available yet.', 503, 'BOOKING_PAYMENTS_DISABLED');
}

const BOOKING_PAYSTACK_METHOD_ID = 6;

$text = static function ($key, int $max = 1000) use ($data): string {
    $value = $data[$key] ?? '';
    return is_scalar($value) ? mb_substr(trim(strip_tags((string) $value)), 0, $max) : '';
};

$propId = filter_var($data['prop_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$guests = filter_var($data['noguest'] ?? ($data['guests'] ?? 1), FILTER_VALIDATE_INT);
$guests = $guests === false ? 0 : (int) $guests;
$bookFor = $text('book_for', 10) ?: 'self';
if (! in_array($bookFor, ['self', 'other'], true)) {
    errorResponse('book_for must be self or other.', 422, 'BOOKING_REQUEST_INVALID');
}
foreach (['wall_amt', 'cou_amt'] as $key) {
    if (isset($data[$key]) && is_numeric($data[$key]) && (float) $data[$key] > 0) {
        errorResponse('Wallet and coupon payments are not available for bookings yet.', 422, 'BOOKING_OPTION_UNAVAILABLE');
    }
}
if (isset($data['p_method_id']) && $data['p_method_id'] !== '' && (int) $data['p_method_id'] !== BOOKING_PAYSTACK_METHOD_ID) {
    errorResponse('Only Paystack is available for bookings.', 422, 'BOOKING_OPTION_UNAVAILABLE');
}

$other = [];
if ($bookFor === 'other') {
    foreach (['fname', 'lname', 'gender', 'email', 'mobile', 'ccode', 'country'] as $key) {
        $other[$key] = $text($key, 191);
    }
    if ($other['fname'] === '' || $other['mobile'] === '') {
        errorResponse('fname and mobile are required when booking for someone else.', 422, 'BOOKING_REQUEST_INVALID');
    }
}
$note = $text('add_note', 1000);

$rstate->begin_transaction();
try {
    $stmt = $rstate->prepare('SELECT id, status FROM tbl_user WHERE id = ? FOR UPDATE');
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    if (! $user || (int) $user['status'] !== 1) {
        $rstate->rollback();
        errorResponse('Your account cannot make bookings.', 403, 'BOOKING_ACCOUNT_INVALID');
    }

    $stmt = $rstate->prepare('SELECT id FROM tbl_property WHERE id = ? FOR UPDATE');
    $stmt->bind_param('i', $propId);
    $stmt->execute();
    $stmt->get_result();

    $result = bookingQuote($rstate, (int) $propId, $data['check_in'] ?? '', $data['check_out'] ?? '', $guests, $uid);
    if (isset($result['error'])) {
        $rstate->rollback();
        errorResponse($result['error'][1], $result['error'][2], $result['error'][0]);
    }
    $quote = $result['quote'];
    $kobo = $result['kobo'];
    $property = $result['property'];

    if (isset($data['total_day']) && $data['total_day'] !== '' && (int) $data['total_day'] !== (int) $quote['nights']) {
        $rstate->rollback();
        errorResponse('total_day does not match the selected dates (' . $quote['nights'] . ' nights).', 422, 'BOOKING_NIGHTS_MISMATCH');
    }

    $now = date('Y-m-d H:i:s');
    $stmt = $rstate->prepare("SELECT * FROM tbl_book WHERE uid = ? AND prop_id = ? AND check_in = ? AND check_out = ? AND book_status <> 'Cancelled' AND payment_status = 'pending' AND hold_expires_at > ? ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('iisss', $uid, $propId, $quote['check_in'], $quote['check_out'], $now);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    if ($existing) {
        $rstate->commit();
        successResponse('Booking is reserved. Complete payment to confirm it.', ['booking' => bookingPublicPricing($existing), 'reused' => true]);
    }

    if (! $quote['available']) {
        $rstate->rollback();
        errorResponse('These dates are no longer available.', 409, 'BOOKING_DATES_UNAVAILABLE');
    }

    $hold = date('Y-m-d H:i:s', time() + bookingHoldMinutes() * 60);
    $today = date('Y-m-d');
    $subtotal = $kobo['subtotal'] / 100;
    $total = $kobo['guest'] / 100;
    $tax = 0.0;
    $zero = 0.0;
    $method = BOOKING_PAYSTACK_METHOD_ID;
    $propPrice = (int) round($kobo['nightly'] / 100);
    $nights = (int) $quote['nights'];
    $paymentStatus = 'pending';
    $nightly = $kobo['nightly'] / 100;
    $guestPayment = $kobo['guest'] / 100;
    $rate = (float) $quote['commission_rate'];
    $commission = $kobo['commission'] / 100;
    $hostEarning = $kobo['host'] / 100;
    $discount = $kobo['discount'] / 100;
    $title = (string) $property['title'];
    $image = (string) $property['image'];
    $hostId = (int) $property['add_user_id'];

    $stmt = $rstate->prepare('INSERT INTO tbl_book (prop_id, uid, book_date, check_in, check_out, subtotal, total, tax, cou_amt, wall_amt, p_method_id, add_note, book_for, prop_price, total_day, prop_img, prop_title, add_user_id, noguest, payment_status, hold_expires_at, nightly_price, guest_payment, commission_rate, platform_commission, host_earning, referral_discount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->bind_param(
        'iisssdddddissiissiissdddddd',
        $propId, $uid, $today, $quote['check_in'], $quote['check_out'],
        $subtotal, $total, $tax, $zero, $zero,
        $method, $note, $bookFor, $propPrice, $nights,
        $image, $title, $hostId, $guests, $paymentStatus,
        $hold, $nightly, $guestPayment, $rate, $commission, $hostEarning, $discount
    );
    $stmt->execute();
    $bookingId = (int) $rstate->insert_id;

    if ($bookFor === 'other') {
        $stmt = $rstate->prepare('INSERT INTO tbl_person_record (fname, lname, gender, email, mobile, ccode, country, book_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('sssssssi', $other['fname'], $other['lname'], $other['gender'], $other['email'], $other['mobile'], $other['ccode'], $other['country'], $bookingId);
        $stmt->execute();
    }

    $stmt = $rstate->prepare('SELECT * FROM tbl_book WHERE id = ?');
    $stmt->bind_param('i', $bookingId);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
    $rstate->commit();
} catch (Throwable $e) {
    $rstate->rollback();
    error_log('bookings/create failed for user ' . $uid . ': ' . $e->getMessage());
    errorResponse('The booking could not be created. Please try again.', 500, 'BOOKING_CREATE_FAILED');
}

successResponse('Booking is reserved. Complete payment to confirm it.', ['booking' => bookingPublicPricing($booking), 'book_id' => $bookingId, 'reused' => false]);
