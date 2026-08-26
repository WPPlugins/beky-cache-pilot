<?php

namespace Beky\CachePilot\Assets;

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
        if ( headers_sent() || ! $this->settings->isTtfbLinkPreloadEnabled() ) {
            return;
        }

        if ( ! apply_filters( 'beky_cachepilot_send_link_preload_header', true, $html ) ) {
            return;
        }

        $url = $this->lcp->getPreloadUrlFromHtml( $html ) ?? $this->lcp->getPreloadUrl( $html );
        if ( null === $url || '' === $url ) {
            return;
        }

        $link = sprintf(
            '<%s>; rel=preload; as=image; fetchpriority=high',
            esc_url_raw( $url )
        );

        header( 'Link: ' . $link, false );
    }
}
