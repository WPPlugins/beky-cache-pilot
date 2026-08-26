<?php

namespace Beky\CachePilot\Cache\Page;

use Beky\CachePilot\Helpers\DebugLog;
use Beky\CachePilot\Helpers\Filesystem;

/**
 * Deletes expired HTML cache files from disk (complements soft TTL on read).
 */
final class CacheExpirationCleaner
{
    private CacheWriter $writer;

    private CacheConfig $config;

    public function __construct( CacheWriter $writer, ?CacheConfig $config = null )
    {
        $this->writer = $writer;
        $this->config = $config ?? new CacheConfig();
    }

    /**
     * @return int Number of deleted cache files.
     */
    public function cleanup(): int
    {
        if ( ! $this->writer->isStorageReady() ) {
            return 0;
        }

        $lifetime = $this->config->getLifetime();
        $deleted = 0;

        foreach ( [ 'desktop', 'mobile' ] as $variant ) {
            $dir = wp_normalize_path( $this->writer->getCacheRoot() . '/' . $variant );
            if ( ! is_dir( $dir ) ) {
                continue;
            }

            $deleted += $this->purgeStaleInDirectory( $dir, $lifetime );
        }

        if ( $deleted > 0 ) {
            DebugLog::write( 'Expired cache cleanup removed ' . $deleted . ' file(s).' );
        }

        return $deleted;
    }

    private function purgeStaleInDirectory( string $directory, int $lifetime ): int
    {
        $items = @scandir( $directory, SCANDIR_SORT_NONE );
        if ( ! is_array( $items ) ) {
            return 0;
        }

        $deleted = 0;
        $now = time();

        foreach ( $items as $item ) {
            if ( '.' === $item || '..' === $item || 'index.php' === $item ) {
                continue;
            }

            $path = wp_normalize_path( $directory . '/' . $item );
            if ( is_dir( $path ) ) {
                $deleted += $this->purgeStaleInDirectory( $path, $lifetime );
                continue;
            }

            if ( ! is_file( $path ) ) {
                continue;
            }

            $mtime = @filemtime( $path );
            if ( false === $mtime || ( $now - (int) $mtime ) <= $lifetime ) {
                continue;
            }

            if ( Filesystem::deleteFile( $path ) ) {
                ++$deleted;
            }
        }

        return $deleted;
    }
}
