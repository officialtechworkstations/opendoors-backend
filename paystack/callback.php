<?php
require dirname(__DIR__) . '/include/reconfig.php';
header('Content-Type: application/json');
$reference = (string) ($_GET['reference'] ?? $_GET['trxref'] ?? '');
if (! preg_match('/^OD-(BOOKING|PACKAGE|WALLET)-[a-f0-9]{24}$/', $reference)) {
    http_response_code(404);
    echo json_encode(['status'=>'unknown']);
    exit;
}
$stmt = $rstate->prepare('SELECT status FROM paystack_transactions WHERE reference=?');
$stmt->bind_param('s', $reference);
$stmt->execute();
$record = $stmt->get_result()->fetch_assoc();
echo json_encode(['status'=>$record['status'] ?? 'unknown','reference'=>$reference]);
