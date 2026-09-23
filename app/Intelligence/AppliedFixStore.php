<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

/**
 * Stores applied measured-CLS CSS in options (keyed by URL path) for HTML injection.
 */
final class AppliedFixStore
{
    private const OPTION = 'beky_cachepilot_intel_applied_fixes';

    /**
     * @return array<string, list<array{report_id: int, fix_id: string, css: string, selector: string}>>
     */
    public function all(): array
    {
        $raw = get_option( self::OPTION, [] );

        return is_array( $raw ) ? $raw : [];
    }

    /**
     * @return list<array{report_id: int, fix_id: string, css: string, selector: string}>
     */
    public function forPath( string $urlPath ): array
    {
        $all = $this->all();

        return isset( $all[ $urlPath ] ) && is_array( $all[ $urlPath ] ) ? array_values( $all[ $urlPath ] ) : [];
    }

    /**
     * @param array{report_id: int, fix_id: string, css: string, selector: string} $fix
     */
    public function add( string $urlPath, array $fix ): void
    {
        $all = $this->all();
        if ( ! isset( $all[ $urlPath ] ) || ! is_array( $all[ $urlPath ] ) ) {
            $all[ $urlPath ] = [];
        }

        $reportId = (int) ( $fix['report_id'] ?? 0 );
        $filtered = [];
        foreach ( $all[ $urlPath ] as $existing ) {
            if ( ! is_array( $existing ) ) {
                continue;
            }
            if ( (int) ( $existing['report_id'] ?? 0 ) === $reportId ) {
                continue;
            }
            $filtered[] = $existing;
        }

        $filtered[] = [
            'report_id' => $reportId,
            'fix_id' => sanitize_key( (string) ( $fix['fix_id'] ?? '' ) ),
            'css' => (string) ( $fix['css'] ?? '' ),
            'selector' => sanitize_text_field( (string) ( $fix['selector'] ?? '' ) ),
        ];

        $all[ $urlPath ] = $filtered;
        update_option( self::OPTION, $all, false );
    }

    public function remove( string $urlPath, int $reportId ): void
    {
        $all = $this->all();
        if ( ! isset( $all[ $urlPath ] ) || ! is_array( $all[ $urlPath ] ) ) {
            return;
        }

        $all[ $urlPath ] = array_values(
            array_filter(
                $all[ $urlPath ],
                static function ( $item ) use ( $reportId ): bool {
                    return is_array( $item ) && (int) ( $item['report_id'] ?? 0 ) !== $reportId;
                }
            )
        );

        if ( [] === $all[ $urlPath ] ) {
            unset( $all[ $urlPath ] );
        }

        update_option( self::OPTION, $all, false );
    }

    public static function deleteOption(): void
    {
        delete_option( self::OPTION );
    }
}
