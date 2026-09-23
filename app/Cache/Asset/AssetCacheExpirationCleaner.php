<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\DebugLog;
use Beky\CachePilot\Helpers\Filesystem;

/**
 * Deletes expired mirrored static asset files from disk.
 */
final class AssetCacheExpirationCleaner
{
    private AssetCacheWriter $writer;

    private AssetCacheConfig $config;

    public function __construct( AssetCacheWriter $writer, ?AssetCacheConfig $config = null )
    {
        $this->writer = $writer;
        $this->config = $config ?? new AssetCacheConfig();
    }

    /**
     * @return int Number of deleted asset files.
     */
    public function cleanup(): int
    {
        if ( ! $this->config->isEnabled() || ! $this->writer->isStorageReady() ) {
            return 0;
        }

        $lifetime = $this->config->getLifetime();
        $deleted  = 0;
        $root     = $this->writer->getCacheRoot();
        $now      = time();

        foreach ( AssetCacheStorage::TYPE_DIRECTORIES as $type ) {
            $dir = wp_normalize_path( $root . '/' . $type );
            if ( ! is_dir( $dir ) ) {
                continue;
            }
            $deleted += $this->purgeStaleInDirectory( $dir, $now - $lifetime );
        }

        if ( $deleted > 0 ) {
            DebugLog::write( 'Expired static asset cleanup removed ' . $deleted . ' file(s).' );
        }

        return $deleted;
    }

    private function purgeStaleInDirectory( string $directory, int $cutoff ): int
    {
        $deleted = 0;
        $items   = @scandir( $directory, SCANDIR_SORT_NONE );
        if ( ! is_array( $items ) ) {
            return 0;
        }

        foreach ( $items as $item ) {
            if ( '.' === $item || '..' === $item || 'index.php' === $item ) {
                continue;
            }

            $path = wp_normalize_path( $directory . '/' . $item );
            if ( is_dir( $path ) ) {
                $deleted += $this->purgeStaleInDirectory( $path, $cutoff );
                continue;
            }

            $mtime = @filemtime( $path );
            if ( false === $mtime || $mtime >= $cutoff ) {
                continue;
            }

            if ( Filesystem::deleteFile( $path ) ) {
                ++$deleted;
            }
        }

        return $deleted;
    }
}
