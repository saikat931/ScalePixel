<?php
require_once __DIR__ . '/includes/UserSession.php';

$returnTo = trim((string)($_GET['return_to'] ?? 'api-dashboard.php'));
$authUrl = ScalePixelUserSession::startLogin($returnTo);
header('Location: ' . $authUrl);
exit;
