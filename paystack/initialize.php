<?php
require dirname(__DIR__) . '/include/reconfig.php';
require dirname(__DIR__) . '/include/auth.php';
require dirname(__DIR__) . '/include/paystack_checkout.php';
header('Content-Type: application/json');
$uid = requireAuth();
$input = json_decode(file_get_contents('php://input'), true);
$purpose = (string) ($input['purpose'] ?? '');
$resourceId = filter_var($input['resource_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
if (! in_array($purpose, ['booking','package','wallet'], true) || ($purpose !== 'wallet' && $resourceId <= 0)) {
    checkoutError(422, 'PAYMENT_REQUEST_INVALID', 'A valid payment purpose and resource are required.');
}
if ($purpose === 'booking') {
    checkoutError(503, 'BOOKING_PRICING_UNAVAILABLE', 'Booking checkout is temporarily unavailable.');
}
$user = $rstate->query('SELECT email, status FROM tbl_user WHERE id=' . $uid . ' LIMIT 1')->fetch_assoc();
if (! $user || (int) $user['status'] !== 1 || ! filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
    checkoutError(403, 'PAYMENT_ACCOUNT_INVALID', 'Your account cannot start this payment.');
}
if ($purpose === 'booking') {
    $resource = $rstate->query("SELECT total, book_status, transaction_id FROM tbl_book WHERE id=$resourceId AND uid=$uid LIMIT 1")->fetch_assoc();
    if (! $resource || $resource['book_status'] === 'Cancelled' || ! empty($resource['transaction_id'])) {
        checkoutError(409, 'PAYMENT_RESOURCE_INVALID', 'This booking cannot be paid.');
    }
    $amount = checkoutAmountKobo((string) $resource['total']);
} elseif ($purpose === 'package') {
    $resource = $rstate->query("SELECT price FROM tbl_package WHERE id=$resourceId AND status=1 LIMIT 1")->fetch_assoc();
    if (! $resource) { checkoutError(404, 'PAYMENT_RESOURCE_INVALID', 'Package not found.'); }
    $amount = checkoutAmountKobo((string) $resource['price']);
} else {
    $resourceId = 0;
    $amount = checkoutAmountKobo((string) ($input['amount'] ?? ''));
}
if ($amount === null) { checkoutError(422, 'PAYMENT_AMOUNT_INVALID', 'The payment amount is invalid.'); }
try { $secret = checkoutSecret(); }
catch (Throwable $e) { checkoutError(503, 'PAYMENT_UNAVAILABLE', 'Payment service is unavailable.'); }
$mode = checkoutMode();
$reference = 'OD-' . strtoupper($purpose) . '-' . bin2hex(random_bytes(12));
$stmt = $rstate->prepare('INSERT INTO paystack_transactions (reference, uid, purpose, resource_id, amount_kobo, currency, mode) VALUES (?, ?, ?, ?, ?, ?, ?)');
$currency = 'NGN';
$stmt->bind_param('sisiiss', $reference, $uid, $purpose, $resourceId, $amount, $currency, $mode);
$stmt->execute();
$response = checkoutRequest('/transaction/initialize', $secret, [
    'email' => $user['email'], 'amount' => $amount, 'currency' => $currency,
    'reference' => $reference,
    'callback_url' => 'https://admin.opendoorsapp.com/paystack/callback.php',
]);
if (! $response || empty($response['authorization_url']) || ($response['reference'] ?? '') !== $reference) {
    $stmt = $rstate->prepare("UPDATE paystack_transactions SET status='failed' WHERE reference=? AND status='pending'");
    $stmt->bind_param('s', $reference);
    $stmt->execute();
    checkoutError(503, 'PAYMENT_INITIALIZATION_FAILED', 'Payment could not be started. Please try again.');
}
echo json_encode(['success'=>true,'authorization_url'=>$response['authorization_url'],'reference'=>$reference]);
