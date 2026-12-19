<?php

namespace Beky\CachePilot\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Notices when WP-Cron is not running: cache warming, background server/CDN purges,
 * expiry cleanup and theme-change checks all depend on it. Reports scheduled tasks
 * that are well overdue, which happens when DISABLE_WP_CRON is set without a server
 * cron job, or when loopback requests are blocked.
 */
final class CronHealth
{
    /** A task this late means cron is not running. */
    private const OVERDUE_AFTER = HOUR_IN_SECONDS;

    public function register(): void
    {
        add_filter( 'site_status_tests', [ $this, 'addSiteHealthTest' ] );
    }

    /**
     * @param array<int|string, mixed>|null $cron For tests; WordPress's cron array when null.
     * @return array{healthy: bool, overdue: int, oldest_minutes: int, disabled: bool, message: string}
     */
    public static function check( ?array $cron = null, ?int $now = null ): array
    {
        $cron = $cron ?? ( function_exists( '_get_cron_array' ) ? (array) _get_cron_array() : [] );
        $now = $now ?? time();
        $overdue = 0;
        $oldest = 0;

        foreach ( $cron as $timestamp => $hooks ) {
            if ( ! is_numeric( $timestamp ) || ! is_array( $hooks ) ) {
                continue;
            }
            $late = $now - (int) $timestamp;
            if ( $late > self::OVERDUE_AFTER ) {
                $overdue += count( $hooks );
                $oldest = max( $oldest, $late );
            }
        }

        $disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
        $healthy = 0 === $overdue;
        $minutes = (int) floor( $oldest / MINUTE_IN_SECONDS );

        if ( $healthy ) {
            $message = __( 'Scheduled tasks are running.', 'beky-cache-pilot' );
        } elseif ( $disabled ) {
            /* translators: 1: number of tasks, 2: minutes */
            $message = sprintf( __( 'WP-Cron is disabled (DISABLE_WP_CRON) and %1$d scheduled tasks are overdue by up to %2$d minutes, so no server cron job is running it. Cache warming and background purges will not run until one is added (e.g. every 5 minutes: php wp-cron.php).', 'beky-cache-pilot' ), $overdue, $minutes );
        } else {
            /* translators: 1: number of tasks, 2: minutes */
            $message = sprintf( __( '%1$d scheduled tasks are overdue by up to %2$d minutes. WP-Cron may be blocked (loopback requests failing) or the site gets too few visits; a server cron job fixes this.', 'beky-cache-pilot' ), $overdue, $minutes );
        }

        return [
            'healthy' => $healthy,
            'overdue' => $overdue,
            'oldest_minutes' => $minutes,
            'disabled' => $disabled,
            'message' => $message,
        ];
    }

    /**
     * @param mixed $tests
     * @return array<string, mixed>
     */
    public function addSiteHealthTest( $tests ): array
    {
        $tests = is_array( $tests ) ? $tests : [];
        $tests['direct']['beky_cachepilot_cron'] = [
            'label' => __( 'Scheduled tasks run (Cache Pilot)', 'beky-cache-pilot' ),
            'test' => [ $this, 'siteHealthResult' ],
        ];

        return $tests;
    }

    /**
     * @return array<string, mixed>
     */
    public function siteHealthResult(): array
    {
        $check = self::check();

        return [
            'label' => $check['healthy'] ? __( 'Scheduled tasks are running', 'beky-cache-pilot' ) : __( 'Scheduled tasks are not running', 'beky-cache-pilot' ),
            'status' => $check['healthy'] ? 'good' : 'critical',
            'badge' => [ 'label' => __( 'Performance', 'beky-cache-pilot' ), 'color' => 'blue' ],
            'description' => '<p>' . esc_html( $check['message'] ) . '</p>',
            'actions' => '',
            'test' => 'beky_cachepilot_cron',
        ];
    }
}
