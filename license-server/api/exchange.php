<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Use POST.']);
    exit;
}

require_once __DIR__ . '/../includes/LicenseServer.php';

$code = trim((string)($_POST['code'] ?? ''));
$secretHeader = (string)($_SERVER['HTTP_X_LICENSE_SERVER_SECRET'] ?? '');

$res = ScalePixelLicenseServer::exchangeCode($code, $secretHeader);
if (!$res['ok']) {
    http_response_code($res['http_code'] ?? 400);
    echo json_encode(['status' => 'error', 'message' => $res['error']]);
    exit;
}

echo json_encode([
    'status' => 'success',
    'data'   => $res['data'],
], JSON_UNESCAPED_SLASHES);
