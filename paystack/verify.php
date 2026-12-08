<?php
require dirname(__DIR__) . '/include/reconfig.php';
require dirname(__DIR__) . '/include/auth.php';
require dirname(__DIR__) . '/include/paystack_checkout.php';
header('Content-Type: application/json');
$uid = requireAuth();
$data = json_decode(file_get_contents('php://input'), true);
$reference = (string) ($data['reference'] ?? '');
if (! preg_match('/^OD-(BOOKING|PACKAGE|WALLET)-[a-f0-9]{24}$/', $reference)) {
    checkoutError(422, 'PAYMENT_REFERENCE_INVALID', 'The payment reference is invalid.');
}
$stmt = $rstate->prepare('SELECT uid, mode, status, amount_kobo, currency, provider_id FROM paystack_transactions WHERE reference=?');
$stmt->bind_param('s', $reference);
$stmt->execute();
$record = $stmt->get_result()->fetch_assoc();
if (! $record || (int) $record['uid'] !== $uid) { checkoutError(404, 'PAYMENT_NOT_FOUND', 'Payment not found.'); }
if ($record['status'] === 'failed') { checkoutError(409, 'PAYMENT_FAILED', 'This payment cannot be completed.'); }
try { $secret = checkoutSecret(); $mode = checkoutMode(); }
catch (Throwable $e) { checkoutError(503, 'PAYMENT_UNAVAILABLE', 'Payment service is unavailable.'); }
if ($record['mode'] !== $mode) { checkoutError(409, 'PAYMENT_MODE_MISMATCH', 'Payment mode has changed. Contact support.'); }
$payment = checkoutRequest('/transaction/verify/' . rawurlencode($reference), $secret);
if ($payment && checkoutMarkFailed($rstate, $reference, $payment)) {
    checkoutError(409, 'PAYMENT_FAILED', 'This payment cannot be completed.');
}
if (! $payment || ! checkoutSettle($rstate, $reference, $payment)) {
    checkoutError(409, 'PAYMENT_NOT_VERIFIED', 'The payment could not be verified.');
}
echo json_encode(['success'=>true,'status'=>'success','transaction_id'=>(string) $payment['id'],'reference'=>$reference,'amount'=>(int) $payment['amount'],'currency'=>$payment['currency']]);
