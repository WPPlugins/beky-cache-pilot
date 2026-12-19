<?php

namespace Beky\CachePilot\Cache\Page;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\Filesystem;

class CacheWriter
{
    private string $cacheRoot;

    public function __construct( string $cacheRoot )
    {
        $this->cacheRoot = wp_normalize_path( untrailingslashit( $cacheRoot ) );
    }

    /** Also store a gzip copy of each page for the early-serving drop-in. */
    private bool $precompress = false;

    public function setPrecompress( bool $precompress ): void
    {
        $this->precompress = $precompress && function_exists( 'gzencode' );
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
        // A full disk can write part of the page and still return a byte count.
        if ( strlen( $html ) !== $bytes ) {
            $this->unlinkQuiet( $tmp );

            return false;
        }

        // The compressed copy and header record of the previous version of this page go
        // first: early serving must never pair the new page with them.
        foreach ( [ $file . '.gz', $file . '.headers' ] as $sidecar ) {
            if ( file_exists( $sidecar ) ) {
                $this->unlinkQuiet( $sidecar );
            }
        }

        if ( ! Filesystem::moveFile( $tmp, $file ) ) {
            $this->unlinkQuiet( $tmp );

            return false;
        }

        $this->writeCompressedCopy( $file, $html );
        $this->restrictDirectAccess( $dir );

        return true;
    }

    public function delete( string $cacheKey, ?bool $isMobile = null ): bool
    {
        $ok = true;

        foreach ( [ false, true ] as $variant ) {
            if ( null !== $isMobile && $isMobile !== $variant ) {
                continue;
            }
            $path = $this->filePathForKey( $cacheKey, $variant );
            if ( null === $path ) {
                continue;
            }
            foreach ( [ $path, $path . '.gz', $path . '.headers' ] as $file ) {
                if ( file_exists( $file ) ) {
                    $ok = $this->unlinkQuiet( $file ) && $ok;
                }
            }
        }

        return $ok;
    }

    /**
     * Record that cached pages were just purged. A page whose render began before this
     * moment is not stored: it may predate the change that caused the purge, and a full
     * purge may have removed asset copies it points to.
     */
    public function markPurged(): void
    {
        if ( ! is_dir( $this->cacheRoot ) ) {
            return;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        @file_put_contents( $this->cacheRoot . '/.last-purge', sprintf( '%.6F', microtime( true ) ), LOCK_EX );
    }

    public function lastPurge(): float
    {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $raw = @file_get_contents( $this->cacheRoot . '/.last-purge' );

        return is_string( $raw ) ? (float) $raw : 0.0;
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

    /**
     * Response headers to send with a cached page (file.html.headers, JSON). Only
     * headers in the drop-in's allowlist are ever sent.
     *
     * @param array<string, string> $headers
     */
    /**
     * Record the response headers stored with a page, for the early-serving drop-in.
     *
     * @param array<int, array{0: string, 1: string}> $headers Replayable [name, value] pairs.
     * @param bool                                   $setCookies Whether the page set cookies (then WordPress keeps serving it).
     */
    public function writeHeaders( string $cacheKey, bool $isMobile, array $headers, bool $setCookies = false, array $outerBuffers = [] ): void
    {
        $path = $this->filePathForKey( $cacheKey, $isMobile );
        if ( null === $path ) {
            return;
        }

        $data = [
            'v' => 2,
            'cookies' => $setCookies,
            // Other plugins' output filters wrapped around the page (then WordPress keeps serving it).
            'outer' => array_values( array_map( 'strval', $outerBuffers ) ),
            'headers' => array_values( $headers ),
            // Early serving only sends files of exactly these sizes (never a damaged one).
            'size' => file_exists( $path ) ? (int) filesize( $path ) : -1,
            'gz_size' => file_exists( $path . '.gz' ) ? (int) filesize( $path . '.gz' ) : -1,
        ];
        $json = (string) wp_json_encode( $data );
        $file = $path . '.headers';
        $tmp = $file . '.' . wp_generate_password( 6, false ) . '.writing';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        if ( strlen( $json ) !== @file_put_contents( $tmp, $json, LOCK_EX ) || ! Filesystem::moveFile( $tmp, $file ) ) {
            $this->unlinkQuiet( $tmp );
        }
    }

    /**
     * Write file.html.gz next to file.html (or remove a stale one). The drop-in only
     * serves a .gz at least as new as its .html.
     */
    private function writeCompressedCopy( string $file, string $html ): void
    {
        $gz = $file . '.gz';
        if ( ! $this->precompress ) {
            if ( file_exists( $gz ) ) {
                $this->unlinkQuiet( $gz );
            }

            return;
        }

        $data = gzencode( $html, 6 );
        $tmp = $gz . '.' . wp_generate_password( 6, false ) . '.writing';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        if ( false === $data || strlen( $data ) !== @file_put_contents( $tmp, $data, LOCK_EX ) || ! Filesystem::moveFile( $tmp, $gz ) ) {
            $this->unlinkQuiet( $tmp );
            if ( file_exists( $gz ) ) {
                $this->unlinkQuiet( $gz );
            }
        }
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
