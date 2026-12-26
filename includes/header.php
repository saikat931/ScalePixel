<?php
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/UserSession.php';
require_once __DIR__ . '/seo.php';

$spAccount = ScalePixelUserSession::getAccount();
$spUser = $spAccount['user'] ?? null;
$spLiveQuota = ScalePixelLicenseGuard::getLiveUsageSnapshot($spAccount);
$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');

if (!isset($pageTitle)) {
    $pageTitle = 'TeenyPix – Free Online Image Compressor & WebP/AVIF Converter';
}
if (!isset($pageDescription)) {
    $pageDescription = 'Compress JPG, PNG, WebP, and AVIF images online for free without losing quality. Batch convert formats, crop 1:1 avatars, or automate via REST API.';
}
if (!isset($pageKeywords)) {
    $pageKeywords = 'online image compressor, image converter, compress jpg, compress png, webp converter, avif converter, reduce image size, image compression api';
}
if (!isset($pageRobots)) {
    $pageRobots = 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';
}
if (!isset($pageSchemas) || !is_array($pageSchemas)) {
    $pageSchemas = [];
}
if (!isset($activeNav)) {
    $activeNav = 'home';
}
if (!isset($pageHeading)) {
    $pageHeading = 'Free Online Image Compressor & Format Converter';
}
if (!isset($pageSubtitle)) {
    $pageSubtitle = 'Fast, private image optimization.';
}

$navItems = [
    ['id' => 'home', 'href' => 'index.php', 'label' => 'Studio', 'icon' => 'sliders-horizontal'],
    ['id' => 'keys', 'href' => 'api-dashboard.php', 'label' => 'API Keys', 'icon' => 'key'],
    ['id' => 'docs', 'href' => 'docs.php', 'label' => 'Documentation', 'icon' => 'book-open'],
    ['id' => 'about', 'href' => 'about.php', 'label' => 'About', 'icon' => 'info'],
    ['id' => 'contact', 'href' => 'contact.php', 'label' => 'Contact', 'icon' => 'mail'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php if (!empty($pageBaseHref)): ?>
    <base href="<?= htmlspecialchars((string)$pageBaseHref, ENT_QUOTES, 'UTF-8') ?>">
<?php endif; ?>
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
<?php sp_render_seo_head([
    'script'       => $currentScript,
    'title'        => $pageTitle,
    'description'  => $pageDescription,
    'keywords'     => $pageKeywords,
    'robots'       => $pageRobots,
    'og_type'      => $pageOgType ?? 'website',
    'og_image'     => $pageOgImage ?? null,
    'og_image_alt' => $pageOgImageAlt ?? null,
    'canonical'    => $pageCanonical ?? null,
    'schemas'      => $pageSchemas,
]); ?>
    <link rel="icon" type="image/svg+xml" href="assets/img/logo-mark.svg">
    <link rel="preload" href="assets/fonts/poppins-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/poppins-600.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/montserrat.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="assets/css/scalepixel.css">
</head>
<body>
    <a href="#sp-main-content" class="sp-skip-link">Skip to main content</a>

    <div class="sp-app">
        <div class="sp-sidebar-scrim" id="sp-sidebar-scrim" hidden></div>

        <aside class="sp-sidebar" id="sp-sidebar" aria-label="Primary navigation">
            <div class="sp-sidebar-top">
                <div class="sp-sidebar-top-row">
                    <a href="index.php" class="sp-logo" aria-label="TeenyPix home">
                        <span class="sp-logo-badge"><?= sp_brand_mark(40) ?></span>
                        <span class="sp-logo-text">
                            <span class="sp-logo-wordmark">Teeny<span>Pix</span></span>
                            <span class="sp-logo-sub">Image Studio</span>
                        </span>
                    </a>
                    <button
                        type="button"
                        class="sp-btn sp-btn-ghost sp-btn-icon sp-sidebar-close"
                        id="sp-sidebar-close"
                        aria-label="Close navigation menu"
                    >
                        <?= sp_icon('x', '', 20) ?>
                    </button>
                </div>

                <nav aria-label="TeenyPix sections">
                    <ul class="sp-nav">
                        <?php foreach ($navItems as $item): ?>
                            <?php $isActive = ($activeNav === $item['id']); ?>
                            <li>
                                <a
                                    href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
                                    class="sp-nav-link"
                                    title="<?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>"
                                    aria-label="<?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>"
                                    <?= $isActive ? 'aria-current="page"' : '' ?>
                                >
                                    <?= sp_icon($item['icon'], '', 18) ?>
                                    <span class="sp-nav-text"><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            </div>

            <div class="sp-sidebar-footer">
                <div class="sp-glass" style="padding: 12px; border-radius: 12px; display: grid; gap: 8px; margin-bottom: 10px;">
                    <?php if ($spUser): ?>
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px;">
                            <span style="font-size: 12px; font-weight: 600; color: var(--sp-text); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                <?= htmlspecialchars((string)$spUser['display_name'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <span class="sp-badge sp-badge-success" style="font-size: 10px; padding: 2px 7px;">Logged In</span>
                        </div>
                        <span class="sp-helper" style="font-size: 11px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                            <?= htmlspecialchars((string)$spUser['email'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                        <span class="sp-helper" style="font-size: 11px;">
                            <?= htmlspecialchars((string)$spLiveQuota['tier'], ENT_QUOTES, 'UTF-8') ?> &bull;
                            <strong><?= number_format((int)$spLiveQuota['used']) ?></strong><?= (int)$spLiveQuota['limit'] > 0 ? ' / ' . number_format((int)$spLiveQuota['limit']) : ' (Unlimited)' ?>
                        </span>
                        <div style="display: flex; gap: 6px;">
                            <a href="api-dashboard.php" class="sp-btn sp-btn-sm" style="flex: 1; justify-content: center; font-size: 11px; min-height: 30px; padding: 4px 8px;">Account</a>
                            <a href="logout.php?return_to=<?= urlencode($currentScript) ?>" class="sp-btn sp-btn-ghost sp-btn-sm" style="font-size: 11px; min-height: 30px; padding: 4px 8px;">Logout</a>
                        </div>
                    <?php else: ?>
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px;">
                            <span style="font-size: 12px; font-weight: 600; color: var(--sp-text);">Guest Mode</span>
                            <span class="sp-badge" style="font-size: 10px; padding: 2px 7px;"><?= (int)$spLiveQuota['used'] ?>/<?= (int)$spLiveQuota['limit'] ?> today</span>
                        </div>
                        <p class="sp-helper" style="font-size: 11px;">Sign in to unlock your licenses, payment history &amp; API keys.</p>
                        <a href="sso-login.php?return_to=<?= urlencode($currentScript) ?>" class="sp-btn sp-btn-primary sp-btn-sm" style="width: 100%; justify-content: center; min-height: 32px;">
                            <?= sp_icon('user', '', 14) ?>
                            <span>Sign In / Register</span>
                        </a>
                    <?php endif; ?>
                </div>
                <div class="sp-status-pill">
                    <span class="sp-status-dot" aria-hidden="true"></span>
                    <span>Zero-Data Engine Active</span>
                </div>
                <div class="sp-sidebar-legal">
                    <a href="privacy.php" <?= $activeNav === 'privacy' ? 'aria-current="page"' : '' ?>>Privacy</a>
                    <a href="terms.php" <?= $activeNav === 'terms' ? 'aria-current="page"' : '' ?>>Terms</a>
                    <a href="disclaimer.php" <?= $activeNav === 'disclaimer' ? 'aria-current="page"' : '' ?>>Disclaimer</a>
                </div>
            </div>
        </aside>

        <main class="sp-main" id="sp-main-content" tabindex="-1">
            <header class="sp-header">
                <div class="sp-header-lead">
                    <button
                        type="button"
                        class="sp-btn sp-btn-icon sp-mobile-toggle"
                        id="sp-mobile-toggle"
                        aria-label="Open navigation menu"
                        aria-controls="sp-sidebar"
                        aria-expanded="false"
                    >
                        <?= sp_icon('menu', '', 20) ?>
                    </button>
                    <div class="sp-header-copy">
                        <?php if (!empty($pageEyebrow)): ?>
                            <span class="sp-eyebrow"><?= sp_icon('sparkles', '', 13) ?> <?= htmlspecialchars($pageEyebrow, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                        <h1><?= htmlspecialchars($pageHeading, ENT_QUOTES, 'UTF-8') ?></h1>
                        <?php if (!empty($pageSubtitle)): ?>
                            <p><?= htmlspecialchars($pageSubtitle, ENT_QUOTES, 'UTF-8') ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($headerActionsHtml)): ?>
                    <div class="sp-header-actions">
                        <?= $headerActionsHtml ?>
                    </div>
                <?php endif; ?>
            </header>
