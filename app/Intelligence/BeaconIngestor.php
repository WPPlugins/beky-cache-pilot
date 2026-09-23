<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

/**
 * Ingests lab/RUM probe payloads into reports + vitals.
 */
final class BeaconIngestor
{
    private const MAX_SHIFTS = 25;

    /** @var string[]|null */
    private ?array $mediaHosts = null;

    private ReportRepository $reports;

    private VitalsRepository $vitals;

    private LayoutShiftClassifier $classifier;

    private PluginAttributor $attributor;

    public function __construct(
        ?ReportRepository $reports = null,
        ?VitalsRepository $vitals = null,
        ?LayoutShiftClassifier $classifier = null,
        ?PluginAttributor $attributor = null
    ) {
        $this->reports = $reports ?? new ReportRepository();
        $this->vitals = $vitals ?? new VitalsRepository();
        $this->classifier = $classifier ?? new LayoutShiftClassifier();
        $this->attributor = $attributor ?? new PluginAttributor();
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{reports: int, vitals: bool}
     */
    public function ingest( array $payload ): array
    {
        $url = (string) ( $payload['url'] ?? '' );
        $urlPath = UrlNormalizer::pathFromUrl( $url !== '' ? $url : (string) ( $payload['urlPath'] ?? '/' ) );
        $source = sanitize_key( (string) ( $payload['source'] ?? 'rum' ) );
        if ( ! in_array( $source, [ 'lab', 'rum' ], true ) ) {
            $source = 'rum';
        }

        $deviceClass = sanitize_key( (string) ( $payload['deviceClass'] ?? 'unknown' ) );
        $metrics = is_array( $payload['metrics'] ?? null ) ? $payload['metrics'] : [];

        $this->vitals->ingestSample(
            $urlPath,
            $deviceClass,
            [
                'lcp' => isset( $metrics['lcp'] ) ? (float) $metrics['lcp'] : null,
                'cls' => isset( $metrics['cls'] ) ? (float) $metrics['cls'] : null,
                'inp' => isset( $metrics['inp'] ) ? (float) $metrics['inp'] : null,
                'fcp' => isset( $metrics['fcp'] ) ? (float) $metrics['fcp'] : null,
                'ttfb' => isset( $metrics['ttfb'] ) ? (float) $metrics['ttfb'] : null,
            ],
            $source
        );

        $created = 0;

        // The beacon is public: cap how many shifts one request may store (the
        // probe itself sends at most 25).
        $shifts = is_array( $payload['layoutShifts'] ?? null ) ? array_slice( $payload['layoutShifts'], 0, self::MAX_SHIFTS ) : [];
        foreach ( $shifts as $shift ) {
            if ( ! is_array( $shift ) ) {
                continue;
            }
            $shift['node'] = $this->sanitizeNode( is_array( $shift['node'] ?? null ) ? $shift['node'] : [] );
            $created += $this->storeClsReport( $urlPath, $source, $shift ) ? 1 : 0;
        }

        $lcp = is_array( $payload['lcp'] ?? null ) ? $this->sanitizeLcp( $payload['lcp'] ) : null;
        if ( null !== $lcp ) {
            $created += $this->storeLcpReport( $urlPath, $source, $lcp, $metrics ) ? 1 : 0;
        }

        return [
            'reports' => $created,
            'vitals' => true,
            'urlPath' => $urlPath,
        ];
    }

    /**
     * Whitelist + clip the element description sent by the public probe.
     *
     * @param array<string, mixed> $node
     * @return array<string, mixed>
     */
    private function sanitizeNode( array $node ): array
    {
        return [
            'tag'      => $this->clip( $node['tag'] ?? '', 64 ),
            'id'       => $this->clip( $node['id'] ?? '', 191 ),
            'classes'  => $this->clip( $node['classes'] ?? '', 512 ),
            'selector' => $this->clip( $node['selector'] ?? '', 512 ),
            'mediaUrl' => $this->sameSiteUrl( $node['mediaUrl'] ?? '' ),
            'width'    => max( 0, min( 20000, (int) ( $node['width'] ?? 0 ) ) ),
            'height'   => max( 0, min( 20000, (int) ( $node['height'] ?? 0 ) ) ),
            'snippet'  => $this->clip( $node['snippet'] ?? '', 240 ),
        ];
    }

    /**
     * Whitelist + clip the LCP element description. The media URL and srcset feed
     * a front-end preload tag, so only this site's own hosts are kept.
     *
     * @param array<string, mixed> $lcp
     * @return array<string, mixed>
     */
    private function sanitizeLcp( array $lcp ): array
    {
        return [
            'type'       => sanitize_key( (string) ( $lcp['type'] ?? 'image' ) ),
            'tag'        => $this->clip( $lcp['tag'] ?? '', 64 ),
            'id'         => $this->clip( $lcp['id'] ?? '', 191 ),
            'classes'    => $this->clip( $lcp['classes'] ?? '', 512 ),
            'selector'   => $this->clip( $lcp['selector'] ?? '', 512 ),
            'url'        => $this->sameSiteUrl( $lcp['url'] ?? '' ),
            'srcset'     => $this->sameSiteSrcset( $lcp['srcset'] ?? '' ),
            'size'       => max( 0.0, (float) ( $lcp['size'] ?? 0 ) ),
            'renderTime' => max( 0.0, (float) ( $lcp['renderTime'] ?? 0 ) ),
            'loadTime'   => max( 0.0, (float) ( $lcp['loadTime'] ?? 0 ) ),
        ];
    }

    /**
     * @param mixed $value
     */
    private function clip( $value, int $max ): string
    {
        if ( ! is_scalar( $value ) ) {
            return '';
        }

        return substr( sanitize_text_field( (string) $value ), 0, $max );
    }

    /**
     * @param mixed $url
     */
    private function sameSiteUrl( $url ): string
    {
        if ( ! is_string( $url ) || '' === $url || strlen( $url ) > 2048 ) {
            return '';
        }

        $url = esc_url_raw( $url, [ 'http', 'https' ] );
        $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
        if ( '' === $host ) {
            return '';
        }

        return in_array( $host, $this->allowedMediaHosts(), true ) ? $url : '';
    }

    /**
     * @param mixed $srcset
     */
    private function sameSiteSrcset( $srcset ): string
    {
        if ( ! is_string( $srcset ) || '' === $srcset ) {
            return '';
        }

        $kept = [];
        foreach ( array_slice( explode( ',', substr( $srcset, 0, 4096 ) ), 0, 20 ) as $candidate ) {
            $parts = preg_split( '/\s+/', trim( $candidate ) );
            $url = $this->sameSiteUrl( (string) ( $parts[0] ?? '' ) );
            if ( '' === $url ) {
                continue;
            }
            $descriptor = isset( $parts[1] ) && preg_match( '/^\d+(?:\.\d+)?[wx]$/', $parts[1] ) ? ' ' . $parts[1] : '';
            $kept[] = $url . $descriptor;
        }

        return implode( ', ', $kept );
    }

    /**
     * Hosts whose media may be reported as an LCP target. Defaults to this site's
     * own hosts; CDN hosts can be added via the filter.
     *
     * @return string[]
     */
    private function allowedMediaHosts(): array
    {
        if ( null === $this->mediaHosts ) {
            $hosts = [
                (string) wp_parse_url( home_url(), PHP_URL_HOST ),
                (string) wp_parse_url( site_url(), PHP_URL_HOST ),
                (string) wp_parse_url( content_url(), PHP_URL_HOST ),
            ];
            $hosts = (array) apply_filters( 'beky_cachepilot_intelligence_media_hosts', $hosts );
            $this->mediaHosts = array_values( array_unique( array_filter( array_map( 'strtolower', array_map( 'strval', $hosts ) ) ) ) );
        }

        return $this->mediaHosts;
    }

    /**
     * @param array<string, mixed> $shift
     */
    private function storeClsReport( string $urlPath, string $source, array $shift ): bool
    {
        $value = (float) ( $shift['value'] ?? 0 );
        if ( $value <= 0 ) {
            return false;
        }

        $node = is_array( $shift['node'] ?? null ) ? $shift['node'] : [];
        $classified = $this->classifier->classify( $node + [ 'value' => $value ] );
        $category = (string) ( $classified['category'] ?? 'injected_scripts' );
        $fix = (string) ( $classified['suggested_fix'] ?? $classified['fix'] ?? 'recommend_only' );
        $plugin = $this->attributor->attribute( $node );

        $selector = (string) ( $node['selector'] ?? '' );
        $fingerprint = substr(
            hash(
                'sha256',
                $urlPath . '|cls|' . $selector . '|' . (string) ( $node['tag'] ?? '' ) . '|' . $category
            ),
            0,
            40
        );

        $this->reports->upsert(
            [
                'url_path' => $urlPath,
                'report_type' => 'cls',
                'source' => $source,
                'score' => $value,
                'element_tag' => (string) ( $node['tag'] ?? '' ),
                'element_selector' => $selector,
                'element_id' => (string) ( $node['id'] ?? '' ),
                'element_classes' => (string) ( $node['classes'] ?? '' ),
                'media_url' => (string) ( $node['mediaUrl'] ?? '' ),
                'category' => $category,
                'plugin_guess' => $plugin,
                'suggested_fix' => $fix,
                'status' => 'open',
                'fingerprint' => $fingerprint,
                'payload' => [
                    'node' => $node,
                    'hadRecentInput' => ! empty( $shift['hadRecentInput'] ),
                ],
            ]
        );

        return true;
    }

    /**
     * @param array<string, mixed> $lcp
     * @param array<string, mixed> $metrics
     */
    private function storeLcpReport( string $urlPath, string $source, array $lcp, array $metrics ): bool
    {
        $url = (string) ( $lcp['url'] ?? '' );
        $tag = strtolower( (string) ( $lcp['tag'] ?? '' ) );
        $type = sanitize_key( (string) ( $lcp['type'] ?? 'image' ) );
        $selector = (string) ( $lcp['selector'] ?? '' );
        $plugin = $this->attributor->attribute( $lcp );

        $fingerprint = substr( hash( 'sha256', $urlPath . '|lcp|' . $type . '|' . $url . '|' . $selector ), 0, 40 );

        $this->reports->upsert(
            [
                'url_path' => $urlPath,
                'report_type' => 'lcp',
                'source' => $source,
                'score' => isset( $metrics['lcp'] ) ? (float) $metrics['lcp'] : (float) ( $lcp['renderTime'] ?? 0 ),
                'element_tag' => $tag,
                'element_selector' => $selector,
                'element_id' => (string) ( $lcp['id'] ?? '' ),
                'element_classes' => (string) ( $lcp['classes'] ?? '' ),
                'media_url' => $url,
                'category' => $type,
                'plugin_guess' => $plugin,
                'suggested_fix' => in_array( $type, [ 'image', 'background', 'video', 'slider' ], true )
                    ? 'optimize_lcp'
                    : 'recommend_only',
                'status' => 'open',
                'fingerprint' => $fingerprint,
                'payload' => $lcp,
            ]
        );

        return true;
    }
}
