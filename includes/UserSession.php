<?php
/**
 * ScalePixel - HTTP-Only PHP Session, PKCE WordPress SSO & User Account Sync
 *
 * Uses ssr-license-server as the single Identity Provider (IdP) and billing source of truth.
 * Never handles raw passwords or WooCommerce secrets; stores verified Ed25519 identity
 * tokens strictly inside HTTP-only PHP $_SESSION.
 */

require_once __DIR__ . '/LicenseGuard.php';

class ScalePixelUserSession {

    const SESSION_KEY = 'sp_account';
    const TX_KEY      = 'sp_sso_tx';
    const SYNC_TTL    = 60;

    public static function ensureStarted(): void {
        if (session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
            return;
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

        @ini_set('session.use_strict_mode', '1');
        @session_set_cookie_params([
            'lifetime' => 86400 * 7,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        @session_start();
    }

    public static function isSafeRelativeTarget(string $target): string {
        $target = trim($target);
        if ($target === '' || preg_match('#^(https?:)?//#i', $target) || strpos($target, "\n") !== false || strpos($target, "\r") !== false) {
            return 'api-dashboard.php';
        }
        $allowed = ['index.php', 'api-dashboard.php', 'docs.php', 'about.php', 'contact.php'];
        $base = strtok($target, '?#');
        return in_array($base, $allowed, true) ? $target : 'api-dashboard.php';
    }

    public static function startLogin(string $returnTo = 'api-dashboard.php'): string {
        self::ensureStarted();
        $returnTo = self::isSafeRelativeTarget($returnTo);
        $state = bin2hex(random_bytes(16));
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $callbackUri = ScalePixelLicenseGuard::getAppBaseUrl() . '/sso-callback.php';

        $_SESSION[self::TX_KEY] = [
            'state'         => $state,
            'code_verifier' => $verifier,
            'redirect_uri'  => $callbackUri,
            'return_to'     => $returnTo,
            'created_at'    => time(),
        ];

        $query = http_build_query([
            'ssr_sso'               => 'authorize',
            'redirect_uri'          => $callbackUri,
            'state'                 => $state,
            'code_challenge'        => $challenge,
            'code_challenge_method' => 'S256',
        ]);

        return ScalePixelLicenseGuard::getLicenseServerUrl() . '/?' . $query;
    }

    public static function completeCallback(string $code, string $state): array {
        self::ensureStarted();
        $tx = $_SESSION[self::TX_KEY] ?? null;
        unset($_SESSION[self::TX_KEY]);

        if (!is_array($tx) || empty($tx['state']) || $state === '' || !hash_equals((string)$tx['state'], $state)) {
            return ['ok' => false, 'error' => 'Security validation failed: invalid SSO state.', 'return_to' => 'api-dashboard.php'];
        }
        $returnTo = self::isSafeRelativeTarget((string)($tx['return_to'] ?? 'api-dashboard.php'));
        if ($code === '') {
            return ['ok' => false, 'error' => 'Missing authorization code from License Server.', 'return_to' => $returnTo];
        }

        $resp = ScalePixelLicenseGuard::httpRequestPublic('POST', ScalePixelLicenseGuard::getApiBaseUrl() . '/sso-token', [
            'code'          => $code,
            'code_verifier' => (string)$tx['code_verifier'],
            'redirect_uri'  => (string)$tx['redirect_uri'],
        ]);

        $json = json_decode((string)$resp['body'], true);
        if (!$resp['ok'] || !is_array($json) || empty($json['success'])) {
            return [
                'ok'        => false,
                'error'     => (string)($json['message'] ?? $resp['error'] ?? 'Failed to verify SSO token with License Server.'),
                'return_to' => $returnTo,
            ];
        }

        $accPayload = (string)($json['access_payload'] ?? '');
        $accSig = (string)($json['access_sig'] ?? '');
        $claims = self::verifySessionToken($accPayload, $accSig);
        if (!$claims) {
            return ['ok' => false, 'error' => 'Ed25519 verification of user session failed.', 'return_to' => $returnTo];
        }

        @session_regenerate_id(true);
        $_SESSION[self::SESSION_KEY] = [
            'user'           => $json['user'] ?? ['id' => (int)$claims['sub'], 'email' => $claims['email'] ?? '', 'display_name' => $claims['name'] ?? ''],
            'access_payload' => $accPayload,
            'access_sig'     => $accSig,
            'licenses'       => is_array($json['licenses'] ?? null) ? $json['licenses'] : [],
            'orders'         => is_array($json['orders'] ?? null) ? $json['orders'] : [],
            'synced_at'      => time(),
        ];

        self::syncBestActiveLicenseForUser($_SESSION[self::SESSION_KEY]);

        return ['ok' => true, 'return_to' => $returnTo, 'account' => $_SESSION[self::SESSION_KEY]];
    }

    public static function verifySessionToken(string $payloadJson, string $sigB64): ?array {
        if ($payloadJson === '' || $sigB64 === '') {
            return null;
        }
        if (!ScalePixelLicenseGuard::verifySignature($payloadJson, $sigB64)) {
            $fresh = ScalePixelLicenseGuard::getPublicKeyBase64(true);
            if (!$fresh || !ScalePixelLicenseGuard::verifySignature($payloadJson, $sigB64, $fresh)) {
                return null;
            }
        }
        $claims = json_decode($payloadJson, true);
        if (!is_array($claims) || ($claims['typ'] ?? '') !== 'sp_user' || empty($claims['sub'])) {
            return null;
        }
        if ((int)($claims['exp'] ?? 0) < time()) {
            return null;
        }
        return $claims;
    }

    public static function isLoggedIn(): bool {
        self::ensureStarted();
        $acc = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($acc) || empty($acc['user']['id']) || empty($acc['access_payload']) || empty($acc['access_sig'])) {
            return false;
        }
        if (!self::verifySessionToken((string)$acc['access_payload'], (string)$acc['access_sig'])) {
            unset($_SESSION[self::SESSION_KEY]);
            return false;
        }
        return true;
    }

    public static function getAccount(): ?array {
        if (!self::isLoggedIn()) {
            return null;
        }
        return $_SESSION[self::SESSION_KEY];
    }

    public static function getUser(): ?array {
        $acc = self::getAccount();
        return $acc ? ($acc['user'] ?? null) : null;
    }

    public static function refreshAccount(bool $force = false): ?array {
        $acc = self::getAccount();
        if (!$acc) {
            return null;
        }
        if (!$force && (time() - (int)($acc['synced_at'] ?? 0)) < self::SYNC_TTL) {
            return $acc;
        }

        // Flush any pending local usage deltas first so server counts stay live.
        foreach ((array)($acc['licenses'] ?? []) as $lic) {
            if (!empty($lic['license_key']) && ($lic['status'] ?? '') === 'active') {
                ScalePixelLicenseGuard::syncUsageWithServer((string)$lic['license_key'], (int)($lic['used_this_month'] ?? 0));
            }
        }

        $resp = ScalePixelLicenseGuard::httpRequestPublic('POST', ScalePixelLicenseGuard::getApiBaseUrl() . '/customer-account', [
            'access_payload' => (string)$acc['access_payload'],
            'access_sig'     => (string)$acc['access_sig'],
        ]);

        if (!$resp['ok']) {
            if ($resp['http_code'] === 401) {
                unset($_SESSION[self::SESSION_KEY]);
                return null;
            }
            return $acc;
        }

        $json = json_decode((string)$resp['body'], true);
        if (!is_array($json) || empty($json['success'])) {
            return $acc;
        }

        $newPayload = (string)($json['access_payload'] ?? $acc['access_payload']);
        $newSig = (string)($json['access_sig'] ?? $acc['access_sig']);
        if (!self::verifySessionToken($newPayload, $newSig)) {
            return $acc;
        }

        $_SESSION[self::SESSION_KEY] = [
            'user'           => $json['user'] ?? $acc['user'],
            'access_payload' => $newPayload,
            'access_sig'     => $newSig,
            'licenses'       => is_array($json['licenses'] ?? null) ? $json['licenses'] : [],
            'orders'         => is_array($json['orders'] ?? null) ? $json['orders'] : [],
            'synced_at'      => time(),
        ];

        self::syncBestActiveLicenseForUser($_SESSION[self::SESSION_KEY]);
        return $_SESSION[self::SESSION_KEY];
    }

    /**
     * Auto-activate the user's active license if none is active for them yet, and reconcile server usage.
     */
    private static function syncBestActiveLicenseForUser(array $account): void {
        $userId = (int)($account['user']['id'] ?? 0);
        if ($userId <= 0) {
            return;
        }
        $licenses = (array)($account['licenses'] ?? []);
        $stored = ScalePixelLicenseGuard::getActiveLicense();

        // Sync monthly usage hints from server across user's licenses
        foreach ($licenses as $lic) {
            if (!empty($lic['license_key'])) {
                ScalePixelLicenseGuard::adoptServerUsage((string)$lic['license_key'], (int)($lic['used_this_month'] ?? 0));
            }
        }

        // Keep existing valid site license if it belongs to one of this user's active licenses
        if ($stored && ($stored['state'] ?? '') === 'active' && !empty($stored['license_key'])) {
            foreach ($licenses as $lic) {
                if ($lic['license_key'] === $stored['license_key'] && ($lic['status'] ?? '') === 'active') {
                    if ((int)($stored['owner_user_id'] ?? 0) !== $userId) {
                        ScalePixelLicenseGuard::attachLicenseOwner((string)$stored['license_key'], $userId);
                    }
                    return;
                }
            }
        }

        // Auto-activate first active license owned by this logged-in user
        foreach ($licenses as $lic) {
            if (($lic['status'] ?? '') === 'active' && !empty($lic['license_key'])) {
                ScalePixelLicenseGuard::activateOrVerifyKey((string)$lic['license_key'], 'activate', null, $userId);
                return;
            }
        }
    }

    public static function logout(bool $globalSsoLogout = false, string $returnTo = 'index.php'): string {
        self::ensureStarted();
        unset($_SESSION[self::SESSION_KEY], $_SESSION[self::TX_KEY]);
        @session_regenerate_id(true);
        $returnTo = self::isSafeRelativeTarget($returnTo);
        if ($globalSsoLogout) {
            return ScalePixelLicenseGuard::getLicenseServerUrl() . '/?' . http_build_query([
                'ssr_sso'      => 'logout',
                'redirect_uri' => ScalePixelLicenseGuard::getAppBaseUrl() . '/' . $returnTo,
            ]);
        }
        return $returnTo;
    }
}
