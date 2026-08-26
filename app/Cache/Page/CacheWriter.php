<?php

namespace Beky\CachePilot\Cache\Page;

use Beky\CachePilot\Helpers\Filesystem;

class CacheWriter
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

    /**
     * Creates cache HTML layout (desktop/mobile) and a root index.php guard.
     *
     * @return bool True when the HTML cache root exists and is writable.
     */
    public function ensureStorageLayout(): bool
    {
        $paths = [
            $this->cacheRoot,
            $this->cacheRoot . '/desktop',
            $this->cacheRoot . '/mobile',
        ];

        foreach ( $paths as $path ) {
            if ( ! wp_mkdir_p( $path ) ) {
                return false;
            }
            $this->tryRelaxDirectoryPermissions( $path );
        }

        $index = trailingslashit( $this->cacheRoot ) . 'index.php';
        if ( ! file_exists( $index ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Cache guard file.
            @file_put_contents( $index, "<?php\n// Silence is golden.\n", LOCK_EX );
        }

        return $this->isStorageReady();
    }

    /**
     * Best-effort chmod for POSIX hosts (skipped on Windows).
     */
    private function tryRelaxDirectoryPermissions( string $path ): void
    {
        if ( 'WIN' === strtoupper( substr( PHP_OS, 0, 3 ) ) ) {
            return;
        }

        if ( is_dir( $path ) ) {
            Filesystem::chmodDirectory( $path, 0775 );
        }
    }

    public function write( string $cacheKey, string $html, bool $isMobile ): bool
    {
        if ( '' === $cacheKey || '' === trim( $html ) ) {
            return false;
        }

        $dir = $this->resolveVariantDirectory( $isMobile );
        if ( null === $dir ) {
            return false;
        }

        $file = $this->resolveFilePath( $dir, $cacheKey );
        if ( null === $file ) {
            return false;
        }

        if ( ! wp_mkdir_p( $dir ) ) {
            return false;
        }

        $tmp = $dir . '/' . wp_unique_filename( $dir, 'tmp-' . $cacheKey . '.writing' );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Atomic cache write temp file.
        $bytes = @file_put_contents( $tmp, $html, LOCK_EX );
        if ( false === $bytes ) {
            $this->unlinkQuiet( $tmp );

            return false;
        }

        if ( ! Filesystem::moveFile( $tmp, $file ) ) {
            $this->unlinkQuiet( $tmp );

            return false;
        }

        $this->restrictDirectAccess( $dir );

        return true;
    }

    public function delete( string $cacheKey, ?bool $isMobile = null ): bool
    {
        $ok = true;

        if ( null === $isMobile || false === $isMobile ) {
            $path = $this->filePathForKey( $cacheKey, false );
            if ( null !== $path && file_exists( $path ) ) {
                $ok = $this->unlinkQuiet( $path ) && $ok;
            }
        }

        if ( null === $isMobile || true === $isMobile ) {
            $path = $this->filePathForKey( $cacheKey, true );
            if ( null !== $path && file_exists( $path ) ) {
                $ok = $this->unlinkQuiet( $path ) && $ok;
            }
        }

        return $ok;
    }

    public function purgeAll(): bool
    {
        if ( ! is_dir( $this->cacheRoot ) ) {
            return true;
        }

        return $this->deleteDirectoryContents( $this->cacheRoot );
    }

    public function getFilePath( string $cacheKey, bool $isMobile ): ?string
    {
        return $this->filePathForKey( $cacheKey, $isMobile );
    }

    public function fileExists( string $cacheKey, bool $isMobile ): bool
    {
        $path = $this->filePathForKey( $cacheKey, $isMobile );

        return null !== $path && is_readable( $path );
    }

    private function filePathForKey( string $cacheKey, bool $isMobile ): ?string
    {
        $dir = $this->resolveVariantDirectory( $isMobile );
        if ( null === $dir ) {
            return null;
        }

        return $this->resolveFilePath( $dir, $cacheKey );
    }

    private function resolveVariantDirectory( bool $isMobile ): ?string
    {
        $variant = $isMobile ? 'mobile' : 'desktop';
        $dir = wp_normalize_path( $this->cacheRoot . '/' . $variant );

        if ( ! $this->isPathInsideRoot( $dir ) ) {
            return null;
        }

        return $dir;
    }

    private function resolveFilePath( string $directory, string $cacheKey ): ?string
    {
        $safeKey = preg_replace( '/[^a-f0-9]/', '', strtolower( $cacheKey ) );
        if ( 32 !== strlen( (string) $safeKey ) ) {
            return null;
        }

        $file = wp_normalize_path( $directory . '/' . $safeKey . '.html' );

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

        $items = scandir( $directory, SCANDIR_SORT_NONE );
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

    private function restrictDirectAccess( string $directory ): void
    {
        $index = trailingslashit( $directory ) . 'index.php';
        if ( ! file_exists( $index ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Cache guard file.
            @file_put_contents( $index, "<?php\n// Silence is golden.\n", LOCK_EX );
        }
    }
}
