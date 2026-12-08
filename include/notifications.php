<?php

if (! defined('NOTIFICATION_TYPE_ENQUIRY')) {
    define('NOTIFICATION_TYPE_ENQUIRY', 'enquiry');
    define('NOTIFICATION_TYPE_BOOKING', 'booking');
    define('NOTIFICATION_TYPE_BOOKING_PAYMENT_FAILED', 'booking_payment_failed');
    define('NOTIFICATION_TYPE_CHAT', 'chat');
}

if (! function_exists('notifyUser')) {
    function notifyUser(mysqli $db, int $uid, string $type, string $title, string $description, string $eventKey, array $refs = [], array $extraData = []): ?int
    {
        if ($uid <= 0 || $eventKey === '') {
            return null;
        }

        $bookingId = isset($refs['booking_id']) ? (int) $refs['booking_id'] : null;
        $propId = isset($refs['prop_id']) ? (int) $refs['prop_id'] : null;
        $enquiryId = isset($refs['enquiry_id']) ? (int) $refs['enquiry_id'] : null;
        $now = date('Y-m-d H:i:s');

        try {
            $stmt = $db->prepare(
                'INSERT INTO tbl_notification (uid, datetime, title, description, type, booking_id, prop_id, enquiry_id, event_key)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('issssiiis', $uid, $now, $title, $description, $type, $bookingId, $propId, $enquiryId, $eventKey);
            $stmt->execute();
            $notificationId = (int) $db->insert_id;
        } catch (mysqli_sql_exception $e) {
            if ((int) $e->getCode() === 1062) {
                return null;
            }
            error_log('notifyUser: could not save notification for event ' . $eventKey . ': ' . $e->getMessage());
            return null;
        }

        $data = [
            'notification_id' => (string) $notificationId,
            'type' => $type,
            'booking_id' => $bookingId !== null ? (string) $bookingId : '',
            'prop_id' => $propId !== null ? (string) $propId : '',
            'enquiry_id' => $enquiryId !== null ? (string) $enquiryId : '',
        ];
        sendOneSignalPush($uid, $title, $description, array_merge($data, $extraData));

        return $notificationId;
    }
}

if (! function_exists('notifyPropertyHost')) {
    function notifyPropertyHost(mysqli $db, int $propId, int $actorUid, string $type, string $title, string $description, string $eventKey, array $refs = []): ?int
    {
        $stmt = $db->prepare('SELECT add_user_id FROM tbl_property WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $propId);
        $stmt->execute();
        $property = $stmt->get_result()->fetch_assoc();

        $hostUid = (int) ($property['add_user_id'] ?? 0);
        if ($hostUid <= 0 || $hostUid === $actorUid) {
            return null;
        }

        $refs['prop_id'] = $propId;
        return notifyUser($db, $hostUid, $type, $title, $description, $eventKey, $refs);
    }
}

if (! function_exists('notificationConfig')) {
    function notificationConfig(string $name): string
    {
        static $env;
        if ($env === null) {
            $env = parse_ini_file(dirname(__DIR__) . '/.env', false, INI_SCANNER_RAW) ?: [];
        }
        $environment = strtoupper((string) ($env['environment'] ?? ''));
        return trim((string) ($env[$environment . '_' . $name] ?? ''));
    }
}

if (! function_exists('sendOneSignalPush')) {
    function sendOneSignalPush(int $uid, string $title, string $body, array $data): bool
    {
        global $set;

        $appId = notificationConfig('ONESIGNAL_APP_ID') ?: (string) ($set['one_key'] ?? '');
        $apiKey = notificationConfig('ONESIGNAL_REST_API_KEY') ?: (string) ($set['one_hash'] ?? '');
        if ($appId === '' || $apiKey === '') {
            error_log('sendOneSignalPush: OneSignal is not configured; push skipped for notification ' . ($data['notification_id'] ?? ''));
            return false;
        }

        $scheme = strpos($apiKey, 'os_v2_') === 0 ? 'Key' : 'Basic';

        $payload = [
            'app_id' => $appId,
            'filters' => [
                ['field' => 'tag', 'key' => 'user_id', 'relation' => '=', 'value' => (string) $uid],
            ],
            'headings' => ['en' => $title],
            'contents' => ['en' => $body],
            'data' => array_map('strval', $data),
        ];

        $curl = curl_init('https://onesignal.com/api/v1/notifications');
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json; charset=utf-8',
                'Authorization: ' . $scheme . ' ' . $apiKey,
            ],
        ]);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);

        if ($response === false || $status < 200 || $status >= 300) {
            error_log('sendOneSignalPush: push failed for notification ' . ($data['notification_id'] ?? '') . ' (HTTP ' . $status . ($error !== '' ? ', ' . $error : '') . ')');
            return false;
        }

        return true;
    }
}
