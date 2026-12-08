<?php
require_once __DIR__ . '/auth.php';

use Firebase\JWT\JWT;

if (! function_exists('firebaseServiceAccount')) {
    function firebaseServiceAccount(): ?array
    {
        static $account = false;
        if ($account !== false) {
            return $account;
        }
        $account = null;
        $path = (string) authConfig('FIREBASE_SERVICE_ACCOUNT_FILE', '');
        if ($path === '' || ! is_readable($path)) {
            return null;
        }
        $json = json_decode((string) file_get_contents($path), true);
        if (is_array($json) && ! empty($json['client_email']) && ! empty($json['private_key']) && ! empty($json['project_id'])) {
            $account = $json;
        }
        return $account;
    }

    function firebaseUidFor(int $uid): string
    {
        return (string) authConfig('FIREBASE_UID_PREFIX', '') . $uid;
    }

    function backendUidFromFirebase(string $firebaseUid): int
    {
        $prefix = (string) authConfig('FIREBASE_UID_PREFIX', '');
        if ($prefix !== '') {
            if (strpos($firebaseUid, $prefix) !== 0) {
                return 0;
            }
            $firebaseUid = substr($firebaseUid, strlen($prefix));
        }
        return ctype_digit($firebaseUid) ? (int) $firebaseUid : 0;
    }

    function firebaseCustomToken(int $uid): ?string
    {
        $account = firebaseServiceAccount();
        if (! $account) {
            return null;
        }
        $now = time();
        return JWT::encode([
            'iss' => $account['client_email'],
            'sub' => $account['client_email'],
            'aud' => 'https://identitytoolkit.googleapis.com/google.identity.identitytoolkit.v1.IdentityToolkit',
            'iat' => $now,
            'exp' => $now + 3600,
            'uid' => firebaseUidFor($uid),
        ], $account['private_key'], 'RS256');
    }

    function firebaseAccessToken(): ?string
    {
        static $cached = null;
        if ($cached !== null && $cached['expires'] > time() + 60) {
            return $cached['token'];
        }
        $account = firebaseServiceAccount();
        if (! $account) {
            return null;
        }
        $now = time();
        $assertion = JWT::encode([
            'iss' => $account['client_email'],
            'scope' => 'https://www.googleapis.com/auth/datastore',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ], $account['private_key'], 'RS256');
        $curl = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]),
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $json = is_string($body) ? json_decode($body, true) : null;
        if ($status !== 200 || empty($json['access_token'])) {
            error_log('firebaseAccessToken: token request failed (HTTP ' . $status . ')');
            return null;
        }
        $cached = ['token' => $json['access_token'], 'expires' => $now + (int) ($json['expires_in'] ?? 3600)];
        return $cached['token'];
    }

    function firestoreGetDocument(string $path): ?array
    {
        $account = firebaseServiceAccount();
        $token = firebaseAccessToken();
        if (! $account || ! $token) {
            return null;
        }
        $segments = array_map('rawurlencode', explode('/', trim($path, '/')));
        $url = 'https://firestore.googleapis.com/v1/projects/' . rawurlencode($account['project_id']) . '/databases/(default)/documents/' . implode('/', $segments);
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if ($status === 404) {
            return [];
        }
        $json = is_string($body) ? json_decode($body, true) : null;
        if ($status !== 200 || ! is_array($json)) {
            error_log('firestoreGetDocument: read failed for ' . $path . ' (HTTP ' . $status . ')');
            return null;
        }
        $fields = [];
        foreach ($json['fields'] ?? [] as $name => $value) {
            $fields[$name] = firestoreValue($value);
        }
        return $fields;
    }

    function firestoreValue(array $value)
    {
        if (array_key_exists('stringValue', $value)) { return (string) $value['stringValue']; }
        if (array_key_exists('integerValue', $value)) { return (string) $value['integerValue']; }
        if (array_key_exists('doubleValue', $value)) { return (string) $value['doubleValue']; }
        if (array_key_exists('booleanValue', $value)) { return (bool) $value['booleanValue']; }
        if (array_key_exists('timestampValue', $value)) { return (string) $value['timestampValue']; }
        if (array_key_exists('nullValue', $value)) { return null; }
        if (isset($value['arrayValue'])) {
            return array_map('firestoreValue', $value['arrayValue']['values'] ?? []);
        }
        if (isset($value['mapValue'])) {
            $out = [];
            foreach ($value['mapValue']['fields'] ?? [] as $key => $inner) {
                $out[$key] = firestoreValue($inner);
            }
            return $out;
        }
        return null;
    }
}
