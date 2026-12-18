<?php
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

require_once __DIR__ . '/../../includes/LicenseGuard.php';

$rawBody = file_get_contents('php://input');
$sig = (string)($_SERVER['HTTP_X_LICENSE_WEBHOOK_SIGNATURE'] ?? '');

$res = ScalePixelLicenseGuard::handleWebhookEvent($rawBody, $sig);
if (!$res['ok']) {
    http_response_code($res['http_code'] ?? 400);
    echo json_encode(['status' => 'error', 'message' => $res['error']]);
    exit;
}

echo json_encode([
    'status'     => 'success',
    'event'      => $res['event'],
    'license_id' => $res['license_id'],
]);
