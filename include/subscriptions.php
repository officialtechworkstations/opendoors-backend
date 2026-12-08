<?php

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
                $stmt = $db->prepare('UPDATE tbl_property SET status=0 WHERE add_user_id=?');
                $stmt->bind_param('i', $uid);
                $stmt->execute();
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
