<?php
require_once __DIR__ . '/includes/icons.php';
require_once __DIR__ . '/includes/seo.php';

$spSeoBase = sp_seo_base_url();
$pageTitle = 'Terms of Service – TeenyPix Image Optimizer & REST API';
$pageDescription = 'Review the TeenyPix Terms of Service covering commercial and personal image compression, API fair usage rate limits, and service availability.';
$pageKeywords = 'teenypix terms of service, image compression api terms, fair usage rate limiting';
$activeNav = 'terms';
$pageEyebrow = 'Last Updated: November 26, 2026';
$pageHeading = 'Terms of Service – TeenyPix Image Optimizer & API';
$pageSubtitle = 'Effective immediately. Permitted usage, fair rate limits, and service terms for TeenyPix.';

$pageSchemas = [
    [
        '@type' => 'WebPage',
        'name' => $pageTitle,
        'description' => $pageDescription,
        'url' => $spSeoBase . '/terms.php',
    ],
    [
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'TeenyPix Studio', 'item' => $spSeoBase . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Terms of Service', 'item' => $spSeoBase . '/terms.php'],
        ],
    ],
];

require_once __DIR__ . '/includes/header.php';
?>

<article class="sp-glass sp-prose">
    <p>
        Welcome to <strong>TeenyPix</strong>. By accessing our website, web tools, or developer REST APIs, you agree to comply with and be bound by the following terms and conditions.
    </p>

    <h2>1. Permitted Use</h2>
    <p>TeenyPix grants you a revocable, non-exclusive, non-transferable license to access our platform for lawful media processing and compression:</p>
    <ul>
        <li>You may use TeenyPix for personal, commercial, non-profit, or enterprise production workflows.</li>
        <li>You may integrate TeenyPix REST APIs into mobile applications, websites, content management systems, and backend servers.</li>
    </ul>

    <h2>2. Prohibited Content &amp; Activities</h2>
    <p>You agree not to utilize TeenyPix to process, transmit, or store:</p>
    <ul>
        <li>Content that is unlawful, abusive, defamatory, or violates child exploitation laws.</li>
        <li>Malicious code, polyglot image exploits, steganographic malware, or DDoS attack payloads.</li>
        <li>Content that infringes upon third-party copyrights, patents, or trademarks without permission.</li>
    </ul>

    <h2>3. Fair Usage &amp; Rate Limiting</h2>
    <p>
        Free developer keys are subject to fair use caps. Any attempt to bypass rate limits or compromise server infrastructure through botnets will result in immediate API key revocation and IP blocking.
    </p>

    <h2>4. Service Availability &amp; Modifications</h2>
    <p>
        TeenyPix strives for 99.99% uptime. However, services are provided on an "AS IS" and "AS AVAILABLE" basis. We reserve the right to modify, upgrade, or deprecate endpoints with reasonable developer notice.
    </p>

    <h2>5. Termination</h2>
    <p>
        We reserve the right to suspend or terminate API keys that violate these terms without prior notice.
    </p>
</article>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
