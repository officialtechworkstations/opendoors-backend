<?php
require dirname(__DIR__) . '/include/reconfig.php';
require_once dirname(__DIR__) . '/include/auth.php';
require_once dirname(__DIR__) . '/include/paystack_checkout.php';
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    checkoutError(405, 'METHOD_NOT_ALLOWED', 'Method Not Allowed. Expected POST.');
}
$uid = requireAuth();
$input = json_decode(file_get_contents('php://input'), true);
$input = is_array($input) ? $input : [];
$purpose = (string) ($input['purpose'] ?? '');
$resourceId = filter_var($input['resource_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
if (! in_array($purpose, ['booking','package','wallet'], true) || ($purpose !== 'wallet' && $resourceId <= 0)) {
    checkoutError(422, 'PAYMENT_REQUEST_INVALID', 'A valid payment purpose and resource are required.');
}
if ($purpose === 'booking' && ! bookingPaymentsEnabled()) {
    checkoutError(503, 'BOOKING_PAYMENTS_DISABLED', 'Booking checkout is temporarily unavailable.');
}
$stmt = $rstate->prepare('SELECT email, status FROM tbl_user WHERE id=? LIMIT 1');
$stmt->bind_param('i', $uid);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
if (! $user || (int) $user['status'] !== 1 || ! filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
    checkoutError(403, 'PAYMENT_ACCOUNT_INVALID', 'Your account needs an active status and a valid email address to pay.');
}
$holdUntil = null;
if ($purpose === 'booking') {
    $stmt = $rstate->prepare('SELECT * FROM tbl_book WHERE id=? AND uid=? LIMIT 1');
    $stmt->bind_param('ii', $resourceId, $uid);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
    if (! $booking) { checkoutError(404, 'PAYMENT_RESOURCE_INVALID', 'Booking not found.'); }
    if ($booking['payment_status'] === 'paid') { checkoutError(409, 'BOOKING_ALREADY_PAID', 'This booking has already been paid.'); }
    if ($booking['payment_status'] !== 'pending' || $booking['book_status'] === 'Cancelled' || $booking['guest_payment'] === null) {
        checkoutError(409, 'PAYMENT_RESOURCE_INVALID', 'This booking cannot be paid.');
    }
    if (empty($booking['hold_expires_at']) || strtotime($booking['hold_expires_at']) <= time()) {
        checkoutError(409, 'BOOKING_HOLD_EXPIRED', 'This reservation has expired. Create the booking again.');
    }
    $amount = checkoutAmountKobo(number_format((float) $booking['guest_payment'], 2, '.', ''));
    $holdUntil = date('Y-m-d H:i:s', max(strtotime($booking['hold_expires_at']), time() + bookingHoldMinutes() * 60));
} elseif ($purpose === 'package') {
    $stmt = $rstate->prepare('SELECT price FROM tbl_package WHERE id=? AND status=1 LIMIT 1');
    $stmt->bind_param('i', $resourceId);
    $stmt->execute();
    $resource = $stmt->get_result()->fetch_assoc();
    if (! $resource) { checkoutError(404, 'PAYMENT_RESOURCE_INVALID', 'Package not found.'); }
    $amount = checkoutAmountKobo((string) $resource['price']);
} else {
    $resourceId = 0;
    $raw = $input['amount'] ?? '';
    $raw = is_scalar($raw) ? trim((string) $raw) : '';
    if (! preg_match('/^[0-9]+$/', $raw)) {
        checkoutError(422, 'PAYMENT_AMOUNT_INVALID', 'Enter the wallet amount in whole naira.');
    }
    $min = (int) (checkoutConfig('WALLET_TOPUP_MIN_NAIRA') ?: 100);
    $max = (int) (checkoutConfig('WALLET_TOPUP_MAX_NAIRA') ?: 1000000);
    if ((int) $raw < $min || (int) $raw > $max) {
        checkoutError(422, 'PAYMENT_AMOUNT_OUT_OF_RANGE', 'Wallet top-ups must be between ₦' . number_format($min) . ' and ₦' . number_format($max) . '.', ['min_amount' => $min, 'max_amount' => $max]);
    }
    $amount = checkoutAmountKobo($raw);
}
if ($amount === null) { checkoutError(422, 'PAYMENT_AMOUNT_INVALID', 'The payment amount is invalid.'); }
try { $secret = checkoutSecret(); }
catch (Throwable $e) { checkoutError(503, 'PAYMENT_UNAVAILABLE', 'Payment service is unavailable.'); }
$mode = checkoutMode();
$reference = 'OD-' . strtoupper($purpose) . '-' . bin2hex(random_bytes(12));
$currency = 'NGN';
$stmt = $rstate->prepare('INSERT INTO paystack_transactions (reference, uid, purpose, resource_id, amount_kobo, currency, mode) VALUES (?, ?, ?, ?, ?, ?, ?)');
$stmt->bind_param('sisiiss', $reference, $uid, $purpose, $resourceId, $amount, $currency, $mode);
$stmt->execute();
if ($holdUntil !== null) {
    $stmt = $rstate->prepare("UPDATE tbl_book SET hold_expires_at=? WHERE id=? AND payment_status='pending'");
    $stmt->bind_param('si', $holdUntil, $resourceId);
    $stmt->execute();
}
$appUrl = checkoutAppUrl();
$response = checkoutRequest('/transaction/initialize', $secret, [
    'email' => $user['email'], 'amount' => $amount, 'currency' => $currency,
    'reference' => $reference,
    'callback_url' => $appUrl . '/paystack/callback.php',
    'metadata' => [
        'purpose' => $purpose,
        'resource_id' => $resourceId,
        'cancel_action' => $appUrl . '/paystack/cancel.php?reference=' . $reference,
    ],
]);
if (! $response || empty($response['authorization_url']) || ($response['reference'] ?? '') !== $reference) {
    $stmt = $rstate->prepare("UPDATE paystack_transactions SET status='failed' WHERE reference=? AND status='pending'");
    $stmt->bind_param('s', $reference);
    $stmt->execute();
    checkoutError(503, 'PAYMENT_INITIALIZATION_FAILED', 'Payment could not be started. Please try again.');
}
echo json_encode([
    'success' => true,
    'authorization_url' => $response['authorization_url'],
    'access_code' => (string) ($response['access_code'] ?? ''),
    'reference' => $reference,
    'purpose' => $purpose,
    'resource_id' => $resourceId,
    'amount_kobo' => $amount,
    'currency' => $currency,
    'hold_expires_at' => $holdUntil,
]);
