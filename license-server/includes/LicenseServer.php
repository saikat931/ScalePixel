<?php
/**
 * ScalePixel Standalone License Server (Control Plane)
 *
 * Manages plans, webhook-verified subscriptions, ES256 signed license tokens,
 * single-use OAuth-style code exchange, and instant revocation webhooks.
 */

class ScalePixelLicenseServer {

    private static $pdo = null;

    public static function getPlans(): array {
        return [
            'starter_9' => [
                'id'            => 'starter_9',
                'label'         => 'Developer Starter (₹9 / month)',
                'price_display' => '₹9 / month',
                'monthly_quota' => 10000,
                'max_file_mb'   => 15,
                'features'      => ['10,000 requests / month', 'Max 15 MB per file', 'JPG, WebP, PNG matrix', 'Profile Avatar 1:1 auto-crop'],
            ],
            'pro_49' => [
                'id'            => 'pro_49',
                'label'         => 'Pro Enterprise (₹49 / month)',
                'price_display' => '₹49 / month',
                'monthly_quota' => 100000,
                'max_file_mb'   => 35,
                'features'      => ['100,000 requests / month', 'Max 35 MB per file', 'AVIF & WebP next-gen encoding', 'Priority execution queue'],
            ],
            'dedicated' => [
                'id'            => 'dedicated',
                'label'         => 'ScalePixel Dedicated Cloud (₹199 / month)',
                'price_display' => '₹199 / month',
                'monthly_quota' => 0,
                'max_file_mb'   => 35,
                'features'      => ['Unlimited requests / month', 'Max 35 MB per file', 'PHP & TypeScript Client SDKs', '99.99% Uptime SLA'],
            ],
        ];
    }

    public static function getStorageDir(): string {
        $dir = __DIR__ . '/../storage';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            return $dir;
        }
        $fallback = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'scalepixel_license_server';
        if (!is_dir($fallback)) {
            @mkdir($fallback, 0700, true);
        }
        return $fallback;
    }

    public static function db(): PDO {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $dbUrl = getenv('DATABASE_URL');
        if (is_string($dbUrl) && trim($dbUrl) !== '' && strpos($dbUrl, 'postgres') === 0) {
            $parts = parse_url($dbUrl);
            $host = $parts['host'] ?? 'localhost';
            $port = $parts['port'] ?? 5432;
            $dbname = ltrim($parts['path'] ?? '/scalepixel', '/');
            $user = $parts['user'] ?? '';
            $pass = $parts['pass'] ?? '';
            $dsn = "pgsql:host={$host};port={$port};dbname={$dbname}";
            $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            self::$pdo = $pdo;
            self::migrate($pdo, 'pgsql');
            return $pdo;
        }

        $dbPath = self::getStorageDir() . '/licenses.db';
        $pdo = new PDO('sqlite:' . $dbPath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;');
        self::$pdo = $pdo;
        self::migrate($pdo, 'sqlite');
        return $pdo;
    }

    private static function migrate(PDO $pdo, string $driver): void {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS licenses (
                license_id VARCHAR(64) PRIMARY KEY,
                email VARCHAR(190) NOT NULL,
                domain VARCHAR(190) NOT NULL,
                plan VARCHAR(32) NOT NULL,
                plan_label VARCHAR(120) NOT NULL,
                monthly_quota INTEGER NOT NULL,
                max_file_mb INTEGER NOT NULL,
                status VARCHAR(32) NOT NULL DEFAULT 'active',
                source_key VARCHAR(96) NOT NULL,
                secret_key VARCHAR(128) NOT NULL,
                secret_hash VARCHAR(128) NOT NULL,
                token TEXT NOT NULL,
                callback_webhook TEXT DEFAULT '',
                created_at INTEGER NOT NULL,
                expires_at INTEGER NOT NULL,
                updated_at INTEGER NOT NULL
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS webhook_events (
                event_id VARCHAR(128) PRIMARY KEY,
                provider VARCHAR(64) NOT NULL,
                payload TEXT NOT NULL,
                processed_at INTEGER NOT NULL
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS auth_codes (
                code VARCHAR(128) PRIMARY KEY,
                license_id VARCHAR(64) NOT NULL,
                redirect_uri TEXT NOT NULL,
                used INTEGER NOT NULL DEFAULT 0,
                expires_at INTEGER NOT NULL
            )
        ");
    }

    public static function base64UrlEncode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function getKeyPaths(): array {
        $dir = self::getStorageDir() . '/keys';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        return [
            'private' => $dir . '/private.pem',
            'public'  => $dir . '/public.pem',
        ];
    }

    /**
     * Load or generate ECDSA P-256 (ES256) keypair.
     */
    public static function ensureKeyPair(): array {
        $envPriv = getenv('LICENSE_PRIVATE_KEY_PEM');
        $envPub = getenv('LICENSE_PUBLIC_KEY_PEM');
        if (is_string($envPriv) && strpos($envPriv, 'PRIVATE KEY') !== false && is_string($envPub) && strpos($envPub, 'PUBLIC KEY') !== false) {
            return [
                'private' => str_replace('\n', "\n", $envPriv),
                'public'  => str_replace('\n', "\n", $envPub),
            ];
        }

        $paths = self::getKeyPaths();
        if (file_exists($paths['private']) && file_exists($paths['public'])) {
            return [
                'private' => (string)file_get_contents($paths['private']),
                'public'  => (string)file_get_contents($paths['public']),
            ];
        }

        $opts = [
            'curve_name'       => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ];
        // Windows XAMPP OpenSSL requires explicit config path if OPENSSL_CONF isn't set
        $winCnf = 'C:/xampp/apache/conf/openssl.cnf';
        if (file_exists($winCnf)) {
            $opts['config'] = $winCnf;
        }

        $res = openssl_pkey_new($opts);
        if (!$res) {
            throw new RuntimeException('Failed to generate ES256 keypair via OpenSSL.');
        }

        $privPem = '';
        openssl_pkey_export($res, $privPem, null, $opts);
        $details = openssl_pkey_get_details($res);
        $pubPem = $details['key'];

        file_put_contents($paths['private'], $privPem);
        file_put_contents($paths['public'], $pubPem);
        @chmod($paths['private'], 0600);

        return ['private' => $privPem, 'public' => $pubPem];
    }

    public static function getPublicKeyPem(): string {
        $keys = self::ensureKeyPair();
        return $keys['public'];
    }

    public static function getSharedSecret(): string {
        $env = getenv('LICENSE_SERVER_SHARED_SECRET');
        if (!is_string($env) || trim($env) === '') {
            $env = getenv('SCALEPIXEL_LICENSE_SECRET');
        }
        if (is_string($env) && trim($env) !== '') {
            return trim($env);
        }

        $file = self::getStorageDir() . '/shared.key';
        if (file_exists($file)) {
            $val = trim((string)@file_get_contents($file));
            if ($val !== '') {
                return $val;
            }
        }
        $generated = bin2hex(random_bytes(32));
        @file_put_contents($file, $generated);
        @chmod($file, 0600);
        return $generated;
    }

    public static function getPaymentWebhookSecret(): string {
        $env = getenv('PAYMENT_WEBHOOK_SECRET');
        if (is_string($env) && trim($env) !== '') {
            return trim($env);
        }
        $file = self::getStorageDir() . '/payment_webhook.key';
        if (file_exists($file)) {
            $val = trim((string)@file_get_contents($file));
            if ($val !== '') {
                return $val;
            }
        }
        $generated = bin2hex(random_bytes(32));
        @file_put_contents($file, $generated);
        @chmod($file, 0600);
        return $generated;
    }

    public static function isTestCheckoutAllowed(): bool {
        $env = getenv('ALLOW_TEST_CHECKOUT');
        if ($env === false || $env === '') {
            // Default enabled only if no live payment gateway secret is configured yet
            $liveGateway = getenv('STRIPE_SECRET_KEY') ?: getenv('RAZORPAY_KEY_SECRET');
            return empty($liveGateway);
        }
        return strtolower((string)$env) === 'true' || $env === '1';
    }

    /**
     * Sign a license payload with ES256 private key.
     */
    public static function signLicenseClaims(array $claims): string {
        $keys = self::ensureKeyPair();
        $headerB64 = self::base64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $payloadB64 = self::base64UrlEncode(json_encode($claims, JSON_UNESCAPED_SLASHES));
        $signingInput = $headerB64 . '.' . $payloadB64;

        $sig = '';
        if (!openssl_sign($signingInput, $sig, $keys['private'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Failed to sign license token.');
        }
        return $signingInput . '.' . self::base64UrlEncode($sig);
    }

    /**
     * Allowlist redirect_uri to prevent open-redirect vulnerabilities.
     */
    public static function isAllowedRedirectUri(string $uri): bool {
        $parts = @parse_url($uri);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return false;
        }
        $host = strtolower($parts['host']);
        $currentHost = strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? ''))[0]);

        $allowed = ['localhost', '127.0.0.1'];
        if ($currentHost !== '') {
            $allowed[] = $currentHost;
        }
        $envHosts = getenv('ALLOWED_REDIRECT_HOSTS');
        if (is_string($envHosts) && trim($envHosts) !== '') {
            foreach (explode(',', $envHosts) as $h) {
                $h = strtolower(trim($h));
                if ($h !== '') {
                    $allowed[] = $h;
                }
            }
        }
        return in_array($host, $allowed, true);
    }

    /**
     * Process an HMAC-verified payment webhook idempotently and issue a signed license.
     */
    public static function processPaymentWebhook(string $rawBody, string $signatureHeader, string $provider = 'gateway'): array {
        $expected = hash_hmac('sha256', $rawBody, self::getPaymentWebhookSecret());
        if ($signatureHeader === '' || !hash_equals($expected, $signatureHeader)) {
            return ['ok' => false, 'http_code' => 401, 'error' => 'Invalid payment webhook signature.'];
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data) || empty($data['event_id']) || empty($data['email']) || empty($data['plan'])) {
            return ['ok' => false, 'http_code' => 400, 'error' => 'Missing required payment event fields.'];
        }

        $plans = self::getPlans();
        $planId = (string)$data['plan'];
        if (!isset($plans[$planId])) {
            return ['ok' => false, 'http_code' => 400, 'error' => 'Unknown subscription plan.'];
        }
        $plan = $plans[$planId];

        $pdo = self::db();
        $eventId = (string)$data['event_id'];

        $checkStmt = $pdo->prepare('SELECT event_id FROM webhook_events WHERE event_id = ?');
        $checkStmt->execute([$eventId]);
        if ($checkStmt->fetch()) {
            return ['ok' => true, 'duplicate' => true];
        }

        $now = time();
        $expiresAt = $now + (30 * 86400);
        $licenseId = 'lic_' . bin2hex(random_bytes(8));
        $sourceKey = 'sp_live_pk_' . bin2hex(random_bytes(10));
        $secretKey = 'sp_live_sk_' . bin2hex(random_bytes(16));
        $secretHash = hash_hmac('sha256', $secretKey, self::getSharedSecret());

        $domain = strtolower(trim((string)($data['domain'] ?? '*')));
        if ($domain === '') {
            $domain = '*';
        }
        $email = trim((string)$data['email']);
        $callbackWebhook = trim((string)($data['callback_webhook'] ?? ''));

        $claims = [
            'iss'           => 'scalepixel-license-server',
            'lic'           => $licenseId,
            'sub'           => $email,
            'domain'        => $domain,
            'plan'          => $planId,
            'plan_label'    => $plan['label'],
            'monthly_quota' => $plan['monthly_quota'],
            'max_file_mb'   => $plan['max_file_mb'],
            'source_key'    => $sourceKey,
            'status'        => 'active',
            'nbf'           => $now,
            'iat'           => $now,
            'exp'           => $expiresAt,
        ];
        $token = self::signLicenseClaims($claims);

        $pdo->beginTransaction();
        try {
            $insEvent = $pdo->prepare('INSERT INTO webhook_events (event_id, provider, payload, processed_at) VALUES (?, ?, ?, ?)');
            $insEvent->execute([$eventId, $provider, $rawBody, $now]);

            $insLic = $pdo->prepare('
                INSERT INTO licenses (
                    license_id, email, domain, plan, plan_label, monthly_quota, max_file_mb,
                    status, source_key, secret_key, secret_hash, token, callback_webhook,
                    created_at, expires_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $insLic->execute([
                $licenseId, $email, $domain, $planId, $plan['label'], $plan['monthly_quota'], $plan['max_file_mb'],
                'active', $sourceKey, $secretKey, $secretHash, $token, $callbackWebhook,
                $now, $expiresAt, $now
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['ok' => false, 'http_code' => 500, 'error' => 'Failed to persist license: ' . $e->getMessage()];
        }

        return [
            'ok'         => true,
            'license_id' => $licenseId,
            'plan'       => $planId,
            'expires_at' => $expiresAt,
        ];
    }

    public static function createOneTimeCode(string $licenseId, string $redirectUri): string {
        $pdo = self::db();
        $code = 'sp_code_' . bin2hex(random_bytes(20));
        $stmt = $pdo->prepare('INSERT INTO auth_codes (code, license_id, redirect_uri, used, expires_at) VALUES (?, ?, ?, 0, ?)');
        $stmt->execute([$code, $licenseId, $redirectUri, time() + 120]);
        return $code;
    }

    /**
     * Server-to-server single-use code exchange.
     */
    public static function exchangeCode(string $code, string $sharedSecretHeader): array {
        if ($sharedSecretHeader === '' || !hash_equals(self::getSharedSecret(), $sharedSecretHeader)) {
            return ['ok' => false, 'http_code' => 401, 'error' => 'Invalid shared server secret.'];
        }
        if ($code === '') {
            return ['ok' => false, 'http_code' => 400, 'error' => 'Missing exchange code.'];
        }

        $pdo = self::db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM auth_codes WHERE code = ?');
            $stmt->execute([$code]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || (int)$row['used'] === 1 || (int)$row['expires_at'] < time()) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 400, 'error' => 'Code is invalid, expired, or already used.'];
            }

            $upd = $pdo->prepare('UPDATE auth_codes SET used = 1 WHERE code = ? AND used = 0');
            $upd->execute([$code]);
            if ($upd->rowCount() !== 1) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 400, 'error' => 'Code already consumed.'];
            }

            $licStmt = $pdo->prepare('SELECT * FROM licenses WHERE license_id = ?');
            $licStmt->execute([$row['license_id']]);
            $lic = $licStmt->fetch(PDO::FETCH_ASSOC);
            if (!$lic) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 404, 'error' => 'License record not found.'];
            }

            $pdo->commit();
            return [
                'ok'   => true,
                'data' => [
                    'license_id'    => $lic['license_id'],
                    'email'         => $lic['email'],
                    'domain'        => $lic['domain'],
                    'plan'          => $lic['plan'],
                    'plan_label'    => $lic['plan_label'],
                    'monthly_quota' => (int)$lic['monthly_quota'],
                    'max_file_mb'   => (int)$lic['max_file_mb'],
                    'source_key'    => $lic['source_key'],
                    'secret_key'    => $lic['secret_key'],
                    'license_token' => $lic['token'],
                    'expires_at'    => (int)$lic['expires_at'],
                ],
            ];
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['ok' => false, 'http_code' => 500, 'error' => 'Code exchange error.'];
        }
    }

    public static function getLicenseStatus(string $licenseId, string $sharedSecretHeader): array {
        if ($sharedSecretHeader === '' || !hash_equals(self::getSharedSecret(), $sharedSecretHeader)) {
            return ['ok' => false, 'http_code' => 401, 'error' => 'Unauthorized'];
        }
        $pdo = self::db();
        $stmt = $pdo->prepare('SELECT license_id, status, plan, expires_at FROM licenses WHERE license_id = ?');
        $stmt->execute([$licenseId]);
        $lic = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$lic) {
            return ['ok' => false, 'http_code' => 404, 'error' => 'License not found'];
        }
        $active = ($lic['status'] === 'active') && ((int)$lic['expires_at'] >= time());
        return [
            'ok'         => true,
            'license_id' => $lic['license_id'],
            'status'     => $lic['status'],
            'active'     => $active,
            'expires_at' => (int)$lic['expires_at'],
        ];
    }

    public static function listLicenses(): array {
        $pdo = self::db();
        $stmt = $pdo->query('SELECT license_id, email, domain, plan, plan_label, monthly_quota, max_file_mb, status, source_key, created_at, expires_at FROM licenses ORDER BY created_at DESC');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Revoke or reactivate a license and push an instant signed webhook to ScalePixel.
     */
    public static function setLicenseStatus(string $licenseId, string $newStatus): array {
        $pdo = self::db();
        $stmt = $pdo->prepare('SELECT license_id, callback_webhook FROM licenses WHERE license_id = ?');
        $stmt->execute([$licenseId]);
        $lic = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$lic) {
            return ['ok' => false, 'error' => 'License not found.'];
        }

        $upd = $pdo->prepare('UPDATE licenses SET status = ?, updated_at = ? WHERE license_id = ?');
        $upd->execute([$newStatus, time(), $licenseId]);

        $webhookSent = false;
        if (!empty($lic['callback_webhook'])) {
            $event = ($newStatus === 'active') ? 'license.activated' : 'license.revoked';
            $body = json_encode(['event' => $event, 'license_id' => $licenseId, 'timestamp' => time()]);
            $sig = hash_hmac('sha256', $body, self::getSharedSecret());
            $webhookSent = self::postJson($lic['callback_webhook'], $body, [
                'Content-Type: application/json',
                'X-License-Webhook-Signature: ' . $sig,
            ]);
        }

        return ['ok' => true, 'status' => $newStatus, 'webhook_pushed' => $webhookSent];
    }

    private static function postJson(string $url, string $body, array $headers): bool {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_TIMEOUT, 3);
            curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return $code >= 200 && $code < 300;
        }
        $ctx = stream_context_create([
            'http' => [
                'method'  => 'POST',
                'header'  => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => 3,
            ],
        ]);
        return @file_get_contents($url, false, $ctx) !== false;
    }

    /* Admin Auth for license-server/admin.php */
    public static function startAdminSession(): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();
        if (empty($_SESSION['ls_csrf'])) {
            $_SESSION['ls_csrf'] = bin2hex(random_bytes(24));
        }
    }

    public static function isAdminConfigured(): bool {
        $env = getenv('LICENSE_ADMIN_HASH');
        if (is_string($env) && $env !== '') {
            return true;
        }
        $file = self::getStorageDir() . '/admin.json';
        if (!file_exists($file)) {
            return false;
        }
        $data = json_decode((string)@file_get_contents($file), true);
        return is_array($data) && !empty($data['password_hash']);
    }

    public static function setupInitialAdmin(string $password): array {
        if (self::isAdminConfigured()) {
            return ['ok' => false, 'error' => 'Admin already configured.'];
        }
        if (strlen($password) < 8) {
            return ['ok' => false, 'error' => 'Password must be at least 8 characters.'];
        }
        $file = self::getStorageDir() . '/admin.json';
        file_put_contents($file, json_encode(['password_hash' => password_hash($password, PASSWORD_DEFAULT)], JSON_PRETTY_PRINT));
        @chmod($file, 0600);
        return ['ok' => true];
    }

    public static function attemptAdminLogin(string $password): array {
        self::startAdminSession();
        $hash = getenv('LICENSE_ADMIN_HASH');
        if (!is_string($hash) || $hash === '') {
            $data = json_decode((string)@file_get_contents(self::getStorageDir() . '/admin.json'), true);
            $hash = is_array($data) ? ($data['password_hash'] ?? '') : '';
        }
        if ($hash !== '' && password_verify($password, $hash)) {
            session_regenerate_id(true);
            $_SESSION['ls_admin_auth'] = true;
            return ['ok' => true];
        }
        return ['ok' => false, 'error' => 'Invalid admin password.'];
    }

    public static function isAdminAuthed(): bool {
        self::startAdminSession();
        return !empty($_SESSION['ls_admin_auth']) && $_SESSION['ls_admin_auth'] === true;
    }
}
