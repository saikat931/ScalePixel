<?php
require_once __DIR__ . '/includes/icons.php';
require_once __DIR__ . '/includes/UserSession.php';
require_once __DIR__ . '/includes/seo.php';

$spIdxAccount = ScalePixelUserSession::getAccount();
$spIdxUser = $spIdxAccount['user'] ?? null;
$spSeoBase = sp_seo_base_url();

$pageTitle = 'TeenyPix – Free Online Image Compressor & WebP/AVIF Converter';
$pageDescription = 'Compress JPG, PNG, WebP, and AVIF images online for free without losing quality. Batch resize, 1:1 avatar crop, and sub-80ms REST API with zero storage.';
$pageKeywords = 'online image compressor, image converter online, compress jpg, compress png, png to webp converter, jpg to avif converter, webp to jpg converter, reduce image size, bulk image optimizer, tinypng alternative, image compression api';
$activeNav = 'home';
$pageEyebrow = 'Quantum Media Engine v1.0';
$pageHeading = 'Free Online Image Compressor & Format Converter';
$pageSubtitle = 'Compress JPG, PNG, WebP, and AVIF images up to 85% smaller without losing visual quality. Bulk convert formats, auto-crop 1:1 avatars, or integrate via REST API with zero persistent storage.';

$spFaqItems = [
    [
        'q' => 'How do I compress JPG, PNG, WebP, or AVIF images without losing quality?',
        'a' => 'Drop your images into TeenyPix Studio, choose Auto Smart or Custom quality (80% is recommended for photos), and click upload. TeenyPix uses truecolor resampling and smart quantization to shrink file sizes by up to 85% while keeping sharp visual clarity.',
    ],
    [
        'q' => 'Can I convert PNG or JPG images to WebP and AVIF online in bulk?',
        'a' => 'Yes. Select WebP or AVIF in the target format pills or Format Converter tab and drop multiple images at once. TeenyPix converts PNG, JPG, GIF, BMP, and WebP files in parallel for faster Core Web Vitals and lighter web pages.',
    ],
    [
        'q' => 'Does TeenyPix store my uploaded photos on its servers?',
        'a' => 'No. TeenyPix is a zero-storage, stateless image processing engine. Files are validated against polyglot payloads in memory and any temporary download artifacts are permanently purged within 60 minutes.',
    ],
    [
        'q' => 'What makes TeenyPix a better alternative to TinyPNG or CloudConvert?',
        'a' => 'TeenyPix combines any-to-any conversion across 7 formats (JPG, PNG, WebP, AVIF, GIF, BMP, ICO), native 600x600 1:1 Profile Avatar auto-cropping, a real-time before/after pixel comparison slider, and an affordable dual-key REST API starting at ₹9/month.',
    ],
    [
        'q' => 'How can developers integrate the TeenyPix Image Compression REST API?',
        'a' => 'Generate a Source Key and Secret Key from the API Keys dashboard and send multipart/form-data POST requests to /api/v1/compress.php or /api/v1/convert.php using our drop-in PHP and TypeScript SDKs.',
    ],
];

$pageSchemas = [
    [
        '@type' => 'WebApplication',
        '@id' => $spSeoBase . '/#app',
        'name' => 'TeenyPix Image Compressor & Format Converter',
        'url' => $spSeoBase . '/',
        'applicationCategory' => 'MultimediaApplication',
        'operatingSystem' => 'All',
        'browserRequirements' => 'Requires JavaScript',
        'description' => $pageDescription,
        'featureList' => [
            'Lossy and lossless JPG, PNG, WebP, AVIF compression',
            'Universal any-to-any image format conversion (JPG, PNG, WebP, AVIF, GIF, BMP, ICO)',
            'Automated 600x600 1:1 profile avatar cropping',
            'Interactive before and after image quality comparison slider',
            'Zero persistent storage with 60-minute ephemeral auto-purge',
            'Dual-key REST API and PHP / TypeScript SDKs',
        ],
        'offers' => [
            [
                '@type' => 'Offer',
                'name' => 'Guest & Free Developer Tier',
                'price' => '0',
                'priceCurrency' => 'INR',
                'availability' => 'https://schema.org/InStock',
            ],
            [
                '@type' => 'Offer',
                'name' => 'Developer Starter Monthly',
                'price' => '9',
                'priceCurrency' => 'INR',
                'availability' => 'https://schema.org/InStock',
            ],
            [
                '@type' => 'Offer',
                'name' => 'Pro Enterprise Monthly',
                'price' => '49',
                'priceCurrency' => 'INR',
                'availability' => 'https://schema.org/InStock',
            ],
        ],
    ],
    [
        '@type' => 'FAQPage',
        '@id' => $spSeoBase . '/#faq',
        'mainEntity' => array_map(static fn(array $item): array => [
            '@type' => 'Question',
            'name' => $item['q'],
            'acceptedAnswer' => [
                '@type' => 'Answer',
                'text' => $item['a'],
            ],
        ], $spFaqItems),
    ],
];
$headerActionsHtml =
    '<a href="docs.php" class="sp-btn">' . sp_icon('book-open', '', 16) . '<span>API Docs</span></a>' .
    ($spIdxUser
        ? '<a href="api-dashboard.php" class="sp-btn sp-btn-primary">' . sp_icon('shield-check', '', 16) . '<span>My Plan &amp; Payments</span></a>'
        : '<a href="sso-login.php?return_to=index.php" class="sp-btn sp-btn-primary">' . sp_icon('user', '', 16) . '<span>Sign In</span></a>');

require_once __DIR__ . '/includes/header.php';
?>

<!-- Mode Tabs -->
<div class="sp-tabs" role="tablist" aria-label="Optimization modes">
    <button type="button" class="sp-tab" role="tab" aria-selected="true" tabindex="0" data-mode="auto">
        <?= sp_icon('zap', '', 16) ?>
        <span>Auto Smart</span>
    </button>
    <button type="button" class="sp-tab" role="tab" aria-selected="false" tabindex="-1" data-mode="avatar">
        <?= sp_icon('user', '', 16) ?>
        <span>Profile Avatar</span>
    </button>
    <button type="button" class="sp-tab" role="tab" aria-selected="false" tabindex="-1" data-mode="showcase">
        <?= sp_icon('image', '', 16) ?>
        <span>Web Showcase</span>
    </button>
    <button type="button" class="sp-tab" role="tab" aria-selected="false" tabindex="-1" data-mode="convert">
        <?= sp_icon('refresh-cw', '', 16) ?>
        <span>Format Converter</span>
    </button>
    <button type="button" class="sp-tab" role="tab" aria-selected="false" tabindex="-1" data-mode="custom">
        <?= sp_icon('settings', '', 16) ?>
        <span>Custom</span>
    </button>
</div>

<!-- Live Plan Usage Bar -->
<?php
$qUsed = (int)($spLiveQuota['used'] ?? 0);
$qLimit = (int)($spLiveQuota['limit'] ?? 0);
$qRem = $spLiveQuota['remaining'] ?? null;
$qPct = (float)($spLiveQuota['percent'] ?? 0);
$qMaxMb = (int)($spLiveQuota['max_file_mb'] ?? 5);
$qReset = strtolower((string)($spLiveQuota['resets'] ?? 'Monthly'));
?>
<section class="sp-glass" id="live-quota-bar" style="padding: 14px 18px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px;" aria-live="polite">
    <div style="display: grid; gap: 6px; min-width: 220px; flex: 1 1 280px;">
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <span class="sp-badge <?= !empty($spUser) ? 'sp-badge-accent' : '' ?>" id="quota-tier-label"><?= htmlspecialchars((string)$spLiveQuota['tier'], ENT_QUOTES, 'UTF-8') ?></span>
            <span class="sp-helper" id="quota-max-mb">Max <?= $qMaxMb ?> MB / file</span>
            <span class="sp-helper" id="quota-usage-text">
                <?php if ($qLimit > 0): ?>
                    <strong><?= number_format($qUsed) ?></strong> / <?= number_format($qLimit) ?> used (<?= number_format((int)$qRem) ?> left <?= htmlspecialchars($qReset, ENT_QUOTES, 'UTF-8') ?>)
                <?php else: ?>
                    <strong><?= number_format($qUsed) ?></strong> used (Unlimited)
                <?php endif; ?>
            </span>
        </div>
        <?php if ($qLimit > 0): ?>
            <progress id="quota-progress" class="sp-progress<?= $qPct >= 100 ? ' is-error' : '' ?>" value="<?= min(100, (int)round($qPct)) ?>" max="100" aria-label="Live plan quota usage"></progress>
        <?php else: ?>
            <progress id="quota-progress" class="sp-progress" value="15" max="100" aria-label="Unlimited plan usage"></progress>
        <?php endif; ?>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
        <?php if (!$spUser): ?>
            <a href="sso-login.php?return_to=index.php" class="sp-btn sp-btn-sm sp-btn-primary">Sign In for More (25/mo Free)</a>
        <?php elseif (($spLiveQuota['tier_type'] ?? '') === 'free_user'): ?>
            <a href="#pricing" class="sp-btn sp-btn-sm sp-btn-primary">Upgrade Plan</a>
        <?php else: ?>
            <a href="api-dashboard.php" class="sp-btn sp-btn-sm">Manage Plan &amp; Payments</a>
        <?php endif; ?>
    </div>
</section>

<!-- Studio Upload & Settings Grid -->
<section class="sp-studio-grid" aria-label="Image upload and optimization controls">
    <div class="sp-glass">
        <div
            class="sp-dropzone"
            id="drop-zone"
            role="button"
            tabindex="0"
            aria-label="Drop your images here or press Enter to browse files"
        >
            <div class="sp-upload-icon">
                <?= sp_icon('upload-cloud', '', 34) ?>
            </div>
            <h2>Drop Images to Compress or Convert (JPG, PNG, WebP, AVIF)</h2>
            <p class="sp-helper">Supported: JPG, PNG, WEBP, AVIF, GIF, BMP, ICO &bull; Max 25 MB per file &bull; Click a format to convert</p>
            <div class="sp-pill-row" role="group" aria-label="Choose target format">
                <button type="button" class="sp-pill sp-pill-btn" data-format="jpeg" aria-pressed="false">JPG</button>
                <button type="button" class="sp-pill sp-pill-btn" data-format="png" aria-pressed="false">PNG</button>
                <button type="button" class="sp-pill sp-pill-btn" data-format="webp" aria-pressed="false">WEBP</button>
                <button type="button" class="sp-pill sp-pill-btn" data-format="avif" aria-pressed="false">AVIF</button>
                <button type="button" class="sp-pill sp-pill-btn" data-format="gif" aria-pressed="false">GIF</button>
                <button type="button" class="sp-pill sp-pill-btn" data-format="bmp" aria-pressed="false">BMP</button>
                <button type="button" class="sp-pill sp-pill-btn" data-format="ico" aria-pressed="false">ICO</button>
            </div>
            <button type="button" class="sp-btn sp-btn-primary sp-btn-sm" id="browse-btn" style="margin-top: 18px;">
                <?= sp_icon('file-image', '', 15) ?>
                <span>Browse Files</span>
            </button>
            <input type="file" id="file-input" multiple accept="image/*" class="sp-sr-only">
        </div>
    </div>

    <div class="sp-glass">
        <div class="sp-card-header">
            <h2 class="sp-card-title" style="font-size: 18px;">
                <?= sp_icon('sliders', '', 18) ?>
                <span>Image Compression &amp; Format Settings</span>
            </h2>
            <span class="sp-badge sp-badge-accent">Batch Ready</span>
        </div>

        <div class="sp-form-stack">
            <div class="sp-field">
                <label class="sp-label" for="format-select">Target Format</label>
                <select id="format-select" class="sp-select">
                    <option value="auto">Auto Optimal Format</option>
                    <option value="jpeg">JPEG (.jpg) — Faces &amp; Photos</option>
                    <option value="webp">WebP (.webp) — Modern Web</option>
                    <option value="avif">AVIF (.avif) — Ultra High Density</option>
                    <option value="png">PNG (.png) — Graphics &amp; Alpha</option>
                    <option value="gif">GIF (.gif) — Simple Graphics</option>
                    <option value="bmp">BMP (.bmp) — Bitmap Image</option>
                    <option value="ico">ICO (.ico) — Favicon 32&times;32</option>
                </select>
            </div>

            <div class="sp-field">
                <label class="sp-label" for="quality-slider">Compression Quality</label>
                <div class="sp-range-row">
                    <input type="range" id="quality-slider" min="10" max="100" value="80" class="sp-range is-custom" aria-describedby="quality-val">
                    <span id="quality-val" class="sp-value-pill">80%</span>
                </div>
            </div>

            <div class="sp-field">
                <label class="sp-label" for="prefix-input">Filename Prefix</label>
                <input type="text" id="prefix-input" class="sp-input" placeholder="e.g. teenypix_1 or teenypix_2" value="teenypix_1">
                <span class="sp-helper" id="mode-hint">Auto Smart balances file size and clarity (WebP for PNG transparency, JPEG for photos).</span>
            </div>

            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; color: var(--sp-text-secondary);">
                <input type="checkbox" id="include-seconds" class="sp-check" checked>
                <span>Include seconds in timestamped filename</span>
            </label>
        </div>
    </div>
</section>

<!-- Queue Metrics & Visual Comparison -->
<section class="sp-results-grid" aria-label="Compression queue and visual comparison">
    <div class="sp-glass">
        <div class="sp-card-header">
            <h2 class="sp-card-title" style="font-size: 18px;">
                <?= sp_icon('gauge', '', 18) ?>
                <span>Batch Image Compression Queue</span>
            </h2>
            <button type="button" class="sp-btn sp-btn-ghost sp-btn-sm" id="clear-queue-btn" disabled>
                <?= sp_icon('trash-2', '', 15) ?>
                <span>Clear</span>
            </button>
        </div>

        <div class="sp-metrics">
            <div class="sp-metric">
                <span class="sp-metric-label"><?= sp_icon('layers', '', 14) ?> Processed</span>
                <span class="sp-metric-value" id="metric-count">0</span>
            </div>
            <div class="sp-metric">
                <span class="sp-metric-label"><?= sp_icon('hard-drive', '', 14) ?> Saved</span>
                <span class="sp-metric-value is-compact" id="metric-saved">&mdash;</span>
            </div>
            <div class="sp-metric">
                <span class="sp-metric-label"><?= sp_icon('zap', '', 14) ?> Avg Speed</span>
                <span class="sp-metric-value" id="metric-speed">&mdash;</span>
            </div>
        </div>

        <div class="sp-empty" id="queue-empty">
            <?= sp_icon('file-image', '', 28) ?>
            <p style="font-weight: 500; color: var(--sp-text); margin-bottom: 4px;">No images queued yet</p>
            <p class="sp-helper">Upload or drop files above to view actual compression savings, execution speed, and downloads.</p>
        </div>

        <div class="sp-queue" id="results-container" aria-live="polite"></div>
    </div>

    <div class="sp-glass">
        <div class="sp-card-header">
            <h2 class="sp-card-title" style="font-size: 18px;">
                <?= sp_icon('arrow-left-right', '', 18) ?>
                <span>Before &amp; After Image Quality Comparison</span>
            </h2>
            <span class="sp-helper">Drag or use arrow keys</span>
        </div>

        <div class="sp-compare-empty" id="compare-empty">
            <?= sp_icon('eye', '', 28) ?>
            <p style="font-weight: 500; color: var(--sp-text);">Ready to compare</p>
            <p class="sp-helper">Compress an image to inspect original vs. optimized pixels side-by-side.</p>
        </div>

        <div class="sp-compare" id="compare-box" hidden>
            <img id="after-img" src="" alt="Compressed WebP, AVIF, PNG, or JPG preview optimized by TeenyPix">
            <img id="before-img" src="" class="sp-compare-before" alt="Original uncompressed image preview before TeenyPix optimization">
            <span class="sp-image-label sp-image-label-left">
                <strong>Original</strong>
                <span id="compare-before-meta">&mdash;</span>
            </span>
            <span class="sp-image-label sp-image-label-right">
                <strong>TeenyPix</strong>
                <span id="compare-after-meta">&mdash;</span>
            </span>
            <div class="sp-compare-line" aria-hidden="true"></div>
            <div class="sp-compare-handle" aria-hidden="true">
                <?= sp_icon('arrow-left-right', '', 16) ?>
            </div>
            <input
                type="range"
                id="compare-range"
                class="sp-compare-range"
                min="5"
                max="95"
                value="50"
                aria-label="Before and after comparison split percentage"
            >
        </div>
    </div>
</section>

<!-- Developer API Plans -->
<section aria-labelledby="pricing-heading" id="pricing">
    <div style="display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 16px; margin-bottom: 16px;">
        <div style="display: grid; gap: 6px;">
            <span class="sp-eyebrow"><?= sp_icon('key', '', 13) ?> Developer API Plans</span>
            <h2 id="pricing-heading">Developer Image Compression API Pricing</h2>
            <p style="color: var(--sp-text-secondary);">7 flexible plans across Monthly, Annual, and 3-Year Enterprise licensing via SSR License Server.</p>
        </div>

        <div class="sp-tabs" role="tablist" aria-label="Billing cycle" id="billing-tabs" style="grid-template-columns: repeat(3, minmax(0, 1fr)); min-width: min(100%, 340px);">
            <button type="button" class="sp-tab" role="tab" aria-selected="true" data-billing="monthly">Monthly</button>
            <button type="button" class="sp-tab" role="tab" aria-selected="false" data-billing="annual">Annual</button>
            <button type="button" class="sp-tab" role="tab" aria-selected="false" data-billing="3year">3 Years</button>
        </div>
    </div>

    <div class="sp-grid-3" id="pricing-tiers-grid">
        <div class="sp-glass sp-pricing-card">
            <div style="display: grid; gap: 14px;">
                <div>
                    <h3>Developer Starter</h3>
                    <p class="sp-helper" style="margin-top: 4px;">Ideal for indie apps, prototypes, and personal tools.</p>
                </div>
                <div class="sp-price" id="price-starter">&#8377;9 <span>/ month</span></div>
                <ul class="sp-feature-list">
                    <li><?= sp_icon('check', '', 16) ?><span><strong>10,000</strong> image requests / month</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>Max <strong>15 MB</strong> per upload file</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>Universal format matrix (JPG, WebP, PNG)</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>Profile Avatar 1:1 auto-crop</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>Anti-shell &amp; magic-byte protection</span></li>
                </ul>
            </div>
            <a href="license-checkout.php?plan=sp_starter_monthly" id="cta-starter" class="sp-btn">Get Starter Key (&#8377;9/mo)</a>
        </div>

        <div class="sp-glass sp-pricing-card is-featured">
            <div style="display: grid; gap: 14px;">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                    <h3>Pro Enterprise</h3>
                    <span class="sp-badge sp-badge-accent">Popular</span>
                </div>
                <p class="sp-helper">For commercial platforms, startups, and high-growth apps.</p>
                <div class="sp-price" id="price-pro" style="color: var(--sp-accent);">&#8377;49 <span>/ month</span></div>
                <ul class="sp-feature-list">
                    <li><?= sp_icon('check', '', 16) ?><span><strong>100,000</strong> image requests / month</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>Max <strong>35 MB</strong> per upload file</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>Sub-50ms priority execution queue</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>AVIF &amp; WebP next-gen compression</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>Custom timestamp filename formats</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>Parallel batch upload support</span></li>
                </ul>
            </div>
            <a href="license-checkout.php?plan=sp_pro_monthly" id="cta-pro" class="sp-btn sp-btn-primary">Get Pro Key (&#8377;49/mo)</a>
        </div>

        <div class="sp-glass sp-pricing-card">
            <div style="display: grid; gap: 14px;">
                <div>
                    <h3>TeenyPix Dedicated Cloud</h3>
                    <p class="sp-helper" style="margin-top: 4px;">For high-scale enterprise platforms and SaaS ecosystems.</p>
                </div>
                <div class="sp-price" id="price-dedicated">&#8377;199 <span>/ month</span></div>
                <ul class="sp-feature-list">
                    <li><?= sp_icon('check', '', 16) ?><span><strong>Unlimited</strong> compressions &amp; conversions</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>Dedicated isolated memory queue</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>PHP &amp; TypeScript Client SDKs</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>Zero persistent data footprint guarantee</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>99.99% Uptime SLA &amp; Developer Support</span></li>
                </ul>
            </div>
            <a href="license-checkout.php?plan=sp_dedicated_monthly" id="cta-dedicated" class="sp-btn">Deploy Dedicated Key (&#8377;199/mo)</a>
        </div>
    </div>

    <div id="pricing-3year-panel" hidden>
        <div class="sp-glass sp-pricing-card is-featured" style="max-width: 560px;">
            <div style="display: grid; gap: 14px;">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                    <h3>TeenyPix Enterprise &mdash; 3 Years</h3>
                    <span class="sp-badge sp-badge-accent">3-Year Lock-In</span>
                </div>
                <p class="sp-helper">Full Unlimited Cloud &amp; multi-site SaaS licensing locked in for 36 months (1,095 days).</p>
                <div class="sp-price" style="color: var(--sp-accent);">&#8377;4,999 <span>/ 3 years</span></div>
                <ul class="sp-feature-list">
                    <li><?= sp_icon('check', '', 16) ?><span><strong>Unlimited</strong> compressions &amp; conversions</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>Up to <strong>50 MB</strong> per file &amp; <strong>10</strong> licensed sites</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>3 full years validity with Ed25519 offline signature protection</span></li>
                    <li><?= sp_icon('check', '', 16) ?><span>Priority enterprise support &amp; zero price hikes</span></li>
                </ul>
            </div>
            <a href="license-checkout.php?plan=sp_3year" id="cta-3year" class="sp-btn sp-btn-primary">Get 3-Year Enterprise Pass (&#8377;4,999)</a>
        </div>
    </div>
</section>
<script>
(() => {
    const tabs = document.querySelectorAll('#billing-tabs [data-billing]');
    const grid = document.getElementById('pricing-tiers-grid');
    const triPanel = document.getElementById('pricing-3year-panel');
    if (!tabs.length || !grid || !triPanel) return;

    const presets = {
        monthly: {
            starter:   { price: '&#8377;9 <span>/ month</span>',   href: 'license-checkout.php?plan=sp_starter_monthly',   cta: 'Get Starter Key (&#8377;9/mo)' },
            pro:       { price: '&#8377;49 <span>/ month</span>',  href: 'license-checkout.php?plan=sp_pro_monthly',       cta: 'Get Pro Key (&#8377;49/mo)' },
            dedicated: { price: '&#8377;199 <span>/ month</span>', href: 'license-checkout.php?plan=sp_dedicated_monthly', cta: 'Deploy Dedicated Key (&#8377;199/mo)' }
        },
        annual: {
            starter:   { price: '&#8377;89 <span>/ year</span>',    href: 'license-checkout.php?plan=sp_starter_annual',   cta: 'Get Starter Annual (&#8377;89/yr)' },
            pro:       { price: '&#8377;490 <span>/ year</span>',   href: 'license-checkout.php?plan=sp_pro_annual',       cta: 'Get Pro Annual (&#8377;490/yr)' },
            dedicated: { price: '&#8377;1,990 <span>/ year</span>', href: 'license-checkout.php?plan=sp_dedicated_annual', cta: 'Deploy Dedicated Annual (&#8377;1,990/yr)' }
        }
    };

    function applyBilling(cycle) {
        tabs.forEach((btn) => btn.setAttribute('aria-selected', String(btn.dataset.billing === cycle)));
        if (cycle === '3year') {
            grid.hidden = true;
            triPanel.hidden = false;
            return;
        }
        triPanel.hidden = true;
        grid.hidden = false;
        const cfg = presets[cycle] || presets.monthly;
        ['starter', 'pro', 'dedicated'].forEach((tier) => {
            const pEl = document.getElementById('price-' + tier);
            const cEl = document.getElementById('cta-' + tier);
            if (pEl) pEl.innerHTML = cfg[tier].price;
            if (cEl) {
                cEl.setAttribute('href', cfg[tier].href);
                cEl.innerHTML = cfg[tier].cta;
            }
        });
    }

    tabs.forEach((btn) => btn.addEventListener('click', () => applyBilling(btn.dataset.billing)));
})();
</script>

<!-- Core Capabilities -->
<section aria-labelledby="capabilities-heading">
    <div style="display: grid; gap: 6px; margin-bottom: 16px;">
        <h2 id="capabilities-heading">Universal Image Optimization &amp; Conversion Features</h2>
        <p style="color: var(--sp-text-secondary);">Stateless, security-hardened media processing built for Core Web Vitals, SEO speed, and modern apps.</p>
    </div>

    <div class="sp-grid-3">
        <article class="sp-glass">
            <div class="sp-card-header">
                <h3 class="sp-card-title" style="font-size: 16px;"><?= sp_icon('user', '', 18) ?><span>Face &amp; 1:1 Avatar Auto-Crop</span></h3>
            </div>
            <p style="color: var(--sp-text-secondary);">Auto-crops avatars to a crisp 600&times;600 1:1 square and generates cache-busting filenames like <code>teenypix_1_2026-11-26_12-30.jpg</code>.</p>
        </article>

        <article class="sp-glass">
            <div class="sp-card-header">
                <h3 class="sp-card-title" style="font-size: 16px;"><?= sp_icon('refresh-cw', '', 18) ?><span>Universal JPG, PNG, WebP &amp; AVIF Converter</span></h3>
            </div>
            <p style="color: var(--sp-text-secondary);">Any-to-any image format transcoding across JPG, PNG, WebP, AVIF, GIF, BMP, and ICO with alpha transparency preservation.</p>
        </article>

        <article class="sp-glass">
            <div class="sp-card-header">
                <h3 class="sp-card-title" style="font-size: 16px;"><?= sp_icon('zap', '', 18) ?><span>In-Memory Fast Image Compression</span></h3>
            </div>
            <p style="color: var(--sp-text-secondary);">High-speed truecolor resampling and quantization process high-resolution smartphone camera uploads in milliseconds.</p>
        </article>

        <article class="sp-glass">
            <div class="sp-card-header">
                <h3 class="sp-card-title" style="font-size: 16px;"><?= sp_icon('key', '', 18) ?><span>Dual-Key Image Optimization REST API</span></h3>
            </div>
            <p style="color: var(--sp-text-secondary);">Authenticate cleanly via <code>X-TeenyPix-Key</code> &amp; <code>X-TeenyPix-Secret</code> headers or Bearer tokens for automated pipelines.</p>
        </article>

        <article class="sp-glass">
            <div class="sp-card-header">
                <h3 class="sp-card-title" style="font-size: 16px;"><?= sp_icon('shield-check', '', 18) ?><span>Zero-Storage Private Image Processing</span></h3>
            </div>
            <p style="color: var(--sp-text-secondary);">No permanent asset storage. Files are validated against polyglot payloads and auto-purged within 60 minutes.</p>
        </article>

        <article class="sp-glass">
            <div class="sp-card-header">
                <h3 class="sp-card-title" style="font-size: 16px;"><?= sp_icon('smartphone', '', 18) ?><span>PHP &amp; TypeScript Image API SDKs</span></h3>
            </div>
            <p style="color: var(--sp-text-secondary);">Ready-to-use client integrations for PHP backends, TypeScript web apps, and React Native mobile apps.</p>
        </article>
    </div>
</section>

<!-- Benchmark Comparison Table -->
<section class="sp-glass" aria-labelledby="benchmark-heading">
    <div class="sp-card-header">
        <h2 class="sp-card-title" id="benchmark-heading" style="font-size: 20px;">
            <?= sp_icon('layers', '', 18) ?>
            <span>TeenyPix vs TinyPNG, Cloudinary &amp; CloudConvert</span>
        </h2>
    </div>
    <div class="sp-table-wrap">
        <table class="sp-table">
            <thead>
                <tr>
                    <th>FEATURE</th>
                    <th style="color: var(--sp-accent);">TEENYPIX</th>
                    <th>TINYPNG</th>
                    <th>CLOUDINARY</th>
                    <th>CLOUDCONVERT</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="font-weight: 600; color: var(--sp-text);">Face / Avatar Mode</td>
                    <td class="sp-state-success" style="font-weight: 600;">Native Auto-Crop</td>
                    <td>Manual only</td>
                    <td>Paid tier</td>
                    <td>Not supported</td>
                </tr>
                <tr>
                    <td style="font-weight: 600; color: var(--sp-text);">Custom Date-Time Naming</td>
                    <td class="sp-state-success" style="font-weight: 600;">YYYY-MM-DD_HH-mm</td>
                    <td>Random hash</td>
                    <td>Public ID</td>
                    <td>Standard name</td>
                </tr>
                <tr>
                    <td style="font-weight: 600; color: var(--sp-text);">Universal Any-to-Any Convert</td>
                    <td class="sp-state-success" style="font-weight: 600;">JPG, WebP, AVIF, PNG, ICO</td>
                    <td>JPG/PNG/WebP only</td>
                    <td>Complex syntax</td>
                    <td>Supported</td>
                </tr>
                <tr>
                    <td style="font-weight: 600; color: var(--sp-text);">Zero-Data Ephemeral Privacy</td>
                    <td class="sp-state-success" style="font-weight: 600;">0 Permanent Storage</td>
                    <td>48 hr purge</td>
                    <td>Stored permanently</td>
                    <td>24 hr purge</td>
                </tr>
                <tr>
                    <td style="font-weight: 600; color: var(--sp-text);">Self-Hosted / Cloud Freedom</td>
                    <td class="sp-state-success" style="font-weight: 600;">AWS Lambda / PHP Ready</td>
                    <td>Paid subscriptions</td>
                    <td>$89+/mo pricing</td>
                    <td>Credit-based billing</td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

<!-- Popular Compression & Conversion Workflows -->
<section aria-labelledby="workflows-heading">
    <div style="display: grid; gap: 6px; margin-bottom: 16px;">
        <h2 id="workflows-heading">Popular Image Compression &amp; Conversion Workflows</h2>
        <p style="color: var(--sp-text-secondary);">Optimize website speed, Core Web Vitals, and mobile app uploads with targeted format pipelines.</p>
    </div>

    <div class="sp-grid-3">
        <article class="sp-glass">
            <div class="sp-card-header">
                <h3 class="sp-card-title" style="font-size: 16px;"><?= sp_icon('sparkles', '', 18) ?><span>PNG &amp; JPG to WebP / AVIF Converter</span></h3>
            </div>
            <p style="color: var(--sp-text-secondary);">Convert heavy PNG and JPEG website assets into next-gen WebP or AVIF formats to improve Google Lighthouse scores and reduce page weight.</p>
        </article>

        <article class="sp-glass">
            <div class="sp-card-header">
                <h3 class="sp-card-title" style="font-size: 16px;"><?= sp_icon('refresh-cw', '', 18) ?><span>WebP to JPG &amp; PNG Batch Converter</span></h3>
            </div>
            <p style="color: var(--sp-text-secondary);">Need universal compatibility for legacy upload forms or desktop editors? Batch convert WebP images back to crisp JPG or transparent PNG in seconds.</p>
        </article>

        <article class="sp-glass">
            <div class="sp-card-header">
                <h3 class="sp-card-title" style="font-size: 16px;"><?= sp_icon('image', '', 18) ?><span>Reduce Image File Size Without Quality Loss</span></h3>
            </div>
            <p style="color: var(--sp-text-secondary);">Shrink 12 MP to 108 MP smartphone photos under 1 MB for faster forms, e-commerce catalogs, and favicon ICO generation without visible artifacts.</p>
        </article>
    </div>
</section>

<!-- Frequently Asked Questions -->
<section aria-labelledby="faq-heading" id="faq">
    <div style="display: grid; gap: 6px; margin-bottom: 16px;">
        <h2 id="faq-heading">Image Compression &amp; Converter FAQ</h2>
        <p style="color: var(--sp-text-secondary);">Answers about file formats, privacy, compression quality, and REST API automation.</p>
    </div>

    <div class="sp-grid-2">
        <?php foreach ($spFaqItems as $faq): ?>
            <article class="sp-glass" style="display: grid; gap: 8px; align-content: start;">
                <h3 style="font-size: 16px; color: var(--sp-text);"><?= htmlspecialchars($faq['q'], ENT_QUOTES, 'UTF-8') ?></h3>
                <p style="color: var(--sp-text-secondary); line-height: 1.65;"><?= htmlspecialchars($faq['a'], ENT_QUOTES, 'UTF-8') ?></p>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
