<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for intelligence reports (CLS / LCP attribution).
 */
final class ReportRepository
{
    /**
     * @param array<string, mixed> $row
     * @return int Inserted / updated id.
     */
    public function upsert( array $row ): int
    {
        global $wpdb;

        $table = Schema::tableReports();
        $now = current_time( 'mysql', true );
        $fingerprint = (string) ( $row['fingerprint'] ?? '' );
        $urlPath = (string) ( $row['url_path'] ?? '/' );
        $type = (string) ( $row['report_type'] ?? '' );

        $existingId = 0;
        if ( '' !== $fingerprint ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; values + table via prepare/%i.
            $existingId = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT id FROM %i WHERE fingerprint = %s AND url_path = %s AND report_type = %s LIMIT 1',
                    $table,
                    $fingerprint,
                    $urlPath,
                    $type
                )
            );
        }

        $data = [
            'url_path' => $urlPath,
            'report_type' => $type,
            'source' => sanitize_key( (string) ( $row['source'] ?? 'lab' ) ),
            'score' => (float) ( $row['score'] ?? 0 ),
            'element_tag' => sanitize_text_field( (string) ( $row['element_tag'] ?? '' ) ),
            'element_selector' => sanitize_text_field( (string) ( $row['element_selector'] ?? '' ) ),
            'element_id' => sanitize_text_field( (string) ( $row['element_id'] ?? '' ) ),
            'element_classes' => sanitize_text_field( (string) ( $row['element_classes'] ?? '' ) ),
            'media_url' => esc_url_raw( (string) ( $row['media_url'] ?? '' ) ),
            'category' => sanitize_key( (string) ( $row['category'] ?? '' ) ),
            'plugin_guess' => sanitize_text_field( (string) ( $row['plugin_guess'] ?? '' ) ),
            'suggested_fix' => sanitize_key( (string) ( $row['suggested_fix'] ?? '' ) ),
            'status' => sanitize_key( (string) ( $row['status'] ?? 'open' ) ),
            'fingerprint' => sanitize_text_field( $fingerprint ),
            'payload' => wp_json_encode( is_array( $row['payload'] ?? null ) ? $row['payload'] : ( $row['payload'] ?? [] ) ),
            'updated_at' => $now,
        ];

        if ( $existingId > 0 ) {
            if ( ! isset( $row['status'] ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; values + table via prepare/%i.
                $currentStatus = (string) $wpdb->get_var(
                    $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', $table, $existingId )
                );
                if ( in_array( $currentStatus, [ 'applied', 'dismissed' ], true ) ) {
                    $data['status'] = $currentStatus;
                }
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
            $wpdb->update( $table, $data, [ 'id' => $existingId ] );

            return $existingId;
        }

        $data['created_at'] = $now;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert.
        $wpdb->insert( $table, $data );

        return (int) $wpdb->insert_id;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find( int $id ): ?array
    {
        global $wpdb;
        $table = Schema::tableReports();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; values + table via prepare/%i.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );

        return is_array( $row ) ? $this->hydrate( $row ) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByUrl( string $urlPath, string $type = '', int $limit = 100 ): array
    {
        global $wpdb;
        $table = Schema::tableReports();
        $limit = max( 1, min( 500, $limit ) );

        if ( '' !== $type ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; values + table via prepare/%i.
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE url_path = %s AND report_type = %s ORDER BY score DESC, updated_at DESC LIMIT %d',
                    $table,
                    $urlPath,
                    $type,
                    $limit
                ),
                ARRAY_A
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; values + table via prepare/%i.
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE url_path = %s ORDER BY report_type ASC, score DESC, updated_at DESC LIMIT %d',
                    $table,
                    $urlPath,
                    $limit
                ),
                ARRAY_A
            );
        }

        if ( ! is_array( $rows ) ) {
            return [];
        }

        return array_map( [ $this, 'hydrate' ], $rows );
    }

    /**
     * Fresh measured LCP for a URL (lab preferred, then rum).
     *
     * @return array<string, mixed>|null
     */
    public function latestMeasuredLcp( string $urlPath, int $maxAgeSeconds = 1209600 ): ?array
    {
        global $wpdb;
        $table = Schema::tableReports();
        $cutoff = gmdate( 'Y-m-d H:i:s', time() - max( 60, $maxAgeSeconds ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; values + table via prepare/%i.
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM %i
                WHERE url_path = %s AND report_type = %s AND updated_at >= %s
                ORDER BY FIELD(source, 'lab', 'rum'), updated_at DESC
                LIMIT 1",
                $table,
                $urlPath,
                'lcp',
                $cutoff
            ),
            ARRAY_A
        );

        return is_array( $row ) ? $this->hydrate( $row ) : null;
    }

    public function updateStatus( int $id, string $status ): bool
    {
        global $wpdb;
        $table = Schema::tableReports();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
        return false !== $wpdb->update(
            $table,
            [
                'status' => sanitize_key( $status ),
                'updated_at' => current_time( 'mysql', true ),
            ],
            [ 'id' => $id ]
        );
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate( array $row ): array
    {
        $payload = [];
        if ( ! empty( $row['payload'] ) ) {
            $decoded = json_decode( (string) $row['payload'], true );
            $payload = is_array( $decoded ) ? $decoded : [];
        }

        $row['id'] = (int) ( $row['id'] ?? 0 );
        $row['score'] = (float) ( $row['score'] ?? 0 );
        $row['payload'] = $payload;

        return $row;
    }
}
