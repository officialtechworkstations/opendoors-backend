<?php
require_once __DIR__ . '/auth.php';

if (! function_exists('featureFlag')) {
    function featureFlag(string $name, bool $default = false): bool
    {
        $value = authConfig($name, null);
        if ($value === null) {
            return $default;
        }
        return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }
}

if (! function_exists('bookingPaymentsEnabled')) {
    function bookingPaymentsEnabled(): bool
    {
        if (! featureFlag('BOOKING_PAYMENTS_ENABLED', false)) {
            return false;
        }
        require_once __DIR__ . '/paystack_checkout.php';
        try {
            checkoutSecret();
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    function referralsEnabled(): bool
    {
        return featureFlag('REFERRALS_ENABLED', false);
    }

    function bookingCommissionPercent(): float
    {
        $value = (float) authConfig('BOOKING_COMMISSION_PERCENT', '10');
        return ($value >= 0 && $value < 100) ? $value : 10.0;
    }

    function bookingHoldMinutes(): int
    {
        $value = (int) authConfig('BOOKING_HOLD_MINUTES', '30');
        return $value >= 5 && $value <= 1440 ? $value : 30;
    }

    function referralRefereeDiscountKobo(): int
    {
        return (int) round(((float) authConfig('REFERRAL_REFEREE_DISCOUNT_NAIRA', '2000')) * 100);
    }

    function referralReferrerCreditKobo(): int
    {
        return (int) round(((float) authConfig('REFERRAL_REFERRER_CREDIT_NAIRA', '1500')) * 100);
    }

    function koboToNaira(int $kobo): string
    {
        return number_format($kobo / 100, 2, '.', '');
    }

    function bookingActiveCondition(string $alias = ''): string
    {
        $p = $alias !== '' ? $alias . '.' : '';
        return "{$p}book_status <> 'Cancelled' AND ({$p}payment_status IN ('paid','legacy') OR ({$p}payment_status = 'pending' AND {$p}hold_expires_at > ?))";
    }

    function bookingVisibleCondition(string $alias = ''): string
    {
        $p = $alias !== '' ? $alias . '.' : '';
        return "{$p}payment_status IN ('paid','legacy')";
    }

    function bookingValidateDates($checkIn, $checkOut): array
    {
        $checkIn = is_string($checkIn) ? trim($checkIn) : '';
        $checkOut = is_string($checkOut) ? trim($checkOut) : '';
        $in = DateTimeImmutable::createFromFormat('!Y-m-d', $checkIn);
        $out = DateTimeImmutable::createFromFormat('!Y-m-d', $checkOut);
        if (! $in || ! $out || $in->format('Y-m-d') !== $checkIn || $out->format('Y-m-d') !== $checkOut) {
            return ['error' => ['BOOKING_DATES_INVALID', 'Dates must use the YYYY-MM-DD format.']];
        }
        $today = new DateTimeImmutable('today');
        if ($in < $today) {
            return ['error' => ['BOOKING_DATES_INVALID', 'Check-in cannot be in the past.']];
        }
        $nights = (int) $in->diff($out)->format('%r%a');
        if ($nights < 1) {
            return ['error' => ['BOOKING_DATES_INVALID', 'Check-out must be at least one night after check-in.']];
        }
        $maxNights = (int) authConfig('BOOKING_MAX_NIGHTS', '90');
        if ($nights > max(1, $maxNights)) {
            return ['error' => ['BOOKING_DATES_INVALID', 'Bookings cannot be longer than ' . max(1, $maxNights) . ' nights.']];
        }
        return ['check_in' => $checkIn, 'check_out' => $checkOut, 'nights' => $nights];
    }

    function bookingConflictExists(mysqli $db, int $propId, string $checkIn, string $checkOut, int $excludeBookingId = 0): bool
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare('SELECT id FROM tbl_book WHERE prop_id = ? AND id <> ? AND check_in < ? AND check_out > ? AND ' . bookingActiveCondition() . ' LIMIT 1');
        $stmt->bind_param('iisss', $propId, $excludeBookingId, $checkOut, $checkIn, $now);
        $stmt->execute();
        return (bool) $stmt->get_result()->fetch_assoc();
    }

    function bookingReferralEligibility(mysqli $db, int $uid, int $excludeBookingId = 0): ?array
    {
        if ($uid <= 0 || ! referralsEnabled() || referralRefereeDiscountKobo() <= 0) {
            return null;
        }
        $stmt = $db->prepare('SELECT u.id, u.parentcode, r.id AS referrer_uid FROM tbl_user u JOIN tbl_user r ON r.refercode = u.parentcode AND r.id <> u.id AND r.status = 1 WHERE u.id = ? AND u.parentcode IS NOT NULL AND u.parentcode > 0 LIMIT 1');
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if (! $row) {
            return null;
        }
        $type = 'referee_booking_discount';
        $stmt = $db->prepare('SELECT id FROM tbl_referral_rewards WHERE referee_uid = ? AND reward_type = ? LIMIT 1');
        $stmt->bind_param('is', $uid, $type);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()) {
            return null;
        }
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare("SELECT id FROM tbl_book WHERE uid = ? AND id <> ? AND book_status <> 'Cancelled' AND (payment_status IN ('paid','legacy') OR (payment_status = 'pending' AND referral_discount > 0 AND hold_expires_at > ?)) LIMIT 1");
        $stmt->bind_param('iis', $uid, $excludeBookingId, $now);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()) {
            return null;
        }
        return ['referrer_uid' => (int) $row['referrer_uid']];
    }

    function bookingQuote(mysqli $db, int $propId, $checkIn, $checkOut, int $guests, int $uid = 0): array
    {
        if ($propId <= 0) {
            return ['error' => ['BOOKING_REQUEST_INVALID', 'A valid prop_id is required.', 422]];
        }
        $dates = bookingValidateDates($checkIn, $checkOut);
        if (isset($dates['error'])) {
            return ['error' => [$dates['error'][0], $dates['error'][1], 422]];
        }
        $stmt = $db->prepare('SELECT id, title, image, price, plimit, add_user_id, pbuysell, is_sell, status FROM tbl_property WHERE id = ? AND deleted_at IS NULL LIMIT 1');
        $stmt->bind_param('i', $propId);
        $stmt->execute();
        $property = $stmt->get_result()->fetch_assoc();
        if (! $property || (int) $property['status'] !== 1) {
            return ['error' => ['BOOKING_PROPERTY_UNAVAILABLE', 'This property is not available for booking.', 404]];
        }
        if ((int) $property['pbuysell'] !== 1 || (int) $property['is_sell'] !== 0) {
            return ['error' => ['BOOKING_PROPERTY_UNAVAILABLE', 'This property is not available for nightly booking.', 409]];
        }
        if ($uid > 0 && (int) $property['add_user_id'] === $uid) {
            return ['error' => ['BOOKING_OWN_PROPERTY', 'You cannot book your own property.', 409]];
        }
        if ($guests < 1) {
            return ['error' => ['BOOKING_GUESTS_INVALID', 'At least one guest is required.', 422]];
        }
        if ((int) $property['plimit'] > 0 && $guests > (int) $property['plimit']) {
            return ['error' => ['BOOKING_GUESTS_INVALID', 'This property allows at most ' . (int) $property['plimit'] . ' guests.', 422]];
        }
        $nightlyKobo = (int) round(((float) $property['price']) * 100);
        if ($nightlyKobo <= 0) {
            return ['error' => ['BOOKING_PRICING_UNAVAILABLE', 'This property does not have a valid nightly price.', 409]];
        }
        $nights = $dates['nights'];
        $subtotalKobo = $nightlyKobo * $nights;
        $rate = bookingCommissionPercent();
        $commissionKobo = (int) round($subtotalKobo * $rate / 100);
        $hostKobo = $subtotalKobo - $commissionKobo;
        $discountKobo = 0;
        $referral = $uid > 0 ? bookingReferralEligibility($db, $uid) : null;
        if ($referral) {
            $discountKobo = min(referralRefereeDiscountKobo(), $subtotalKobo - 10000);
            $discountKobo = max(0, $discountKobo);
        }
        $guestKobo = $subtotalKobo - $discountKobo;

        return [
            'property' => $property,
            'referral' => $discountKobo > 0 ? $referral : null,
            'kobo' => [
                'nightly' => $nightlyKobo,
                'subtotal' => $subtotalKobo,
                'commission' => $commissionKobo,
                'host' => $hostKobo,
                'discount' => $discountKobo,
                'guest' => $guestKobo,
            ],
            'quote' => [
                'prop_id' => (int) $property['id'],
                'prop_title' => (string) $property['title'],
                'check_in' => $dates['check_in'],
                'check_out' => $dates['check_out'],
                'nights' => $nights,
                'total_day' => $nights,
                'guests' => $guests,
                'currency' => 'NGN',
                'nightly_price' => koboToNaira($nightlyKobo),
                'subtotal' => koboToNaira($subtotalKobo),
                'tax' => '0.00',
                'referral_discount' => koboToNaira($discountKobo),
                'guest_payment' => koboToNaira($guestKobo),
                'amount_kobo' => $guestKobo,
                'commission_rate' => number_format($rate, 2, '.', ''),
                'platform_commission' => koboToNaira($commissionKobo),
                'host_earning' => koboToNaira($hostKobo),
                'available' => ! bookingConflictExists($db, (int) $property['id'], $dates['check_in'], $dates['check_out']),
            ],
        ];
    }

    function bookingPublicPricing(array $booking): array
    {
        return [
            'book_id' => (int) $booking['id'],
            'payment_status' => (string) $booking['payment_status'],
            'hold_expires_at' => $booking['hold_expires_at'],
            'check_in' => $booking['check_in'],
            'check_out' => $booking['check_out'],
            'nights' => (int) $booking['total_day'],
            'total_day' => (int) $booking['total_day'],
            'currency' => 'NGN',
            'nightly_price' => $booking['nightly_price'],
            'subtotal' => number_format((float) $booking['subtotal'], 2, '.', ''),
            'tax' => '0.00',
            'referral_discount' => number_format((float) $booking['referral_discount'], 2, '.', ''),
            'guest_payment' => $booking['guest_payment'],
            'amount_kobo' => (int) round(((float) $booking['guest_payment']) * 100),
        ];
    }

    function bookingFinalizePaid(mysqli $db, int $bookingId, int $uid, string $reference, int $amountKobo): string
    {
        $stmt = $db->prepare('SELECT * FROM tbl_book WHERE id = ? AND uid = ? FOR UPDATE');
        $stmt->bind_param('ii', $bookingId, $uid);
        $stmt->execute();
        $booking = $stmt->get_result()->fetch_assoc();
        if (! $booking) {
            return 'BOOKING_NOT_FOUND';
        }
        if ($booking['payment_status'] === 'paid' && $booking['payment_reference'] === $reference) {
            return 'ok';
        }
        if ($booking['payment_status'] !== 'pending' || $booking['book_status'] === 'Cancelled') {
            return 'BOOKING_NOT_PAYABLE';
        }
        if ((int) round(((float) $booking['guest_payment']) * 100) !== $amountKobo) {
            return 'BOOKING_AMOUNT_MISMATCH';
        }
        $stmt = $db->prepare('SELECT id FROM tbl_property WHERE id = ? FOR UPDATE');
        $propId = (int) $booking['prop_id'];
        $stmt->bind_param('i', $propId);
        $stmt->execute();
        $stmt->get_result();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare("SELECT id FROM tbl_book WHERE prop_id = ? AND id <> ? AND check_in < ? AND check_out > ? AND book_status <> 'Cancelled' AND (payment_status IN ('paid','legacy') OR (payment_status = 'pending' AND hold_expires_at > ? AND id < ?)) LIMIT 1");
        $stmt->bind_param('iisssi', $propId, $bookingId, $booking['check_out'], $booking['check_in'], $now, $bookingId);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()) {
            $stmt = $db->prepare("UPDATE tbl_book SET payment_status = 'failed' WHERE id = ?");
            $stmt->bind_param('i', $bookingId);
            $stmt->execute();
            return 'BOOKING_DATES_TAKEN';
        }
        $stmt = $db->prepare("UPDATE tbl_book SET payment_status = 'paid', transaction_id = ?, payment_reference = ?, hold_expires_at = NULL WHERE id = ? AND payment_status = 'pending'");
        $stmt->bind_param('ssi', $reference, $reference, $bookingId);
        $stmt->execute();
        if ($stmt->affected_rows !== 1) {
            return 'BOOKING_NOT_PAYABLE';
        }
        if ((float) $booking['referral_discount'] > 0) {
            $referral = bookingReferrerFor($db, $uid);
            if ($referral) {
                $type = 'referee_booking_discount';
                $amount = (float) $booking['referral_discount'];
                $stmt = $db->prepare('INSERT IGNORE INTO tbl_referral_rewards (referrer_uid, referee_uid, reward_type, amount, booking_id) VALUES (?, ?, ?, ?, ?)');
                $stmt->bind_param('iisdi', $referral, $uid, $type, $amount, $bookingId);
                $stmt->execute();
            }
        }
        return 'ok';
    }

    function bookingReferrerFor(mysqli $db, int $uid): int
    {
        $stmt = $db->prepare('SELECT r.id FROM tbl_user u JOIN tbl_user r ON r.refercode = u.parentcode AND r.id <> u.id WHERE u.id = ? AND u.parentcode > 0 LIMIT 1');
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row ? (int) $row['id'] : 0;
    }

    function referralGrantReferrerCredit(mysqli $db, int $bookingId): bool
    {
        if (! referralsEnabled() || referralReferrerCreditKobo() <= 0) {
            return false;
        }
        $stmt = $db->prepare("SELECT id, uid FROM tbl_book WHERE id = ? AND book_status = 'Completed' AND payment_status = 'paid' LIMIT 1");
        $stmt->bind_param('i', $bookingId);
        $stmt->execute();
        $booking = $stmt->get_result()->fetch_assoc();
        if (! $booking) {
            return false;
        }
        $refereeUid = (int) $booking['uid'];
        $referrerUid = bookingReferrerFor($db, $refereeUid);
        if ($referrerUid <= 0) {
            return false;
        }
        $amountKobo = referralReferrerCreditKobo();
        $amount = $amountKobo / 100;
        $type = 'referrer_wallet_credit';
        $db->begin_transaction();
        try {
            $stmt = $db->prepare('INSERT IGNORE INTO tbl_referral_rewards (referrer_uid, referee_uid, reward_type, amount, booking_id) VALUES (?, ?, ?, ?, ?)');
            $stmt->bind_param('iisdi', $referrerUid, $refereeUid, $type, $amount, $bookingId);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                $db->rollback();
                return false;
            }
            $stmt = $db->prepare('UPDATE tbl_user SET wallet = wallet + ? WHERE id = ? AND status = 1');
            $stmt->bind_param('di', $amount, $referrerUid);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                $db->rollback();
                return false;
            }
            $message = 'Referral reward for booking #' . $bookingId;
            $status = 'Credit';
            $whole = (int) floor($amount);
            $now = date('Y-m-d H:i:s');
            $stmt = $db->prepare('INSERT INTO wallet_report (uid, message, status, amt, tdate) VALUES (?, ?, ?, ?, ?)');
            $stmt->bind_param('issis', $referrerUid, $message, $status, $whole, $now);
            $stmt->execute();
            $db->commit();
            return true;
        } catch (Throwable $e) {
            $db->rollback();
            error_log('referralGrantReferrerCredit failed for booking ' . $bookingId . ': ' . $e->getMessage());
            return false;
        }
    }
}
