<?php

namespace Beky\CachePilot\Cache\External;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\DebugLog;

/**
 * Purges the managed host's own page cache through the API the host's mu-plugin
 * exposes: WP Engine, Kinsta, SiteGround, Cloudways (Breeze), Pantheon, and the
 * Nginx Helper plugin. Each call is guarded, so nothing runs on hosts that lack it.
 */
final class HostCacheProvider implements ExternalCacheProviderInterface
{
    private ExternalCacheSettings $settings;

    public function __construct( ExternalCacheSettings $settings )
    {
        $this->settings = $settings;
    }

    public function id(): string
    {
        return 'host';
    }

    public function label(): string
    {
        $hosts = $this->detectedHosts();

        return [] === $hosts
            ? __( 'Server cache', 'beky-cache-pilot' )
            /* translators: %s: comma-separated host names, e.g. "WP Engine" */
            : sprintf( __( 'Server cache (%s)', 'beky-cache-pilot' ), implode( ', ', $hosts ) );
    }

    public function isActive(): bool
    {
        return $this->settings->isHostPurgeEnabled()
            && ( [] !== $this->detectedHosts() || $this->settings->isOpcacheResetEnabled() );
    }

    /**
     * Names of the host caches this site exposes a purge API for.
     *
     * @return string[]
     */
    public function detectedHosts(): array
    {
        $hosts = [];

        if ( class_exists( 'WpeCommon' ) ) {
            $hosts[] = 'WP Engine';
        }
        if ( $this->kinstaPurger() ) {
            $hosts[] = 'Kinsta';
        }
        if ( function_exists( 'sg_cachepress_purge_cache' ) || class_exists( '\SiteGround_Optimizer\Supercacher\Supercacher' ) ) {
            $hosts[] = 'SiteGround';
        }
        if ( defined( 'BREEZE_VERSION' ) || has_action( 'breeze_clear_all_cache' ) ) {
            $hosts[] = 'Cloudways (Breeze)';
        }
        if ( function_exists( 'pantheon_wp_clear_edge_all' ) ) {
            $hosts[] = 'Pantheon';
        }
        if ( has_action( 'rt_nginx_helper_purge_all' ) || defined( 'NGINX_HELPER_BASENAME' ) ) {
            $hosts[] = 'Nginx Helper';
        }

        return (array) apply_filters( 'beky_cachepilot_detected_host_caches', $hosts );
    }

    public function purgeAll( bool $deep = false ): ExternalPurgeResult
    {
        $done = [];
        $errors = [];

        $this->attempt( 'WP Engine', $done, $errors, function (): bool {
            if ( ! class_exists( 'WpeCommon' ) ) {
                return false;
            }
            if ( method_exists( 'WpeCommon', 'purge_memcached' ) ) {
                \WpeCommon::purge_memcached();
            }
            if ( method_exists( 'WpeCommon', 'purge_varnish_cache' ) ) {
                \WpeCommon::purge_varnish_cache();
            }
            if ( method_exists( 'WpeCommon', 'clear_maxcdn_cache' ) ) {
                \WpeCommon::clear_maxcdn_cache();
            }

            return true;
        } );

        $this->attempt( 'Kinsta', $done, $errors, function (): bool {
            $purger = $this->kinstaPurger();
            if ( ! $purger ) {
                return false;
            }
            $purger->purge_complete_caches();

            return true;
        } );

        $this->attempt( 'SiteGround', $done, $errors, static function (): bool {
            if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
                sg_cachepress_purge_cache();

                return true;
            }
            if ( class_exists( '\SiteGround_Optimizer\Supercacher\Supercacher' )
                && method_exists( '\SiteGround_Optimizer\Supercacher\Supercacher', 'purge_cache' ) ) {
                \SiteGround_Optimizer\Supercacher\Supercacher::purge_cache();

                return true;
            }

            return false;
        } );

        $this->attempt( 'Cloudways (Breeze)', $done, $errors, static function (): bool {
            if ( ! defined( 'BREEZE_VERSION' ) && ! has_action( 'breeze_clear_all_cache' ) ) {
                return false;
            }
            do_action( 'breeze_clear_all_cache' );
            do_action( 'breeze_clear_varnish' );

            return true;
        } );

        $this->attempt( 'Pantheon', $done, $errors, static function (): bool {
            if ( ! function_exists( 'pantheon_wp_clear_edge_all' ) ) {
                return false;
            }
            pantheon_wp_clear_edge_all();

            return true;
        } );

        $this->attempt( 'Nginx Helper', $done, $errors, static function (): bool {
            if ( ! has_action( 'rt_nginx_helper_purge_all' ) ) {
                return false;
            }
            do_action( 'rt_nginx_helper_purge_all' );

            return true;
        } );

        if ( $this->settings->isOpcacheResetEnabled() ) {
            $this->attempt( 'PHP OPcache', $done, $errors, static function (): bool {
                if ( ! function_exists( 'opcache_reset' ) ) {
                    return false;
                }

                return (bool) @opcache_reset(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- restrict_api raises a warning.
            } );
        }

        /**
         * Lets site code purge another server-side cache alongside CachePilot.
         *
         * @param bool $deep Whether this is the manual "purge everything" action.
         */
        do_action( 'beky_cachepilot_purge_host_cache', $deep );

        return $this->result( $done, $errors );
    }

    public function purgeUrls( array $urls ): ExternalPurgeResult
    {
        $done = [];
        $errors = [];

        // Hosts purge their own cache for a saved post; only call the APIs that take URLs.
        $this->attempt( 'Kinsta', $done, $errors, function () use ( $urls ): bool {
            $purger = $this->kinstaPurger();
            if ( ! $purger || ! method_exists( $purger, 'purge_single_url' ) ) {
                return false;
            }
            foreach ( $urls as $url ) {
                $purger->purge_single_url( $url );
            }

            return true;
        } );

        $this->attempt( 'Nginx Helper', $done, $errors, static function () use ( $urls ): bool {
            global $nginx_purger;
            if ( ! is_object( $nginx_purger ) || ! method_exists( $nginx_purger, 'purge_url' ) ) {
                return false;
            }
            foreach ( $urls as $url ) {
                $nginx_purger->purge_url( $url );
            }

            return true;
        } );

        $this->attempt( 'Pantheon', $done, $errors, static function () use ( $urls ): bool {
            if ( ! function_exists( 'pantheon_wp_clear_edge_paths' ) ) {
                return false;
            }
            $paths = [];
            foreach ( $urls as $url ) {
                $path = wp_parse_url( $url, PHP_URL_PATH );
                $paths[] = is_string( $path ) && '' !== $path ? $path : '/';
            }
            pantheon_wp_clear_edge_paths( array_values( array_unique( $paths ) ) );

            return true;
        } );

        do_action( 'beky_cachepilot_purge_host_cache_urls', $urls );

        if ( [] === $done && [] === $errors ) {
            return new ExternalPurgeResult(
                $this->id(),
                $this->label(),
                true,
                __( 'Skipped: the host clears single pages itself when content is saved.', 'beky-cache-pilot' ),
                true
            );
        }

        return $this->result( $done, $errors );
    }

    /**
     * @return object|null
     */
    private function kinstaPurger()
    {
        global $kinsta_cache;
        if ( is_object( $kinsta_cache )
            && isset( $kinsta_cache->kinsta_cache_purge )
            && is_object( $kinsta_cache->kinsta_cache_purge )
            && method_exists( $kinsta_cache->kinsta_cache_purge, 'purge_complete_caches' ) ) {
            return $kinsta_cache->kinsta_cache_purge;
        }

        return null;
    }

    /**
     * @param string[] $done
     * @param string[] $errors
     */
    private function attempt( string $name, array &$done, array &$errors, callable $purge ): void
    {
        try {
            if ( $purge() ) {
                $done[] = $name;
            }
        } catch ( \Throwable $e ) {
            $errors[] = $name . ': ' . $e->getMessage();
            DebugLog::write( 'Host cache purge failed (' . $name . '): ' . $e->getMessage() );
        }
    }

    /**
     * @param string[] $done
     * @param string[] $errors
     */
    private function result( array $done, array $errors ): ExternalPurgeResult
    {
        if ( [] !== $errors ) {
            return new ExternalPurgeResult( $this->id(), $this->label(), false, implode( '; ', $errors ) );
        }

        $message = [] === $done
            ? __( 'Nothing to purge on this host.', 'beky-cache-pilot' )
            /* translators: %s: comma-separated cache names */
            : sprintf( __( 'Purged: %s', 'beky-cache-pilot' ), implode( ', ', $done ) );

        return new ExternalPurgeResult( $this->id(), $this->label(), true, $message );
    }
}
