<?php
header('Content-Type: application/json');
http_response_code(410);
echo json_encode(['ResponseCode'=>'410','Result'=>'false','ResponseMsg'=>'Wallet top-ups must use authenticated Paystack checkout.']);
