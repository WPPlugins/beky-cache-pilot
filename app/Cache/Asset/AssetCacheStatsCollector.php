<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

/**
 * Collects lightweight statistics for the mirrored static asset cache directory.
 */
final class AssetCacheStatsCollector
{
    private string $cacheRoot;

    private string $storageSource;

    public function __construct( string $pluginBasePath )
    {
        $location = AssetCacheStorage::resolveAssetCacheLocation( $pluginBasePath );
        $this->cacheRoot     = $location['root'];
        $this->storageSource = $location['source'];
    }

    /**
     * @return array{path:string,writable:bool,file_count:int,total_bytes:int,by_type:array<string,int>,storage_source:string}
     */
    public function collect(): array
    {
        $byType = [];
        $bytes  = 0;
        $count  = 0;

        foreach ( AssetCacheStorage::TYPE_DIRECTORIES as $type ) {
            $dir = $this->cacheRoot . '/' . $type;
            if ( ! is_dir( $dir ) ) {
                $byType[ $type ] = 0;
                continue;
            }
            $walk = $this->walkAssetFiles( $dir );
            $byType[ $type ] = $walk['count'];
            $count += $walk['count'];
            $bytes += $walk['bytes'];
        }

        return [
            'path'           => $this->cacheRoot,
            'writable'       => is_dir( $this->cacheRoot ) && AssetCacheStorage::isWritable( $this->cacheRoot ),
            'file_count'     => $count,
            'total_bytes'    => $bytes,
            'by_type'        => $byType,
            'storage_source' => $this->storageSource,
        ];
    }

    /**
     * @return array{count:int,bytes:int}
     */
    private function walkAssetFiles( string $directory ): array
    {
        $count = 0;
        $bytes = 0;
        $items = @scandir( $directory, SCANDIR_SORT_NONE );
        if ( ! is_array( $items ) ) {
            return compact( 'count', 'bytes' );
        }

        foreach ( $items as $item ) {
            if ( '.' === $item || '..' === $item || 'index.php' === $item ) {
                continue;
            }
            $path = $directory . '/' . $item;
            if ( is_dir( $path ) ) {
                $nested = $this->walkAssetFiles( $path );
                $count += $nested['count'];
                $bytes += $nested['bytes'];
                continue;
            }
            if ( is_file( $path ) ) {
                ++$count;
                $size = @filesize( $path );
                $bytes += false === $size ? 0 : (int) $size;
            }
        }

        return compact( 'count', 'bytes' );
    }
}
