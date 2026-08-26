<?php

namespace Beky\CachePilot\Cache\Page;

/**
 * Collects lightweight statistics for the HTML page cache directory.
 */
final class CacheStatsCollector
{
    private string $cacheRoot;

    private string $storageSource;

    public function __construct( string $pluginBasePath )
    {
        $location = CacheStorage::resolveHtmlCacheLocation( $pluginBasePath );
        $this->cacheRoot = $location['root'];
        $this->storageSource = $location['source'];
    }

    /**
     * @return array{path:string,writable:bool,file_count:int,total_bytes:int,variants:array<string,int>,storage_source:string}
     */
    public function collect(): array
    {
        $variants = [
            'desktop' => 0,
            'mobile' => 0,
        ];
        $bytes = 0;
        $count = 0;

        foreach ( array_keys( $variants ) as $variant ) {
            $dir = $this->cacheRoot . '/' . $variant;
            if ( ! is_dir( $dir ) ) {
                continue;
            }
            $walk = $this->walkHtmlFiles( $dir );
            $variants[ $variant ] = $walk['count'];
            $count += $walk['count'];
            $bytes += $walk['bytes'];
        }

        return [
            'path' => $this->cacheRoot,
            'writable' => is_dir( $this->cacheRoot ) && CacheStorage::isWritable( $this->cacheRoot ),
            'file_count' => $count,
            'total_bytes' => $bytes,
            'variants' => $variants,
            'storage_source' => $this->storageSource,
        ];
    }

    /**
     * @return array{count:int,bytes:int}
     */
    private function walkHtmlFiles( string $directory ): array
    {
        $count = 0;
        $bytes = 0;
        $items = @scandir( $directory, SCANDIR_SORT_NONE );
        if ( ! is_array( $items ) ) {
            return compact( 'count', 'bytes' );
        }

        foreach ( $items as $item ) {
            if ( '.' === $item || '..' === $item ) {
                continue;
            }
            $path = $directory . '/' . $item;
            if ( is_dir( $path ) ) {
                $nested = $this->walkHtmlFiles( $path );
                $count += $nested['count'];
                $bytes += $nested['bytes'];
                continue;
            }
            if ( is_file( $path ) && $this->isHtmlFile( $item ) ) {
                ++$count;
                $size = @filesize( $path );
                $bytes += false === $size ? 0 : (int) $size;
            }
        }

        return compact( 'count', 'bytes' );
    }

    private function isHtmlFile( string $filename ): bool
    {
        $lower = strtolower( $filename );

        return strlen( $lower ) > 5 && '.html' === substr( $lower, -5 );
    }
}
