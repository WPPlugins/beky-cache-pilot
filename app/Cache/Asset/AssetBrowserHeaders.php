<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\Filesystem;

/**
 * Writes Apache .htaccess rules for long-lived browser caching of mirrored assets.
 */
final class AssetBrowserHeaders
{
    private AssetCacheWriter $writer;

    private const MARKER_START = '# BEGIN Beky Cache Pilot static assets';

    private const MARKER_END = '# END Beky Cache Pilot static assets';

    public function __construct( AssetCacheWriter $writer )
    {
        $this->writer = $writer;
    }

    public function writeHtaccess(): bool
    {
        if ( apply_filters( 'beky_cachepilot_static_asset_cache_skip_htaccess', false ) ) {
            return false;
        }

        $root = $this->writer->getCacheRoot();
        if ( ! is_dir( $root ) && ! wp_mkdir_p( $root ) ) {
            return false;
        }

        $path = trailingslashit( $root ) . '.htaccess';
        $rules = $this->buildRules();

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Cache server rules.
        return false !== @file_put_contents( $path, $rules, LOCK_EX );
    }

    public function removeHtaccess(): bool
    {
        $path = trailingslashit( $this->writer->getCacheRoot() ) . '.htaccess';
        if ( ! file_exists( $path ) ) {
            return true;
        }

        return Filesystem::deleteFile( $path );
    }

    private function buildRules(): string
    {
        $maxAge = (string) AssetCacheConfig::BROWSER_CACHE_MAX_AGE;

        return self::MARKER_START . "\n"
            . "<IfModule mod_headers.c>\n"
            . "  <FilesMatch \"\\.(css|js|jpe?g|png|gif|webp|svg|avif|ico|woff2?|ttf|otf|eot|mp4|webm|ogg|ogv|m4v|mov)$\">\n"
            . '    Header set Cache-Control "public, max-age=' . $maxAge . ', immutable"' . "\n"
            . "  </FilesMatch>\n"
            . "</IfModule>\n"
            . "<IfModule mod_expires.c>\n"
            . "  ExpiresActive On\n"
            . "  ExpiresByType text/css \"access plus 1 year\"\n"
            . "  ExpiresByType application/javascript \"access plus 1 year\"\n"
            . "  ExpiresByType text/javascript \"access plus 1 year\"\n"
            . "  ExpiresByType image/jpeg \"access plus 1 year\"\n"
            . "  ExpiresByType image/png \"access plus 1 year\"\n"
            . "  ExpiresByType image/gif \"access plus 1 year\"\n"
            . "  ExpiresByType image/webp \"access plus 1 year\"\n"
            . "  ExpiresByType image/svg+xml \"access plus 1 year\"\n"
            . "  ExpiresByType image/avif \"access plus 1 year\"\n"
            . "  ExpiresByType font/woff2 \"access plus 1 year\"\n"
            . "  ExpiresByType font/woff \"access plus 1 year\"\n"
            . "  ExpiresByType font/ttf \"access plus 1 year\"\n"
            . "  ExpiresByType font/otf \"access plus 1 year\"\n"
            . "  ExpiresByType application/font-woff \"access plus 1 year\"\n"
            . "  ExpiresByType application/font-woff2 \"access plus 1 year\"\n"
            . "  ExpiresByType video/mp4 \"access plus 1 year\"\n"
            . "  ExpiresByType video/webm \"access plus 1 year\"\n"
            . "  ExpiresByType video/ogg \"access plus 1 year\"\n"
            . "  ExpiresByType video/quicktime \"access plus 1 year\"\n"
            . "</IfModule>\n"
            . "<IfModule mod_php.c>\n"
            . "  php_flag engine off\n"
            . "</IfModule>\n"
            . "<IfModule mod_php7.c>\n"
            . "  php_flag engine off\n"
            . "</IfModule>\n"
            . self::MARKER_END . "\n";
    }
}
