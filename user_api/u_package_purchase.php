<?php
header('Content-Type: application/json');
http_response_code(410);
echo json_encode(['ResponseCode'=>'410','Result'=>'false','ResponseMsg'=>'Package payments must use authenticated Paystack checkout.']);
