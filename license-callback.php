<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/LicenseGuard.php';

$code = trim((string)($_GET['code'] ?? ''));
$state = trim((string)($_GET['state'] ?? ''));
$expectedState = (string)($_SESSION['sp_checkout_state'] ?? '');
unset($_SESSION['sp_checkout_state']);

if ($state === '' || $expectedState === '' || !hash_equals($expectedState, $state)) {
    $_SESSION['sp_license_flash_error'] = 'Security check failed: invalid or expired checkout state.';
    header('Location: api-dashboard.php');
    exit;
}

if ($code === '') {
    $_SESSION['sp_license_flash_error'] = 'Missing authorization code from License Server.';
    header('Location: api-dashboard.php');
    exit;
}

$exchanged = ScalePixelLicenseGuard::exchangeOneTimeCode($code);
if (!$exchanged['ok']) {
    $_SESSION['sp_license_flash_error'] = $exchanged['error'] ?? 'Failed to exchange license code.';
    header('Location: api-dashboard.php');
    exit;
}

$d = $exchanged['data'];
$quota = (int)($d['monthly_quota'] ?? 0);
ScalePixelAuth::registerLicensedKey(
    $d['source_key'],
    $d['secret_key'],
    $d['email'] . ' (' . ($d['domain'] ?? '*') . ')',
    $d['plan_label'],
    $d['license_token'],
    $d['license_id'],
    $quota > 0 ? $quota : 1000000
);

$_SESSION['sp_license_flash_key'] = [
    'license_id' => $d['license_id'],
    'plan_label' => $d['plan_label'],
    'source_key' => $d['source_key'],
    'secret_key' => $d['secret_key'],
    'expires_at' => $d['expires_at'],
];

header('Location: api-dashboard.php');
exit;
