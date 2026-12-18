<?php
require_once __DIR__ . '/includes/LicenseServer.php';

ScalePixelLicenseServer::startAdminSession();
$action = $_POST['action'] ?? '';
$err = '';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['ls_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        $err = 'Invalid CSRF token.';
    } elseif ($action === 'setup') {
        $pass = (string)($_POST['password'] ?? '');
        $res = ScalePixelLicenseServer::setupInitialAdmin($pass);
        if ($res['ok']) {
            ScalePixelLicenseServer::attemptAdminLogin($pass);
            header('Location: admin.php');
            exit;
        }
        $err = $res['error'];
    } elseif ($action === 'login') {
        $res = ScalePixelLicenseServer::attemptAdminLogin((string)($_POST['password'] ?? ''));
        if ($res['ok']) {
            header('Location: admin.php');
            exit;
        }
        $err = $res['error'];
    } elseif ($action === 'logout') {
        $_SESSION['ls_admin_auth'] = false;
        header('Location: admin.php');
        exit;
    } elseif (ScalePixelLicenseServer::isAdminAuthed() && ($action === 'revoke' || $action === 'activate')) {
        $licId = trim((string)($_POST['license_id'] ?? ''));
        $newStatus = $action === 'revoke' ? 'revoked' : 'active';
        $res = ScalePixelLicenseServer::setLicenseStatus($licId, $newStatus);
        if ($res['ok']) {
            $notice = "License {$licId} updated to {$newStatus}" . (!empty($res['webhook_pushed']) ? ' (webhook pushed).' : '.');
        } else {
            $err = $res['error'];
        }
    }
}

$configured = ScalePixelLicenseServer::isAdminConfigured();
$authed = ScalePixelLicenseServer::isAdminAuthed();
$licenses = $authed ? ScalePixelLicenseServer::listLicenses() : [];
$publicKey = $authed ? ScalePixelLicenseServer::getPublicKeyPem() : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ScalePixel License Server — Admin Console</title>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --sp-bg: #081408; --sp-accent: #d6b89c; --sp-on-accent: #261b13;
            --sp-text: #f5f8f2; --sp-text-secondary: #b5c3ae; --sp-border: rgba(180,210,160,0.18);
            --sp-success: #a8c58b; --sp-error: #ff7373;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { min-height: 100vh; background: linear-gradient(135deg, #10200e 0%, #081408 55%, #060f07 100%); color: var(--sp-text); font-family: 'Poppins', sans-serif; font-size: 14px; padding: 32px 20px; }
        h1, h2, h3 { font-family: 'Montserrat', sans-serif; }
        .wrap { max-width: 1120px; margin: 0 auto; display: grid; gap: 20px; }
        .glass { background: linear-gradient(180deg, rgba(8,20,8,0.72), rgba(11,24,13,0.52)); backdrop-filter: blur(20px); border: 1px solid var(--sp-border); border-radius: 16px; padding: 22px; }
        .input { width: 100%; min-height: 42px; padding: 9px 13px; border-radius: 10px; border: 1px solid rgba(180,210,160,0.32); background: rgba(7,18,8,0.45); color: var(--sp-text); font: inherit; }
        .btn { display: inline-flex; align-items: center; gap: 6px; min-height: 36px; padding: 7px 14px; border-radius: 10px; border: 1px solid var(--sp-border); background: rgba(61,59,42,0.45); color: var(--sp-text); font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn-primary { background: var(--sp-accent); border-color: var(--sp-accent); color: var(--sp-on-accent); }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; text-align: left; }
        th { padding: 10px; color: var(--sp-text-secondary); border-bottom: 1px solid var(--sp-border); }
        td { padding: 10px; border-bottom: 1px solid rgba(180,210,160,0.08); }
        pre { background: rgba(8,20,8,0.65); border: 1px solid var(--sp-border); border-radius: 10px; padding: 12px; font-size: 12px; overflow-x: auto; }
    </style>
</head>
<body>
<div class="wrap">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <h1>License Server Admin</h1>
        <div style="display:flex; gap:10px;">
            <a href="index.php" class="btn">Checkout Portal</a>
            <?php if ($authed): ?>
                <form method="POST"><input type="hidden" name="action" value="logout"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['ls_csrf'], ENT_QUOTES, 'UTF-8') ?>"><button class="btn" type="submit">Sign Out</button></form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($err): ?><div class="glass" style="border-color:var(--sp-error); color:var(--sp-error);"><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if ($notice): ?><div class="glass" style="border-color:var(--sp-success); color:var(--sp-success);"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

    <?php if (!$configured): ?>
        <form method="POST" class="glass" style="max-width:460px; display:grid; gap:14px;">
            <h2>Set License Admin Password</h2>
            <input type="hidden" name="action" value="setup">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['ls_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="password" name="password" minlength="8" required placeholder="Minimum 8 characters" class="input">
            <button type="submit" class="btn btn-primary">Create Password</button>
        </form>
    <?php elseif (!$authed): ?>
        <form method="POST" class="glass" style="max-width:460px; display:grid; gap:14px;">
            <h2>Admin Sign In</h2>
            <input type="hidden" name="action" value="login">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['ls_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="password" name="password" required placeholder="Admin password" class="input">
            <button type="submit" class="btn btn-primary">Unlock</button>
        </form>
    <?php else: ?>
        <div class="glass">
            <h2 style="margin-bottom:12px;">Issued Subscriptions (<?= count($licenses) ?>)</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>LICENSE ID</th><th>EMAIL</th><th>DOMAIN</th><th>PLAN</th><th>STATUS</th><th>EXPIRES</th><th>ACTION</th></tr></thead>
                    <tbody>
                    <?php foreach ($licenses as $lic): ?>
                        <tr>
                            <td><code><?= htmlspecialchars($lic['license_id'], ENT_QUOTES, 'UTF-8') ?></code></td>
                            <td><?= htmlspecialchars($lic['email'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($lic['domain'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($lic['plan_label'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td style="color:<?= $lic['status'] === 'active' ? 'var(--sp-success)' : 'var(--sp-error)' ?>; font-weight:600;"><?= htmlspecialchars(strtoupper($lic['status']), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= date('Y-m-d', (int)$lic['expires_at']) ?></td>
                            <td>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['ls_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="license_id" value="<?= htmlspecialchars($lic['license_id'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?php if ($lic['status'] === 'active'): ?>
                                        <input type="hidden" name="action" value="revoke">
                                        <button type="submit" class="btn">Revoke</button>
                                    <?php else: ?>
                                        <input type="hidden" name="action" value="activate">
                                        <button type="submit" class="btn btn-primary">Activate</button>
                                    <?php endif; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="glass">
            <h3 style="margin-bottom:10px;">ES256 Public Key (for SCALEPIXEL_LICENSE_PUBLIC_KEY)</h3>
            <pre><?= htmlspecialchars($publicKey, ENT_QUOTES, 'UTF-8') ?></pre>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
