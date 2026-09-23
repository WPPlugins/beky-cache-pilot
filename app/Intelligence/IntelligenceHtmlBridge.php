<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;
use Beky\CachePilot\Intelligence\Modules\MeasuredLcpTargetModule;

/**
 * Injects applied measured-CLS CSS and bridges measured LCP into HeroImageDetector filters.
 */
final class IntelligenceHtmlBridge
{
    private AssetSettings $settings;

    private AppliedFixStore $fixes;

    private ReportRepository $reports;

    public function __construct(
        ?AssetSettings $settings = null,
        ?AppliedFixStore $fixes = null,
        ?ReportRepository $reports = null
    ) {
        $this->settings = $settings ?? new AssetSettings();
        $this->fixes = $fixes ?? new AppliedFixStore();
        $this->reports = $reports ?? new ReportRepository();
    }

    public function register(): void
    {
        add_filter( 'beky_cachepilot_output_html', [ $this, 'injectMeasuredClsCss' ], 14, 1 );
        add_filter( 'beky_cachepilot_lcp_hero_candidate', [ $this, 'preferMeasuredLcp' ], 5, 3 );
    }

    /**
     * @param mixed $html
     */
    public function injectMeasuredClsCss( $html ): string
    {
        if ( ! is_string( $html ) || '' === $html ) {
            return (string) $html;
        }

        if ( ! $this->settings->isIntelligenceEnabled() ) {
            return $html;
        }

        if ( defined( 'BEKY_CACHEPILOT_SERVING_PAGE_CACHE' ) && BEKY_CACHEPILOT_SERVING_PAGE_CACHE ) {
            // Still inject into cached HTML on miss path; on HIT content was stored with inject.
        }

        if ( false !== stripos( $html, 'data-beky-cachepilot-measured-cls' ) ) {
            return $html;
        }

        $path = UrlNormalizer::currentPath();
        $fixes = $this->fixes->forPath( $path );
        if ( [] === $fixes ) {
            return $html;
        }

        $chunks = [];
        foreach ( $fixes as $fix ) {
            $css = trim( (string) ( $fix['css'] ?? '' ) );
            if ( '' !== $css ) {
                $chunks[] = $css;
            }
        }

        if ( [] === $chunks ) {
            return $html;
        }

        $style = sprintf(
            '<style id="beky-cachepilot-measured-cls" data-beky-cachepilot-measured-cls>%s</style>' . "\n",
            implode( '', $chunks )
        );

        if ( false === stripos( $html, '</head>' ) ) {
            return $html;
        }

        $replaced = preg_replace( '/<\/head>/i', $style . '</head>', $html, 1 );

        return is_string( $replaced ) ? $replaced : $html;
    }

    /**
     * Prefer measured / applied LCP target over heuristic hero detection.
     *
     * @param array<string, mixed>|null $candidate
     * @param mixed $html
     * @param mixed $ctx
     * @return array<string, mixed>|null
     */
    public function preferMeasuredLcp( $candidate, $html, $ctx )
    {
        if ( ! $this->settings->isIntelligenceEnabled() ) {
            return is_array( $candidate ) ? $candidate : null;
        }

        $path = UrlNormalizer::currentPath();

        $applied = MeasuredLcpTargetModule::targetForPath( $path );
        if ( is_array( $applied ) && ! empty( $applied['url'] ) ) {
            return $this->toHeroCandidate( $applied, 100 );
        }

        $fresh = $this->reports->latestMeasuredLcp( $path );
        if ( is_array( $fresh ) && ! empty( $fresh['media_url'] ) ) {
            $type = (string) ( $fresh['category'] ?? 'image' );
            if ( 'heading' === $type ) {
                return is_array( $candidate ) ? $candidate : null;
            }

            return $this->toHeroCandidate(
                [
                    'url' => $fresh['media_url'],
                    'type' => in_array( $type, [ 'background', 'video', 'slider' ], true ) ? $type : 'img',
                    'tag' => (string) ( $fresh['element_tag'] ?? '' ),
                    'srcset' => (string) ( is_array( $fresh['payload'] ?? null ) ? ( $fresh['payload']['srcset'] ?? '' ) : '' ),
                    'source' => 'measured',
                ],
                99
            );
        }

        return is_array( $candidate ) ? $candidate : null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{url: string, tag: string, srcset: string, type: string, source: string, priority: int}
     */
    private function toHeroCandidate( array $data, int $priority ): array
    {
        $type = (string) ( $data['type'] ?? 'img' );
        if ( 'image' === $type || 'slider' === $type ) {
            $type = 'img';
        }
        if ( 'video' === $type ) {
            $type = 'img';
        }

        return [
            'url' => (string) ( $data['url'] ?? '' ),
            'tag' => (string) ( $data['tag'] ?? '' ),
            'srcset' => (string) ( $data['srcset'] ?? '' ),
            'type' => $type,
            'source' => (string) ( $data['source'] ?? 'measured' ),
            'priority' => $priority,
        ];
    }
}
