<?php

namespace Beky\CachePilot\Assets;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Page\CacheManager;

/**
 * Points static files (CSS, JS, images, fonts, media) under the chosen folders at a CDN
 * address. Cached pages are rewritten when stored; other front-end pages through an
 * output buffer.
 */
final class CdnRewriter
{
    private const EXTENSIONS = 'css|js|mjs|png|jpe?g|gif|webp|avif|svg|ico|bmp|woff2?|ttf|otf|eot|mp4|webm|ogg|mp3|wav|pdf|json|txt';

    private ?CacheManager $pageCache;

    private string $cdn;

    /** @var string[] URL path prefixes of the folders to serve from the CDN ("/wp-content"). */
    private array $prefixes = [];

    /** @var string[] Hosts whose absolute URLs are rewritten (this site's). */
    private array $hosts = [];

    /** @var string[] */
    private array $exclude;

    /**
     * @param array<string, mixed>|null $settings For tests; read from the option when null.
     * @param string|array<string, string>|null $urls For tests: a home URL, or [home, site, content, includes].
     */
    public function __construct( ?CacheManager $pageCache = null, ?array $settings = null, $urls = null )
    {
        $this->pageCache = $pageCache;
        $settings = $settings ?? get_option( 'beky_cachepilot_settings', [] );
        $settings = is_array( $settings ) ? $settings : [];
        $enabled = ! empty( $settings['cdn_enabled'] );

        $this->cdn = $enabled ? untrailingslashit( (string) ( $settings['cdn_url'] ?? '' ) ) : '';
        $dirs = array_values( array_filter( array_map( static function ( $dir ) {
            return trim( trim( (string) $dir ), '/' );
        }, explode( ',', (string) ( $settings['cdn_include_dirs'] ?? 'wp-content,wp-includes' ) ) ) ) );
        $this->exclude = array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) ( $settings['cdn_exclude'] ?? '' ) ) ?: [] ) ) );

        if ( is_string( $urls ) ) {
            $base = untrailingslashit( $urls );
            $urls = [ 'home' => $base, 'site' => $base, 'content' => $base . '/wp-content', 'includes' => $base . '/wp-includes' ];
        }
        $urls = is_array( $urls ) ? $urls : [
            'home' => home_url( '/' ),
            'site' => site_url( '/' ),
            'content' => content_url(),
            'includes' => includes_url(),
        ];

        // Files live where WordPress serves them, which need not be under the home path
        // (network subsites, WordPress in its own folder, a moved wp-content).
        foreach ( $dirs as $dir ) {
            if ( 'wp-content' === $dir ) {
                $url = (string) $urls['content'];
            } elseif ( 'wp-includes' === $dir ) {
                $url = (string) $urls['includes'];
            } else {
                $url = untrailingslashit( (string) $urls['site'] ) . '/' . $dir;
            }
            $path = wp_parse_url( $url, PHP_URL_PATH );
            if ( is_string( $path ) && '' !== trim( $path, '/' ) ) {
                $this->prefixes[] = '/' . trim( $path, '/' );
            }
        }
        $this->prefixes = array_values( array_unique( $this->prefixes ) );

        foreach ( [ $urls['home'], $urls['site'], $urls['content'] ] as $url ) {
            $parts = wp_parse_url( (string) $url );
            if ( is_array( $parts ) && ! empty( $parts['host'] ) ) {
                $this->hosts[] = strtolower( (string) $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
            }
        }
        $this->hosts = array_values( array_unique( $this->hosts ) );
    }

    public function isActive(): bool
    {
        return '' !== $this->cdn && [] !== $this->hosts && [] !== $this->prefixes;
    }

    public function register(): void
    {
        if ( ! $this->isActive() ) {
            return;
        }

        // Cached pages (and pages being stored) go through the plugin's output filter.
        add_filter( 'beky_cachepilot_output_html', [ $this, 'rewrite' ], 50 );
        add_action( 'template_redirect', [ $this, 'maybeStartBuffer' ], 1 );
    }

    public function maybeStartBuffer(): void
    {
        if ( is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_customize_preview() ) {
            return;
        }
        // When the page cache captures this page, its output filter rewrites it.
        if ( null !== $this->pageCache && $this->pageCache->shouldAttemptCapture() ) {
            return;
        }

        ob_start( [ $this, 'rewrite' ] );
        \Beky\CachePilot\Helpers\OutputBuffers::markOwn( ob_get_level() );
    }

    /**
     * @param mixed $html
     * @return mixed
     */
    public function rewrite( $html )
    {
        if ( ! is_string( $html ) || '' === $html || ! $this->isActive() ) {
            return $html;
        }

        $prefixes = implode( '|', array_map( static function ( $prefix ) {
            return preg_quote( $prefix, '~' );
        }, $this->prefixes ) );
        $hosts = implode( '|', array_map( static function ( $host ) {
            return preg_quote( $host, '~' );
        }, $this->hosts ) );

        // Absolute or protocol-relative URLs on this site, or root-relative paths.
        $pattern = '~(?<=[\'"(\s,=])(?:(?:https?:)?//(?:' . $hosts . '))?((?:' . $prefixes . ')/[^\'"\s)<>?#,]+\.(?:' . self::EXTENSIONS . '))(\?[^\'"\s)<>#,]*)?(?=[\'"\s)<>#,])~i';

        $result = preg_replace_callback(
            $pattern,
            function ( array $m ): string {
                $full = $m[0];
                foreach ( $this->exclude as $needle ) {
                    if ( '' !== $needle && false !== strpos( $full, $needle ) ) {
                        return $full;
                    }
                }

                return $this->cdn . $m[1] . ( $m[2] ?? '' );
            },
            $html
        );

        return is_string( $result ) ? $result : $html;
    }
}
