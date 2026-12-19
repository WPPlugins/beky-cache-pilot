<?php

namespace Beky\CachePilot\Cache\Stats;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\EarlyServe\EarlyServePaths;

/**
 * Page cache hit/miss counters: one byte appended to a per-day file per request, so a
 * count is a file size and nothing touches the database. The early-serving drop-in
 * writes the same files.
 */
final class HitStats
{
    private const KEEP_DAYS = 14;

    public static function record( string $kind ): void
    {
        $dir = EarlyServePaths::statsDir();
        if ( ! is_dir( $dir ) && ! EarlyServePaths::ensurePrivateDir( $dir ) ) {
            return;
        }

        $file = $dir . '/' . gmdate( 'Y-m-d' ) . '-' . ( 'hit' === $kind ? 'hit' : 'miss' ) . '.log';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        @file_put_contents( $file, '.', FILE_APPEND );
    }

    /**
     * @return array{days: int, hits: int, misses: int, hit_rate: float|null, today: array{hits: int, misses: int}, by_day: array<string, array{hits: int, misses: int}>}
     */
    public static function summary( int $days = 7, ?string $dir = null, ?int $now = null ): array
    {
        $dir = $dir ?? EarlyServePaths::statsDir();
        $now = $now ?? time();
        $byDay = [];
        $hits = 0;
        $misses = 0;

        for ( $i = $days - 1; $i >= 0; $i-- ) {
            $day = gmdate( 'Y-m-d', $now - $i * DAY_IN_SECONDS );
            $h = self::count( $dir . '/' . $day . '-hit.log' );
            $m = self::count( $dir . '/' . $day . '-miss.log' );
            $byDay[ $day ] = [ 'hits' => $h, 'misses' => $m ];
            $hits += $h;
            $misses += $m;
        }

        $today = $byDay[ gmdate( 'Y-m-d', $now ) ] ?? [ 'hits' => 0, 'misses' => 0 ];
        $total = $hits + $misses;

        return [
            'days' => $days,
            'hits' => $hits,
            'misses' => $misses,
            'hit_rate' => $total > 0 ? round( $hits / $total * 100, 1 ) : null,
            'today' => $today,
            'by_day' => $byDay,
        ];
    }

    public static function cleanup( ?string $dir = null, ?int $now = null ): int
    {
        $dir = $dir ?? EarlyServePaths::statsDir();
        $now = $now ?? time();
        // Two patterns: GLOB_BRACE does not exist on every platform (e.g. musl).
        $files = is_dir( $dir ) ? array_merge( (array) glob( $dir . '/*-hit.log' ), (array) glob( $dir . '/*-miss.log' ) ) : [];
        $cutoff = gmdate( 'Y-m-d', $now - self::KEEP_DAYS * DAY_IN_SECONDS );
        $deleted = 0;

        foreach ( $files as $file ) {
            $day = substr( basename( (string) $file ), 0, 10 );
            if ( $day < $cutoff && @unlink( (string) $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
                ++$deleted;
            }
        }

        return $deleted;
    }

    private static function count( string $file ): int
    {
        clearstatcache( false, $file );
        $size = @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

        return false === $size ? 0 : (int) $size;
    }
}
