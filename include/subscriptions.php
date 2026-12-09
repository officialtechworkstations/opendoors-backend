<?php
require_once __DIR__ . '/auth.php';

if (! function_exists('freeListingLimit')) {
    function freeListingLimit(): int
    {
        global $set;
        if (is_array($set) && isset($set['free_listing_limit']) && is_numeric($set['free_listing_limit'])) {
            return max(0, (int) $set['free_listing_limit']);
        }
        $limit = (int) authConfig('FREE_LISTING_LIMIT', '3');
        return $limit >= 0 ? $limit : 3;
    }
}

if (! function_exists('hostHasPaidEntitlement')) {
    function hostHasPaidEntitlement(mysqli $db, int $uid): bool
    {
        $today = date('Y-m-d');
        $stmt = $db->prepare('SELECT u.id FROM tbl_user u JOIN tbl_package p ON p.id = u.pack_id WHERE u.id = ? AND u.is_subscribe = 1 AND u.end_date IS NOT NULL AND u.end_date >= ? LIMIT 1');
        $stmt->bind_param('is', $uid, $today);
        $stmt->execute();
        return (bool) $stmt->get_result()->fetch_assoc();
    }
}

if (! function_exists('hostListingCounts')) {
    function hostListingCounts(mysqli $db, int $uid): array
    {
        $stmt = $db->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(status = 1), 0) AS active FROM tbl_property WHERE add_user_id = ? AND deleted_at IS NULL');
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return ['total' => (int) $row['total'], 'active' => (int) $row['active']];
    }
}

if (! function_exists('expireLapsedSubscription')) {
    function expireLapsedSubscription(mysqli $db, int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }

        $today = date('Y-m-d');
        $db->begin_transaction();
        try {
            $stmt = $db->prepare('UPDATE tbl_user SET start_date=NULL, end_date=NULL, pack_id=0, is_subscribe=0 WHERE id=? AND is_subscribe=1 AND end_date IS NOT NULL AND end_date < ?');
            $stmt->bind_param('is', $uid, $today);
            $stmt->execute();
            $expired = $stmt->affected_rows === 1;

            if ($expired) {
                $keep = freeListingLimit();
                $stmt = $db->prepare('SELECT id FROM tbl_property WHERE add_user_id=? AND deleted_at IS NULL AND status=1 ORDER BY listing_date ASC, id ASC');
                $stmt->bind_param('i', $uid);
                $stmt->execute();
                $active = array_map(static fn ($row) => (int) $row['id'], $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
                $deactivate = array_slice($active, $keep);
                if ($deactivate) {
                    $stmt = $db->prepare('UPDATE tbl_property SET status=0 WHERE add_user_id=? AND id=?');
                    foreach ($deactivate as $propertyId) {
                        $stmt->bind_param('ii', $uid, $propertyId);
                        $stmt->execute();
                    }
                }
            }

            $db->commit();
            return $expired;
        } catch (Throwable $e) {
            $db->rollback();
            error_log('expireLapsedSubscription failed for user ' . $uid . ': ' . $e->getMessage());
            return false;
        }
    }
}
