<?php
header('Content-Type: application/json');
header('Cache-Control: public, max-age=3600');

require_once __DIR__ . '/../includes/LicenseServer.php';

try {
    echo json_encode([
        'status'     => 'success',
        'algorithm'  => 'ES256',
        'public_key' => ScalePixelLicenseServer::getPublicKeyPem(),
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
