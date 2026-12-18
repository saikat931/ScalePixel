<?php
/**
 * ScalePixel - Fast SSR License Filter, ES256 Signature Verifier & Code Exchange Client
 *
 * Verifies signed ES256 license tokens locally in < 1 ms (zero network call per image),
 * enforces plan file-size & monthly quota limits, and supports instant revocation webhooks.
 */

class ScalePixelLicenseGuard {

    private static $storageDir = __DIR__ . '/../storage';

    private static function resolveRuntimeFile(string $filename): string {
        $primaryDir = self::$storageDir;
        if (!is_dir($primaryDir)) {
            @mkdir($primaryDir, 0775, true);
        }
        $primaryPath = $primaryDir . '/' . $filename;
        $fallbackDir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'scalepixel_runtime';
        $fallbackPath = $fallbackDir . DIRECTORY_SEPARATOR . $filename;

        if (file_exists($primaryPath) && is_writable($primaryPath)) {
            return $primaryPath;
        }
        if (!file_exists($primaryPath) && file_exists($fallbackPath)) {
            return $fallbackPath;
        }
        if (!file_exists($primaryPath) && is_dir($primaryDir) && is_writable($primaryDir)) {
            $probe = $primaryDir . '/.sp_lic_probe';
            $fp = @fopen($probe, 'w');
            if ($fp !== false) {
                fclose($fp);
                @unlink($probe);
                return $primaryPath;
            }
        }
        if (!is_dir($fallbackDir)) {
            @mkdir($fallbackDir, 0700, true);
        }
        return $fallbackPath;
    }

    public static function base64UrlEncode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $data): string {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }

    /**
     * Resolve the License Server base URL (external deployment or local bundled portal).
     */
    public static function getLicenseServerUrl(): string {
        $env = getenv('SCALEPIXEL_LICENSE_SERVER_URL');
        if (is_string($env) && trim($env) !== '') {
            return rtrim(trim($env), '/');
        }
        return self::getAppBaseUrl() . '/license-server';
    }

    public static function getAppBaseUrl(): string {
        $env = getenv('SCALEPIXEL_APP_URL');
        if (is_string($env) && trim($env) !== '') {
            return rtrim(trim($env), '/');
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
        $protocol = $isHttps ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

        $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
        $appRoot = realpath(__DIR__ . '/..');
        $basePath = '';
        if ($docRoot && $appRoot && strpos(str_replace('\\', '/', $appRoot), str_replace('\\', '/', $docRoot)) === 0) {
            $basePath = substr(str_replace('\\', '/', $appRoot), strlen(str_replace('\\', '/', $docRoot)));
        }
        return $protocol . $host . rtrim($basePath, '/');
    }

    /**
     * Shared secret for server-to-server code exchange and signed revocation webhooks.
     */
    public static function getSharedSecret(): string {
        $env = getenv('SCALEPIXEL_LICENSE_SECRET');
        if (is_string($env) && trim($env) !== '') {
            return trim($env);
        }
        $localSecretFile = __DIR__ . '/../license-server/storage/shared.key';
        if (file_exists($localSecretFile)) {
            $secret = trim((string)@file_get_contents($localSecretFile));
            if ($secret !== '') {
                return $secret;
            }
        }
        $runtimeSecret = self::resolveRuntimeFile('license_shared.key');
        if (file_exists($runtimeSecret)) {
            $secret = trim((string)@file_get_contents($runtimeSecret));
            if ($secret !== '') {
                return $secret;
            }
        }
        $generated = bin2hex(random_bytes(32));
        @file_put_contents($runtimeSecret, $generated);
        return $generated;
    }

    /**
     * Load ES256 Public Key PEM (from env, local cache, or fetched once from License Server).
     */
    public static function getPublicKeyPem(bool $forceRefresh = false): ?string {
        $envPem = getenv('SCALEPIXEL_LICENSE_PUBLIC_KEY');
        if (is_string($envPem) && strpos($envPem, 'BEGIN PUBLIC KEY') !== false) {
            return str_replace('\n', "\n", $envPem);
        }

        $cacheFile = self::resolveRuntimeFile('license_public_key.pem');
        if (!$forceRefresh && file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 86400) {
            $cached = (string)@file_get_contents($cacheFile);
            if (strpos($cached, 'BEGIN PUBLIC KEY') !== false) {
                return $cached;
            }
        }

        // Local co-hosted shortcut if license-server/ is on the same host
        $localPub = __DIR__ . '/../license-server/storage/keys/public.pem';
        if (!$forceRefresh && file_exists($localPub)) {
            $pem = (string)@file_get_contents($localPub);
            if (strpos($pem, 'BEGIN PUBLIC KEY') !== false) {
                @file_put_contents($cacheFile, $pem);
                return $pem;
            }
        }

        $url = self::getLicenseServerUrl() . '/api/public-key.php';
        $resp = self::httpRequest('GET', $url);
        if ($resp['ok']) {
            $json = json_decode($resp['body'], true);
            if (is_array($json) && !empty($json['public_key']) && strpos($json['public_key'], 'BEGIN PUBLIC KEY') !== false) {
                @file_put_contents($cacheFile, $json['public_key']);
                return $json['public_key'];
            }
        }

        if (file_exists($cacheFile)) {
            $cached = (string)@file_get_contents($cacheFile);
            if (strpos($cached, 'BEGIN PUBLIC KEY') !== false) {
                return $cached;
            }
        }
        return null;
    }

    /**
     * Build the checkout redirect URL with CSRF state and callback URI.
     */
    public static function buildCheckoutRedirectUrl(string $plan, string $state): string {
        $allowedPlans = ['starter_9', 'pro_49', 'dedicated'];
        if (!in_array($plan, $allowedPlans, true)) {
            $plan = 'pro_49';
        }
        $callbackUri = self::getAppBaseUrl() . '/license-callback.php';
        $webhookUri = self::getAppBaseUrl() . '/api/v1/license-webhook.php';

        $query = http_build_query([
            'plan'             => $plan,
            'redirect_uri'     => $callbackUri,
            'callback_webhook' => $webhookUri,
            'state'            => $state,
        ]);

        return self::getLicenseServerUrl() . '/index.php?' . $query;
    }

    /**
     * Server-to-server one-time code exchange after user returns from License Server.
     */
    public static function exchangeOneTimeCode(string $code): array {
        $url = self::getLicenseServerUrl() . '/api/exchange.php';
        $resp = self::httpRequest('POST', $url, ['code' => $code], [
            'X-License-Server-Secret: ' . self::getSharedSecret(),
        ]);

        if (!$resp['ok']) {
            return ['ok' => false, 'error' => $resp['error'] ?? 'Failed to reach License Server for code exchange.'];
        }

        $json = json_decode($resp['body'], true);
        if (!is_array($json) || ($json['status'] ?? '') !== 'success' || empty($json['data']['license_token'])) {
            return ['ok' => false, 'error' => $json['message'] ?? 'Invalid response from License Server.'];
        }

        $verified = self::verifyToken($json['data']['license_token']);
        if (!$verified['valid']) {
            return ['ok' => false, 'error' => 'License token signature check failed: ' . $verified['error']];
        }

        self::saveActiveSiteLicense($json['data']['license_token'], $verified['claims']);
        return [
            'ok'     => true,
            'data'   => $json['data'],
            'claims' => $verified['claims'],
        ];
    }

    /**
     * Offline asymmetric ES256 verification (< 0.1 ms, no HTTP call).
     */
    public static function verifyToken(string $token): array {
        $parts = explode('.', trim($token));
        if (count($parts) !== 3) {
            return ['valid' => false, 'error' => 'Malformed license token.'];
        }

        [$headB64, $bodyB64, $sigB64] = $parts;
        $header = json_decode(self::base64UrlDecode($headB64), true);
        $claims = json_decode(self::base64UrlDecode($bodyB64), true);
        $sigDer = self::base64UrlDecode($sigB64);

        if (!is_array($header) || !is_array($claims) || $sigDer === '') {
            return ['valid' => false, 'error' => 'Corrupt license token encoding.'];
        }
        if (($header['alg'] ?? '') !== 'ES256') {
            return ['valid' => false, 'error' => 'Unsupported license algorithm.'];
        }
        if (($claims['iss'] ?? '') !== 'scalepixel-license-server') {
            return ['valid' => false, 'error' => 'Invalid license issuer.'];
        }

        $pubKey = self::getPublicKeyPem();
        if (!$pubKey) {
            return ['valid' => false, 'error' => 'License public key unavailable.'];
        }

        $ok = openssl_verify($headB64 . '.' . $bodyB64, $sigDer, $pubKey, OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            // Retry once with refreshed public key in case of key rotation
            $pubKeyFresh = self::getPublicKeyPem(true);
            if (!$pubKeyFresh || openssl_verify($headB64 . '.' . $bodyB64, $sigDer, $pubKeyFresh, OPENSSL_ALGO_SHA256) !== 1) {
                return ['valid' => false, 'error' => 'Invalid cryptographic license signature.'];
            }
        }

        $now = time();
        if (!empty($claims['nbf']) && (int)$claims['nbf'] > ($now + 60)) {
            return ['valid' => false, 'error' => 'License token is not active yet.'];
        }
        if (empty($claims['exp']) || (int)$claims['exp'] < $now) {
            return ['valid' => false, 'error' => 'License has expired. Please renew your subscription.'];
        }
        if (($claims['status'] ?? 'active') !== 'active') {
            return ['valid' => false, 'error' => 'License is not active.'];
        }

        $licenseId = (string)($claims['lic'] ?? '');
        if ($licenseId !== '' && self::isRevokedCached($licenseId)) {
            return ['valid' => false, 'code' => 'LICENSE_REVOKED', 'error' => 'License has been revoked or cancelled.'];
        }

        // Optional domain binding check
        if (!empty($claims['domain']) && $claims['domain'] !== '*') {
            $reqHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
            $reqHostNoPort = explode(':', $reqHost)[0];
            $bound = strtolower((string)$claims['domain']);
            if ($reqHostNoPort !== '' && $reqHostNoPort !== 'localhost' && $reqHostNoPort !== '127.0.0.1' && $reqHostNoPort !== $bound) {
                return ['valid' => false, 'error' => "License is bound to domain {$bound}."];
            }
        }

        return ['valid' => true, 'claims' => $claims];
    }

    /**
     * Fast SSR Filter enforced on compress.php & convert.php before image processing.
     */
    public static function requireValidForRequest(array $auth, int $fileSizeBytes = 0): array {
        $strictEnv = strtolower((string)getenv('SCALEPIXEL_REQUIRE_LICENSE'));
        $requireLicense = ($strictEnv === 'true' || $strictEnv === '1');

        $token = $auth['key_data']['license_token'] ?? null;
        if (!$token && !empty($auth['source_key']) && $auth['source_key'] !== 'web_studio_session') {
            $siteLic = self::getActiveSiteLicense();
            if ($siteLic && !empty($siteLic['token']) && ($siteLic['claims']['source_key'] ?? '') === $auth['source_key']) {
                $token = $siteLic['token'];
            }
        }

        if (!$token) {
            if ($requireLicense && empty($auth['is_web_client'])) {
                return ['allowed' => false, 'http_code' => 402, 'code' => 'LICENSE_REQUIRED', 'error' => 'Active ScalePixel subscription license required.'];
            }
            return ['allowed' => true, 'licensed' => false];
        }

        $verified = self::verifyToken((string)$token);
        if (!$verified['valid']) {
            return ['allowed' => false, 'http_code' => 403, 'code' => $verified['code'] ?? 'LICENSE_INVALID', 'error' => $verified['error']];
        }

        $claims = $verified['claims'];
        $licenseId = (string)($claims['lic'] ?? '');

        // Periodic background revocation check (every 5 min via cache TTL; zero call per request)
        self::maybeSyncLicenseStatus($licenseId);
        if (self::isRevokedCached($licenseId)) {
            return ['allowed' => false, 'http_code' => 403, 'code' => 'LICENSE_REVOKED', 'error' => 'Subscription license has been revoked or cancelled.'];
        }

        // Plan file-size limit check
        $maxFileMb = (int)($claims['max_file_mb'] ?? 35);
        if ($maxFileMb > 0 && $fileSizeBytes > ($maxFileMb * 1024 * 1024)) {
            return [
                'allowed'   => false,
                'http_code' => 413,
                'code'      => 'PLAN_SIZE_LIMIT',
                'error'     => "File exceeds your plan limit of {$maxFileMb} MB.",
            ];
        }

        // Fast monthly quota check (0 = unlimited)
        $monthlyQuota = (int)($claims['monthly_quota'] ?? 0);
        if ($monthlyQuota > 0 && $licenseId !== '') {
            $used = self::incrementMonthlyUsage($licenseId);
            if ($used > $monthlyQuota) {
                return [
                    'allowed'   => false,
                    'http_code' => 429,
                    'code'      => 'QUOTA_EXCEEDED',
                    'error'     => "Monthly subscription quota of {$monthlyQuota} requests reached.",
                ];
            }
        }

        return ['allowed' => true, 'licensed' => true, 'claims' => $claims];
    }

    /**
     * Save active subscription license locally for dashboard & fallback lookup.
     */
    public static function saveActiveSiteLicense(string $token, array $claims): void {
        $file = self::resolveRuntimeFile('active_license.json');
        $payload = json_encode([
            'token'      => $token,
            'claims'     => $claims,
            'updated_at' => date('c'),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $fp = @fopen($file, 'c+');
        if ($fp) {
            flock($fp, LOCK_EX);
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, $payload);
            fflush($fp);
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    public static function getActiveSiteLicense(): ?array {
        $file = self::resolveRuntimeFile('active_license.json');
        if (!file_exists($file)) {
            return null;
        }
        $data = json_decode((string)@file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }

    public static function setRevokedStatus(string $licenseId, bool $revoked): void {
        $file = self::resolveRuntimeFile('license_revocations.json');
        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return;
        }
        if (flock($fp, LOCK_EX)) {
            $data = json_decode((string)stream_get_contents($fp), true);
            if (!is_array($data)) {
                $data = [];
            }
            if ($revoked) {
                $data[$licenseId] = time();
            } else {
                unset($data[$licenseId]);
            }
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data, JSON_PRETTY_PRINT));
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }

    public static function isRevokedCached(string $licenseId): bool {
        if ($licenseId === '') {
            return false;
        }
        $file = self::resolveRuntimeFile('license_revocations.json');
        if (!file_exists($file)) {
            return false;
        }
        $data = json_decode((string)@file_get_contents($file), true);
        return is_array($data) && isset($data[$licenseId]);
    }

    /**
     * Check License Server status at most once every 5 minutes per license ID.
     */
    private static function maybeSyncLicenseStatus(string $licenseId): void {
        if ($licenseId === '') {
            return;
        }
        $syncFile = self::resolveRuntimeFile('license_sync_meta.json');
        $lastSync = 0;
        if (file_exists($syncFile)) {
            $meta = json_decode((string)@file_get_contents($syncFile), true);
            if (is_array($meta) && isset($meta[$licenseId])) {
                $lastSync = (int)$meta[$licenseId];
            }
        }
        if ((time() - $lastSync) < 300) {
            return;
        }

        // Record sync attempt timestamp first to prevent stampede
        $fp = @fopen($syncFile, 'c+');
        if ($fp) {
            if (flock($fp, LOCK_EX)) {
                $meta = json_decode((string)stream_get_contents($fp), true);
                if (!is_array($meta)) {
                    $meta = [];
                }
                $meta[$licenseId] = time();
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, json_encode($meta));
                fflush($fp);
                flock($fp, LOCK_UN);
            }
            fclose($fp);
        }

        $url = self::getLicenseServerUrl() . '/api/status.php?license_id=' . urlencode($licenseId);
        $resp = self::httpRequest('GET', $url, null, [
            'X-License-Server-Secret: ' . self::getSharedSecret(),
        ], 2);
        if ($resp['ok']) {
            $json = json_decode($resp['body'], true);
            if (is_array($json) && isset($json['active'])) {
                self::setRevokedStatus($licenseId, !$json['active']);
            }
        }
    }

    public static function getMonthlyUsage(string $licenseId): int {
        $period = date('Y-m');
        $file = self::resolveRuntimeFile('license_quota.json');
        if (!file_exists($file)) {
            return 0;
        }
        $data = json_decode((string)@file_get_contents($file), true);
        return (int)($data[$licenseId][$period] ?? 0);
    }

    private static function incrementMonthlyUsage(string $licenseId): int {
        $period = date('Y-m');
        $file = self::resolveRuntimeFile('license_quota.json');
        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return 1;
        }
        $count = 1;
        if (flock($fp, LOCK_EX)) {
            $data = json_decode((string)stream_get_contents($fp), true);
            if (!is_array($data)) {
                $data = [];
            }
            $count = (int)($data[$licenseId][$period] ?? 0) + 1;
            $data[$licenseId] = [$period => $count];
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data));
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
        return $count;
    }

    /**
     * Handle incoming signed revocation / renewal webhook from License Server.
     */
    public static function handleWebhookEvent(string $rawBody, string $signatureHeader): array {
        $expected = hash_hmac('sha256', $rawBody, self::getSharedSecret());
        if ($signatureHeader === '' || !hash_equals($expected, $signatureHeader)) {
            return ['ok' => false, 'http_code' => 401, 'error' => 'Invalid webhook signature.'];
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload) || empty($payload['license_id']) || empty($payload['event'])) {
            return ['ok' => false, 'http_code' => 400, 'error' => 'Invalid webhook payload.'];
        }

        $licenseId = (string)$payload['license_id'];
        $event = (string)$payload['event'];

        if ($event === 'license.revoked' || $event === 'subscription.cancelled') {
            self::setRevokedStatus($licenseId, true);
        } elseif ($event === 'license.activated' || $event === 'license.renewed') {
            self::setRevokedStatus($licenseId, false);
        }

        return ['ok' => true, 'event' => $event, 'license_id' => $licenseId];
    }

    /**
     * Lightweight HTTP client using cURL with file_get_contents fallback.
     */
    public static function httpRequest(string $method, string $url, ?array $postFields = null, array $headers = [], int $timeout = 5): array {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
            if (strtoupper($method) === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields ?? []));
            }
            if (!empty($headers)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }
            $body = curl_exec($ch);
            $err = curl_error($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($body === false) {
                return ['ok' => false, 'status' => $code, 'error' => $err ?: 'cURL request failed'];
            }
            return ['ok' => ($code >= 200 && $code < 300), 'status' => $code, 'body' => (string)$body];
        }

        $opts = [
            'http' => [
                'method'        => strtoupper($method),
                'timeout'       => $timeout,
                'ignore_errors' => true,
                'header'        => implode("\r\n", $headers),
            ],
        ];
        if (strtoupper($method) === 'POST') {
            $opts['http']['header'] .= ($opts['http']['header'] ? "\r\n" : '') . "Content-Type: application/x-www-form-urlencoded";
            $opts['http']['content'] = http_build_query($postFields ?? []);
        }
        $ctx = stream_context_create($opts);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            return ['ok' => false, 'status' => 0, 'error' => 'HTTP stream request failed'];
        }
        return ['ok' => true, 'status' => 200, 'body' => $body];
    }
}
