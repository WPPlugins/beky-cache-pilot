<?php

namespace Beky\CachePilot\Builders\Standard;

use Beky\CachePilot\Cache\Page\CacheBypass;
use Beky\CachePilot\Contracts\PageBuilderCachePolicyInterface;
use Beky\CachePilot\Helpers\DebugLog;

/**
 * Full-page cache rules for shortcode builders (WP Bakery, Beaver Builder, SiteOrigin).
 */
final class StandardBuilderSafeCachePolicy implements PageBuilderCachePolicyInterface
{
    private StandardBuilderDetector $detector;

    public function __construct( StandardBuilderDetector $detector )
    {
        $this->detector = $detector;
    }

    public function register(): void
    {
        add_filter( 'beky_cachepilot_full_page_cache_honor_donotcachepage', [ $this, 'filterHonorDonotcachepage' ], 20, 2 );
        add_filter( 'beky_cachepilot_full_page_cache_should_store', [ $this, 'filterShouldStore' ], 10, 2 );
    }

    /**
     * Ignore {@see DONOTCACHEPAGE} for static standard-builder documents on normal front-end views.
     *
     * @param bool     $honor
     * @param int|null $postId
     */
    public function filterHonorDonotcachepage( bool $honor, $postId ): bool
    {
        if ( ! $honor ) {
            return false;
        }

        if ( ! defined( 'DONOTCACHEPAGE' ) || ! constant( 'DONOTCACHEPAGE' ) ) {
            return $honor;
        }

        if ( ! $this->detector->isAnyAvailable() ) {
            return $honor;
        }

        if ( $this->detector->isBuilderEditorRequest() ) {
            return $honor;
        }

        $id = is_int( $postId ) ? $postId : ( is_numeric( $postId ) ? (int) $postId : 0 );
        if ( $id < 1 ) {
            $id = $this->detector->resolveFrontendContentPostId();
        }

        if ( $id >= 1 && $this->detector->pageRequiresUncachedDelivery( $id ) ) {
            return $honor;
        }

        // WP Bakery sets DONOTCACHEPAGE site-wide for roles that can use the frontend editor, not only on VC-built pages.
        if ( $this->detector->isWpBakeryAvailable() && ! $this->detector->isWpBakeryEditorRequest() ) {
            $isStandardBuilderPage = $id >= 1 && $this->detector->isBuiltWithStandardBuilder( $id );
            if ( $isStandardBuilderPage || is_user_logged_in() ) {
                DebugLog::write(
                    'Ignoring WP Bakery DONOTCACHEPAGE for FPC | post_id=' . $id
                    . ( $isStandardBuilderPage ? ' | builders=' . $this->detector->describeBuilderForPost( $id ) : ' | logged_in=yes' )
                );

                return false;
            }
        }

        if ( $id < 1 || ! $this->detector->isBuiltWithStandardBuilder( $id ) ) {
            return $honor;
        }

        DebugLog::write(
            'Ignoring DONOTCACHEPAGE for static standard-builder FPC | post_id=' . $id
            . ' | builders=' . $this->detector->describeBuilderForPost( $id )
        );

        return false;
    }

    /**
     * @param bool   $shouldStore
     * @param string $html
     */
    public function filterShouldStore( bool $shouldStore, $html ): bool
    {
        if ( ! $shouldStore || ! is_string( $html ) || '' === $html ) {
            return $shouldStore;
        }

        if ( ! $this->detector->isWpBakeryAvailable() ) {
            return $shouldStore;
        }

        if ( $this->detector->htmlRequiresDynamicWpBakeryDelivery( $html ) ) {
            DebugLog::write( 'Skipping FPC store: WP Bakery dynamic grid/AJAX content detected in HTML' );

            return false;
        }

        return $shouldStore;
    }

    /**
     * @return array{bypass: bool, reason: string, detail: string, html_note: string}|null
     */
    public function evaluateFullPageCacheBypass(): ?array
    {
        if ( ! $this->detector->isAnyAvailable() ) {
            return null;
        }

        if ( $this->detector->isBuilderEditorRequest() ) {
            return [
                'bypass' => true,
                'reason' => CacheBypass::REASON_BUILDER_EDITOR,
                'detail' => 'standard_builder_editor_or_preview',
                'html_note' => 'standard_builder_editor_or_preview',
            ];
        }

        $postId = $this->detector->resolveFrontendContentPostId();
        if ( $postId < 1 || ! $this->detector->isBuiltWithStandardBuilder( $postId ) ) {
            return null;
        }

        if ( $this->detector->pageRequiresUncachedDelivery( $postId ) ) {
            return [
                'bypass' => true,
                'reason' => CacheBypass::REASON_BUILDER_DYNAMIC,
                'detail' => 'builders=' . $this->detector->describeBuilderForPost( $postId ) . ' | dynamic_widgets=yes',
                'html_note' => 'standard_builder_dynamic_widgets',
            ];
        }

        return null;
    }
}
