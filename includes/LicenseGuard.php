<?php
/**
 * ScalePixel - Fast SSR License Filter & Ed25519 Signature Verifier
 *
 * Connects to ssr-license-server (/wp-json/ssr-license/v1/*) using the same
 * cryptographic Ed25519 signed-payload + local-cache model as S.S.R Filter Pro.
 * Verifies licenses locally in < 1 ms per image request and syncs status
 * periodically in the background.
 */

class ScalePixelLicenseGuard {

    const PRODUCT_SLUG            = 'scalepixel';
    const DEFAULT_LIVE_SERVER_URL = 'https://reliable-darkred-camel-74.hostingersite.com';
    const VERIFY_EVERY            = 300;     // Re-verify with ssr-license-server every 5 minutes in background.
    const MAX_TOKEN_AGE           = 1814400; // 21 days offline grace window if server is temporarily unreachable.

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

    private static function readJsonFile(string $path): array {
        if (!file_exists($path)) {
            return [];
        }
        $data = json_decode((string)@file_get_contents($path), true);
        return is_array($data) ? $data : [];
    }

    private static function writeJsonFile(string $path, array $data): void {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $fp = @fopen($path, 'c+');
        if (!$fp) {
            return;
        }
        if (flock($fp, LOCK_EX)) {
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, $json);
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }

    /**
     * Resolve base URL of ssr-license-server (env override, local XAMPP sibling, or live Hostinger WP site).
     */
    public static function getLicenseServerUrl(): string {
        $env = getenv('SCALEPIXEL_LICENSE_SERVER_URL');
        if (is_string($env) && trim($env) !== '') {
            return rtrim(trim($env), '/');
        }
        $host = strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'))[0]);
        if ($host === 'localhost' || $host === '127.0.0.1' || $host === '::1') {
            return self::getHostOrigin() . '/ssr-license-server';
        }
        return self::DEFAULT_LIVE_SERVER_URL;
    }

    public static function getApiBaseUrl(): string {
        return self::getLicenseServerUrl() . '/wp-json/ssr-license/v1';
    }

    private static function getHostOrigin(): string {
        $envApp = getenv('SCALEPIXEL_APP_URL');
        if (is_string($envApp) && trim($envApp) !== '') {
            $p = parse_url(trim($envApp));
            if (!empty($p['scheme']) && !empty($p['host'])) {
                return $p['scheme'] . '://' . $p['host'] . (!empty($p['port']) ? ':' . $p['port'] : '');
            }
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
        $protocol = $isHttps ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $protocol . $host;
    }

    public static function getAppBaseUrl(): string {
        $env = getenv('SCALEPIXEL_APP_URL');
        if (is_string($env) && trim($env) !== '') {
            return rtrim(trim($env), '/');
        }
        $docRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        $appRoot = realpath(__DIR__ . '/..');
        $basePath = '';
        $docRootNorm = $docRoot ? str_replace('\\', '/', $docRoot) : '';
        $appRootNorm = $appRoot ? str_replace('\\', '/', $appRoot) : '';
        if ($docRootNorm !== '' && $appRootNorm !== '' && stripos($appRootNorm, $docRootNorm) === 0) {
            $basePath = substr($appRootNorm, strlen($docRootNorm));
        } elseif ($appRootNorm !== '' && stripos($appRootNorm, '/htdocs/') !== false) {
            $parts = explode('/htdocs/', $appRootNorm, 2);
            $basePath = '/' . ltrim($parts[1] ?? '', '/');
        }
        return self::getHostOrigin() . rtrim($basePath, '/');
    }

    /**
     * Normalize site URL cleanly matching SSR_LS_DB::normalize_site_url().
     */
    public static function getNormalizedSiteUrl(?string $rawUrl = null): string {
        $url = strtolower(trim($rawUrl ?? self::getAppBaseUrl()));
        $url = preg_replace('#^https?://#', '', $url);
        $url = preg_replace('#^www\.#', '', (string)$url);
        return trim((string)$url, '/');
    }

    /**
     * Mask license key safely for UI display.
     */
    public static function maskKey(string $key): string {
        if (strlen($key) <= 8) {
            return str_repeat('*', strlen($key));
        }
        return substr($key, 0, 4) . str_repeat('*', max(4, strlen($key) - 8)) . substr($key, -4);
    }

    /**
     * Plan entitlement mapping matching ScalePixel quota & upload size specs.
     */
    public static function getPlanEntitlements(string $plan): array {
        $key = strtolower(trim($plan));
        $map = [
            'sp_starter_monthly' => ['slug' => 'sp_starter_monthly', 'label' => 'Developer Starter — Monthly (₹9 / mo)', 'monthly_quota' => 10000, 'max_file_mb' => 15],
            'sp_starter_annual'  => ['slug' => 'sp_starter_annual', 'label' => 'Developer Starter — Annual (₹89 / yr)', 'monthly_quota' => 10000, 'max_file_mb' => 15],
            'starter_9'          => ['slug' => 'sp_starter_monthly', 'label' => 'Developer Starter — Monthly (₹9 / mo)', 'monthly_quota' => 10000, 'max_file_mb' => 15],
            'starter_annual'     => ['slug' => 'sp_starter_annual', 'label' => 'Developer Starter — Annual (₹89 / yr)', 'monthly_quota' => 10000, 'max_file_mb' => 15],
            'single_monthly'     => ['slug' => 'single_monthly', 'label' => 'Single Site Monthly', 'monthly_quota' => 10000, 'max_file_mb' => 15],
            'single_annual'      => ['slug' => 'single_annual', 'label' => 'Single Site Annual', 'monthly_quota' => 10000, 'max_file_mb' => 15],
            'single'             => ['slug' => 'single', 'label' => 'Single Site', 'monthly_quota' => 10000, 'max_file_mb' => 15],

            'sp_pro_monthly'     => ['slug' => 'sp_pro_monthly', 'label' => 'Pro Enterprise — Monthly (₹49 / mo)', 'monthly_quota' => 100000, 'max_file_mb' => 35],
            'sp_pro_annual'      => ['slug' => 'sp_pro_annual', 'label' => 'Pro Enterprise — Annual (₹490 / yr)', 'monthly_quota' => 100000, 'max_file_mb' => 35],
            'pro_49'             => ['slug' => 'sp_pro_monthly', 'label' => 'Pro Enterprise — Monthly (₹49 / mo)', 'monthly_quota' => 100000, 'max_file_mb' => 35],
            'pro_annual'         => ['slug' => 'sp_pro_annual', 'label' => 'Pro Enterprise — Annual (₹490 / yr)', 'monthly_quota' => 100000, 'max_file_mb' => 35],
            'agency5_monthly'    => ['slug' => 'agency5_monthly', 'label' => 'Agency 5 Sites Monthly', 'monthly_quota' => 100000, 'max_file_mb' => 35],
            'agency5_annual'     => ['slug' => 'agency5_annual', 'label' => 'Agency 5 Sites Annual', 'monthly_quota' => 100000, 'max_file_mb' => 35],
            'agency5'            => ['slug' => 'agency5', 'label' => 'Agency 5 Sites', 'monthly_quota' => 100000, 'max_file_mb' => 35],
            'agency'             => ['slug' => 'agency', 'label' => 'Agency Plan', 'monthly_quota' => 100000, 'max_file_mb' => 35],

            'sp_dedicated_monthly' => ['slug' => 'sp_dedicated_monthly', 'label' => 'ScalePixel Dedicated Cloud — Monthly (₹199 / mo)', 'monthly_quota' => 0, 'max_file_mb' => 50],
            'sp_dedicated_annual'  => ['slug' => 'sp_dedicated_annual', 'label' => 'ScalePixel Dedicated Cloud — Annual (₹1,990 / yr)', 'monthly_quota' => 0, 'max_file_mb' => 50],
            'dedicated'            => ['slug' => 'sp_dedicated_monthly', 'label' => 'ScalePixel Dedicated Cloud — Monthly (₹199 / mo)', 'monthly_quota' => 0, 'max_file_mb' => 50],
            'dedicated_annual'     => ['slug' => 'sp_dedicated_annual', 'label' => 'ScalePixel Dedicated Cloud — Annual (₹1,990 / yr)', 'monthly_quota' => 0, 'max_file_mb' => 50],
            'sp_3year'             => ['slug' => 'sp_3year', 'label' => 'ScalePixel Enterprise — 3 Years (₹4,999 / 3 yrs)', 'monthly_quota' => 0, 'max_file_mb' => 50],
            'enterprise_3year'     => ['slug' => 'sp_3year', 'label' => 'ScalePixel Enterprise — 3 Years (₹4,999 / 3 yrs)', 'monthly_quota' => 0, 'max_file_mb' => 50],
            'agency10_monthly'     => ['slug' => 'agency10_monthly', 'label' => 'Agency 10 Sites Monthly', 'monthly_quota' => 0, 'max_file_mb' => 50],
            'agency10_annual'      => ['slug' => 'agency10_annual', 'label' => 'Agency 10 Sites Annual', 'monthly_quota' => 0, 'max_file_mb' => 50],
            'agency10'             => ['slug' => 'agency10', 'label' => 'Agency 10 Sites', 'monthly_quota' => 0, 'max_file_mb' => 50],
            'unlimited'            => ['slug' => 'unlimited', 'label' => 'Unlimited Plan', 'monthly_quota' => 0, 'max_file_mb' => 50],
            'lifetime'             => ['slug' => 'lifetime', 'label' => 'Lifetime Plan', 'monthly_quota' => 0, 'max_file_mb' => 50],
        ];
        return $map[$key] ?? ['slug' => $key ?: 'sp_pro_monthly', 'label' => 'Pro Plan (' . ($plan ?: 'Active') . ')', 'monthly_quota' => 100000, 'max_file_mb' => 35];
    }

    /**
     * Load Base64 Ed25519 Public Key from env, local cache, or /wp-json/ssr-license/v1/public-key.
     */
    public static function getPublicKeyBase64(bool $forceRefresh = false): ?string {
        $envKey = getenv('SCALEPIXEL_LICENSE_PUBLIC_KEY');
        if (is_string($envKey) && trim($envKey) !== '') {
            $raw = base64_decode(trim($envKey), true);
            if ($raw !== false && strlen($raw) === 32) {
                return trim($envKey);
            }
        }

        $cacheFile = self::resolveRuntimeFile('license_ed25519_public.key');
        if (!$forceRefresh && file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 86400) {
            $cached = trim((string)@file_get_contents($cacheFile));
            $raw = base64_decode($cached, true);
            if ($raw !== false && strlen($raw) === 32) {
                return $cached;
            }
        }

        $resp = self::httpRequest('GET', self::getApiBaseUrl() . '/public-key');
        if ($resp['ok']) {
            $json = json_decode($resp['body'], true);
            $pk = is_array($json) ? trim((string)($json['public_key'] ?? '')) : '';
            $raw = base64_decode($pk, true);
            if ($pk !== '' && $raw !== false && strlen($raw) === 32) {
                @file_put_contents($cacheFile, $pk);
                return $pk;
            }
        }

        if (file_exists($cacheFile)) {
            $cached = trim((string)@file_get_contents($cacheFile));
            $raw = base64_decode($cached, true);
            if ($raw !== false && strlen($raw) === 32) {
                return $cached;
            }
        }
        return null;
    }

    /**
     * Verify detached Ed25519 signature over raw payload JSON using ext-sodium or sodium_compat.
     */
    public static function verifySignature(string $payloadJson, string $signatureB64, ?string $pubB64 = null): bool {
        if ($payloadJson === '' || $signatureB64 === '') {
            return false;
        }
        $pubB64 = $pubB64 ?: self::getPublicKeyBase64();
        if (!$pubB64) {
            return false;
        }

        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            $compat = __DIR__ . '/sodium_compat/autoload.php';
            if (file_exists($compat)) {
                require_once $compat;
            }
        }

        $sig = base64_decode($signatureB64, true);
        $pub = base64_decode($pubB64, true);
        if ($sig === false || $pub === false || strlen($sig) !== 64 || strlen($pub) !== 32) {
            return false;
        }

        try {
            if (function_exists('sodium_crypto_sign_verify_detached')) {
                return sodium_crypto_sign_verify_detached($sig, $payloadJson, $pub);
            }
            if (class_exists('ParagonIE_Sodium_Compat')) {
                return ParagonIE_Sodium_Compat::crypto_sign_verify_detached($sig, $payloadJson, $pub);
            }
        } catch (Throwable $e) {
            return false;
        }
        return false;
    }

    /**
     * Verify signed ssr-license-server JSON payload & Ed25519 signature (< 1 ms local check).
     */
    public static function verifySignedPayload(string $payloadJson, string $signatureB64, ?string $expectedSite = null): array {
        if (!self::verifySignature($payloadJson, $signatureB64)) {
            $freshPub = self::getPublicKeyBase64(true);
            if (!$freshPub || !self::verifySignature($payloadJson, $signatureB64, $freshPub)) {
                return ['valid' => false, 'state' => 'tampered', 'code' => 'BAD_SIGNATURE', 'error' => 'Ed25519 signature verification failed.'];
            }
        }

        $payload = json_decode($payloadJson, true);
        if (!is_array($payload)) {
            return ['valid' => false, 'state' => 'tampered', 'code' => 'CORRUPT_PAYLOAD', 'error' => 'Corrupted signed license payload.'];
        }

        if (($payload['product_slug'] ?? '') !== self::PRODUCT_SLUG) {
            return ['valid' => false, 'state' => 'tampered', 'code' => 'PRODUCT_MISMATCH', 'error' => 'License key belongs to a different product.'];
        }

        $siteNorm = self::getNormalizedSiteUrl($expectedSite);
        $tokenSite = self::getNormalizedSiteUrl((string)($payload['site_url'] ?? ''));
        if ($tokenSite === '' || ($siteNorm !== '' && $tokenSite !== $siteNorm)) {
            return ['valid' => false, 'state' => 'tampered', 'code' => 'SITE_MISMATCH', 'error' => "License token is bound to '{$tokenSite}' rather than '{$siteNorm}'."];
        }

        if (($payload['status'] ?? '') !== 'active') {
            return ['valid' => false, 'state' => 'revoked', 'code' => 'LICENSE_REVOKED', 'error' => 'Your ScalePixel license is no longer active.'];
        }

        $expiresAt = (string)($payload['expires_at'] ?? '');
        if ($expiresAt !== '' && strtolower($expiresAt) !== 'lifetime') {
            $expTs = strtotime($expiresAt . ' UTC');
            if ($expTs === false || $expTs < time()) {
                return ['valid' => false, 'state' => 'expired', 'code' => 'LICENSE_EXPIRED', 'error' => 'Your ScalePixel license has expired.'];
            }
        }

        $issuedAt = (int)($payload['issued_at'] ?? 0);
        if ($issuedAt <= 0 || (time() - $issuedAt) > self::MAX_TOKEN_AGE) {
            return ['valid' => false, 'state' => 'overdue', 'code' => 'VERIFY_OVERDUE', 'error' => 'License check-in overdue. Please click Re-Verify Now.'];
        }

        $planSpec = self::getPlanEntitlements((string)($payload['plan'] ?? ''));
        if (array_key_exists('monthly_quota', $payload) && is_numeric($payload['monthly_quota'])) {
            $planSpec['monthly_quota'] = max(0, (int)$payload['monthly_quota']);
        }
        if (!empty($payload['max_file_mb']) && is_numeric($payload['max_file_mb']) && (int)$payload['max_file_mb'] > 0) {
            $planSpec['max_file_mb'] = (int)$payload['max_file_mb'];
        }
        return [
            'valid'   => true,
            'state'   => 'active',
            'payload' => $payload,
            'plan'    => $planSpec,
        ];
    }

    /**
     * Activate or verify a license key against /wp-json/ssr-license/v1/{activate|verify}.
     */
    public static function activateOrVerifyKey(string $licenseKey, string $action = 'activate', ?string $siteUrl = null): array {
        $licenseKey = trim($licenseKey);
        if ($licenseKey === '') {
            return ['ok' => false, 'error' => 'Please enter a valid SSR license key (e.g. SSR-XXXX-XXXX-XXXX-XXXX).'];
        }
        $action = $action === 'verify' ? 'verify' : 'activate';
        $site = self::getNormalizedSiteUrl($siteUrl);

        $resp = self::httpRequest('POST', self::getApiBaseUrl() . '/' . $action, [
            'license_key'  => $licenseKey,
            'product_slug' => self::PRODUCT_SLUG,
            'site_url'     => $site,
        ]);

        if (!$resp['ok'] && $resp['http_code'] === 0) {
            return ['ok' => false, 'network_error' => true, 'error' => $resp['error'] ?? 'Could not reach ssr-license-server.'];
        }

        $json = json_decode($resp['body'], true);
        if (!is_array($json)) {
            return ['ok' => false, 'error' => 'Unexpected response from ssr-license-server.'];
        }

        if ($resp['http_code'] >= 400 || empty($json['success'])) {
            $msg = (string)($json['message'] ?? 'License verification failed.');
            if ($action === 'verify') {
                self::markLocalRevoked($licenseKey, $msg);
            }
            return ['ok' => false, 'rejected' => true, 'error' => $msg];
        }

        $payloadJson = (string)($json['payload'] ?? '');
        $signatureB64 = (string)($json['signature'] ?? '');
        $check = self::verifySignedPayload($payloadJson, $signatureB64, $site);
        if (!$check['valid']) {
            return ['ok' => false, 'error' => $check['error']];
        }

        self::saveActiveLicense($licenseKey, $payloadJson, $signatureB64, $check['payload'], $check['plan']);
        return [
            'ok'      => true,
            'payload' => $check['payload'],
            'plan'    => $check['plan'],
        ];
    }

    /**
     * Deactivate current site on ssr-license-server and clear local license state.
     */
    public static function deactivateCurrentSite(): array {
        $stored = self::getActiveLicense();
        if (!empty($stored['license_key'])) {
            self::httpRequest('POST', self::getApiBaseUrl() . '/deactivate', [
                'license_key' => $stored['license_key'],
                'site_url'    => self::getNormalizedSiteUrl(),
            ]);
        }
        self::clearLocalLicense();
        return ['ok' => true];
    }

    /**
     * Build direct WooCommerce checkout redirect URL on ssr-license-server.
     */
    public static function buildCheckoutRedirectUrl(string $plan = 'pro_49'): string {
        $planEnt = self::getPlanEntitlements($plan);
        $targetPlanSlug = $planEnt['slug'];
        $returnUrl = self::getAppBaseUrl() . '/api-dashboard.php';

        // Allow optional explicit env overrides for live WC product IDs
        $envMap = [
            'sp_starter_monthly'   => getenv('SCALEPIXEL_WC_PRODUCT_STARTER'),
            'sp_starter_annual'    => getenv('SCALEPIXEL_WC_PRODUCT_STARTER_ANNUAL'),
            'sp_pro_monthly'       => getenv('SCALEPIXEL_WC_PRODUCT_PRO'),
            'sp_pro_annual'        => getenv('SCALEPIXEL_WC_PRODUCT_PRO_ANNUAL'),
            'sp_dedicated_monthly' => getenv('SCALEPIXEL_WC_PRODUCT_DEDICATED'),
            'sp_dedicated_annual'  => getenv('SCALEPIXEL_WC_PRODUCT_DEDICATED_ANNUAL'),
            'sp_3year'             => getenv('SCALEPIXEL_WC_PRODUCT_3YEAR'),
        ];
        if (!empty($envMap[$targetPlanSlug]) && ctype_digit((string)$envMap[$targetPlanSlug])) {
            return self::getLicenseServerUrl() . '/?' . http_build_query([
                'add-to-cart'    => (int)$envMap[$targetPlanSlug],
                'ssr_checkout'   => 1,
                'ssr_return_url' => $returnUrl,
            ]);
        }

        $cacheFile = self::resolveRuntimeFile('license_checkout_map.json');
        $map = [];
        if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 300) {
            $map = self::readJsonFile($cacheFile);
        }
        if (empty($map['plans']) || empty($map['plans'][$targetPlanSlug]['product_id'])) {
            $resp = self::httpRequest('GET', self::getApiBaseUrl() . '/checkout-map?product_slug=' . urlencode(self::PRODUCT_SLUG));
            if ($resp['ok']) {
                $decoded = json_decode($resp['body'], true);
                if (is_array($decoded) && !empty($decoded['success'])) {
                    $map = $decoded;
                    self::writeJsonFile($cacheFile, $map);
                }
            }
        }

        if (!empty($map['plans'][$targetPlanSlug]['product_id'])) {
            return self::getLicenseServerUrl() . '/?' . http_build_query([
                'add-to-cart'    => (int)$map['plans'][$targetPlanSlug]['product_id'],
                'ssr_checkout'   => 1,
                'ssr_return_url' => $returnUrl,
            ]);
        }

        if (!empty($map['pricing_url'])) {
            return (string)$map['pricing_url'];
        }
        return self::getLicenseServerUrl() . '/scalepixel-subscription/';
    }

    /**
     * Evaluate stored local license status without making any network call.
     */
    public static function getStatus(): array {
        $stored = self::getActiveLicense();
        if (empty($stored)) {
            return ['state' => 'inactive', 'valid' => false, 'message' => 'No active ssr-license-server key activated.'];
        }
        if (($stored['state'] ?? '') === 'revoked') {
            return [
                'state'       => 'revoked',
                'valid'       => false,
                'code'        => 'LICENSE_REVOKED',
                'license_key' => $stored['license_key'] ?? '',
                'message'     => $stored['error'] ?? 'License was revoked, expired, or released on License Server.',
            ];
        }
        $payloadJson = (string)($stored['payload'] ?? '');
        $signature = (string)($stored['signature'] ?? '');
        if ($payloadJson === '' || $signature === '') {
            return ['state' => 'inactive', 'valid' => false, 'message' => 'Incomplete license cache.'];
        }

        $res = self::verifySignedPayload($payloadJson, $signature);
        $res['license_key'] = $stored['license_key'] ?? '';
        $res['last_checked'] = (int)($stored['last_checked'] ?? 0);
        if (!$res['valid']) {
            $res['message'] = $res['error'] ?? 'License invalid.';
        } else {
            $res['message'] = 'Ed25519 signature valid.';
        }
        return $res;
    }

    /**
     * Sync with ssr-license-server if cache interval elapsed (used by dashboard & periodic SSR check).
     */
    public static function maybeSyncRemoteStatus(int $intervalSeconds = self::VERIFY_EVERY): void {
        $stored = self::getActiveLicense();
        if (empty($stored['license_key']) || ($stored['state'] ?? '') === 'revoked') {
            return;
        }
        $last = (int)($stored['last_checked'] ?? 0);
        if ((time() - $last) < $intervalSeconds) {
            return;
        }
        // Bump last_checked optimistically first to avoid concurrent check stampedes
        $stored['last_checked'] = time();
        self::writeJsonFile(self::resolveRuntimeFile('active_license.json'), $stored);

        self::activateOrVerifyKey((string)$stored['license_key'], 'verify');
    }

    /**
     * Fast SSR Filter enforced on api/v1/compress.php and api/v1/convert.php before image processing.
     */
    public static function requireValidForRequest(array $auth, int $fileSizeBytes = 0): array {
        $strictEnv = strtolower((string)getenv('SCALEPIXEL_REQUIRE_LICENSE'));
        $requireLicense = ($strictEnv === 'true' || $strictEnv === '1');
        $isWebClient = !empty($auth['is_web_client']);

        $stored = self::getActiveLicense();

        // Check periodic sync in background cadence (zero network call within VERIFY_EVERY window)
        if ($stored && !empty($stored['license_key'])) {
            self::maybeSyncRemoteStatus(self::VERIFY_EVERY);
            $stored = self::getActiveLicense();
        }

        // If a site license was activated OR strict mode / licensed key is present, enforce SSR check
        $hasKeyLicense = !empty($auth['key_data']['license_bound']);
        if (!$stored || ($stored['state'] ?? '') === 'inactive') {
            if (($requireLicense || $hasKeyLicense) && !$isWebClient) {
                return [
                    'allowed'   => false,
                    'http_code' => 402,
                    'code'      => 'LICENSE_REQUIRED',
                    'error'     => 'Active ssr-license-server subscription key is required.',
                ];
            }
            return ['allowed' => true, 'licensed' => false];
        }

        // Web Studio drag-and-drop stays usable unless admin explicitly requires license globally
        if ($isWebClient && !$requireLicense && ($stored['state'] ?? '') === 'revoked') {
            return ['allowed' => true, 'licensed' => false];
        }

        $status = self::getStatus();
        if (empty($status['valid'])) {
            $httpCode = ($status['state'] ?? '') === 'revoked' ? 403 : 403;
            return [
                'allowed'   => false,
                'http_code' => $httpCode,
                'code'      => $status['code'] ?? 'LICENSE_INVALID',
                'error'     => $status['message'] ?? 'Subscription license is inactive or revoked.',
            ];
        }

        $planSpec = $status['plan'];
        $maxFileMb = (int)($planSpec['max_file_mb'] ?? 35);
        if ($maxFileMb > 0 && $fileSizeBytes > ($maxFileMb * 1024 * 1024)) {
            return [
                'allowed'   => false,
                'http_code' => 413,
                'code'      => 'PLAN_SIZE_LIMIT',
                'error'     => "File exceeds your licensed plan limit of {$maxFileMb} MB.",
            ];
        }

        $licId = (string)($status['license_key'] ?? '');
        $monthlyQuota = (int)($planSpec['monthly_quota'] ?? 0);
        if (!$isWebClient && $monthlyQuota > 0 && $licId !== '') {
            $used = self::incrementMonthlyUsage($licId);
            if ($used > $monthlyQuota) {
                return [
                    'allowed'   => false,
                    'http_code' => 429,
                    'code'      => 'QUOTA_EXCEEDED',
                    'error'     => "Monthly subscription quota of {$monthlyQuota} requests reached.",
                ];
            }
        }

        return [
            'allowed'  => true,
            'licensed' => true,
            'payload'  => $status['payload'],
            'plan'     => $planSpec,
        ];
    }

    public static function saveActiveLicense(string $licenseKey, string $payloadJson, string $signatureB64, array $payload, array $plan): void {
        self::writeJsonFile(self::resolveRuntimeFile('active_license.json'), [
            'state'        => 'active',
            'license_key'  => $licenseKey,
            'payload'      => $payloadJson,
            'signature'    => $signatureB64,
            'plan'         => $plan,
            'last_checked' => time(),
            'updated_at'   => date('c'),
        ]);
    }

    public static function markLocalRevoked(string $licenseKey, string $reason): void {
        self::writeJsonFile(self::resolveRuntimeFile('active_license.json'), [
            'state'        => 'revoked',
            'license_key'  => $licenseKey,
            'error'        => $reason,
            'last_checked' => time(),
            'updated_at'   => date('c'),
        ]);
    }

    public static function clearLocalLicense(): void {
        $file = self::resolveRuntimeFile('active_license.json');
        if (file_exists($file)) {
            @unlink($file);
        }
    }

    public static function getActiveLicense(): ?array {
        $data = self::readJsonFile(self::resolveRuntimeFile('active_license.json'));
        return !empty($data) ? $data : null;
    }

    public static function getMonthlyUsage(string $licenseKey): int {
        if ($licenseKey === '') {
            return 0;
        }
        $period = date('Y-m');
        $data = self::readJsonFile(self::resolveRuntimeFile('license_quota.json'));
        return (int)($data[$licenseKey][$period] ?? 0);
    }

    private static function incrementMonthlyUsage(string $licenseKey): int {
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
            $count = (int)($data[$licenseKey][$period] ?? 0) + 1;
            $data[$licenseKey] = [$period => $count];
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data));
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
        return $count;
    }

    private static function httpRequest(string $method, string $url, $jsonPayload = null, int $timeout = 8): array {
        $headers = ['Accept: application/json'];
        $body = null;
        if ($jsonPayload !== null) {
            $body = json_encode($jsonPayload);
            $headers[] = 'Content-Type: application/json';
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            $respBody = curl_exec($ch);
            $err = curl_error($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($respBody === false) {
                return ['ok' => false, 'http_code' => 0, 'body' => '', 'error' => $err ?: 'cURL error'];
            }
            return ['ok' => ($httpCode >= 200 && $httpCode < 400), 'http_code' => $httpCode, 'body' => (string)$respBody];
        }

        $opts = [
            'http' => [
                'method'        => $method,
                'header'        => implode("\r\n", $headers) . "\r\n",
                'content'       => $body ?? '',
                'timeout'       => $timeout,
                'ignore_errors' => true,
            ],
        ];
        $ctx = stream_context_create($opts);
        $respBody = @file_get_contents($url, false, $ctx);
        if ($respBody === false) {
            return ['ok' => false, 'http_code' => 0, 'body' => '', 'error' => 'HTTP request failed'];
        }
        $httpCode = 200;
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $httpCode = (int)$m[1];
        }
        return ['ok' => ($httpCode >= 200 && $httpCode < 400), 'http_code' => $httpCode, 'body' => (string)$respBody];
    }
}
