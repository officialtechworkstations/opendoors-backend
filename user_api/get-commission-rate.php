<?php
require dirname(dirname(__FILE__)) . '/include/reconfig.php';
require_once dirname(dirname(__FILE__)) . '/include/bookings.php';
header('Content-type: text/json');
$data = json_decode(file_get_contents('php://input'), true);
$userType = is_array($data) && is_string($data['user_type'] ?? null) ? $data['user_type'] : '';

if (! in_array($userType, ['user', 'host'], true)) {
    http_response_code(422);
    echo json_encode(["ResponseCode" => "422", "Result" => "false", "ResponseMsg" => "user_type must be user or host.", "commisionRate" => []]);
    exit;
}

$rate = $userType === 'host' ? bookingCommissionPercent() : 0.0;
echo json_encode([
    "ResponseCode" => "200",
    "Result" => "true",
    "ResponseMsg" => $userType === 'host' ? "Host commission is deducted from accommodation earnings." : "Guests pay no booking commission.",
    "commisionRate" => [[
        'amount' => number_format($rate, 2, '.', ''),
        'type' => $rate > 0 ? 'percentage' : 'none',
        'max_amount' => '0.00',
        'range_from' => '0.00',
        'range_to' => '0.00',
    ]],
]);
