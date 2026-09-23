<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

/**
 * Adds 1-year browser cache rules for wp-content static assets (themes, plugins, uploads).
 */
final class WpContentBrowserHeaders
{
    public const MARKER = 'Beky Cache Pilot static browser cache';

    public function writeHtaccess(): bool
    {
        if ( apply_filters( 'beky_cachepilot_static_asset_cache_skip_htaccess', false ) ) {
            return false;
        }

        if ( ! function_exists( 'insert_with_markers' ) ) {
            require_once ABSPATH . 'wp-admin/includes/misc.php';
        }

        $path = wp_normalize_path( WP_CONTENT_DIR . '/.htaccess' );

        return (bool) insert_with_markers( $path, self::MARKER, explode( "\n", $this->buildRules() ) );
    }

    public function removeHtaccess(): bool
    {
        return HtaccessMarkerBlock::remove( wp_normalize_path( WP_CONTENT_DIR . '/.htaccess' ), self::MARKER );
    }

    /**
     * @return string Apache rules (without markers).
     */
    private function buildRules(): string
    {
        $maxAge = (string) AssetCacheConfig::BROWSER_CACHE_MAX_AGE;

        return '<IfModule mod_headers.c>' . "\n"
            . '  <FilesMatch "\\.(css|js|jpe?g|png|gif|webp|svg|avif|ico|woff2?|ttf|otf|eot|mp4|webm|ogg|ogv|m4v|mov)$">' . "\n"
            . '    Header set Cache-Control "public, max-age=' . $maxAge . ', immutable"' . "\n"
            . '  </FilesMatch>' . "\n"
            . '</IfModule>' . "\n"
            . '<IfModule mod_expires.c>' . "\n"
            . '  ExpiresActive On' . "\n"
            . '  ExpiresByType text/css "access plus 1 year"' . "\n"
            . '  ExpiresByType application/javascript "access plus 1 year"' . "\n"
            . '  ExpiresByType text/javascript "access plus 1 year"' . "\n"
            . '  ExpiresByType image/jpeg "access plus 1 year"' . "\n"
            . '  ExpiresByType image/png "access plus 1 year"' . "\n"
            . '  ExpiresByType image/gif "access plus 1 year"' . "\n"
            . '  ExpiresByType image/webp "access plus 1 year"' . "\n"
            . '  ExpiresByType image/svg+xml "access plus 1 year"' . "\n"
            . '  ExpiresByType image/avif "access plus 1 year"' . "\n"
            . '  ExpiresByType font/woff2 "access plus 1 year"' . "\n"
            . '  ExpiresByType font/woff "access plus 1 year"' . "\n"
            . '  ExpiresByType font/ttf "access plus 1 year"' . "\n"
            . '  ExpiresByType font/otf "access plus 1 year"' . "\n"
            . '  ExpiresByType application/font-woff "access plus 1 year"' . "\n"
            . '  ExpiresByType application/font-woff2 "access plus 1 year"' . "\n"
            . '  ExpiresByType video/mp4 "access plus 1 year"' . "\n"
            . '  ExpiresByType video/webm "access plus 1 year"' . "\n"
            . '  ExpiresByType video/ogg "access plus 1 year"' . "\n"
            . '  ExpiresByType video/quicktime "access plus 1 year"' . "\n"
            . '</IfModule>';
    }
}
