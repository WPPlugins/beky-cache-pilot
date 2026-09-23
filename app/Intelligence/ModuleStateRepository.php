<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

/**
 * Applied module instances + baseline metrics (Phase 9 scaffold).
 */
final class ModuleStateRepository
{
    /**
     * @param array<string, mixed> $row
     */
    public function recordApply( array $row ): int
    {
        global $wpdb;

        $table = Schema::tableModuleState();
        $now = current_time( 'mysql', true );

        $data = [
            'module_id' => sanitize_key( (string) ( $row['module_id'] ?? '' ) ),
            'report_id' => (int) ( $row['report_id'] ?? 0 ),
            'url_path' => (string) ( $row['url_path'] ?? '/' ),
            'status' => sanitize_key( (string) ( $row['status'] ?? 'applied' ) ),
            'rollback_payload' => wp_json_encode( $row['rollback_payload'] ?? [] ),
            'baseline_lcp' => $row['baseline_lcp'] ?? null,
            'baseline_cls' => $row['baseline_cls'] ?? null,
            'baseline_fcp' => $row['baseline_fcp'] ?? null,
            'baseline_inp' => $row['baseline_inp'] ?? null,
            'baseline_ttfb' => $row['baseline_ttfb'] ?? null,
            'verification_status' => sanitize_key( (string) ( $row['verification_status'] ?? 'pending' ) ),
            'meta_json' => wp_json_encode( $row['meta'] ?? [] ),
            'applied_at' => $now,
            'updated_at' => $now,
        ];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert.
        $wpdb->insert( $table, $data );

        return (int) $wpdb->insert_id;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActiveForReport( int $reportId ): ?array
    {
        global $wpdb;
        $table = Schema::tableModuleState();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; values + table via prepare/%i.
        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE report_id = %d AND status = %s ORDER BY id DESC LIMIT 1',
                $table,
                $reportId,
                'applied'
            ),
            ARRAY_A
        );

        return is_array( $row ) ? $this->hydrate( $row ) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForUrl( string $urlPath ): array
    {
        global $wpdb;
        $table = Schema::tableModuleState();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; values + table via prepare/%i.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE url_path = %s ORDER BY applied_at DESC LIMIT 100',
                $table,
                $urlPath
            ),
            ARRAY_A
        );

        if ( ! is_array( $rows ) ) {
            return [];
        }

        return array_map( [ $this, 'hydrate' ], $rows );
    }

    public function markRolledBack( int $id ): bool
    {
        global $wpdb;
        $table = Schema::tableModuleState();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
        return false !== $wpdb->update(
            $table,
            [
                'status' => 'rolled_back',
                'verification_status' => 'rolled_back',
                'updated_at' => current_time( 'mysql', true ),
            ],
            [ 'id' => $id ]
        );
    }

    /**
     * Store post-apply metrics when available (Phase 9 will compare).
     *
     * @param array{lcp?: ?float, cls?: ?float, fcp?: ?float, inp?: ?float, ttfb?: ?float} $metrics
     */
    public function recordPostMetrics( int $id, array $metrics ): bool
    {
        global $wpdb;
        $table = Schema::tableModuleState();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
        return false !== $wpdb->update(
            $table,
            [
                'post_lcp' => $metrics['lcp'] ?? null,
                'post_cls' => $metrics['cls'] ?? null,
                'post_fcp' => $metrics['fcp'] ?? null,
                'post_inp' => $metrics['inp'] ?? null,
                'post_ttfb' => $metrics['ttfb'] ?? null,
                'verification_status' => 'pending',
                'updated_at' => current_time( 'mysql', true ),
            ],
            [ 'id' => $id ]
        );
    }

    /**
     * @return array{fix_id: string, css: string}[] CSS blobs to inject for applied measured-CLS fixes.
     */
    public function activeClsCssForPath( string $urlPath ): array
    {
        $rows = $this->listForUrl( $urlPath );
        $out = [];

        foreach ( $rows as $row ) {
            if ( 'applied' !== ( $row['status'] ?? '' ) ) {
                continue;
            }
            if ( 'measured_cls_fix' !== ( $row['module_id'] ?? '' ) ) {
                continue;
            }

            $payload = $row['rollback_payload'] ?? [];
            $css = is_array( $payload ) ? (string) ( $payload['css'] ?? '' ) : '';
            $fixId = is_array( $payload ) ? (string) ( $payload['fix_id'] ?? '' ) : '';
            if ( '' === $css ) {
                continue;
            }

            $out[] = [
                'fix_id' => $fixId,
                'css' => $css,
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate( array $row ): array
    {
        $row['id'] = (int) ( $row['id'] ?? 0 );
        $row['report_id'] = (int) ( $row['report_id'] ?? 0 );

        $rollback = [];
        if ( ! empty( $row['rollback_payload'] ) ) {
            $decoded = json_decode( (string) $row['rollback_payload'], true );
            $rollback = is_array( $decoded ) ? $decoded : [];
        }
        $row['rollback_payload'] = $rollback;

        $meta = [];
        if ( ! empty( $row['meta_json'] ) ) {
            $decoded = json_decode( (string) $row['meta_json'], true );
            $meta = is_array( $decoded ) ? $decoded : [];
        }
        $row['meta'] = $meta;

        return $row;
    }
}
