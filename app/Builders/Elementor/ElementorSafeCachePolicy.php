<?php

namespace Beky\CachePilot\Builders\Elementor;

use Beky\CachePilot\Cache\Page\CacheBypass;
use Beky\CachePilot\Contracts\PageBuilderCachePolicyInterface;
use Beky\CachePilot\Helpers\DebugLog;

/**
 * Elementor-aware full page cache rules: allow static Elementor documents, bypass only when truly dynamic.
 */
final class ElementorSafeCachePolicy implements PageBuilderCachePolicyInterface
{
    private ElementorDetector $detector;

    private ElementorDynamicContentScanner $scanner;

    public function __construct( ElementorDetector $detector, ElementorDynamicContentScanner $scanner )
    {
        $this->detector = $detector;
        $this->scanner = $scanner;
    }

    public function register(): void
    {
        add_filter( 'beky_cachepilot_full_page_cache_honor_donotcachepage', [ $this, 'filterHonorDonotcachepage' ], 10, 2 );
    }

    /**
     * When {@see DONOTCACHEPAGE} is true, allow Beky CachePilot to ignore it for cache eligibility only if the
     * document is Elementor-built, synchronously scanned, and has no dynamic triggers.
     *
     * @param bool    $honor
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

        $id = is_int( $postId ) ? $postId : ( is_numeric( $postId ) ? (int) $postId : 0 );
        if ( $id < 1 ) {
            return $honor;
        }

        if ( ! $this->detector->isAvailable() || ! $this->detector->isBuiltWithElementor( $id ) ) {
            return $honor;
        }

        $flags = $this->scanner->ensureFlagsForRequest( $id );
        if ( $this->scanner->pageRequiresUncachedDelivery( $id ) ) {
            return true;
        }

        if ( ! empty( $flags ) ) {
            DebugLog::write(
                'Ignoring DONOTCACHEPAGE for static Elementor FPC | post_id=' . $id
                . ' | triggers=' . $this->scanner->describeDynamicTriggers( $flags )
            );
        }

        return false;
    }

    /**
     * @return array{bypass: bool, reason: string, detail: string, html_note: string}|null Null when this policy does not require a bypass.
     */
    public function evaluateFullPageCacheBypass(): ?array
    {
        if ( ! $this->detector->isAvailable() ) {
            return null;
        }

        if ( $this->detector->isEditorOrPreviewRequest() || $this->detector->isEditMode() || $this->detector->isPreviewMode() ) {
            return [
                'bypass' => true,
                'reason' => CacheBypass::REASON_ELEMENTOR_EDITOR,
                'detail' => 'elementor_editor_or_preview',
                'html_note' => 'elementor_editor_or_preview',
            ];
        }

        $postId = $this->detector->resolveFrontendContentPostId();
        if ( $postId < 1 || ! $this->detector->isElementorFrontendPage( $postId ) ) {
            return null;
        }

        $flags = $this->scanner->ensureFlagsForRequest( $postId );

        if ( $this->scanner->pageRequiresUncachedDelivery( $postId ) ) {
            $triggers = $this->scanner->describeDynamicTriggers( $flags );
            $widgets = ! empty( $flags['widgets'] ) && is_array( $flags['widgets'] )
                ? implode( ',', array_slice( $flags['widgets'], 0, 40 ) )
                : '';

            return [
                'bypass' => true,
                'reason' => CacheBypass::REASON_ELEMENTOR_DYNAMIC,
                'detail' => 'triggers=' . $triggers . ( '' !== $widgets ? ' | widgets=' . $widgets : '' ),
                'html_note' => $triggers . ( '' !== $widgets ? ' | ' . $widgets : '' ),
            ];
        }

        return null;
    }
}
