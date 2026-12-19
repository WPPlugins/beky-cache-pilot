<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\Filesystem;

class AssetCacheWriter
{
    private string $cacheRoot;

    public function __construct( string $cacheRoot )
    {
        $this->cacheRoot = wp_normalize_path( untrailingslashit( $cacheRoot ) );
    }

    public function getCacheRoot(): string
    {
        return $this->cacheRoot;
    }

    public function isStorageReady(): bool
    {
        if ( ! is_dir( $this->cacheRoot ) ) {
            return false;
        }

        return Filesystem::isWritable( $this->cacheRoot );
    }

    public function ensureStorageLayout(): bool
    {
        return AssetCacheStorage::ensureDirectoryTree( $this->cacheRoot );
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function write( string $hash, string $content, string $type, string $extension, array $meta = [] ): bool
    {
        if ( '' === $hash || '' === $content || '' === $type || '' === $extension ) {
            return false;
        }

        $dir = $this->resolveTypeDirectory( $type );
        if ( null === $dir ) {
            return false;
        }

        $file = $this->resolveFilePath( $dir, $hash, $extension );
        if ( null === $file ) {
            return false;
        }

        if ( ! wp_mkdir_p( $dir ) ) {
            return false;
        }

        $tmp = $dir . '/' . wp_unique_filename( $dir, 'tmp-' . $hash . '.writing' );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Atomic cache write temp file.
        $bytes = @file_put_contents( $tmp, $content, LOCK_EX );
        if ( false === $bytes ) {
            $this->unlinkQuiet( $tmp );

            return false;
        }

        if ( ! Filesystem::moveFile( $tmp, $file ) ) {
            $this->unlinkQuiet( $tmp );

            return false;
        }

        if ( [] !== $meta ) {
            $this->writeMeta( $hash, $meta );
        }

        return true;
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function writeMeta( string $hash, array $meta ): bool
    {
        $meta['fetched_at'] = time();
        $json = wp_json_encode( $meta );
        if ( ! is_string( $json ) ) {
            return false;
        }

        return $this->write( $hash, $json, 'meta', 'json', [] );
    }

    public function fileExists( string $hash, string $type, string $extension ): bool
    {
        $path = $this->getFilePath( $hash, $type, $extension );

        return null !== $path && is_readable( $path );
    }

    public function getFilePath( string $hash, string $type, string $extension ): ?string
    {
        $dir = $this->resolveTypeDirectory( $type );
        if ( null === $dir ) {
            return null;
        }

        return $this->resolveFilePath( $dir, $hash, $extension );
    }

    public function getPublicUrl( string $hash, string $type, string $extension ): string
    {
        $safeHash = preg_replace( '/[^a-f0-9]/', '', strtolower( $hash ) );
        $safeExt  = preg_replace( '/[^a-z0-9]/', '', strtolower( $extension ) );
        $safeType = preg_replace( '/[^a-z]/', '', strtolower( $type ) );

        if ( 32 !== strlen( (string) $safeHash ) || '' === $safeExt || '' === $safeType ) {
            return '';
        }

        $file = $safeType . '/' . $safeHash . '.' . $safeExt;

        // The address of the folder the copy is actually written to (per site on a network,
        // or under uploads when wp-content is not writable).
        $root = wp_normalize_path( $this->cacheRoot );
        $content = wp_normalize_path( WP_CONTENT_DIR );
        if ( 0 === strpos( $root . '/', $content . '/' ) ) {
            return content_url( ltrim( substr( $root, strlen( $content ) ), '/' ) . '/' . $file );
        }
        $uploads = wp_upload_dir();
        if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
            $base = wp_normalize_path( untrailingslashit( $uploads['basedir'] ) );
            if ( 0 === strpos( $root . '/', $base . '/' ) ) {
                return untrailingslashit( $uploads['baseurl'] ) . substr( $root, strlen( $base ) ) . '/' . $file;
            }
        }

        return content_url( 'cache/beky-cachepilot/assets/' . $file );
    }

    public function read( string $hash, string $type, string $extension ): ?string
    {
        $path = $this->getFilePath( $hash, $type, $extension );
        if ( null === $path || ! is_readable( $path ) ) {
            return null;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading mirrored asset bytes.
        $content = @file_get_contents( $path );

        return false === $content ? null : $content;
    }

    public function purgeAll(): bool
    {
        if ( ! is_dir( $this->cacheRoot ) ) {
            return true;
        }

        return $this->deleteDirectoryContents( $this->cacheRoot );
    }

    private function resolveTypeDirectory( string $type ): ?string
    {
        $safeType = preg_replace( '/[^a-z]/', '', strtolower( $type ) );
        if ( '' === $safeType || ! in_array( $safeType, AssetCacheStorage::TYPE_DIRECTORIES, true ) ) {
            return null;
        }

        $dir = wp_normalize_path( $this->cacheRoot . '/' . $safeType );

        if ( ! $this->isPathInsideRoot( $dir ) ) {
            return null;
        }

        return $dir;
    }

    private function resolveFilePath( string $directory, string $hash, string $extension ): ?string
    {
        $safeHash = preg_replace( '/[^a-f0-9]/', '', strtolower( $hash ) );
        $safeExt  = preg_replace( '/[^a-z0-9]/', '', strtolower( $extension ) );

        if ( 32 !== strlen( (string) $safeHash ) || '' === $safeExt ) {
            return null;
        }

        $file = wp_normalize_path( $directory . '/' . $safeHash . '.' . $safeExt );

        if ( ! $this->isPathInsideRoot( $file ) ) {
            return null;
        }

        return $file;
    }

    private function isPathInsideRoot( string $path ): bool
    {
        $normPath = wp_normalize_path( $path );
        $normRoot = wp_normalize_path( trailingslashit( $this->cacheRoot ) );

        return 0 === strpos( $normPath, $normRoot );
    }

    private function deleteDirectoryContents( string $directory ): bool
    {
        if ( ! is_dir( $directory ) ) {
            return true;
        }

        $items = @scandir( $directory, SCANDIR_SORT_NONE );
        if ( false === $items ) {
            return false;
        }

        $ok = true;

        foreach ( $items as $item ) {
            if ( '.' === $item || '..' === $item ) {
                continue;
            }

            $path = wp_normalize_path( $directory . '/' . $item );
            if ( ! $this->isPathInsideRoot( $path ) ) {
                continue;
            }

            if ( is_dir( $path ) ) {
                $ok = $this->deleteDirectoryContents( $path ) && $ok;
                $ok = Filesystem::deleteDirectory( $path ) && $ok;
            } else {
                $ok = $this->unlinkQuiet( $path ) && $ok;
            }
        }

        return $ok;
    }

    private function unlinkQuiet( string $path ): bool
    {
        return Filesystem::deleteFile( $path );
    }
}
