<?php

namespace Beky\CachePilot\Builders\Elementor;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Core\LegacyBridge;

/**
 * Scans Elementor document JSON for patterns that require non-static full-page cache delivery.
 */
class ElementorDynamicContentScanner
{
    private ElementorDetector $detector;

    /** @var array<int, true> */
    private static array $persistedThisRequest = [];

    public const META_FLAGS = 'beky_cachepilot_elementor_dynamic_flags';

    /**
     * Bump when the scan rules change so flags stored by an older version are
     * re-scanned instead of trusted (2: static dynamic tags such as Internal URL
     * no longer force uncached delivery).
     */
    public const SCAN_VERSION = 2;

    public function __construct( ElementorDetector $detector )
    {
        $this->detector = $detector;
    }

    public function register(): void
    {
        if ( ! $this->detector->isAvailable() ) {
            return;
        }

        add_action( 'elementor/document/after_save', [ $this, 'onDocumentAfterSave' ], 20, 2 );
        add_action( 'save_post', [ $this, 'onSavePost' ], 20, 2 );
        add_action( 'template_redirect', [ $this, 'maybeLazyScan' ], -20 );
    }

    /**
     * Ensure post meta flags exist before cache / bypass decisions (synchronous, idempotent per request).
     *
     * @return array<string, mixed>
     */
    public function ensureFlagsForRequest( int $postId ): array
    {
        if ( $postId < 1 || ! $this->detector->isBuiltWithElementor( $postId ) ) {
            return [];
        }

        $stored = $this->readFlags( $postId );
        if ( $this->isCurrentScan( $stored ) ) {
            self::$persistedThisRequest[ $postId ] = true;

            return $stored;
        }

        $flags = $this->scanPostMeta( $postId );
        $flags['scanned'] = true;
        $flags['scanned_at'] = time();
        $flags['scan_version'] = self::SCAN_VERSION;

        update_post_meta( $postId, self::META_FLAGS, $flags );
        self::$persistedThisRequest[ $postId ] = true;

        do_action( 'beky_cachepilot_elementor_after_dynamic_scan', $postId, $flags );

        $candidates = $this->collectFragmentCandidates( $postId, $flags );
        do_action( 'beky_cachepilot_elementor_register_fragment_candidates', $postId, $candidates, $flags );

        return $flags;
    }

    /**
     * @param mixed $document
     */
    public function onDocumentAfterSave( $document, $data ): void
    {
        if ( ! is_object( $document ) || ! method_exists( $document, 'get_main_id' ) ) {
            return;
        }

        $postId = (int) $document->get_main_id();
        if ( $postId < 1 ) {
            return;
        }

        $this->scanAndPersist( $postId );
    }

    /**
     * @param int|\WP_Post $postId
     * @param \WP_Post|mixed $post
     */
    public function onSavePost( $postId, $post ): void
    {
        if ( ! $post instanceof \WP_Post || wp_is_post_revision( $postId ) ) {
            return;
        }

        if ( ! $this->detector->isBuiltWithElementor( (int) $postId ) ) {
            return;
        }

        $this->scanAndPersist( (int) $postId );
    }

    public function maybeLazyScan(): void
    {
        if ( is_admin() ) {
            return;
        }

        $postId = $this->detector->resolveFrontendContentPostId();
        if ( $postId < 1 || ! $this->detector->isElementorFrontendPage( $postId ) ) {
            return;
        }

        $existing = $this->readFlags( $postId );
        if ( $this->isCurrentScan( $existing ) ) {
            return;
        }

        $this->scanAndPersist( $postId );
    }

    public function scanAndPersist( int $postId ): void
    {
        if ( isset( self::$persistedThisRequest[ $postId ] ) ) {
            return;
        }

        $flags = $this->scanPostMeta( $postId );
        $flags['scanned'] = true;
        $flags['scanned_at'] = time();
        $flags['scan_version'] = self::SCAN_VERSION;

        update_post_meta( $postId, self::META_FLAGS, $flags );
        self::$persistedThisRequest[ $postId ] = true;

        do_action( 'beky_cachepilot_elementor_after_dynamic_scan', $postId, $flags );

        $candidates = $this->collectFragmentCandidates( $postId, $flags );
        do_action( 'beky_cachepilot_elementor_register_fragment_candidates', $postId, $candidates, $flags );
    }

    public function pageRequiresUncachedDelivery( int $postId ): bool
    {
        $flags = $this->readFlags( $postId );
        if ( ! is_array( $flags ) ) {
            return false;
        }

        foreach ( [ 'forms', 'popups', 'countdowns', 'cart_fragments', 'logged_in_widgets', 'dynamic_tags' ] as $key ) {
            if ( ! empty( $flags[ $key ] ) ) {
                return (bool) apply_filters( 'beky_cachepilot_elementor_page_requires_uncached_delivery', true, $postId, $flags );
            }
        }

        return (bool) apply_filters( 'beky_cachepilot_elementor_page_requires_uncached_delivery', false, $postId, $flags );
    }

    /**
     * Human-readable list of triggered dynamic categories for debug output.
     *
     * @param array<string, mixed> $flags
     */
    public function describeDynamicTriggers( array $flags ): string
    {
        $keys = [ 'forms', 'popups', 'countdowns', 'cart_fragments', 'logged_in_widgets', 'dynamic_tags' ];
        $on = [];
        foreach ( $keys as $key ) {
            if ( ! empty( $flags[ $key ] ) ) {
                $on[] = $key;
            }
        }

        return [] === $on ? 'none' : implode( ',', $on );
    }

    /**
     * @return array<string, mixed>
     */
    public function scanPostMeta( int $postId ): array
    {
        $defaults = [
            'forms' => false,
            'sliders' => false,
            'popups' => false,
            'countdowns' => false,
            'cart_fragments' => false,
            'logged_in_widgets' => false,
            'dynamic_tags' => false,
            'widgets' => [],
        ];

        $raw = get_post_meta( $postId, '_elementor_data', true );
        if ( ! is_string( $raw ) || '' === $raw ) {
            return $defaults;
        }

        $decoded = json_decode( $raw, true );
        if ( ! is_array( $decoded ) ) {
            return $defaults;
        }

        $widgetTypes = $this->collectWidgetTypes( $decoded );
        $map = $this->widgetCategoryMap();

        foreach ( $widgetTypes as $type ) {
            foreach ( $map as $category => $needles ) {
                if ( in_array( $type, $needles, true ) ) {
                    $this->applyCategoryFlag( $defaults, (string) $category );
                }
            }
        }

        if ( $this->treeContainsDynamicSettings( $decoded ) ) {
            $defaults['dynamic_tags'] = true;
        }

        $defaults['widgets'] = array_values( array_unique( $widgetTypes ) );

        return apply_filters( 'beky_cachepilot_elementor_dynamic_scan_result', $defaults, $postId, $widgetTypes );
    }

    /**
     * @param array<string, bool> $defaults
     */
    private function applyCategoryFlag( array &$defaults, string $category ): void
    {
        if ( isset( $defaults[ $category ] ) ) {
            $defaults[ $category ] = true;
        }
    }

    /**
     * @return array<string, string[]>
     */
    private function widgetCategoryMap(): array
    {
        return (array) apply_filters(
            'beky_cachepilot_elementor_dynamic_widget_map',
            [
                'forms' => [
                    'form',
                    'formidable',
                    'wpforms',
                    'ninja-forms',
                ],
                'sliders' => [
                    'slides',
                    'media-carousel',
                    'image-carousel',
                    'testimonial-carousel',
                    'nested-carousel',
                    'loop-carousel',
                    'reviews',
                ],
                'popups' => [
                    'popup',
                    'off-canvas',
                ],
                'countdowns' => [
                    'countdown',
                ],
                'cart_fragments' => [
                    'woocommerce-menu-cart',
                    'woocommerce-cart',
                    'woocommerce-checkout',
                    'woocommerce-mini-cart',
                    'woocommerce-my-account',
                    'wc-add-to-cart',
                ],
                'logged_in_widgets' => [
                    'login',
                    'user-register',
                ],
            ]
        );
    }

    /**
     * @param array<int|string, mixed> $nodes
     * @return string[]
     */
    private function collectWidgetTypes( array $nodes ): array
    {
        $out = [];

        foreach ( $nodes as $node ) {
            if ( ! is_array( $node ) ) {
                continue;
            }

            if ( isset( $node['elType'] ) && 'widget' === $node['elType'] && ! empty( $node['widgetType'] ) ) {
                $out[] = (string) $node['widgetType'];
            }

            if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
                $out = array_merge( $out, $this->collectWidgetTypes( $node['elements'] ) );
            }
        }

        return $out;
    }

    /**
     * @param array<int|string, mixed> $nodes
     */
    private function treeContainsDynamicSettings( array $nodes ): bool
    {
        foreach ( $nodes as $node ) {
            if ( ! is_array( $node ) ) {
                continue;
            }

            if ( ! empty( $node['settings'] ) && is_array( $node['settings'] ) && $this->settingsContainDynamicTags( $node['settings'] ) ) {
                return true;
            }

            if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) && $this->treeContainsDynamicSettings( $node['elements'] ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function settingsContainDynamicTags( array $settings ): bool
    {
        if ( ! empty( $settings['__dynamic__'] ) && is_array( $settings['__dynamic__'] ) ) {
            foreach ( $settings['__dynamic__'] as $value ) {
                if ( is_string( $value ) && '' !== trim( $value ) && $this->dynamicValueNeedsUncachedDelivery( $value ) ) {
                    return true;
                }
            }
        }

        foreach ( $settings as $value ) {
            if ( is_array( $value ) && $this->settingsContainDynamicTags( $value ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * A control's dynamic value is one or more `[elementor-tag … name="…"]`
     * shortcodes. It only blocks caching when a tag's output can differ per
     * visitor or over time; tags that resolve to this site's own content (e.g.
     * "Internal URL" button links) render the same for everyone and change only
     * when that content is saved, which already purges the page cache.
     */
    private function dynamicValueNeedsUncachedDelivery( string $value ): bool
    {
        if ( ! preg_match_all( '/\bname="([a-z0-9_\-]+)"/i', $value, $m ) ) {
            // Unrecognised format: stay conservative.
            return true;
        }

        $static = $this->staticDynamicTagNames();
        foreach ( $m[1] as $name ) {
            if ( ! in_array( strtolower( $name ), $static, true ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Elementor dynamic tags whose output is identical for every visitor.
     *
     * @return string[]
     */
    private function staticDynamicTagNames(): array
    {
        static $names = null;
        if ( null === $names ) {
            $names = [
                'internal-url',
                'site-url',
                'site-title',
                'site-tagline',
                'site-logo',
                'post-url',
                'post-title',
                'post-excerpt',
                'post-featured-image',
                'archive-url',
                'archive-title',
                'page-title',
                'author-name',
                'author-url',
                'contact-url',
            ];
            /**
             * Filters Elementor dynamic tag names treated as static (cache-safe).
             *
             * @param string[] $names
             */
            $names = array_map( 'strtolower', array_map( 'strval', (array) apply_filters( 'beky_cachepilot_elementor_static_dynamic_tags', $names ) ) );
        }

        return $names;
    }

    /**
     * @param array<string, mixed> $flags
     * @return array<int, array{type:string, id?:string}>
     */
    private function collectFragmentCandidates( int $postId, array $flags ): array
    {
        if ( empty( $flags['widgets'] ) || ! is_array( $flags['widgets'] ) ) {
            return [];
        }

        $candidates = [];
        foreach ( $flags['widgets'] as $type ) {
            $type = (string) $type;
            if ( ! apply_filters( 'beky_cachepilot_elementor_should_fragment_cache', true, $type, $postId, $flags ) ) {
                continue;
            }
            $candidates[] = [ 'type' => $type ];
        }

        return (array) apply_filters( 'beky_cachepilot_elementor_fragment_zones', $candidates, $postId, $flags );
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param mixed $flags
     */
    private function isCurrentScan( $flags ): bool
    {
        return is_array( $flags )
            && ! empty( $flags['scanned'] )
            && self::SCAN_VERSION === (int) ( $flags['scan_version'] ?? 1 );
    }

    private function readFlags( int $postId ): array
    {
        $stored = get_post_meta( $postId, self::META_FLAGS, true );
        if ( is_array( $stored ) && ! empty( $stored ) ) {
            return $stored;
        }

        $legacy = get_post_meta( $postId, LegacyBridge::elementorDynamicFlagsMetaKey(), true );
        if ( is_array( $legacy ) && ! empty( $legacy ) ) {
            update_post_meta( $postId, self::META_FLAGS, $legacy );

            return $legacy;
        }

        return is_array( $stored ) ? $stored : [];
    }
}
