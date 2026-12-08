<?php
require dirname(__DIR__) . '/include/reconfig.php';
require_once dirname(__DIR__) . '/include/auth.php';
require_once dirname(__DIR__) . '/include/paystack_checkout.php';
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    checkoutError(405, 'METHOD_NOT_ALLOWED', 'Method Not Allowed. Expected POST.');
}
$uid = requireAuth();
$data = json_decode(file_get_contents('php://input'), true);
$reference = is_array($data) ? (string) ($data['reference'] ?? '') : '';
if (! preg_match(CHECKOUT_REFERENCE_PATTERN, $reference)) {
    checkoutError(422, 'PAYMENT_REFERENCE_INVALID', 'The payment reference is invalid.');
}
$record = checkoutRecordFor($rstate, $reference);
if (! $record || (int) $record['uid'] !== $uid) { checkoutError(404, 'PAYMENT_NOT_FOUND', 'Payment not found.'); }

$respond = static function (array $record, string $status) {
    $base = [
        'reference' => $record['reference'],
        'purpose' => $record['purpose'],
        'resource_id' => (int) $record['resource_id'],
        'amount' => (int) $record['amount_kobo'],
        'amount_kobo' => (int) $record['amount_kobo'],
        'currency' => $record['currency'],
        'status' => $status,
    ];
    if ($status === 'success') {
        http_response_code(200);
        echo json_encode(array_merge(['success' => true, 'transaction_id' => (string) $record['provider_id']], $base));
        exit;
    }
    $map = [
        'pending' => [202, 'PAYMENT_PENDING', 'Payment has not completed yet. Check again shortly.'],
        'cancelled' => [409, 'PAYMENT_CANCELLED', 'Payment was cancelled or not completed.'],
        'failed' => [409, 'PAYMENT_FAILED', 'This payment failed.'],
        'review' => [409, 'PAYMENT_REVIEW_REQUIRED', 'Payment was received but could not be applied. Support will resolve it.'],
    ];
    [$http, $code, $message] = $map[$status];
    checkoutError($http, $code, $message, $base);
};

if ($record['status'] === 'paid') { $respond($record, 'success'); }
if ($record['status'] === 'review') { $respond($record, 'review'); }
if ($record['status'] === 'failed') { $respond($record, 'failed'); }

try { $secret = checkoutSecret(); $mode = checkoutMode(); }
catch (Throwable $e) { checkoutError(503, 'PAYMENT_UNAVAILABLE', 'Payment service is unavailable.'); }
if ($record['mode'] !== $mode) { checkoutError(409, 'PAYMENT_MODE_MISMATCH', 'Payment mode has changed. Contact support.'); }
$payment = checkoutRequest('/transaction/verify/' . rawurlencode($reference), $secret);
if (! $payment || ($payment['reference'] ?? '') !== $reference) {
    checkoutError(503, 'PAYMENT_PROVIDER_UNAVAILABLE', 'Payment status could not be checked. Try again shortly.', ['status' => 'pending', 'reference' => $reference]);
}
$state = checkoutProviderState($payment);
if ($state === 'failed') {
    checkoutMarkFailed($rstate, $reference, $payment);
    $respond(checkoutRecordFor($rstate, $reference), 'failed');
}
if ($state !== 'success') {
    $respond($record, $state);
}
$outcome = checkoutSettle($rstate, $reference, $payment);
$record = checkoutRecordFor($rstate, $reference);
if ($outcome === 'paid') { $respond($record, 'success'); }
if ($outcome === 'review') { $respond($record, 'review'); }
checkoutError(503, 'PAYMENT_NOT_VERIFIED', 'The payment could not be confirmed yet. Try again shortly.', ['status' => 'pending', 'reference' => $reference]);
