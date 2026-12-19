<?php

namespace Beky\CachePilot\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Database cleanup: old revisions (keeping the newest N per post), auto-drafts,
 * trashed posts, spam and trashed comments, expired transients and post meta left
 * behind by deleted posts. Works in batches through WordPress's own delete functions
 * so other plugins' cleanup hooks still run.
 */
final class DatabaseCleaner
{
    public const CRON_HOOK = 'beky_cachepilot_db_cleanup';

    public const ITEMS = [ 'revisions', 'auto_drafts', 'trashed_posts', 'spam_comments', 'trashed_comments', 'expired_transients', 'orphan_postmeta', 'optimize_tables' ];

    private const BATCH = 500;

    public function register(): void
    {
        add_filter( 'cron_schedules', [ $this, 'addSchedules' ] );
        add_action( self::CRON_HOOK, [ $this, 'runScheduled' ] );
        add_action( 'init', [ $this, 'ensureSchedule' ], 30 );
    }

    /**
     * @param mixed $schedules
     * @return array<string, mixed>
     */
    public function addSchedules( $schedules ): array
    {
        $schedules = is_array( $schedules ) ? $schedules : [];
        if ( ! isset( $schedules['beky_monthly'] ) ) {
            $schedules['beky_monthly'] = [ 'interval' => 30 * DAY_IN_SECONDS, 'display' => __( 'Once a month (Cache Pilot)', 'beky-cache-pilot' ) ];
        }

        return $schedules;
    }

    public function ensureSchedule(): void
    {
        $schedule = $this->schedule();
        $next = wp_next_scheduled( self::CRON_HOOK );
        $current = $next ? wp_get_schedule( self::CRON_HOOK ) : false;
        $wanted = 'weekly' === $schedule ? 'weekly' : ( 'monthly' === $schedule ? 'beky_monthly' : false );

        if ( false === $wanted ) {
            if ( $next ) {
                wp_clear_scheduled_hook( self::CRON_HOOK );
            }

            return;
        }

        if ( $current !== $wanted ) {
            wp_clear_scheduled_hook( self::CRON_HOOK );
            wp_schedule_event( time() + HOUR_IN_SECONDS, $wanted, self::CRON_HOOK );
        }
    }

    public static function clearSchedule(): void
    {
        wp_clear_scheduled_hook( self::CRON_HOOK );
    }

    public function runScheduled(): void
    {
        // Scheduled runs never optimize tables (that can lock them on large sites).
        $this->clean( array_diff( self::ITEMS, [ 'optimize_tables' ] ) );
    }

    private function schedule(): string
    {
        $settings = get_option( 'beky_cachepilot_settings', [] );

        return is_array( $settings ) && isset( $settings['db_cleanup_schedule'] ) ? (string) $settings['db_cleanup_schedule'] : 'off';
    }

    private function keepRevisions(): int
    {
        $settings = get_option( 'beky_cachepilot_settings', [] );

        return is_array( $settings ) && isset( $settings['db_cleanup_keep_revisions'] ) ? max( 0, (int) $settings['db_cleanup_keep_revisions'] ) : 5;
    }

    /**
     * How much each item would remove.
     *
     * @return array<string, int|null> null = not applicable here.
     */
    public function counts(): array
    {
        global $wpdb;

        $keep = $this->keepRevisions();
        $revisions = 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $parents = $wpdb->get_results( $wpdb->prepare( "SELECT post_parent, COUNT(*) AS c FROM {$wpdb->posts} WHERE post_type = 'revision' GROUP BY post_parent HAVING c > %d", $keep ) );
        foreach ( (array) $parents as $row ) {
            $revisions += (int) $row->c - $keep;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery
        return [
            'revisions' => $revisions,
            'auto_drafts' => count( $this->oldAutoDraftIds( PHP_INT_MAX ) ),
            'trashed_posts' => count( $this->expiredTrashIds( PHP_INT_MAX ) ),
            'spam_comments' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'" ),
            'trashed_comments' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'" ),
            'expired_transients' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) ),
            'orphan_postmeta' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" ),
            'optimize_tables' => $this->canOptimize() ? count( $this->coreTables() ) : null,
        ];
        // phpcs:enable WordPress.DB.DirectDatabaseQuery
    }

    /**
     * Remove up to one batch per item.
     *
     * @param string[] $items
     * @return array<string, int> Rows/items removed (tables optimized) per item.
     */
    public function clean( array $items ): array
    {
        global $wpdb;

        $items = array_values( array_intersect( $items, self::ITEMS ) );
        $done = [];

        foreach ( $items as $item ) {
            switch ( $item ) {
                case 'revisions':
                    $done[ $item ] = $this->cleanRevisions();
                    break;
                case 'auto_drafts':
                    $done[ $item ] = $this->deletePosts( $this->oldAutoDraftIds( self::BATCH ) );
                    break;
                case 'trashed_posts':
                    $done[ $item ] = $this->deletePosts( $this->expiredTrashIds( self::BATCH ) );
                    break;
                case 'spam_comments':
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                    $done[ $item ] = $this->deleteComments( (array) $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = 'spam' LIMIT %d", self::BATCH ) ) );
                    break;
                case 'trashed_comments':
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                    // Only comments trashed on their own: 'post-trashed' comments belong to a
                    // trashed post and come back when it is restored.
                    $done[ $item ] = $this->deleteComments( (array) $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = 'trash' LIMIT %d", self::BATCH ) ) );
                    break;
                case 'expired_transients':
                    $before = $this->counts()['expired_transients'];
                    delete_expired_transients( true );
                    $done[ $item ] = max( 0, (int) $before - (int) $this->counts()['expired_transients'] );
                    break;
                case 'orphan_postmeta':
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                    $ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT pm.meta_id FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL LIMIT %d", self::BATCH ) );
                    $ids = array_map( 'intval', $ids );
                    if ( [] !== $ids ) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integer list.
                        $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_id IN (" . implode( ',', $ids ) . ')' );
                    }
                    $done[ $item ] = count( $ids );
                    break;
                case 'optimize_tables':
                    $done[ $item ] = $this->optimizeTables();
                    break;
            }
        }

        update_option( 'beky_cachepilot_db_cleanup_last', [ 'time' => time(), 'done' => $done ], false );

        return $done;
    }

    /**
     * Auto-drafts older than a week, as WordPress's own wp_delete_auto_drafts(): a
     * newer one may be an editor screen that is open right now.
     *
     * @return int[]
     */
    private function oldAutoDraftIds( int $limit ): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_date < %s LIMIT %d",
            gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ),
            min( $limit, 1000000 )
        ) ) );
    }

    /**
     * Trash older than EMPTY_TRASH_DAYS (30 by default), as WordPress empties it, so a
     * post trashed by mistake can still be restored.
     *
     * @return int[]
     */
    private function expiredTrashIds( int $limit ): array
    {
        global $wpdb;

        $days = defined( 'EMPTY_TRASH_DAYS' ) ? max( 0, (int) EMPTY_TRASH_DAYS ) : 30;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_trash_meta_time'
             WHERE p.post_status = 'trash' AND CAST(m.meta_value AS UNSIGNED) < %d LIMIT %d",
            time() - $days * DAY_IN_SECONDS,
            min( $limit, 1000000 )
        ) ) );
    }

    private function cleanRevisions(): int
    {
        global $wpdb;

        $keep = $this->keepRevisions();
        $deleted = 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $parents = $wpdb->get_col( $wpdb->prepare( "SELECT post_parent FROM {$wpdb->posts} WHERE post_type = 'revision' GROUP BY post_parent HAVING COUNT(*) > %d", $keep ) );

        foreach ( (array) $parents as $parentId ) {
            $revisions = wp_get_post_revisions( (int) $parentId, [ 'order' => 'DESC', 'orderby' => 'date ID', 'check_enabled' => false ] );
            foreach ( array_slice( array_values( $revisions ), $keep ) as $revision ) {
                if ( wp_delete_post_revision( $revision ) ) {
                    ++$deleted;
                }
                if ( $deleted >= self::BATCH ) {
                    return $deleted;
                }
            }
        }

        return $deleted;
    }

    /**
     * @param array<int|string> $ids
     */
    private function deletePosts( array $ids ): int
    {
        $deleted = 0;
        foreach ( $ids as $id ) {
            if ( wp_delete_post( (int) $id, true ) ) {
                ++$deleted;
            }
        }

        return $deleted;
    }

    /**
     * @param array<int|string> $ids
     */
    private function deleteComments( array $ids ): int
    {
        $deleted = 0;
        foreach ( $ids as $id ) {
            if ( wp_delete_comment( (int) $id, true ) ) {
                ++$deleted;
            }
        }

        return $deleted;
    }

    private function canOptimize(): bool
    {
        global $wpdb;

        if ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) {
            return false;
        }

        return is_object( $wpdb ) && method_exists( $wpdb, 'db_server_info' ) && false === stripos( (string) $wpdb->db_server_info(), 'sqlite' );
    }

    /**
     * @return string[]
     */
    private function coreTables(): array
    {
        global $wpdb;

        return [ $wpdb->posts, $wpdb->postmeta, $wpdb->comments, $wpdb->commentmeta, $wpdb->options, $wpdb->terms, $wpdb->term_taxonomy, $wpdb->term_relationships, $wpdb->termmeta ];
    }

    private function optimizeTables(): int
    {
        global $wpdb;

        if ( ! $this->canOptimize() ) {
            return 0;
        }

        $done = 0;
        foreach ( $this->coreTables() as $table ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table names.
            if ( false !== $wpdb->query( "OPTIMIZE TABLE `{$table}`" ) ) {
                ++$done;
            }
        }

        return $done;
    }
}
