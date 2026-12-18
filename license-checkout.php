<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/LicenseGuard.php';

$plan = trim((string)($_GET['plan'] ?? 'pro_49'));
$state = bin2hex(random_bytes(20));
$_SESSION['sp_checkout_state'] = $state;

$redirectUrl = ScalePixelLicenseGuard::buildCheckoutRedirectUrl($plan, $state);
header('Location: ' . $redirectUrl);
exit;
