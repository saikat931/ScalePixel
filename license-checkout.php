<?php
require_once __DIR__ . '/includes/LicenseGuard.php';

$plan = trim((string)($_GET['plan'] ?? 'pro_49'));
$redirectUrl = ScalePixelLicenseGuard::buildCheckoutRedirectUrl($plan);
header('Location: ' . $redirectUrl);
exit;
