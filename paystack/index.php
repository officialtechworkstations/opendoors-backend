<?php
header('Content-Type: application/json');
http_response_code(410);
echo json_encode(['success'=>false,'code'=>'PAYMENT_FLOW_UPDATED','message'=>'Update the app to use authenticated /paystack/initialize.php.']);
