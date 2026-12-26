<?php
require_once __DIR__ . '/includes/icons.php';
require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/UserSession.php';

ScalePixelUserSession::ensureStarted();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}

$ssoFlashError = $_SESSION['sp_sso_flash_error'] ?? null;
unset($_SESSION['sp_sso_flash_error']);

$account = ScalePixelUserSession::getAccount();
$user = $account['user'] ?? null;
$userId = (int)($user['id'] ?? 0);

$licenseSuccessMsg = null;
$licenseErrorMsg = null;
$createdKey = null;
$errorMsg = null;
$prefillLicenseKey = trim((string)($_GET['ssr_license_key'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $userId > 0) {
    $submittedCsrf = $_POST['csrf_token'] ?? '';
    $action = (string)($_POST['action'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $submittedCsrf)) {
        $licenseErrorMsg = 'Security validation failed: Invalid or expired CSRF token.';
    } elseif ($action === 'refresh_account') {
        $account = ScalePixelUserSession::refreshAccount(true);
        $user = $account['user'] ?? null;
        if ($user) {
            $licenseSuccessMsg = 'Synced live licenses, usage, and payment history from License Server.';
        } else {
            $ssoFlashError = 'Your login session expired. Please sign in again.';
        }
    } elseif ($action === 'generate') {
        $appName = trim($_POST['app_name'] ?? 'TeenyPix App');
        $plan = trim($_POST['plan'] ?? 'TeenyPix Subscription');
        $linkedKey = trim((string)($_POST['linked_license_key'] ?? ''));
        $createdKey = ScalePixelAuth::generateKeyPair($appName, $plan, $userId, $linkedKey !== '' ? $linkedKey : null);
    } elseif ($action === 'activate_license') {
        $licKey = trim((string)($_POST['license_key'] ?? ''));
        $res = ScalePixelLicenseGuard::activateOrVerifyKey($licKey, 'activate', null, $userId);
        if ($res['ok']) {
            $account = ScalePixelUserSession::refreshAccount(true);
            $licenseSuccessMsg = 'License activated & Ed25519 verified for ' . ($res['plan']['label'] ?? 'TeenyPix') . '.';
        } else {
            $licenseErrorMsg = $res['error'] ?? 'License activation failed.';
            $prefillLicenseKey = $licKey;
        }
    } elseif ($action === 'verify_license') {
        $stored = ScalePixelLicenseGuard::getActiveLicense();
        if (!empty($stored['license_key'])) {
            $res = ScalePixelLicenseGuard::activateOrVerifyKey((string)$stored['license_key'], 'verify', null, $userId);
            if ($res['ok']) {
                $account = ScalePixelUserSession::refreshAccount(true);
                $licenseSuccessMsg = 'License re-verified cleanly (' . ($res['plan']['label'] ?? 'Active') . ').';
            } else {
                $licenseErrorMsg = $res['error'] ?? 'License verification failed.';
            }
        } else {
            $licenseErrorMsg = 'No active site license stored to verify.';
        }
    } elseif ($action === 'deactivate_license') {
        ScalePixelLicenseGuard::deactivateCurrentSite();
        $account = ScalePixelUserSession::refreshAccount(true);
        $licenseSuccessMsg = 'Site deactivated and license slot released on License Server.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET' && $userId > 0) {
    $account = ScalePixelUserSession::refreshAccount(false);
    $user = $account['user'] ?? null;
    $userId = (int)($user['id'] ?? 0);
}

$isLoggedIn = ($userId > 0 && is_array($account));
$userLicenses = $isLoggedIn ? (array)($account['licenses'] ?? []) : [];
$userOrders = $isLoggedIn ? (array)($account['orders'] ?? []) : [];
$allKeys = $isLoggedIn ? ScalePixelAuth::getKeysForUser($userId) : [];
$liveQuota = ScalePixelLicenseGuard::getLiveUsageSnapshot($account);

$licenseStatus = $isLoggedIn ? ScalePixelLicenseGuard::getStatus() : ['state' => 'inactive', 'valid' => false];
$licenseServerUrl = ScalePixelLicenseGuard::getLicenseServerUrl();
$licensePortalUrl = $licenseServerUrl . '/license-portal/';
$normalizedSiteUrl = ScalePixelLicenseGuard::getNormalizedSiteUrl();
$selectedPlan = $_GET['plan'] ?? 'sp_pro_monthly';

$totalCalls = 0;
$totalBytesSaved = 0;
foreach ($allKeys as $info) {
    $totalCalls += (int)($info['total_calls'] ?? 0);
    $totalBytesSaved += (int)($info['bytes_saved'] ?? 0);
}
$totalMbSaved = round($totalBytesSaved / (1024 * 1024), 2);

$pageTitle = 'TeenyPix - Account, Billing, Licenses & API Keys';
$pageDescription = 'Manage your TeenyPix API keys, active licenses, usage quotas, and payment history.';
$pageRobots = 'noindex, nofollow';
$activeNav = 'keys';
$pageEyebrow = $isLoggedIn ? ('Signed in as ' . (string)$user['email']) : 'Account Required';
$pageHeading = 'Plan usage, billing & API keys';
$pageSubtitle = $isLoggedIn
    ? 'Live compression usage, WooCommerce payment history, license keys, and scoped developer tokens for your account.'
    : 'Sign in with your License Server account to view your payment history, active licenses, live plan quota, and API keys.';
$headerActionsHtml = $isLoggedIn
    ? '<a href="license-checkout.php?plan=' . urlencode($selectedPlan) . '" class="sp-btn sp-btn-primary">' . sp_icon('shield-check', '', 16) . '<span>Upgrade / Buy Plan</span></a>' .
      '<a href="docs.php" class="sp-btn">' . sp_icon('book-open', '', 16) . '<span>API Docs</span></a>'
    : '<a href="sso-login.php?return_to=api-dashboard.php" class="sp-btn sp-btn-primary">' . sp_icon('user', '', 16) . '<span>Sign In / Register</span></a>' .
      '<a href="index.php#pricing" class="sp-btn">' . sp_icon('sparkles', '', 16) . '<span>View Plans</span></a>';

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($ssoFlashError): ?>
    <div class="sp-alert sp-state-error" role="alert">
        <?= sp_icon('alert-circle', '', 18) ?>
        <span><?= htmlspecialchars($ssoFlashError, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
<?php endif; ?>

<?php if (!$isLoggedIn): ?>
    <section class="sp-glass" style="display: grid; gap: 16px; max-width: 680px;" aria-labelledby="login-gate-heading">
        <div class="sp-card-header" style="margin-bottom: 0;">
            <h2 class="sp-card-title" id="login-gate-heading">
                <?= sp_icon('shield-check', '', 20) ?>
                <span>Sign in to access your License &amp; Payment Portal</span>
            </h2>
            <span class="sp-badge">Not Logged In</span>
        </div>
        <p style="color: var(--sp-text-secondary);">
            Use the exact same account you use when purchasing a plan on License Server. Once signed in, TeenyPix displays only <strong>your own</strong> active license keys, Razorpay/WooCommerce payment history, live monthly usage, and personal API keys.
        </p>
        <div class="sp-metrics">
            <div class="sp-metric">
                <span class="sp-metric-label"><?= sp_icon('user', '', 14) ?> Guest Trial Limit</span>
                <span class="sp-metric-value"><?= (int)$liveQuota['used'] ?> / <?= (int)$liveQuota['limit'] ?> today</span>
            </div>
            <div class="sp-metric">
                <span class="sp-metric-label"><?= sp_icon('zap', '', 14) ?> Free Account Limit</span>
                <span class="sp-metric-value"><?= ScalePixelLicenseGuard::FREE_USER_MONTHLY_LIMIT ?> / month</span>
            </div>
            <div class="sp-metric">
                <span class="sp-metric-label"><?= sp_icon('shield-check', '', 14) ?> Paid Plans</span>
                <span class="sp-metric-value">500 &ndash; Unlimited</span>
            </div>
        </div>
        <div style="display: flex; gap: 12px; flex-wrap: wrap;">
            <a href="sso-login.php?return_to=api-dashboard.php" class="sp-btn sp-btn-primary">
                <?= sp_icon('user', '', 16) ?>
                <span>Sign In with License Account</span>
            </a>
            <a href="index.php#pricing" class="sp-btn">
                <span>Compare Subscription Plans</span>
            </a>
        </div>
    </section>

<?php else: ?>
    <!-- Live Account & Plan Usage Summary -->
    <?php
    $qUsed = (int)($liveQuota['used'] ?? 0);
    $qLimit = (int)($liveQuota['limit'] ?? 0);
    $qRem = $liveQuota['remaining'] ?? null;
    $qPct = (float)($liveQuota['percent'] ?? 0);
    ?>
    <section class="sp-metrics" aria-label="Live plan usage summary">
        <div class="sp-metric">
            <span class="sp-metric-label"><?= sp_icon('shield-check', '', 14) ?> Active Plan</span>
            <span class="sp-metric-value is-compact"><?= htmlspecialchars((string)$liveQuota['tier'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="sp-metric">
            <span class="sp-metric-label"><?= sp_icon('zap', '', 14) ?> Live Plan Usage</span>
            <span class="sp-metric-value is-compact">
                <?= number_format($qUsed) ?><?= $qLimit > 0 ? ' / ' . number_format($qLimit) . ' (' . number_format((int)$qRem) . ' left)' : ' (Unlimited)' ?>
            </span>
        </div>
        <div class="sp-metric">
            <span class="sp-metric-label"><?= sp_icon('hard-drive', '', 14) ?> My Keys / Saved</span>
            <span class="sp-metric-value is-compact"><?= count($allKeys) ?> keys &bull; <?= number_format($totalMbSaved, 2) ?> MB</span>
        </div>
    </section>

    <section class="sp-glass" style="padding: 16px 20px; display: grid; gap: 10px;" aria-label="Account session bar">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
            <div>
                <strong><?= htmlspecialchars((string)$user['display_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                <span class="sp-helper"> &bull; <?= htmlspecialchars((string)$user['email'], ENT_QUOTES, 'UTF-8') ?> &bull; Max <?= (int)$liveQuota['max_file_mb'] ?> MB/file</span>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <form method="POST" action="api-dashboard.php" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="refresh_account">
                    <button type="submit" class="sp-btn sp-btn-sm">
                        <?= sp_icon('refresh-cw', '', 14) ?>
                        <span>Refresh Account</span>
                    </button>
                </form>
                <a href="<?= htmlspecialchars($licensePortalUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="sp-btn sp-btn-ghost sp-btn-sm">
                    <span>License Server Portal</span>
                </a>
                <a href="logout.php?return_to=index.php" class="sp-btn sp-btn-ghost sp-btn-sm">Sign Out</a>
            </div>
        </div>
        <progress class="sp-progress<?= $qPct >= 100 ? ' is-error' : '' ?>" value="<?= $qLimit > 0 ? min(100, (int)round($qPct)) : 15 ?>" max="100" aria-label="Monthly quota progress"></progress>
    </section>

    <?php if ($licenseErrorMsg): ?>
        <div class="sp-alert sp-state-error" role="alert">
            <?= sp_icon('alert-circle', '', 18) ?>
            <span><?= htmlspecialchars($licenseErrorMsg, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    <?php endif; ?>
    <?php if ($licenseSuccessMsg): ?>
        <div class="sp-alert sp-state-success" role="status">
            <?= sp_icon('check-circle-2', '', 18) ?>
            <span><?= htmlspecialchars($licenseSuccessMsg, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    <?php endif; ?>

    <!-- Owned License Keys from ssr-license-server -->
    <section class="sp-glass" aria-labelledby="owned-licenses-heading">
        <div class="sp-card-header" style="justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <h3 class="sp-card-title" id="owned-licenses-heading">
                <?= sp_icon('shield-check', '', 18) ?>
                <span>My TeenyPix Licenses (<?= count($userLicenses) ?>)</span>
            </h3>
            <?php if (!empty($licenseStatus['valid'])): ?>
                <span class="sp-badge sp-badge-success">Site Active: <?= htmlspecialchars(ScalePixelLicenseGuard::maskKey((string)$licenseStatus['license_key']), ENT_QUOTES, 'UTF-8') ?></span>
            <?php else: ?>
                <span class="sp-badge">Free Tier Active</span>
            <?php endif; ?>
        </div>

        <?php if (!empty($userLicenses)): ?>
            <div class="sp-table-wrap" style="margin-bottom: 16px;">
                <table class="sp-table">
                    <thead>
                        <tr>
                            <th>LICENSE KEY</th>
                            <th>PLAN</th>
                            <th>LIVE USAGE</th>
                            <th>SITES</th>
                            <th>EXPIRES</th>
                            <th>STATUS</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($userLicenses as $ul): ?>
                            <?php
                            $uKey = (string)$ul['license_key'];
                            $isBound = !empty($licenseStatus['valid']) && ($licenseStatus['license_key'] ?? '') === $uKey;
                            $uUsed = max((int)($ul['used_this_month'] ?? 0), ScalePixelLicenseGuard::getMonthlyUsage($uKey));
                            $uLimit = $ul['monthly_quota'];
                            ?>
                            <tr>
                                <td><code><?= htmlspecialchars(ScalePixelLicenseGuard::maskKey($uKey), ENT_QUOTES, 'UTF-8') ?></code></td>
                                <td><?= htmlspecialchars((string)$ul['plan_label'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td style="font-variant-numeric: tabular-nums;">
                                    <?= number_format($uUsed) ?><?= ($uLimit !== null && (int)$uLimit > 0) ? ' / ' . number_format((int)$uLimit) : ($uLimit === 0 ? ' (Unlimited)' : '') ?>
                                </td>
                                <td><?= (int)$ul['live_sites_used'] ?> / <?= (int)$ul['max_sites'] ?></td>
                                <td><?= htmlspecialchars((string)$ul['expires_at'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <span class="sp-badge <?= ($ul['status'] ?? '') === 'active' ? 'sp-badge-success' : 'sp-state-error' ?>">
                                        <?= htmlspecialchars(strtoupper((string)$ul['status']), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($isBound): ?>
                                        <div style="display: flex; gap: 6px;">
                                            <form method="POST" action="api-dashboard.php" style="display: inline;">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="verify_license">
                                                <button type="submit" class="sp-btn sp-btn-sm">Re-Verify</button>
                                            </form>
                                            <form method="POST" action="api-dashboard.php" style="display: inline;">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="deactivate_license">
                                                <button type="submit" class="sp-btn sp-btn-sm">Release</button>
                                            </form>
                                        </div>
                                    <?php elseif (($ul['status'] ?? '') === 'active'): ?>
                                        <form method="POST" action="api-dashboard.php" style="display: inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="activate_license">
                                            <input type="hidden" name="license_key" value="<?= htmlspecialchars($uKey, ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="sp-btn sp-btn-primary sp-btn-sm">Activate Here</button>
                                        </form>
                                    <?php else: ?>
                                        <a href="index.php#pricing" class="sp-btn sp-btn-sm">Renew</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <form method="POST" action="api-dashboard.php" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="activate_license">
            <div class="sp-field" style="flex: 1 1 240px;">
                <label class="sp-label" for="license_key">
                    Activate Another License Key (Site: <code><?= htmlspecialchars($normalizedSiteUrl, ENT_QUOTES, 'UTF-8') ?></code>)
                </label>
                <input
                    type="text"
                    id="license_key"
                    name="license_key"
                    class="sp-input"
                    required
                    placeholder="SSR-XXXX-XXXX-XXXX-XXXX"
                    value="<?= htmlspecialchars($prefillLicenseKey, ENT_QUOTES, 'UTF-8') ?>"
                >
            </div>
            <button type="submit" class="sp-btn sp-btn-primary">
                <?= sp_icon('shield-check', '', 16) ?>
                <span>Activate Key</span>
            </button>
            <a href="index.php#pricing" class="sp-btn">Buy New Plan</a>
        </form>
    </section>

    <!-- User-Only Payment History (From WooCommerce & Razorpay via License Server) -->
    <section class="sp-glass" aria-labelledby="payment-history-heading">
        <div class="sp-card-header" style="justify-content: space-between; align-items: center; flex-wrap: wrap;">
            <h3 class="sp-card-title" id="payment-history-heading">
                <?= sp_icon('credit-card', '', 18) ?>
                <span>My Payment History (<?= count($userOrders) ?>)</span>
            </h3>
            <span class="sp-helper">Private billing records for <?= htmlspecialchars((string)$user['email'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>

        <?php if (empty($userOrders)): ?>
            <div class="sp-empty">
                <p style="font-weight: 500; color: var(--sp-text); margin-bottom: 4px;">No payments recorded on this account yet</p>
                <p class="sp-helper">Subscribe to any TeenyPix plan to see your WooCommerce &amp; Razorpay payment receipts here.</p>
            </div>
        <?php else: ?>
            <div class="sp-table-wrap">
                <table class="sp-table">
                    <thead>
                        <tr>
                            <th>ORDER</th>
                            <th>DATE</th>
                            <th>PLAN / ITEMS</th>
                            <th>AMOUNT</th>
                            <th>PAYMENT / TXN ID</th>
                            <th>STATUS</th>
                            <th>RECEIPT</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($userOrders as $ordIdx => $ord): ?>
                            <tr>
                                <td><strong>#<?= htmlspecialchars((string)$ord['order_number'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <td><?= htmlspecialchars((string)$ord['date'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string)$ord['items'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td style="font-weight: 600; font-variant-numeric: tabular-nums;">
                                    <?= htmlspecialchars((string)($ord['currency_sym'] ?? '') . (string)$ord['total'], ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td>
                                    <span><?= htmlspecialchars((string)($ord['payment_method'] ?: 'Online'), ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php if (!empty($ord['transaction_id'])): ?>
                                        <br><code style="font-size: 11px;"><?= htmlspecialchars((string)$ord['transaction_id'], ENT_QUOTES, 'UTF-8') ?></code>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="sp-badge <?= in_array($ord['status'] ?? '', ['completed', 'processing'], true) ? 'sp-badge-success' : 'sp-state-warning' ?>">
                                        <?= htmlspecialchars((string)$ord['status_label'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        class="sp-btn sp-btn-ghost sp-btn-sm js-view-order"
                                        data-order-index="<?= (int)$ordIdx ?>"
                                    >
                                        <?= sp_icon('file-text', '', 14) ?>
                                        <span>View</span>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- In-App Order Receipt Dialog (stays inside TeenyPix) -->
            <dialog
                id="sp-order-receipt-dialog"
                class="sp-dialog"
                aria-labelledby="receipt-dialog-title"
                style="width: min(640px, calc(100vw - 32px)); max-height: 90dvh; overflow-y: auto; margin: auto;"
            >
                <div style="display: grid; gap: 18px;">
                    <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                        <div style="display: grid; gap: 4px;">
                            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                                <h3 id="receipt-dialog-title" style="margin: 0; font-size: 20px;">Order Receipt</h3>
                                <span id="receipt-status-badge" class="sp-badge sp-badge-success">Processing</span>
                            </div>
                            <span id="receipt-date" class="sp-helper"></span>
                        </div>
                        <button type="button" id="receipt-close-x" class="sp-btn sp-btn-ghost sp-btn-sm sp-btn-icon" aria-label="Close receipt dialog">
                            <?= sp_icon('x', '', 18) ?>
                        </button>
                    </div>

                    <hr class="sp-divider">

                    <div class="sp-table-wrap">
                        <table class="sp-table" aria-label="Order items breakdown">
                            <thead>
                                <tr>
                                    <th>PLAN / ITEM</th>
                                    <th style="text-align: right;">QTY</th>
                                    <th style="text-align: right;">AMOUNT</th>
                                </tr>
                            </thead>
                            <tbody id="receipt-items-tbody"></tbody>
                        </table>
                    </div>

                    <div id="receipt-totals-box" style="display: grid; gap: 6px; padding: 14px 16px; border-radius: 12px; background: rgba(135, 167, 105, 0.08); border: 1px solid rgba(180, 210, 160, 0.14);"></div>

                    <div class="sp-grid-2" style="gap: 12px;">
                        <div style="padding: 14px; border-radius: 12px; border: 1px solid var(--sp-border-glass); background: rgba(8, 20, 8, 0.28); display: grid; gap: 6px; align-content: start;">
                            <span class="sp-helper" style="text-transform: uppercase; letter-spacing: 0.04em;">Payment Details</span>
                            <div id="receipt-payment-method" style="font-weight: 600; font-size: 13px;"></div>
                            <div id="receipt-txn-wrap" style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;"></div>
                            <div id="receipt-paid-date" class="sp-helper"></div>
                        </div>
                        <div style="padding: 14px; border-radius: 12px; border: 1px solid var(--sp-border-glass); background: rgba(8, 20, 8, 0.28); display: grid; gap: 6px; align-content: start;">
                            <span class="sp-helper" style="text-transform: uppercase; letter-spacing: 0.04em;">Customer &amp; Billing</span>
                            <div id="receipt-customer-name" style="font-weight: 600; font-size: 13px;"></div>
                            <div id="receipt-customer-email" class="sp-helper"></div>
                            <div id="receipt-customer-extra" class="sp-helper"></div>
                        </div>
                    </div>

                    <div id="receipt-licenses-wrap" hidden style="padding: 12px 14px; border-radius: 12px; border: 1px solid var(--sp-border-glass); background: rgba(8, 20, 8, 0.28); display: grid; gap: 6px;"></div>
                    <div id="receipt-note-wrap" hidden class="sp-helper" style="padding: 10px 14px; border-radius: 10px; border: 1px solid var(--sp-border-glass);"></div>

                    <div style="display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;">
                        <button type="button" id="receipt-print-btn" class="sp-btn sp-btn-sm">
                            <?= sp_icon('file-text', '', 15) ?>
                            <span>Print Receipt</span>
                        </button>
                        <button type="button" id="receipt-close-btn" class="sp-btn sp-btn-primary sp-btn-sm">Close</button>
                    </div>
                </div>
            </dialog>

            <script>
            (() => {
                const orders = <?= json_encode(array_values($userOrders), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
                const fallbackCustomer = <?= json_encode([
                    'name'  => (string)($user['display_name'] ?? ''),
                    'email' => (string)($user['email'] ?? ''),
                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;

                const dialog = document.getElementById('sp-order-receipt-dialog');
                if (!dialog || !Array.isArray(orders)) return;

                const titleEl = document.getElementById('receipt-dialog-title');
                const statusEl = document.getElementById('receipt-status-badge');
                const dateEl = document.getElementById('receipt-date');
                const itemsBody = document.getElementById('receipt-items-tbody');
                const totalsBox = document.getElementById('receipt-totals-box');
                const payMethodEl = document.getElementById('receipt-payment-method');
                const txnWrap = document.getElementById('receipt-txn-wrap');
                const paidDateEl = document.getElementById('receipt-paid-date');
                const custNameEl = document.getElementById('receipt-customer-name');
                const custEmailEl = document.getElementById('receipt-customer-email');
                const custExtraEl = document.getElementById('receipt-customer-extra');
                const licWrap = document.getElementById('receipt-licenses-wrap');
                const noteWrap = document.getElementById('receipt-note-wrap');
                const closeX = document.getElementById('receipt-close-x');
                const closeBtn = document.getElementById('receipt-close-btn');
                const printBtn = document.getElementById('receipt-print-btn');
                let lastTrigger = null;

                function makeTextEl(tag, text, styles) {
                    const el = document.createElement(tag);
                    el.textContent = text;
                    if (styles) el.setAttribute('style', styles);
                    return el;
                }

                function openOrderReceipt(idx, triggerEl) {
                    const ord = orders[idx];
                    if (!ord) return;
                    lastTrigger = triggerEl || null;

                    const sym = ord.currency_sym || '';
                    const cur = ord.currency ? (' ' + ord.currency) : '';
                    titleEl.textContent = `Order #${ord.order_number || ord.order_id || ''}`;
                    dateEl.textContent = ord.date ? `Placed on ${ord.date}` : '';

                    const isOk = ord.status === 'completed' || ord.status === 'processing';
                    statusEl.textContent = ord.status_label || ord.status || 'Recorded';
                    statusEl.className = 'sp-badge ' + (isOk ? 'sp-badge-success' : 'sp-state-warning');

                    itemsBody.replaceChildren();
                    const lineItems = Array.isArray(ord.line_items) && ord.line_items.length
                        ? ord.line_items
                        : [{ name: ord.items || 'TeenyPix Subscription', qty: 1, total: ord.total || '0.00' }];
                    lineItems.forEach((it) => {
                        const tr = document.createElement('tr');
                        tr.appendChild(makeTextEl('td', String(it.name || 'Item'), 'font-weight: 500; color: var(--sp-text);'));
                        tr.appendChild(makeTextEl('td', String(it.qty || 1), 'text-align: right; font-variant-numeric: tabular-nums;'));
                        tr.appendChild(makeTextEl('td', `${sym}${it.total ?? ord.total ?? '0.00'}`, 'text-align: right; font-weight: 600; font-variant-numeric: tabular-nums;'));
                        itemsBody.appendChild(tr);
                    });

                    totalsBox.replaceChildren();
                    const addSummaryRow = (label, value, bold) => {
                        const row = document.createElement('div');
                        row.setAttribute('style', 'display: flex; justify-content: space-between; align-items: center; gap: 12px;' + (bold ? ' font-weight: 700; font-size: 15px; color: var(--sp-text); padding-top: 6px; border-top: 1px solid rgba(180,210,160,0.14);' : ' font-size: 13px; color: var(--sp-text-secondary);'));
                        row.appendChild(makeTextEl('span', label));
                        row.appendChild(makeTextEl('span', value, 'font-variant-numeric: tabular-nums;'));
                        totalsBox.appendChild(row);
                    };
                    if (ord.subtotal !== undefined && ord.subtotal !== '') {
                        addSummaryRow('Subtotal', `${sym}${ord.subtotal}`, false);
                    }
                    if (Number(ord.discount_total || 0) > 0) {
                        addSummaryRow('Discount', `-${sym}${ord.discount_total}`, false);
                    }
                    if (Number(ord.tax_total || 0) > 0) {
                        addSummaryRow('Tax', `${sym}${ord.tax_total}`, false);
                    }
                    addSummaryRow('Total Paid', `${sym}${ord.total || '0.00'}${cur}`, true);

                    payMethodEl.textContent = ord.payment_method || 'Online Payment';
                    txnWrap.replaceChildren();
                    if (ord.transaction_id) {
                        txnWrap.appendChild(makeTextEl('code', String(ord.transaction_id), 'font-size: 11px; overflow-wrap: anywhere;'));
                        const copyBtn = document.createElement('button');
                        copyBtn.type = 'button';
                        copyBtn.className = 'sp-btn sp-btn-ghost sp-btn-sm';
                        copyBtn.style.padding = '2px 8px';
                        copyBtn.style.minHeight = '24px';
                        copyBtn.style.fontSize = '11px';
                        copyBtn.textContent = 'Copy TXN';
                        copyBtn.setAttribute('data-copy', String(ord.transaction_id));
                        copyBtn.addEventListener('click', () => {
                            copyBtn.textContent = 'Copied!';
                            setTimeout(() => { copyBtn.textContent = 'Copy TXN'; }, 1600);
                        });
                        txnWrap.appendChild(copyBtn);
                    } else {
                        txnWrap.appendChild(makeTextEl('span', 'No gateway transaction ID recorded', 'font-size: 12px; color: var(--sp-text-muted);'));
                    }
                    paidDateEl.textContent = ord.date_paid ? `Paid at ${ord.date_paid}` : '';

                    const billing = ord.billing || {};
                    custNameEl.textContent = billing.name || fallbackCustomer.name || 'Customer';
                    custEmailEl.textContent = billing.email || fallbackCustomer.email || '';
                    const extras = [];
                    if (billing.phone) extras.push(billing.phone);
                    if (billing.address) extras.push(billing.address);
                    custExtraEl.textContent = extras.join(' • ');

                    const lKeys = Array.isArray(ord.license_keys) ? ord.license_keys : [];
                    licWrap.replaceChildren();
                    if (lKeys.length) {
                        licWrap.hidden = false;
                        licWrap.appendChild(makeTextEl('span', 'Issued License Key(s)', 'font-size: 12px; color: var(--sp-text-secondary);'));
                        lKeys.forEach((k) => {
                            licWrap.appendChild(makeTextEl('code', String(k), 'font-size: 12px;'));
                        });
                    } else {
                        licWrap.hidden = true;
                    }

                    if (ord.customer_note) {
                        noteWrap.hidden = false;
                        noteWrap.textContent = `Order note: ${ord.customer_note}`;
                    } else {
                        noteWrap.hidden = true;
                        noteWrap.textContent = '';
                    }

                    if (typeof dialog.showModal === 'function') {
                        dialog.showModal();
                    } else {
                        dialog.setAttribute('open', 'open');
                    }
                }

                function closeOrderReceipt() {
                    if (typeof dialog.close === 'function' && dialog.open) {
                        dialog.close();
                    } else {
                        dialog.removeAttribute('open');
                    }
                    if (lastTrigger && typeof lastTrigger.focus === 'function') {
                        lastTrigger.focus();
                    }
                }

                document.querySelectorAll('.js-view-order').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const idx = Number(btn.getAttribute('data-order-index'));
                        openOrderReceipt(idx, btn);
                    });
                });

                closeX?.addEventListener('click', closeOrderReceipt);
                closeBtn?.addEventListener('click', closeOrderReceipt);
                printBtn?.addEventListener('click', () => window.print());
                dialog.addEventListener('click', (e) => {
                    if (e.target === dialog) closeOrderReceipt();
                });

                const urlOrder = new URLSearchParams(window.location.search).get('view_order');
                if (urlOrder) {
                    const matchIdx = orders.findIndex((o) => String(o.order_number) === urlOrder || String(o.order_id) === urlOrder);
                    if (matchIdx >= 0) openOrderReceipt(matchIdx, null);
                }
            })();
            </script>
        <?php endif; ?>
    </section>

    <!-- Newly Generated Key Alert -->
    <?php if ($createdKey): ?>
        <section class="sp-glass" style="border-color: rgba(168, 197, 139, 0.45);" aria-live="polite">
            <div class="sp-card-header" style="margin-bottom: 12px;">
                <h3 class="sp-card-title sp-state-success">
                    <?= sp_icon('check-circle-2', 'sp-state-success', 20) ?>
                    <span>New TeenyPix API key generated</span>
                </h3>
                <span class="sp-badge sp-badge-success">Save Secret Now</span>
            </div>
            <div class="sp-grid-2">
                <div class="sp-field">
                    <span class="sp-label">Source Key (Public)</span>
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <input type="text" readonly class="sp-input" value="<?= htmlspecialchars($createdKey['source_key'], ENT_QUOTES, 'UTF-8') ?>">
                        <button type="button" class="sp-btn sp-btn-sm" data-copy="<?= htmlspecialchars($createdKey['source_key'], ENT_QUOTES, 'UTF-8') ?>"><?= sp_icon('copy', '', 15) ?><span>Copy</span></button>
                    </div>
                </div>
                <div class="sp-field">
                    <span class="sp-label">Secret Key (Private)</span>
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <input type="text" readonly class="sp-input" value="<?= htmlspecialchars($createdKey['secret_key'], ENT_QUOTES, 'UTF-8') ?>">
                        <button type="button" class="sp-btn sp-btn-primary sp-btn-sm" data-copy="<?= htmlspecialchars($createdKey['secret_key'], ENT_QUOTES, 'UTF-8') ?>"><?= sp_icon('copy', '', 15) ?><span>Copy</span></button>
                    </div>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <!-- Scoped User API Key Generation & List -->
    <section class="sp-dashboard-grid" aria-label="My API keys">
        <div class="sp-glass">
            <div class="sp-card-header">
                <h3 class="sp-card-title">
                    <?= sp_icon('plus', '', 18) ?>
                    <span>Generate API Key</span>
                </h3>
            </div>
            <form method="POST" action="api-dashboard.php" class="sp-form-stack">
                <input type="hidden" name="action" value="generate">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="sp-field">
                    <label class="sp-label" for="app_name">Application Name</label>
                    <input type="text" id="app_name" name="app_name" required placeholder="e.g. My App or Storefront" class="sp-input">
                </div>
                <div class="sp-field">
                    <label class="sp-label" for="linked_license_key">Link License Plan</label>
                    <select id="linked_license_key" name="linked_license_key" class="sp-select">
                        <option value="">Free Account Tier (<?= ScalePixelLicenseGuard::FREE_USER_MONTHLY_LIMIT ?> / mo)</option>
                        <?php foreach ($userLicenses as $ul): if (($ul['status'] ?? '') !== 'active') continue; ?>
                            <option value="<?= htmlspecialchars((string)$ul['license_key'], ENT_QUOTES, 'UTF-8') ?>" selected>
                                <?= htmlspecialchars((string)$ul['plan_label'] . ' (' . ScalePixelLicenseGuard::maskKey((string)$ul['license_key']) . ')', ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="plan" value="<?= htmlspecialchars((string)$liveQuota['tier'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <button type="submit" class="sp-btn sp-btn-primary" style="width: 100%;">
                    <?= sp_icon('key', '', 16) ?>
                    <span>Generate My API Key</span>
                </button>
            </form>
        </div>

        <div class="sp-glass">
            <div class="sp-card-header">
                <h3 class="sp-card-title">
                    <?= sp_icon('key', '', 18) ?>
                    <span>My API Keys (<?= count($allKeys) ?>)</span>
                </h3>
            </div>
            <?php if (empty($allKeys)): ?>
                <div class="sp-empty">
                    <?= sp_icon('key', '', 28) ?>
                    <p style="font-weight: 500; color: var(--sp-text); margin-bottom: 4px;">No personal API keys yet</p>
                    <p class="sp-helper">Create an API key on the left scoped strictly to your account.</p>
                </div>
            <?php else: ?>
                <div class="sp-table-wrap">
                    <table class="sp-table">
                        <thead>
                            <tr>
                                <th>APPLICATION</th>
                                <th>SOURCE KEY</th>
                                <th>PLAN</th>
                                <th>CALLS</th>
                                <th>STATUS</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allKeys as $pk => $info): ?>
                                <tr>
                                    <td style="font-weight: 600; color: var(--sp-text);"><?= htmlspecialchars($info['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <code><?= htmlspecialchars(substr($pk, 0, 18), ENT_QUOTES, 'UTF-8') ?>...</code>
                                            <button type="button" class="sp-btn sp-btn-ghost sp-btn-sm" data-copy="<?= htmlspecialchars($pk, ENT_QUOTES, 'UTF-8') ?>" aria-label="Copy source key"><?= sp_icon('copy', '', 14) ?></button>
                                        </div>
                                    </td>
                                    <td><?= htmlspecialchars($info['plan'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="sp-state-success" style="font-weight: 600;"><?= intval($info['total_calls']) ?> calls</td>
                                    <td><span class="sp-badge <?= !empty($info['active']) ? 'sp-badge-success' : '' ?>"><?= !empty($info['active']) ? 'ACTIVE' : 'INACTIVE' ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
