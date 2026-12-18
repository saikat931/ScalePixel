<?php
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Use POST.']);
    exit;
}

require_once __DIR__ . '/../includes/LicenseServer.php';

$rawBody = file_get_contents('php://input');
$sig = $_SERVER['HTTP_X_PAYMENT_SIGNATURE'] ?? '';
$provider = $_SERVER['HTTP_X_PAYMENT_PROVIDER'] ?? 'gateway';

$res = ScalePixelLicenseServer::processPaymentWebhook($rawBody, $sig, $provider);
if (!$res['ok']) {
    http_response_code($res['http_code'] ?? 400);
    echo json_encode(['status' => 'error', 'message' => $res['error']]);
    exit;
}

echo json_encode([
    'status'     => 'success',
    'duplicate'  => !empty($res['duplicate']),
    'license_id' => $res['license_id'] ?? null,
    'expires_at' => $res['expires_at'] ?? null,
]);
