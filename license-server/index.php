<?php
require_once __DIR__ . '/includes/LicenseServer.php';

ScalePixelLicenseServer::startAdminSession();

$plans = ScalePixelLicenseServer::getPlans();
$selectedPlan = (string)($_REQUEST['plan'] ?? 'pro_49');
if (!isset($plans[$selectedPlan])) {
    $selectedPlan = 'pro_49';
}

$redirectUri = trim((string)($_REQUEST['redirect_uri'] ?? ''));
$callbackWebhook = trim((string)($_REQUEST['callback_webhook'] ?? ''));
$state = trim((string)($_REQUEST['state'] ?? ''));

$redirectValid = ($redirectUri !== '' && ScalePixelLicenseServer::isAllowedRedirectUri($redirectUri));
$checkoutError = '';
$issuedResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'checkout') {
    if (!hash_equals($_SESSION['ls_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        $checkoutError = 'Security validation failed: invalid CSRF token.';
    } elseif ($redirectUri !== '' && !$redirectValid) {
        $checkoutError = 'Blocked untrusted redirect_uri. Add the host to ALLOWED_REDIRECT_HOSTS.';
    } elseif (!ScalePixelLicenseServer::isTestCheckoutAllowed()) {
        $checkoutError = 'Live payment gateway webhook required. Complete checkout via your payment provider.';
    } else {
        $email = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
        $domain = strtolower(trim((string)($_POST['domain'] ?? '*')));
        if (!$email) {
            $checkoutError = 'Please enter a valid customer email address.';
        } else {
            $eventPayload = json_encode([
                'event_id'         => 'evt_checkout_' . bin2hex(random_bytes(10)),
                'email'            => $email,
                'domain'           => $domain !== '' ? $domain : '*',
                'plan'             => $selectedPlan,
                'callback_webhook' => ($callbackWebhook !== '' && ScalePixelLicenseServer::isAllowedRedirectUri($callbackWebhook)) ? $callbackWebhook : '',
            ], JSON_UNESCAPED_SLASHES);

            $sig = hash_hmac('sha256', $eventPayload, ScalePixelLicenseServer::getPaymentWebhookSecret());
            $res = ScalePixelLicenseServer::processPaymentWebhook($eventPayload, $sig, 'portal_checkout');

            if (!$res['ok']) {
                $checkoutError = $res['error'] ?? 'Payment verification failed.';
            } elseif ($redirectValid) {
                $code = ScalePixelLicenseServer::createOneTimeCode($res['license_id'], $redirectUri);
                $sep = (strpos($redirectUri, '?') !== false) ? '&' : '?';
                header('Location: ' . $redirectUri . $sep . http_build_query([
                    'code'  => $code,
                    'state' => $state,
                ]));
                exit;
            } else {
                $issuedResult = $res;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ScalePixel License Server — Subscription &amp; Checkout Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --sp-bg: #081408;
            --sp-surface: #1d301c;
            --sp-accent: #d6b89c;
            --sp-accent-hover: #e6cdb4;
            --sp-on-accent: #261b13;
            --sp-text: #f5f8f2;
            --sp-text-secondary: #b5c3ae;
            --sp-text-muted: #8d9e85;
            --sp-border: rgba(180, 210, 160, 0.18);
            --sp-success: #a8c58b;
            --sp-error: #ff7373;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            min-height: 100vh;
            background: radial-gradient(ellipse at 65% 0%, rgba(140,172,57,0.18), transparent 45%), linear-gradient(135deg, #10200e 0%, #081408 55%, #060f07 100%);
            color: var(--sp-text);
            font-family: 'Poppins', system-ui, sans-serif;
            font-size: 14px;
            line-height: 1.6;
            padding: 32px 20px;
        }
        h1, h2, h3, h4 { font-family: 'Montserrat', 'Poppins', sans-serif; }
        .wrap { max-width: 980px; margin: 0 auto; display: grid; gap: 20px; }
        .top { display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; }
        .glass {
            background: linear-gradient(180deg, rgba(8,20,8,0.68), rgba(11,24,13,0.48));
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid var(--sp-border);
            border-radius: 16px;
            padding: 22px;
        }
        .plans { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
        .plan-card {
            display: grid;
            gap: 10px;
            padding: 16px;
            border-radius: 12px;
            border: 1px solid var(--sp-border);
            background: rgba(8, 20, 8, 0.38);
            cursor: pointer;
            text-align: left;
            color: inherit;
            font: inherit;
        }
        .plan-card.is-selected { border-color: var(--sp-accent); background: rgba(61, 59, 42, 0.45); }
        .price { font-size: 24px; font-weight: 700; color: var(--sp-accent); }
        .field { display: grid; gap: 6px; margin-bottom: 14px; }
        .label { font-size: 13px; font-weight: 500; }
        .input {
            width: 100%;
            min-height: 42px;
            padding: 9px 13px;
            border-radius: 10px;
            border: 1px solid rgba(180,210,160,0.32);
            background: rgba(7,18,8,0.45);
            color: var(--sp-text);
            font: inherit;
        }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            min-height: 42px; padding: 10px 18px; border-radius: 10px;
            border: 1px solid var(--sp-border); background: rgba(61,59,42,0.45);
            color: var(--sp-text); font-weight: 600; text-decoration: none; cursor: pointer;
        }
        .btn-primary { background: var(--sp-accent); border-color: var(--sp-accent); color: var(--sp-on-accent); }
        .btn-primary:hover { background: var(--sp-accent-hover); }
        .alert { padding: 12px 16px; border-radius: 12px; border: 1px solid currentColor; background: rgba(8,20,8,0.5); font-size: 13px; }
        .err { color: var(--sp-error); }
        .ok { color: var(--sp-success); }
        .helper { font-size: 12px; color: var(--sp-text-secondary); }
        @media (max-width: 767px) { .plans { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="wrap">
    <div class="top">
        <div>
            <p class="helper" style="color: var(--sp-accent); font-weight: 600;">SCALEPIXEL LICENSE SERVER</p>
            <h1 style="font-size: clamp(24px, 3vw, 32px);">Subscription &amp; License Checkout</h1>
        </div>
        <a href="admin.php" class="btn">Admin Console</a>
    </div>

    <?php if ($checkoutError): ?>
        <div class="alert err" role="alert"><?= htmlspecialchars($checkoutError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($redirectUri !== '' && !$redirectValid): ?>
        <div class="alert err" role="alert">
            Invalid or unapproved <code>redirect_uri</code>. Configure <code>ALLOWED_REDIRECT_HOSTS</code> on the License Server.
        </div>
    <?php endif; ?>

    <?php if ($issuedResult): ?>
        <div class="alert ok" role="status">
            Subscription activated! License ID: <strong><?= htmlspecialchars($issuedResult['license_id'], ENT_QUOTES, 'UTF-8') ?></strong>.
        </div>
    <?php endif; ?>

    <form method="POST" action="index.php" class="glass" style="display: grid; gap: 20px;">
        <input type="hidden" name="action" value="checkout">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['ls_csrf'], ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="redirect_uri" value="<?= htmlspecialchars($redirectUri, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="callback_webhook" value="<?= htmlspecialchars($callbackWebhook, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="state" value="<?= htmlspecialchars($state, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="plan" id="selected-plan-input" value="<?= htmlspecialchars($selectedPlan, ENT_QUOTES, 'UTF-8') ?>">

        <div>
            <h2 style="font-size: 18px; margin-bottom: 12px;">1. Choose Subscription Plan</h2>
            <div class="plans">
                <?php foreach ($plans as $id => $p): ?>
                    <button
                        type="button"
                        class="plan-card <?= $selectedPlan === $id ? 'is-selected' : '' ?>"
                        data-plan-choice="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>"
                    >
                        <strong><?= htmlspecialchars($p['label'], ENT_QUOTES, 'UTF-8') ?></strong>
                        <span class="price"><?= htmlspecialchars($p['price_display'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="helper"><?= implode(' • ', array_map('htmlspecialchars', $p['features'])) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <div>
            <h2 style="font-size: 18px; margin-bottom: 12px;">2. Account &amp; Domain Binding</h2>
            <div class="field">
                <label class="label" for="email">Developer / Billing Email</label>
                <input type="email" id="email" name="email" required placeholder="dev@yourcompany.com" class="input">
            </div>
            <div class="field">
                <label class="label" for="domain">Authorized Website Domain (or * for any host)</label>
                <input type="text" id="domain" name="domain" value="*" placeholder="example.com or *" class="input">
            </div>
        </div>

        <button type="submit" class="btn btn-primary" style="width: 100%;" <?= ($redirectUri !== '' && !$redirectValid) ? 'disabled' : '' ?>>
            Verify Payment &amp; Issue Signed ES256 License
        </button>

        <p class="helper">
            Issues an ES256-signed license token after HMAC-verified payment confirmation and returns a single-use exchange code to ScalePixel.
        </p>
    </form>
</div>
<script>
  document.querySelectorAll('[data-plan-choice]').forEach((card) => {
    card.addEventListener('click', () => {
      document.querySelectorAll('[data-plan-choice]').forEach((c) => c.classList.remove('is-selected'));
      card.classList.add('is-selected');
      document.getElementById('selected-plan-input').value = card.dataset.planChoice;
    });
  });
</script>
</body>
</html>
