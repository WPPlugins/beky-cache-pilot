<?php

namespace Beky\CachePilot\Assets;

defined( 'ABSPATH' ) || exit;

/**
 * Sends early Link headers on full-page cache HIT so the browser discovers the LCP image sooner (TTFB window).
 */
final class TtfbOptimizer
{
    private AssetSettings $settings;

    private LcpOptimizer $lcp;

    public function __construct( AssetSettings $settings, LcpOptimizer $lcp )
    {
        $this->settings = $settings;
        $this->lcp = $lcp;
    }

    public function maybeSendLinkPreloadHeader( string $html ): void
    {
        if ( headers_sent() ) {
            return;
        }

        $link = $this->buildLinkPreloadHeader( $html );
        if ( null !== $link ) {
            header( 'Link: ' . $link, false );
        }
    }

    /**
     * The Link preload header value for a page, or null. Also stored with cached pages
     * so the early-serving drop-in sends the same header.
     */
    public function buildLinkPreloadHeader( string $html ): ?string
    {
        if ( ! $this->settings->isTtfbLinkPreloadEnabled() ) {
            return null;
        }

        if ( ! apply_filters( 'beky_cachepilot_send_link_preload_header', true, $html ) ) {
            return null;
        }

        $url = $this->lcp->getPreloadUrlFromHtml( $html ) ?? $this->lcp->getPreloadUrl( $html );
        if ( null === $url || '' === $url ) {
            return null;
        }

        return sprintf(
            '<%s>; rel=preload; as=image; fetchpriority=high',
            esc_url_raw( $url )
        );
    }
}
