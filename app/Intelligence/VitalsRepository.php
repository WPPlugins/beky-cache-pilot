<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

/**
 * Aggregated Core Web Vitals per URL path.
 */
final class VitalsRepository
{
    /**
     * @param array<string, mixed> $sample Single beacon / lab sample metrics.
     */
    public function ingestSample( string $urlPath, string $deviceClass, array $sample, string $source = 'rum' ): void
    {
        global $wpdb;

        $table = Schema::tableVitals();
        $deviceClass = sanitize_key( $deviceClass ?: 'unknown' );
        $now = current_time( 'mysql', true );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; values + table via prepare/%i.
        $existing = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE url_path = %s AND device_class = %s LIMIT 1',
                $table,
                $urlPath,
                $deviceClass
            ),
            ARRAY_A
        );

        $count = is_array( $existing ) ? (int) $existing['sample_count'] : 0;
        $nextCount = $count + 1;

        $metrics = [ 'lcp', 'cls', 'inp', 'fcp', 'ttfb' ];
        $data = [
            'url_path' => $urlPath,
            'device_class' => $deviceClass,
            'sample_count' => $nextCount,
            'last_seen' => $now,
            'updated_at' => $now,
        ];

        foreach ( $metrics as $metric ) {
            $value = isset( $sample[ $metric ] ) ? (float) $sample[ $metric ] : null;
            $p50Key = $metric . '_p50';
            $p75Key = $metric . '_p75';

            $prevP50 = is_array( $existing ) && null !== $existing[ $p50Key ] ? (float) $existing[ $p50Key ] : null;
            $prevP75 = is_array( $existing ) && null !== $existing[ $p75Key ] ? (float) $existing[ $p75Key ] : null;

            if ( null === $value ) {
                $data[ $p50Key ] = $prevP50;
                $data[ $p75Key ] = $prevP75;
                continue;
            }

            $data[ $p50Key ] = null === $prevP50 ? $value : ( $prevP50 * 0.7 + $value * 0.3 );
            $data[ $p75Key ] = null === $prevP75 ? $value : ( $prevP75 * 0.55 + $value * 0.45 );
        }

        if ( 'lab' === $source ) {
            $data['last_lab_json'] = wp_json_encode( $sample );
        } elseif ( is_array( $existing ) && ! empty( $existing['last_lab_json'] ) ) {
            $data['last_lab_json'] = $existing['last_lab_json'];
        }

        if ( is_array( $existing ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
            $wpdb->update( $table, $data, [ 'id' => (int) $existing['id'] ] );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert.
            $wpdb->insert( $table, $data );
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get( string $urlPath, string $deviceClass = 'unknown' ): ?array
    {
        global $wpdb;
        $table = Schema::tableVitals();
        $deviceClass = sanitize_key( $deviceClass ?: 'unknown' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; values + table via prepare/%i.
        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE url_path = %s AND device_class = %s LIMIT 1',
                $table,
                $urlPath,
                $deviceClass
            ),
            ARRAY_A
        );

        if ( ! is_array( $row ) && 'unknown' !== $deviceClass ) {
            return $this->get( $urlPath, 'unknown' );
        }

        return is_array( $row ) ? $this->hydrate( $row ) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listRecent( int $limit = 50 ): array
    {
        global $wpdb;
        $table = Schema::tableVitals();
        $limit = max( 1, min( 200, $limit ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; values + table via prepare/%i.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i ORDER BY last_seen DESC LIMIT %d',
                $table,
                $limit
            ),
            ARRAY_A
        );

        if ( ! is_array( $rows ) ) {
            return [];
        }

        return array_map( [ $this, 'hydrate' ], $rows );
    }

    /**
     * Snapshot for Phase 9 baseline storage.
     *
     * @return array{lcp: ?float, cls: ?float, fcp: ?float, inp: ?float, ttfb: ?float}
     */
    public function snapshot( string $urlPath ): array
    {
        $row = $this->get( $urlPath );

        return [
            'lcp' => is_array( $row ) ? ( isset( $row['lcp_p75'] ) ? (float) $row['lcp_p75'] : null ) : null,
            'cls' => is_array( $row ) ? ( isset( $row['cls_p75'] ) ? (float) $row['cls_p75'] : null ) : null,
            'fcp' => is_array( $row ) ? ( isset( $row['fcp_p75'] ) ? (float) $row['fcp_p75'] : null ) : null,
            'inp' => is_array( $row ) ? ( isset( $row['inp_p75'] ) ? (float) $row['inp_p75'] : null ) : null,
            'ttfb' => is_array( $row ) ? ( isset( $row['ttfb_p75'] ) ? (float) $row['ttfb_p75'] : null ) : null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate( array $row ): array
    {
        $row['id'] = (int) ( $row['id'] ?? 0 );
        $row['sample_count'] = (int) ( $row['sample_count'] ?? 0 );
        if ( ! empty( $row['last_lab_json'] ) ) {
            $decoded = json_decode( (string) $row['last_lab_json'], true );
            $row['last_lab'] = is_array( $decoded ) ? $decoded : null;
        } else {
            $row['last_lab'] = null;
        }

        return $row;
    }
}
