<?php
/**
 * TeenyPix - Centralized SEO Metadata, Canonical URLs, Open Graph & JSON-LD Helper
 */

if (!class_exists('ScalePixelLicenseGuard')) {
    require_once __DIR__ . '/LicenseGuard.php';
}

function sp_seo_base_url(): string {
    $envBase = getenv('TEENYPIX_CANONICAL_BASE');
    if (is_string($envBase) && trim($envBase) !== '') {
        return rtrim(trim($envBase), '/');
    }
    $appUrl = rtrim(ScalePixelLicenseGuard::getAppBaseUrl(), '/');
    return $appUrl !== '' ? $appUrl : 'https://teenypix.site.je';
}

function sp_seo_canonical_url(string $scriptName, ?string $override = null): string {
    $base = sp_seo_base_url();
    if ($override !== null && $override !== '') {
        if (preg_match('#^https?://#i', $override)) {
            return $override;
        }
        return $base . '/' . ltrim($override, '/');
    }
    $clean = basename($scriptName);
    if ($clean === '' || $clean === 'index.php') {
        return $base . '/';
    }
    return $base . '/' . $clean;
}

function sp_render_seo_head(array $config): void {
    $baseUrl     = sp_seo_base_url();
    $scriptName  = (string)($config['script'] ?? 'index.php');
    $title       = (string)($config['title'] ?? 'TeenyPix – Free Online Image Compressor & WebP/AVIF Converter');
    $description = (string)($config['description'] ?? 'Compress JPG, PNG, WebP, and AVIF images online for free without losing quality. Batch convert formats, crop 1:1 avatars, or automate via REST API.');
    $keywords    = (string)($config['keywords'] ?? '');
    $robots      = (string)($config['robots'] ?? 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1');
    $ogType      = (string)($config['og_type'] ?? 'website');
    $ogImage     = (string)($config['og_image'] ?? ($baseUrl . '/assets/img/og-teenypix.png'));
    $ogImageAlt  = (string)($config['og_image_alt'] ?? 'TeenyPix Free Online Image Compressor and WebP/AVIF Converter');
    $canonical   = sp_seo_canonical_url($scriptName, $config['canonical'] ?? null);
    $schemas     = is_array($config['schemas'] ?? null) ? $config['schemas'] : [];

    $esc = static fn(string $val): string => htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    $isIndexable = stripos($robots, 'noindex') === false;

    echo '    <meta name="description" content="' . $esc($description) . '">' . "\n";
    if ($keywords !== '') {
        echo '    <meta name="keywords" content="' . $esc($keywords) . '">' . "\n";
    }
    echo '    <meta name="robots" content="' . $esc($robots) . '">' . "\n";
    echo '    <meta name="author" content="TeenyPix">' . "\n";
    echo '    <meta name="application-name" content="TeenyPix">' . "\n";
    echo '    <meta name="theme-color" content="#081408">' . "\n";

    if ($isIndexable) {
        echo '    <link rel="canonical" href="' . $esc($canonical) . '">' . "\n";
    }
    echo '    <link rel="manifest" href="site.webmanifest">' . "\n";

    if ($isIndexable) {
        echo '    <meta property="og:locale" content="en_US">' . "\n";
        echo '    <meta property="og:type" content="' . $esc($ogType) . '">' . "\n";
        echo '    <meta property="og:site_name" content="TeenyPix">' . "\n";
        echo '    <meta property="og:title" content="' . $esc($title) . '">' . "\n";
        echo '    <meta property="og:description" content="' . $esc($description) . '">' . "\n";
        echo '    <meta property="og:url" content="' . $esc($canonical) . '">' . "\n";
        echo '    <meta property="og:image" content="' . $esc($ogImage) . '">' . "\n";
        echo '    <meta property="og:image:width" content="1200">' . "\n";
        echo '    <meta property="og:image:height" content="630">' . "\n";
        echo '    <meta property="og:image:alt" content="' . $esc($ogImageAlt) . '">' . "\n";

        echo '    <meta name="twitter:card" content="summary_large_image">' . "\n";
        echo '    <meta name="twitter:title" content="' . $esc($title) . '">' . "\n";
        echo '    <meta name="twitter:description" content="' . $esc($description) . '">' . "\n";
        echo '    <meta name="twitter:image" content="' . $esc($ogImage) . '">' . "\n";
        echo '    <meta name="twitter:image:alt" content="' . $esc($ogImageAlt) . '">' . "\n";

        $graph = [
            [
                '@type' => 'Organization',
                '@id'   => $baseUrl . '/#organization',
                'name'  => 'TeenyPix',
                'url'   => $baseUrl . '/',
                'logo'  => [
                    '@type' => 'ImageObject',
                    'url'   => $baseUrl . '/assets/img/logo-mark.svg',
                ],
                'contactPoint' => [
                    '@type'       => 'ContactPoint',
                    'email'       => 'support@teenypix.site.je',
                    'contactType' => 'customer support',
                ],
            ],
            [
                '@type'     => 'WebSite',
                '@id'       => $baseUrl . '/#website',
                'url'       => $baseUrl . '/',
                'name'      => 'TeenyPix',
                'publisher' => ['@id' => $baseUrl . '/#organization'],
            ],
        ];

        foreach ($schemas as $node) {
            if (is_array($node)) {
                $graph[] = $node;
            }
        }

        $ldJson = json_encode(
            [
                '@context' => 'https://schema.org',
                '@graph'   => $graph,
            ],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if ($ldJson !== false) {
            echo '    <script type="application/ld+json">' . $ldJson . '</script>' . "\n";
        }
    }
}
