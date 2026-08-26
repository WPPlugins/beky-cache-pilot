<?php

namespace Beky\CachePilot\Assets\Images;

use Beky\CachePilot\Assets\AssetSettings;

/**
 * Scans HTML for oversized images and estimates potential byte savings.
 */
final class OversizedImageScanner
{
    private AssetSettings $settings;

    public function __construct( ?AssetSettings $settings = null )
    {
        $this->settings = $settings ?? new AssetSettings();
    }

    /**
     * @return array{
     *   scannedUrl: string,
     *   items: list<array<string, mixed>>,
     *   totalPotentialSavingsBytes: int,
     *   oversizedCount: int
     * }
     */
    public function scanHtml( string $html, string $pageUrl = '' ): array
    {
        $processor = new ResponsiveImageTagProcessor( $this->settings, true );
        $items = [];
        $seen = [];

        if ( '' === trim( $html ) || false === stripos( $html, '<img' ) ) {
            return $this->buildResult( $pageUrl, $items );
        }

        preg_replace_callback(
            '/<img\b([^>]*?)>/i',
            static function ( array $match ) use ( $processor, &$items, &$seen ) {
                $result = $processor->processAttributes( (string) $match[1] );
                $report = $result['report'];
                if ( ! is_array( $report ) ) {
                    return $match[0];
                }

                $key = md5( (string) ( $report['url'] ?? '' ) );
                if ( isset( $seen[ $key ] ) ) {
                    return $match[0];
                }

                $seen[ $key ] = true;
                $items[] = $report;

                return $match[0];
            },
            $html
        );

        return $this->buildResult( $pageUrl, $items );
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return array{
     *   scannedUrl: string,
     *   items: list<array<string, mixed>>,
     *   totalPotentialSavingsBytes: int,
     *   oversizedCount: int
     * }
     */
    private function buildResult( string $pageUrl, array $items ): array
    {
        $total = 0;
        foreach ( $items as $item ) {
            $total += (int) ( $item['potentialSavingsBytes'] ?? 0 );
        }

        return [
            'scannedUrl' => $pageUrl,
            'items' => array_values( $items ),
            'totalPotentialSavingsBytes' => $total,
            'oversizedCount' => count( $items ),
        ];
    }
}
