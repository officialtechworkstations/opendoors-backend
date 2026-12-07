<?php
require dirname(__DIR__) . '/include/reconfig.php';
require dirname(__DIR__) . '/include/paystack_checkout.php';
header('Content-Type: application/json');
$raw = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';
$signingSecret = checkoutConfig('PAYSTACK_WEBHOOK_SECRET');
$valid = false;
$newSignature = $_SERVER['HTTP_PAYSTACK_SIGNATURE'] ?? '';
if ($newSignature !== '' && $signingSecret !== '') {
    $parts = [];
    foreach (explode(',', $newSignature) as $piece) {
        $pair = explode('=', trim($piece), 2);
        if (count($pair) === 2) { $parts[$pair[0]][] = $pair[1]; }
    }
    $timestamp = $parts['t'][0] ?? '';
    if (ctype_digit($timestamp) && abs(time() - (int) $timestamp) <= 300) {
        $expected = hash_hmac('sha512', $timestamp . '.' . $raw, $signingSecret);
        foreach ($parts['v1'] ?? [] as $candidate) {
            $pieces = explode(':', $candidate, 2);
            if (count($pieces) === 2 && hash_equals($expected, $pieces[1])) { $valid = true; break; }
        }
    }
}
if (! $valid && $signature !== '') {
    try { $valid = hash_equals(hash_hmac('sha512', $raw, checkoutSecret()), $signature); }
    catch (Throwable $e) { $valid = false; }
}
if (! $valid) { checkoutError(401, 'WEBHOOK_SIGNATURE_INVALID', 'Invalid webhook signature.'); }
$event = json_decode($raw, true);
if (! is_array($event) || ! in_array($event['event'] ?? '', ['charge.success', 'charge.failed'], true)) {
    echo json_encode(['success'=>true]);
    exit;
}
$payment = $event['data'] ?? [];
$reference = (string) ($payment['reference'] ?? '');
if (! preg_match('/^OD-(BOOKING|PACKAGE|WALLET)-[a-f0-9]{24}$/', $reference)) { echo json_encode(['success'=>true]); exit; }
$stmt = $rstate->prepare('SELECT mode FROM paystack_transactions WHERE reference=?');
$stmt->bind_param('s', $reference);
$stmt->execute();
$record = $stmt->get_result()->fetch_assoc();
if (! $record) { echo json_encode(['success'=>true]); exit; }
try { $secret = checkoutSecret(); $mode = checkoutMode(); }
catch (Throwable $e) { checkoutError(503, 'PAYMENT_UNAVAILABLE', 'Payment service is unavailable.'); }
if ($record['mode'] !== $mode) { echo json_encode(['success'=>true]); exit; }
$verified = checkoutRequest('/transaction/verify/' . rawurlencode($reference), $secret);
if ($verified && checkoutMarkFailed($rstate, $reference, $verified)) {
    echo json_encode(['success'=>true]);
    exit;
}
if (! $verified || ! checkoutSettle($rstate, $reference, $verified)) {
    checkoutError(503, 'PAYMENT_NOT_VERIFIED', 'Payment verification is pending.');
}
echo json_encode(['success'=>true]);
