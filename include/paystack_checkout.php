<?php
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/bookings.php';

const CHECKOUT_REFERENCE_PATTERN = '/^OD-(BOOKING|PACKAGE|WALLET)-[a-f0-9]{24}$/';
const CHECKOUT_PAYSTACK_METHOD_ID = 6;

function checkoutConfig(string $name): string
{
    $value = getenv($name);
    if ($value !== false && $value !== '') { return $value; }
    static $config;
    if ($config === null) { $config = parse_ini_file(dirname(__DIR__) . '/.env', false, INI_SCANNER_RAW) ?: []; }
    $scoped = strtoupper((string) ($config['environment'] ?? '')) . '_' . $name;
    if (isset($config[$scoped]) && $config[$scoped] !== '') { return (string) $config[$scoped]; }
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
    $candidate = trim(checkoutConfig('PAYSTACK_SECRET_KEY'));
    if ($candidate === '') {
        $query = $rstate->query('SELECT attributes FROM tbl_payment_list WHERE id=' . CHECKOUT_PAYSTACK_METHOD_ID . ' AND status=1 LIMIT 1');
        $row = $query ? $query->fetch_assoc() : null;
        $parts = $row ? explode(',', (string) $row['attributes']) : [];
        $candidate = trim((string) ($parts[1] ?? ''));
    }
    if (! preg_match('/^sk_(live|test)_[A-Za-z0-9]+$/', $candidate)) {
        throw new RuntimeException('Paystack is not configured');
    }
    $secret = $candidate;
    return $secret;
}

function checkoutApiBase(string $secret): string
{
    $override = rtrim(checkoutConfig('PAYSTACK_API_BASE'), '/');
    if ($override !== '' && strpos($secret, 'sk_test_') === 0) {
        return $override;
    }
    return 'https://api.paystack.co';
}

function checkoutAppUrl(): string
{
    $url = rtrim(checkoutConfig('APP_URL'), '/');
    return $url !== '' ? $url : 'https://admin.opendoorsapp.com';
}

function checkoutRequest(string $path, string $secret, ?array $payload = null): ?array
{
    $curl = curl_init(checkoutApiBase($secret) . $path);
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
    if ($body === false || $code < 200 || $code >= 300) { return null; }
    $response = json_decode($body, true);
    return is_array($response) && ! empty($response['status']) ? $response['data'] ?? null : null;
}

function checkoutError(int $status, string $code, string $message, array $extra = []): void
{
    http_response_code($status);
    echo json_encode(array_merge(['success'=>false,'code'=>$code,'message'=>$message], $extra));
    exit;
}

function checkoutAmountKobo(string $amount): ?int
{
    if (! preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/', $amount)) { return null; }
    [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
    $kobo = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    return $kobo > 0 && $kobo <= 100000000000 ? $kobo : null;
}

function checkoutProviderState(array $payment): string
{
    $status = strtolower((string) ($payment['status'] ?? ''));
    if ($status === 'success') { return 'success'; }
    if (in_array($status, ['failed', 'reversed'], true)) { return 'failed'; }
    if ($status === 'abandoned') { return 'cancelled'; }
    return 'pending';
}

function checkoutMarkFailed(mysqli $db, string $reference, array $payment): bool
{
    if (checkoutProviderState($payment) !== 'failed' || ($payment['reference'] ?? '') !== $reference) {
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
            notifyUser(
                $db,
                $guestUid,
                NOTIFICATION_TYPE_BOOKING_PAYMENT_FAILED,
                'Payment Failed',
                'Your payment for Booking #' . $bookingId . ' at ' . $booking['prop_title'] . ' did not go through. Your dates are not confirmed.',
                'booking_payment_failed:' . $reference,
                ['booking_id' => $bookingId, 'prop_id' => (int) $booking['prop_id']]
            );
        }
    }

    return true;
}

function checkoutMarkReview(mysqli $db, string $reference, string $reason, string $providerId): void
{
    $stmt = $db->prepare("UPDATE paystack_transactions SET status='review', review_reason=?, provider_id=?, paid_at=NOW() WHERE reference=? AND status='pending'");
    $stmt->bind_param('sss', $reason, $providerId, $reference);
    $stmt->execute();
    error_log('paystack: payment ' . $reference . ' needs manual review (' . $reason . ')');
}

function checkoutSettle(mysqli $db, string $reference, array $payment): string
{
    $outcome = 'invalid';
    $after = null;
    $db->begin_transaction();
    try {
        $stmt = $db->prepare('SELECT * FROM paystack_transactions WHERE reference=? FOR UPDATE');
        $stmt->bind_param('s', $reference);
        $stmt->execute();
        $pending = $stmt->get_result()->fetch_assoc();
        if (! $pending || $pending['status'] === 'failed') { $db->rollback(); return 'invalid'; }
        if ($pending['status'] === 'paid') { $db->commit(); return 'paid'; }
        if ($pending['status'] === 'review') { $db->commit(); return 'review'; }
        if (($payment['status'] ?? '') !== 'success' || ($payment['reference'] ?? '') !== $reference || ($payment['domain'] ?? '') !== $pending['mode']) {
            $db->rollback();
            return 'invalid';
        }
        $providerId = (string) ($payment['id'] ?? '');
        if ($providerId === '' || ! ctype_digit($providerId)) { $db->rollback(); return 'invalid'; }
        if ((int) ($payment['amount'] ?? -1) !== (int) $pending['amount_kobo'] || strtoupper((string) ($payment['currency'] ?? '')) !== $pending['currency']) {
            checkoutMarkReview($db, $reference, 'AMOUNT_OR_CURRENCY_MISMATCH', $providerId);
            $db->commit();
            return 'review';
        }
        $uid = (int) $pending['uid'];
        $resourceId = (int) $pending['resource_id'];
        if ($pending['purpose'] === 'booking') {
            $result = bookingFinalizePaid($db, $resourceId, $uid, $reference, (int) $pending['amount_kobo']);
            if ($result !== 'ok') {
                checkoutMarkReview($db, $reference, $result, $providerId);
                $db->commit();
                return 'review';
            }
            $after = ['booking_id' => $resourceId, 'uid' => $uid];
        } elseif ($pending['purpose'] === 'wallet') {
            $amountNaira = $pending['amount_kobo'] / 100;
            $stmt = $db->prepare('UPDATE tbl_user SET wallet=wallet+? WHERE id=? AND status=1');
            $stmt->bind_param('di', $amountNaira, $uid);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                checkoutMarkReview($db, $reference, 'WALLET_ACCOUNT_INACTIVE', $providerId);
                $db->commit();
                return 'review';
            }
            $message = 'Paystack wallet top-up ' . $reference;
            $status = 'Credit';
            $whole = (int) floor($amountNaira);
            $stmt = $db->prepare('INSERT INTO wallet_report (uid, message, status, amt, tdate) VALUES (?, ?, ?, ?, NOW())');
            $stmt->bind_param('issi', $uid, $message, $status, $whole);
            $stmt->execute();
        } elseif ($pending['purpose'] === 'package') {
            $stmt = $db->prepare('SELECT * FROM tbl_package WHERE id=? LIMIT 1');
            $stmt->bind_param('i', $resourceId);
            $stmt->execute();
            $package = $stmt->get_result()->fetch_assoc();
            $stmt = $db->prepare('SELECT end_date FROM tbl_user WHERE id=? AND status=1 FOR UPDATE');
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            if (! $package || ! $user) {
                checkoutMarkReview($db, $reference, $package ? 'PACKAGE_ACCOUNT_INACTIVE' : 'PACKAGE_NOT_FOUND', $providerId);
                $db->commit();
                return 'review';
            }
            $start = (! empty($user['end_date']) && $user['end_date'] > date('Y-m-d')) ? $user['end_date'] : date('Y-m-d');
            $expiry = date('Y-m-d', strtotime($start . ' +' . (int) $package['day'] . ' days'));
            $stmt = $db->prepare('UPDATE tbl_user SET start_date=?, end_date=?, pack_id=?, is_subscribe=1 WHERE id=?');
            $stmt->bind_param('ssii', $start, $expiry, $resourceId, $uid);
            $stmt->execute();
            $name = 'Paystack';
            $today = date('Y-m-d H:i:s');
            $paid = (int) round($pending['amount_kobo'] / 100);
            $stmt = $db->prepare('INSERT INTO plan_purchase_history (uid,plan_id,p_name,t_date,amount,day,plan_title,plan_description,expire_date,start_date,trans_id,plan_image) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->bind_param('iissiissssss', $uid, $resourceId, $name, $today, $paid, $package['day'], $package['title'], $package['description'], $expiry, $start, $reference, $package['image']);
            $stmt->execute();
        } else { $db->rollback(); return 'invalid'; }
        $stmt = $db->prepare("UPDATE paystack_transactions SET status='paid', provider_id=?, paid_at=NOW() WHERE reference=? AND status='pending'");
        $stmt->bind_param('ss', $providerId, $reference);
        $stmt->execute();
        if ($stmt->affected_rows !== 1) { $db->rollback(); return 'invalid'; }
        $db->commit();
        $outcome = 'paid';
    } catch (Throwable $e) {
        $db->rollback();
        error_log('paystack: settlement failed for ' . $reference . ': ' . $e->getMessage());
        return 'error';
    }

    if ($after !== null) {
        checkoutNotifyBookingPaid($db, (int) $after['booking_id'], (int) $after['uid']);
    }
    return $outcome;
}

function checkoutNotifyBookingPaid(mysqli $db, int $bookingId, int $guestUid): void
{
    try {
        $stmt = $db->prepare('SELECT b.prop_id, b.prop_title, b.check_in, b.check_out, u.name FROM tbl_book b JOIN tbl_user u ON u.id = b.uid WHERE b.id = ? LIMIT 1');
        $stmt->bind_param('i', $bookingId);
        $stmt->execute();
        $booking = $stmt->get_result()->fetch_assoc();
        if (! $booking) { return; }
        notifyUser(
            $db,
            $guestUid,
            NOTIFICATION_TYPE_BOOKING,
            'Booking Received!!',
            'Your payment for Booking #' . $bookingId . ' was received.',
            'booking_received:' . $bookingId,
            ['booking_id' => $bookingId, 'prop_id' => (int) $booking['prop_id']]
        );
        $guestName = trim((string) $booking['name']) ?: 'A guest';
        notifyPropertyHost(
            $db,
            (int) $booking['prop_id'],
            $guestUid,
            NOTIFICATION_TYPE_BOOKING,
            'New Booking',
            $guestName . ' booked ' . $booking['prop_title'] . ' (Booking #' . $bookingId . ', ' . $booking['check_in'] . ' to ' . $booking['check_out'] . ').',
            'booking:' . $bookingId,
            ['booking_id' => $bookingId]
        );
    } catch (Throwable $e) {
        error_log('paystack: booking notifications failed for ' . $bookingId . ': ' . $e->getMessage());
    }
}

function checkoutRecordFor(mysqli $db, string $reference): ?array
{
    $stmt = $db->prepare('SELECT * FROM paystack_transactions WHERE reference=?');
    $stmt->bind_param('s', $reference);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}
