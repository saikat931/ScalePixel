<?php
http_response_code(404);

require_once __DIR__ . '/includes/icons.php';
require_once __DIR__ . '/includes/seo.php';

$pageTitle = '404 – Page Not Found | TeenyPix';
$pageDescription = 'The requested page could not be found on TeenyPix. Return to our free online image compressor, format converter, or REST API documentation.';
$pageKeywords = '';
$pageRobots = 'noindex, nofollow';
$pageBaseHref = rtrim(sp_seo_base_url(), '/') . '/';
$activeNav = '';
$pageEyebrow = 'HTTP 404 • Page Not Found';
$pageHeading = 'We couldn\'t find that page';
$pageSubtitle = 'The URL you requested does not exist, was moved, or pointed to a temporary compressed image that expired after 60 minutes.';
$headerActionsHtml =
    '<a href="index.php" class="sp-btn sp-btn-primary">' . sp_icon('sliders-horizontal', '', 16) . '<span>Open Image Studio</span></a>' .
    '<a href="docs.php" class="sp-btn">' . sp_icon('book-open', '', 16) . '<span>API Docs</span></a>';

require_once __DIR__ . '/includes/header.php';
?>

<section class="sp-glass" aria-labelledby="not-found-heading" style="display: grid; gap: 18px;">
    <div class="sp-card-header" style="margin-bottom: 0;">
        <h2 class="sp-card-title" id="not-found-heading" style="font-size: 20px;">
            <?= sp_icon('alert-triangle', '', 20) ?>
            <span>404 &mdash; Resource Not Found</span>
        </h2>
        <span class="sp-badge">Status 404</span>
    </div>

    <p style="color: var(--sp-text-secondary); line-height: 1.7;">
        If you clicked a download link for a compressed or converted image, note that TeenyPix operates with <strong>zero persistent storage</strong> and automatically purges temporary files within 60 minutes.
    </p>

    <div class="sp-grid-3">
        <article class="sp-glass" style="display: grid; gap: 10px; align-content: space-between;">
            <div style="display: grid; gap: 6px;">
                <h3 style="font-size: 16px; display: flex; align-items: center; gap: 8px;">
                    <?= sp_icon('sliders-horizontal', '', 16) ?>
                    <span>Image Studio</span>
                </h3>
                <p class="sp-helper">Compress and convert JPG, PNG, WebP, AVIF, GIF, BMP, or ICO images online for free.</p>
            </div>
            <a href="index.php" class="sp-btn sp-btn-primary sp-btn-sm">Go to Compressor</a>
        </article>

        <article class="sp-glass" style="display: grid; gap: 10px; align-content: space-between;">
            <div style="display: grid; gap: 6px;">
                <h3 style="font-size: 16px; display: flex; align-items: center; gap: 8px;">
                    <?= sp_icon('book-open', '', 16) ?>
                    <span>REST API Docs</span>
                </h3>
                <p class="sp-helper">Explore dual-key authentication, `/compress` and `/convert` endpoints, and SDKs.</p>
            </div>
            <a href="docs.php" class="sp-btn sp-btn-sm">Read API Reference</a>
        </article>

        <article class="sp-glass" style="display: grid; gap: 10px; align-content: space-between;">
            <div style="display: grid; gap: 6px;">
                <h3 style="font-size: 16px; display: flex; align-items: center; gap: 8px;">
                    <?= sp_icon('mail', '', 16) ?>
                    <span>Developer Support</span>
                </h3>
                <p class="sp-helper">Need help with API keys, custom quotas, or reporting a broken link? Reach our team.</p>
            </div>
            <a href="contact.php" class="sp-btn sp-btn-sm">Contact Support</a>
        </article>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
