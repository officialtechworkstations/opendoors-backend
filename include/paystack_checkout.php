<?php
require_once __DIR__ . '/notifications.php';

function checkoutConfig(string $name): string
{
    $value = getenv($name);
    if ($value !== false && $value !== '') { return $value; }
    static $config;
    if ($config === null) { $config = parse_ini_file(dirname(__DIR__) . '/.env', false, INI_SCANNER_RAW) ?: []; }
    return (string) ($config[$name] ?? '');
}

function checkoutMode(): string
{
    return strpos(checkoutSecret(), 'sk_live_') === 0 ? 'live' : 'test';
}

function checkoutSecret(): string
{
    global $rstate;
    static $secret;
    if ($secret !== null) { return $secret; }
    $query = $rstate->query('SELECT attributes FROM tbl_payment_list WHERE id=6 AND status=1 LIMIT 1');
    $row = $query ? $query->fetch_assoc() : null;
    $parts = $row ? explode(',', (string) $row['attributes']) : [];
    $candidate = trim((string) ($parts[1] ?? ''));
    if (! preg_match('/^sk_(live|test)_[A-Za-z0-9]+$/', $candidate)) {
        throw new RuntimeException('Paystack is not configured');
    }
    $secret = $candidate;
    return $secret;
}

function checkoutRequest(string $path, string $secret, ?array $payload = null): ?array
{
    $curl = curl_init('https://api.paystack.co' . $path);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $secret, 'Content-Type: application/json'],
    ]);
    if ($payload !== null) {
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload));
    }
    $body = curl_exec($curl);
    $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if ($body === false || $code < 200 || $code >= 300) { return null; }
    $response = json_decode($body, true);
    return is_array($response) && ! empty($response['status']) ? $response['data'] ?? null : null;
}

function checkoutError(int $status, string $code, string $message): void
{
    http_response_code($status);
    echo json_encode(['success'=>false,'code'=>$code,'message'=>$message]);
    exit;
}

function checkoutAmountKobo(string $amount): ?int
{
    if (! preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/', $amount)) { return null; }
    [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
    $kobo = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    return $kobo > 0 && $kobo <= 100000000000 ? $kobo : null;
}

function checkoutMarkFailed(mysqli $db, string $reference, array $payment): bool
{
    if (($payment['status'] ?? '') !== 'failed' || ($payment['reference'] ?? '') !== $reference) {
        return false;
    }

    $stmt = $db->prepare("UPDATE paystack_transactions SET status='failed' WHERE reference=? AND status='pending'");
    $stmt->bind_param('s', $reference);
    $stmt->execute();
    if ($stmt->affected_rows !== 1) {
        $stmt = $db->prepare('SELECT status FROM paystack_transactions WHERE reference=?');
        $stmt->bind_param('s', $reference);
        $stmt->execute();
        $record = $stmt->get_result()->fetch_assoc();
        return ($record['status'] ?? '') === 'failed';
    }

    $stmt = $db->prepare('SELECT uid, purpose, resource_id FROM paystack_transactions WHERE reference=?');
    $stmt->bind_param('s', $reference);
    $stmt->execute();
    $transaction = $stmt->get_result()->fetch_assoc();

    if (($transaction['purpose'] ?? '') === 'booking') {
        $bookingId = (int) $transaction['resource_id'];
        $guestUid = (int) $transaction['uid'];
        $stmt = $db->prepare('SELECT prop_id, prop_title FROM tbl_book WHERE id=? AND uid=? LIMIT 1');
        $stmt->bind_param('ii', $bookingId, $guestUid);
        $stmt->execute();
        $booking = $stmt->get_result()->fetch_assoc();

        if ($booking) {
            notifyPropertyHost(
                $db,
                (int) $booking['prop_id'],
                $guestUid,
                NOTIFICATION_TYPE_BOOKING_PAYMENT_FAILED,
                'Booking Payment Failed',
                'Payment for Booking #' . $bookingId . ' at ' . $booking['prop_title'] . ' failed.',
                'booking_payment_failed:' . $reference,
                ['booking_id' => $bookingId]
            );
        }
    }

    return true;
}

function checkoutSettle(mysqli $db, string $reference, array $payment): bool
{
    $db->begin_transaction();
    try {
        $stmt = $db->prepare('SELECT * FROM paystack_transactions WHERE reference=? FOR UPDATE');
        $stmt->bind_param('s', $reference);
        $stmt->execute();
        $pending = $stmt->get_result()->fetch_assoc();
        if (! $pending || $pending['status'] === 'failed') { $db->rollback(); return false; }
        if ($pending['status'] === 'paid') { $db->commit(); return true; }
        if (($payment['status'] ?? '') !== 'success' || ($payment['reference'] ?? '') !== $reference ||
            (int) ($payment['amount'] ?? -1) !== (int) $pending['amount_kobo'] ||
            strtoupper((string) ($payment['currency'] ?? '')) !== $pending['currency'] ||
            ($payment['domain'] ?? '') !== $pending['mode']) { $db->rollback(); return false; }
        $uid = (int) $pending['uid'];
        $resourceId = (int) $pending['resource_id'];
        $providerId = (string) ($payment['id'] ?? '');
        if ($providerId === '' || ! ctype_digit($providerId)) { $db->rollback(); return false; }
        if ($pending['purpose'] === 'booking') {
            $stmt = $db->prepare("UPDATE tbl_book SET transaction_id=? WHERE id=? AND uid=? AND (transaction_id IS NULL OR transaction_id='') AND book_status<>'Cancelled'");
            $stmt->bind_param('sii', $reference, $resourceId, $uid);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) { $db->rollback(); return false; }
        } elseif ($pending['purpose'] === 'wallet') {
            $amountNaira = $pending['amount_kobo'] / 100;
            $stmt = $db->prepare('UPDATE tbl_user SET wallet=wallet+? WHERE id=? AND status=1');
            $stmt->bind_param('di', $amountNaira, $uid);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) { $db->rollback(); return false; }
            $message = 'Paystack wallet top-up ' . $reference;
            $status = 'Credit';
            $stmt = $db->prepare('INSERT INTO wallet_report (uid, message, status, amt, tdate) VALUES (?, ?, ?, ?, NOW())');
            $stmt->bind_param('issd', $uid, $message, $status, $amountNaira);
            $stmt->execute();
        } elseif ($pending['purpose'] === 'package') {
            $package = $db->query("SELECT * FROM tbl_package WHERE id=$resourceId AND status=1 LIMIT 1")->fetch_assoc();
            if (! $package || checkoutAmountKobo((string) $package['price']) !== (int) $pending['amount_kobo']) { $db->rollback(); return false; }
            $user = $db->query("SELECT end_date FROM tbl_user WHERE id=$uid AND status=1 FOR UPDATE")->fetch_assoc();
            if (! $user) { $db->rollback(); return false; }
            $start = (! empty($user['end_date']) && $user['end_date'] > date('Y-m-d')) ? $user['end_date'] : date('Y-m-d');
            $expiry = date('Y-m-d', strtotime($start . ' +' . (int) $package['day'] . ' days'));
            $stmt = $db->prepare('UPDATE tbl_user SET start_date=?, end_date=?, pack_id=?, is_subscribe=1 WHERE id=?');
            $stmt->bind_param('ssii', $start, $expiry, $resourceId, $uid);
            $stmt->execute();
            $name = 'Paystack';
            $today = date('Y-m-d H:i:s');
            $stmt = $db->prepare('INSERT INTO plan_purchase_history (uid,plan_id,p_name,t_date,amount,day,plan_title,plan_description,expire_date,start_date,trans_id,plan_image) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->bind_param('iissdissssss', $uid, $resourceId, $name, $today, $package['price'], $package['day'], $package['title'], $package['description'], $expiry, $start, $reference, $package['image']);
            $stmt->execute();
        } else { $db->rollback(); return false; }
        $stmt = $db->prepare("UPDATE paystack_transactions SET status='paid', provider_id=?, paid_at=NOW() WHERE reference=? AND status='pending'");
        $stmt->bind_param('ss', $providerId, $reference);
        $stmt->execute();
        if ($stmt->affected_rows !== 1) { $db->rollback(); return false; }
        $db->commit();
        return true;
    } catch (Throwable $e) { $db->rollback(); return false; }
}
