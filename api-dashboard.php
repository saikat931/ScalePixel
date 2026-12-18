<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}

require_once __DIR__ . '/includes/icons.php';
require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/LicenseGuard.php';

$licenseSuccessMsg = null;
$licenseErrorMsg = null;
$prefillLicenseKey = trim((string)($_GET['ssr_license_key'] ?? ''));

$createdKey = null;
$errorMsg = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = $_POST['csrf_token'] ?? '';
    $action = (string)($_POST['action'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $submittedCsrf)) {
        if ($action === 'generate') {
            $errorMsg = 'Security validation failed: Invalid or expired CSRF token.';
        } else {
            $licenseErrorMsg = 'Security validation failed: Invalid or expired CSRF token.';
        }
    } elseif ($action === 'generate') {
        $appName = trim($_POST['app_name'] ?? 'ScalePixel App');
        $plan = trim($_POST['plan'] ?? 'Developer Starter (₹9 / month)');
        $createdKey = ScalePixelAuth::generateKeyPair($appName, $plan);
    } elseif ($action === 'activate_license') {
        $licKey = trim((string)($_POST['license_key'] ?? ''));
        $res = ScalePixelLicenseGuard::activateOrVerifyKey($licKey, 'activate');
        if ($res['ok']) {
            $licenseSuccessMsg = 'License activated and Ed25519 signature verified for ' . ($res['plan']['label'] ?? 'ScalePixel') . '.';
        } else {
            $licenseErrorMsg = $res['error'] ?? 'License activation failed.';
            $prefillLicenseKey = $licKey;
        }
    } elseif ($action === 'verify_license') {
        $stored = ScalePixelLicenseGuard::getActiveLicense();
        if (!empty($stored['license_key'])) {
            $res = ScalePixelLicenseGuard::activateOrVerifyKey((string)$stored['license_key'], 'verify');
            if ($res['ok']) {
                $licenseSuccessMsg = 'License re-verified with License Server (' . ($res['plan']['label'] ?? 'Active') . ').';
            } else {
                $licenseErrorMsg = $res['error'] ?? 'License verification failed.';
            }
        } else {
            $licenseErrorMsg = 'No license key is currently stored to verify.';
        }
    } elseif ($action === 'deactivate_license') {
        ScalePixelLicenseGuard::deactivateCurrentSite();
        $licenseSuccessMsg = 'Site deactivated from License Server and local license slot released.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Immediate 10s-debounced sync on dashboard visit so remote revocations/releases show right away.
    ScalePixelLicenseGuard::maybeSyncRemoteStatus(10);
}

$licenseStatus = ScalePixelLicenseGuard::getStatus();
$licenseServerUrl = ScalePixelLicenseGuard::getLicenseServerUrl();
$licensePortalUrl = $licenseServerUrl . '/license-portal/';
$normalizedSiteUrl = ScalePixelLicenseGuard::getNormalizedSiteUrl();

$allKeys = ScalePixelAuth::getKeys();
$selectedPlan = $_GET['plan'] ?? 'pro_49';

$totalCalls = 0;
$totalBytesSaved = 0;
foreach ($allKeys as $info) {
    $totalCalls += (int)($info['total_calls'] ?? 0);
    $totalBytesSaved += (int)($info['bytes_saved'] ?? 0);
}
$totalMbSaved = round($totalBytesSaved / (1024 * 1024), 2);

$pageTitle = 'ScalePixel - API Keys & Developer Dashboard';
$activeNav = 'keys';
$pageEyebrow = 'Developer Infrastructure';
$pageHeading = 'API keys & access tokens';
$pageSubtitle = 'Manage your SSR License Server subscription alongside Source Key and Secret Key pairs.';
$headerActionsHtml =
    '<a href="license-checkout.php?plan=' . urlencode($selectedPlan) . '" class="sp-btn sp-btn-primary">' . sp_icon('shield-check', '', 16) . '<span>Subscribe via License Server</span></a>' .
    '<a href="docs.php" class="sp-btn">' . sp_icon('book-open', '', 16) . '<span>View API Docs</span></a>';

require_once __DIR__ . '/includes/header.php';
?>

<!-- Real Usage Summary -->
<section class="sp-metrics" aria-label="API usage summary">
    <div class="sp-metric">
        <span class="sp-metric-label"><?= sp_icon('key', '', 14) ?> Active Keys</span>
        <span class="sp-metric-value"><?= count($allKeys) ?></span>
    </div>
    <div class="sp-metric">
        <span class="sp-metric-label"><?= sp_icon('zap', '', 14) ?> Total API Calls</span>
        <span class="sp-metric-value"><?= number_format($totalCalls) ?></span>
    </div>
    <div class="sp-metric">
        <span class="sp-metric-label"><?= sp_icon('hard-drive', '', 14) ?> Bandwidth Saved</span>
        <span class="sp-metric-value"><?= number_format($totalMbSaved, 2) ?> MB</span>
    </div>
</section>

<!-- SSR License Server Subscription Management -->
<section class="sp-glass" aria-labelledby="ssr-license-heading">
    <div class="sp-card-header" style="justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <h3 class="sp-card-title" id="ssr-license-heading">
            <?= sp_icon('shield-check', '', 18) ?>
            <span>SSR License Server Subscription</span>
        </h3>
        <?php if (!empty($licenseStatus['valid'])): ?>
            <span class="sp-badge sp-badge-success">Ed25519 Verified</span>
        <?php elseif (($licenseStatus['state'] ?? '') === 'revoked' || ($licenseStatus['state'] ?? '') === 'expired' || ($licenseStatus['state'] ?? '') === 'tampered'): ?>
            <span class="sp-badge sp-state-error" style="border-color: currentColor;"><?= htmlspecialchars(strtoupper((string)$licenseStatus['state']), ENT_QUOTES, 'UTF-8') ?></span>
        <?php else: ?>
            <span class="sp-badge">Not Activated</span>
        <?php endif; ?>
    </div>

    <?php if ($licenseErrorMsg): ?>
        <div class="sp-alert sp-state-error" role="alert" style="margin-bottom: 14px;">
            <?= sp_icon('alert-circle', '', 18) ?>
            <span><?= htmlspecialchars($licenseErrorMsg, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    <?php endif; ?>

    <?php if ($licenseSuccessMsg): ?>
        <div class="sp-alert sp-state-success" role="status" style="margin-bottom: 14px;">
            <?= sp_icon('check-circle-2', '', 18) ?>
            <span><?= htmlspecialchars($licenseSuccessMsg, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    <?php endif; ?>

    <?php if (!empty($licenseStatus['valid'])): ?>
        <?php
        $lp = $licenseStatus['payload'];
        $lPlan = $licenseStatus['plan'];
        $lKey = (string)($licenseStatus['license_key'] ?? '');
        $lUsed = ScalePixelLicenseGuard::getMonthlyUsage($lKey);
        $lQuota = (int)($lPlan['monthly_quota'] ?? 0);
        ?>
        <div class="sp-grid-2" style="gap: 16px; align-items: end;">
            <div style="display: grid; gap: 6px;">
                <p style="font-weight: 600; color: var(--sp-text);">
                    <?= htmlspecialchars((string)$lPlan['label'], ENT_QUOTES, 'UTF-8') ?>
                </p>
                <p class="sp-helper">
                    Key: <code><?= htmlspecialchars(ScalePixelLicenseGuard::maskKey($lKey), ENT_QUOTES, 'UTF-8') ?></code> &bull;
                    Site: <code><?= htmlspecialchars($normalizedSiteUrl, ENT_QUOTES, 'UTF-8') ?></code> &bull;
                    Max Upload: <strong><?= (int)$lPlan['max_file_mb'] ?> MB</strong> &bull;
                    Usage: <strong><?= number_format($lUsed) ?></strong><?= $lQuota > 0 ? ' / ' . number_format($lQuota) : ' (Unlimited)' ?> &bull;
                    Expires: <strong><?= htmlspecialchars((string)($lp['expires_at'] ?? 'Active'), ENT_QUOTES, 'UTF-8') ?></strong>
                </p>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; justify-content: flex-end;">
                <form method="POST" action="api-dashboard.php" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="verify_license">
                    <button type="submit" class="sp-btn sp-btn-sm">
                        <?= sp_icon('refresh-cw', '', 15) ?>
                        <span>Re-Verify Now</span>
                    </button>
                </form>
                <form method="POST" action="api-dashboard.php" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="deactivate_license">
                    <button type="submit" class="sp-btn sp-btn-sm">
                        <span>Deactivate Site</span>
                    </button>
                </form>
                <a href="<?= htmlspecialchars($licensePortalUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="sp-btn sp-btn-ghost sp-btn-sm">
                    <span>License Portal</span>
                </a>
            </div>
        </div>
    <?php else: ?>
        <?php if (!empty($licenseStatus['license_key']) && ($licenseStatus['state'] ?? '') !== 'inactive'): ?>
            <div class="sp-alert sp-state-warning" role="status" style="margin-bottom: 14px;">
                <span><?= htmlspecialchars((string)$licenseStatus['message'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        <?php endif; ?>
        <form method="POST" action="api-dashboard.php" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="activate_license">
            <div class="sp-field" style="flex: 1 1 240px;">
                <label class="sp-label" for="license_key">
                    SSR License Key (Site: <code><?= htmlspecialchars($normalizedSiteUrl, ENT_QUOTES, 'UTF-8') ?></code>)
                </label>
                <input
                    type="text"
                    id="license_key"
                    name="license_key"
                    class="sp-input"
                    required
                    placeholder="SSR-XXXX-XXXX-XXXX-XXXX"
                    value="<?= htmlspecialchars($prefillLicenseKey ?: (string)($licenseStatus['license_key'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                >
            </div>
            <button type="submit" class="sp-btn sp-btn-primary">
                <?= sp_icon('shield-check', '', 16) ?>
                <span>Activate License</span>
            </button>
            <a href="license-checkout.php?plan=pro_49" class="sp-btn">
                <span>Choose Plan</span>
            </a>
        </form>
    <?php endif; ?>
</section>

<!-- Alert for newly generated key -->
<?php if ($createdKey): ?>
    <section class="sp-glass" style="border-color: rgba(168, 197, 139, 0.45);" aria-live="polite">
        <div class="sp-card-header" style="margin-bottom: 12px;">
            <h3 class="sp-card-title sp-state-success">
                <?= sp_icon('check-circle-2', 'sp-state-success', 20) ?>
                <span>New ScalePixel API key generated</span>
            </h3>
            <span class="sp-badge sp-badge-success">Save Secret Now</span>
        </div>
        <p style="color: var(--sp-text-secondary); margin-bottom: 14px;">
            Store your Secret Key in environment variables. It acts as your application credential.
        </p>

        <div class="sp-grid-2">
            <div class="sp-field">
                <span class="sp-label">Source Key (Public)</span>
                <div style="display: flex; gap: 8px; align-items: center;">
                    <input type="text" readonly class="sp-input" value="<?= htmlspecialchars($createdKey['source_key'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Generated Source Key">
                    <button type="button" class="sp-btn sp-btn-sm" data-copy="<?= htmlspecialchars($createdKey['source_key'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Copy Source Key">
                        <?= sp_icon('copy', '', 15) ?>
                        <span>Copy</span>
                    </button>
                </div>
            </div>

            <div class="sp-field">
                <span class="sp-label">Secret Key (Private)</span>
                <div style="display: flex; gap: 8px; align-items: center;">
                    <input type="text" readonly class="sp-input" value="<?= htmlspecialchars($createdKey['secret_key'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Generated Secret Key">
                    <button type="button" class="sp-btn sp-btn-primary sp-btn-sm" data-copy="<?= htmlspecialchars($createdKey['secret_key'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Copy Secret Key">
                        <?= sp_icon('copy', '', 15) ?>
                        <span>Copy</span>
                    </button>
                </div>
            </div>
        </div>
    </section>
<?php endif; ?>

<!-- Key Generation & Active Keys Grid -->
<section class="sp-dashboard-grid" aria-label="Key generation and active credentials">
    <div class="sp-glass">
        <div class="sp-card-header">
            <h3 class="sp-card-title">
                <?= sp_icon('plus', '', 18) ?>
                <span>Generate API Key</span>
            </h3>
        </div>

        <?php if ($errorMsg): ?>
            <div class="sp-alert sp-state-error" role="alert" style="margin-bottom: 16px;">
                <?= sp_icon('alert-circle', '', 18) ?>
                <span><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="api-dashboard.php" class="sp-form-stack">
            <input type="hidden" name="action" value="generate">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

            <div class="sp-field">
                <label class="sp-label" for="app_name">Application Name</label>
                <input
                    type="text"
                    id="app_name"
                    name="app_name"
                    required
                    placeholder="e.g. My Mobile App or Web Store"
                    class="sp-input"
                >
            </div>

            <div class="sp-field">
                <label class="sp-label" for="plan">Developer Plan</label>
                <select id="plan" name="plan" class="sp-select">
                    <option value="Developer Starter (₹9 / month)" <?= $selectedPlan === 'starter_9' ? 'selected' : '' ?>>Developer Starter — &#8377;9 / month (10,000 requests)</option>
                    <option value="Pro Enterprise (₹49 / month)" <?= ($selectedPlan === 'pro_49' || empty($selectedPlan)) ? 'selected' : '' ?>>Pro Enterprise — &#8377;49 / month (100,000 requests)</option>
                    <option value="ScalePixel Dedicated (₹199 / month)" <?= $selectedPlan === 'dedicated' ? 'selected' : '' ?>>ScalePixel Dedicated Cloud — &#8377;199 / month (Unlimited)</option>
                </select>
            </div>

            <button type="submit" class="sp-btn sp-btn-primary" style="width: 100%;">
                <?= sp_icon('key', '', 16) ?>
                <span>Generate Key Pair</span>
            </button>
        </form>
    </div>

    <div class="sp-glass">
        <div class="sp-card-header">
            <h3 class="sp-card-title">
                <?= sp_icon('shield-check', '', 18) ?>
                <span>Active ScalePixel API Keys (<?= count($allKeys) ?>)</span>
            </h3>
        </div>

        <?php if (empty($allKeys)): ?>
            <div class="sp-empty">
                <?= sp_icon('key', '', 28) ?>
                <p style="font-weight: 500; color: var(--sp-text); margin-bottom: 4px;">No API keys created yet</p>
                <p class="sp-helper">Generate a Source Key and Secret Key pair on the left to authenticate REST API requests.</p>
            </div>
        <?php else: ?>
            <div class="sp-table-wrap">
                <table class="sp-table">
                    <thead>
                        <tr>
                            <th>APPLICATION</th>
                            <th>SOURCE KEY</th>
                            <th>PLAN</th>
                            <th>USAGE</th>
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
                                        <button
                                            type="button"
                                            class="sp-btn sp-btn-ghost sp-btn-sm"
                                            data-copy="<?= htmlspecialchars($pk, ENT_QUOTES, 'UTF-8') ?>"
                                            aria-label="Copy source key for <?= htmlspecialchars($info['name'], ENT_QUOTES, 'UTF-8') ?>"
                                            title="Copy full Source Key"
                                        >
                                            <?= sp_icon('copy', '', 14) ?>
                                        </button>
                                    </div>
                                </td>
                                <td><?= htmlspecialchars($info['plan'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="sp-state-success" style="font-weight: 600; font-variant-numeric: tabular-nums;"><?= intval($info['total_calls']) ?> calls</td>
                                <td>
                                    <?php if (!empty($info['active'])): ?>
                                        <span class="sp-badge sp-badge-success">ACTIVE</span>
                                    <?php else: ?>
                                        <span class="sp-badge">INACTIVE</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
