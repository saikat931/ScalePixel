<?php
require_once __DIR__ . '/includes/icons.php';
require_once __DIR__ . '/includes/seo.php';

$spSeoBase = sp_seo_base_url();
$pageTitle = 'Legal Disclaimer – TeenyPix Image Optimization Engine';
$pageDescription = 'Legal disclaimer for TeenyPix online image compression, format conversion outputs, limitation of liability, and third-party trademark notices.';
$pageKeywords = 'teenypix legal disclaimer, image compression warranty disclaimer';
$activeNav = 'disclaimer';
$pageEyebrow = 'Last Updated: November 26, 2026';
$pageHeading = 'Legal Disclaimer – TeenyPix Media Engine';
$pageSubtitle = 'Legal notice regarding image optimization outputs, liability, and external trademarks.';

$pageSchemas = [
    [
        '@type' => 'WebPage',
        'name' => $pageTitle,
        'description' => $pageDescription,
        'url' => $spSeoBase . '/disclaimer.php',
    ],
    [
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'TeenyPix Studio', 'item' => $spSeoBase . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Legal Disclaimer', 'item' => $spSeoBase . '/disclaimer.php'],
        ],
    ],
];

require_once __DIR__ . '/includes/header.php';
?>

<article class="sp-glass sp-prose">
    <h2>1. General Information Disclaimer</h2>
    <p>
        The information, software tools, and API services provided by <strong>TeenyPix</strong> are for general media processing, image optimization, and universal format transcoding purposes. All services are provided in good faith.
    </p>

    <h2>2. No Warranty</h2>
    <p>
        While TeenyPix employs state-of-the-art quantization and progressive encoding algorithms to maximize visual fidelity and minimize file sizes, we make no representations or warranties of any kind, express or implied, regarding the perfection, suitability, or exact pixel accuracy of compressed output for critical scientific, medical, forensic, or archival purposes.
    </p>

    <h2>3. Limitation of Liability</h2>
    <p>In no event shall TeenyPix, its founders, developers, or affiliates be liable for any direct, indirect, incidental, consequential, or punitive damages resulting from:</p>
    <ul>
        <li>Loss of original image data due to failure to maintain offline backup copies prior to compression.</li>
        <li>Temporary service interruptions, latency spikes, or network outages.</li>
        <li>Unauthorized access to user API keys resulting from user-side credential leaks.</li>
    </ul>

    <h2>4. External Trademarks</h2>
    <p>
        All product names, logos, brands, and registered trademarks mentioned on this website (such as TinyPNG, Cloudinary, CloudConvert, AWS, Google, or Expo) belong to their respective owners. Their mention does not imply endorsement or official affiliation.
    </p>
</article>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
