<?php
require dirname(__DIR__, 2) . '/include/reconfig.php';
require_once dirname(__DIR__, 2) . '/include/auth.php';
require_once dirname(__DIR__, 2) . '/include/bookings.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    errorResponse('Method Not Allowed. Expected GET.', 405);
}

$uid = optionalAuth();
$propId = filter_var($_GET['prop_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$guests = filter_var($_GET['guests'] ?? ($_GET['noguest'] ?? 1), FILTER_VALIDATE_INT);
$result = bookingQuote($rstate, (int) $propId, $_GET['check_in'] ?? '', $_GET['check_out'] ?? '', $guests === false ? 0 : (int) $guests, $uid);

if (isset($result['error'])) {
    errorResponse($result['error'][1], $result['error'][2], $result['error'][0]);
}

$quote = $result['quote'];
$quote['booking_payments_enabled'] = bookingPaymentsEnabled();
successResponse($quote['available'] ? 'Quote calculated.' : 'These dates are not available.', ['quote' => $quote]);
