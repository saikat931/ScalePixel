<?php
require_once __DIR__ . '/includes/UserSession.php';

$global = !isset($_GET['local']) || $_GET['local'] !== '1';
$returnTo = trim((string)($_GET['return_to'] ?? 'index.php'));
$target = ScalePixelUserSession::logout($global, $returnTo);
header('Location: ' . $target);
exit;
