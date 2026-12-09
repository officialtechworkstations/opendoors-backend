<?php
/**
 * include/auth.php
 *
 * JWT Bearer token authentication middleware for protected API endpoints.
 *
 * Usage (at the top of any protected endpoint):
 *
 *   require dirname(__DIR__) . '/include/auth.php';
 *   $auth_uid = requireAuth();   // exits with 401 if token is missing/invalid
 *
 * Token format:
 *   Authorization: Bearer <jwt>
 *
 * JWT claims:
 *   - sub  : (int) user ID
 *   - iat  : issued-at timestamp
 *   - exp  : expiry timestamp
 *
 * The JWT is signed with HS256 using JWT_SECRET from .env.
 *
 * Backward-compatibility (transition period):
 *   requireAuth($legacyUid) — if no Bearer header is present AND a legacy uid
 *   is provided, it is returned as-is after strict integer validation.
 *   This allows mobile clients to migrate at their own pace.
 */

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

if (! function_exists('authConfig')) {
    function authConfig(string $name, $default = null)
    {
        static $env = null;

        if ($env === null) {
            $parsed = @parse_ini_file(dirname(__DIR__) . '/.env', false, INI_SCANNER_RAW);
            $env = is_array($parsed) ? $parsed : [];
        }

        $key = strtoupper(($env['environment'] ?? '') . '_' . $name);

        return (array_key_exists($key, $env) && $env[$key] !== '') ? $env[$key] : $default;
    }
}

if (! function_exists('authStrictMode')) {
    function authStrictMode(): bool
    {
        return in_array(strtolower((string) authConfig('AUTH_STRICT', 'false')), ['1', 'true', 'yes', 'on'], true);
    }
}

if (! function_exists('refreshTokenTtl')) {
    function refreshTokenTtl(): int
    {
        $ttl = (int) authConfig('REFRESH_TOKEN_TTL_SECONDS', 2592000);

        return $ttl > 0 ? $ttl : 2592000;
    }
}

if (! function_exists('bearerTokenFromRequest')) {
    function bearerTokenFromRequest(): string
    {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        if (empty($authHeader) && function_exists('getallheaders')) {
            $headers = getallheaders();
            $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        }

        if (! empty($authHeader) && stripos($authHeader, 'Bearer ') === 0) {
            return trim(substr($authHeader, 7));
        }

        return '';
    }
}

if (! function_exists('issueToken')) {
    /**
     * Create and persist a signed JWT for the given user.
     *
     * @param  int $uid
     * @return array ['token' => string, 'expires_in' => int]
     */
    function issueToken(int $uid, ?string $sessionId = null): array
    {
        global $rstate;

        $secret = getConfig('JWT_SECRET');
        $ttl = (int) getConfig('JWT_TTL_SECONDS');
        $refreshTtl = refreshTokenTtl();
        $now = time();
        $sessionId = $sessionId ?? bin2hex(random_bytes(16));

        $payload = [
            'sub' => $uid,
            'iat' => $now,
            'exp' => $now + $ttl,
            'jti' => bin2hex(random_bytes(8)),
        ];

        $token = JWT::encode($payload, $secret, 'HS256');
        $hash = hash('sha256', $token);
        $expires = date('Y-m-d H:i:s', $now + $ttl);
        $created = date('Y-m-d H:i:s', $now);

        $stmt = $rstate->prepare('INSERT INTO tbl_auth_tokens (uid, session_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('issss', $uid, $sessionId, $hash, $expires, $created);
        $stmt->execute();

        $refreshToken = bin2hex(random_bytes(32));
        $refreshHash = hash('sha256', $refreshToken);
        $refreshExpires = date('Y-m-d H:i:s', $now + $refreshTtl);

        $stmt = $rstate->prepare('INSERT INTO tbl_refresh_tokens (uid, session_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('issss', $uid, $sessionId, $refreshHash, $refreshExpires, $created);
        $stmt->execute();

        $stmt = $rstate->prepare('DELETE FROM tbl_auth_tokens WHERE uid=? AND expires_at < NOW()');
        $stmt->bind_param('i', $uid);
        $stmt->execute();

        $stmt = $rstate->prepare('DELETE FROM tbl_refresh_tokens WHERE uid=? AND expires_at < NOW()');
        $stmt->bind_param('i', $uid);
        $stmt->execute();

        return [
            'token' => $token,
            'expires_in' => $ttl,
            'refresh_token' => $refreshToken,
            'refresh_expires_in' => $refreshTtl,
            'session_id' => $sessionId,
        ];
    }
}

if (! function_exists('authenticateBearerToken')) {
    function authenticateBearerToken(string $rawToken)
    {
        global $rstate;

        try {
            $decoded = (array) JWT::decode($rawToken, new Key(getConfig('JWT_SECRET'), 'HS256'));
        } catch (\Throwable $e) {
            return 'AUTH_TOKEN_INVALID';
        }

        $uid = (int) ($decoded['sub'] ?? 0);
        if ($uid <= 0) {
            return 'AUTH_TOKEN_INVALID';
        }

        $hash = hash('sha256', $rawToken);
        $stmt = $rstate->prepare('SELECT id FROM tbl_auth_tokens WHERE token_hash=? AND uid=? AND expires_at > NOW() LIMIT 1');
        $stmt->bind_param('si', $hash, $uid);
        $stmt->execute();
        if (! $stmt->get_result()->fetch_assoc()) {
            return 'AUTH_TOKEN_REVOKED';
        }

        return $uid;
    }
}

if (! function_exists('requireAuth')) {
    /**
     * Verify the Bearer token from the Authorization header.
     *
     * Returns the authenticated uid (int) on success.
     * Calls errorResponse() and exits on failure.
     *
     * @param  int|string $legacyUid  Optional uid from request body (transition mode).
     * @return int                    Authenticated user ID
     */
    function requireAuth($legacyUid = null): int
    {
        $rawToken = bearerTokenFromRequest();

        if ($rawToken !== '') {
            $result = authenticateBearerToken($rawToken);

            if (! is_int($result)) {
                $message = $result === 'AUTH_TOKEN_REVOKED'
                    ? 'Token has been revoked or expired.'
                    : 'Invalid or expired token.';
                errorResponse($message, 401, $result);
            }

            if ($legacyUid !== null && is_scalar($legacyUid) && (int) $legacyUid > 0 && (int) $legacyUid !== $result) {
                errorResponse('The uid does not match the signed-in user.', 403, 'AUTH_UID_MISMATCH');
            }

            return $result;
        }

        if (! authStrictMode() && $legacyUid !== null && is_scalar($legacyUid)) {
            $uid = (int) $legacyUid;
            if ($uid > 0) {
                return $uid;
            }
        }

        errorResponse('Authentication required. Provide a Bearer token.', 401, 'AUTH_MISSING');
        exit;
    }
}

if (! function_exists('requireToken')) {
    function requireToken($legacyUid = null): int
    {
        if (bearerTokenFromRequest() === '') {
            errorResponse('Authentication required. Provide a Bearer token.', 401, 'AUTH_MISSING');
        }

        return requireAuth($legacyUid);
    }
}

if (! function_exists('revokeAuthSession')) {
    function revokeAuthSession(string $sessionId): void
    {
        global $rstate;

        $stmt = $rstate->prepare('DELETE FROM tbl_auth_tokens WHERE session_id=?');
        $stmt->bind_param('s', $sessionId);
        $stmt->execute();

        $stmt = $rstate->prepare('UPDATE tbl_refresh_tokens SET revoked_at=NOW() WHERE session_id=? AND revoked_at IS NULL');
        $stmt->bind_param('s', $sessionId);
        $stmt->execute();
    }
}

if (! function_exists('revokeAllUserTokens')) {
    function revokeAllUserTokens(int $uid): void
    {
        global $rstate;

        $stmt = $rstate->prepare('DELETE FROM tbl_auth_tokens WHERE uid=?');
        $stmt->bind_param('i', $uid);
        $stmt->execute();

        $stmt = $rstate->prepare('UPDATE tbl_refresh_tokens SET revoked_at=NOW() WHERE uid=? AND revoked_at IS NULL');
        $stmt->bind_param('i', $uid);
        $stmt->execute();
    }
}

if (! function_exists('invalidateToken')) {
    /**
     * Delete a token from tbl_auth_tokens to force logout.
     *
     * @param string $rawToken The raw JWT string
     */
    function invalidateToken(string $rawToken): void
    {
        global $rstate;

        $hash = hash('sha256', $rawToken);
        $stmt = $rstate->prepare('DELETE FROM tbl_auth_tokens WHERE token_hash=?');
        $stmt->bind_param('s', $hash);
        $stmt->execute();
    }
}

if (! function_exists('publicUserData')) {
    function publicUserData($user)
    {
        if (! is_array($user)) {
            return $user;
        }

        unset($user['password']);

        return $user;
    }
}

if (! function_exists('optionalAuth')) {
    /**
     * Verify the Bearer token from the Authorization header if present.
     * Returns the authenticated uid (int) on success, or 0 if missing/invalid.
     */
    function optionalAuth($legacyUid = null): int
    {
        $rawToken = bearerTokenFromRequest();

        if ($rawToken !== '') {
            $result = authenticateBearerToken($rawToken);

            return is_int($result) ? $result : 0;
        }

        if (! authStrictMode() && $legacyUid !== null && is_scalar($legacyUid)) {
            $uid = (int) $legacyUid;
            if ($uid > 0) {
                return $uid;
            }
        }

        return 0;
    }
}
