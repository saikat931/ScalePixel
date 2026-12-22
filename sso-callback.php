<?php
require_once __DIR__ . '/includes/UserSession.php';

$code = trim((string)($_GET['code'] ?? ''));
$state = trim((string)($_GET['state'] ?? ''));

$res = ScalePixelUserSession::completeCallback($code, $state);
if (!$res['ok']) {
    $_SESSION['sp_sso_flash_error'] = $res['error'] ?? 'Login failed.';
}

header('Location: ' . ($res['return_to'] ?? 'api-dashboard.php'));
exit;
