<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/LicenseServer.php';

$licenseId = trim((string)($_GET['license_id'] ?? $_POST['license_id'] ?? ''));
$secretHeader = (string)($_SERVER['HTTP_X_LICENSE_SERVER_SECRET'] ?? '');

$res = ScalePixelLicenseServer::getLicenseStatus($licenseId, $secretHeader);
if (!$res['ok']) {
    http_response_code($res['http_code'] ?? 400);
    echo json_encode(['status' => 'error', 'message' => $res['error']]);
    exit;
}

echo json_encode([
    'status'     => 'success',
    'license_id' => $res['license_id'],
    'active'     => $res['active'],
    'state'      => $res['status'],
    'expires_at' => $res['expires_at'],
]);
