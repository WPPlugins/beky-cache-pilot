<?php

namespace Beky\CachePilot\Cache\EarlyServe;

defined( 'ABSPATH' ) || exit;

/**
 * Writes this site's entry in the config file the drop-in reads. One file per host:
 * site-<host>.php holds a guard line, then JSON {"sites": {"<home path>": {...}}}, so sites of a
 * sub-directory network on one host share it.
 */
final class EarlyServeConfigWriter
{
    /**
     * @param array<string, mixed> $site Site config (see EarlyServeManager::buildSiteConfig()).
     */
    public function write( string $host, string $pathPrefix, array $site ): bool
    {
        $blogId = (int) ( $site['blog_id'] ?? 0 );

        // A site whose address changed must not keep its old entry (old host or path).
        $dir = EarlyServePaths::configDir();
        $current = $this->fileFor( $host );
        foreach ( is_dir( $dir ) ? (array) glob( $dir . '/site-*.php' ) : [] as $file ) {
            if ( (string) $file === $current ) {
                continue;
            }
            $otherHost = $this->hostOfFile( (string) $file );
            if ( null !== $otherHost ) {
                $this->update( $otherHost, static function ( array $sites ) use ( $blogId ): array {
                    return self::withoutBlog( $sites, $blogId, null );
                } );
            }
        }

        return $this->update( $host, static function ( array $sites ) use ( $pathPrefix, $site, $blogId ): array {
            $sites = self::withoutBlog( $sites, $blogId, $pathPrefix );
            $sites[ $pathPrefix ] = $site;

            return $sites;
        } );
    }

    /**
     * @param array<string, mixed> $sites
     * @return array<string, mixed>
     */
    private static function withoutBlog( array $sites, int $blogId, ?string $keepPrefix ): array
    {
        if ( $blogId < 1 ) {
            return $sites;
        }
        foreach ( $sites as $prefix => $entry ) {
            if ( (string) $prefix !== $keepPrefix && is_array( $entry ) && (int) ( $entry['blog_id'] ?? 0 ) === $blogId ) {
                unset( $sites[ $prefix ] );
            }
        }

        return $sites;
    }

    /**
     * The host a config file belongs to (stored in its entries).
     */
    private function hostOfFile( string $file ): ?string
    {
        foreach ( $this->read( $file ) as $entry ) {
            if ( is_array( $entry ) && ! empty( $entry['host_header'] ) ) {
                return (string) $entry['host_header'];
            }
        }

        return null;
    }

    public function remove( string $host, string $pathPrefix ): bool
    {
        return $this->update( $host, static function ( array $sites ) use ( $pathPrefix ): array {
            unset( $sites[ $pathPrefix ] );

            return $sites;
        } );
    }

    /**
     * Whether any site on this server still has an enabled entry (decides if the
     * shared drop-in may be removed).
     */
    public function anyEnabledSite(): bool
    {
        $dir = EarlyServePaths::configDir();
        $files = is_dir( $dir ) ? (array) glob( $dir . '/site-*.php' ) : [];
        foreach ( $files as $file ) {
            $data = $this->read( (string) $file );
            foreach ( $data as $site ) {
                if ( is_array( $site ) && ! empty( $site['enabled'] ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    public function fileFor( string $host ): string
    {
        require_once EarlyServePaths::runtimeFile();

        return EarlyServePaths::configDir() . '/site-' . \Beky_CachePilot_Early_Serve::host_file_slug( $host ) . '.php';
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $change
     */
    private function update( string $host, callable $change ): bool
    {
        $dir = EarlyServePaths::configDir();
        if ( ! EarlyServePaths::ensurePrivateDir( $dir ) ) {
            return false;
        }

        $file = $this->fileFor( $host );
        $lock = @fopen( $file . '.lock', 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged
        if ( false !== $lock ) {
            flock( $lock, LOCK_EX );
        }

        try {
            $sites = $change( $this->read( $file ) );

            if ( [] === $sites ) {
                if ( file_exists( $file ) ) {
                    wp_delete_file( $file );
                }

                return true;
            }

            // Data, not code: read with file_get_contents() so opcache never serves an old copy.
            $php = \Beky_CachePilot_Early_Serve::CONFIG_GUARD . wp_json_encode( [ 'sites' => $sites ], JSON_UNESCAPED_SLASHES ) . "\n";

            $tmp = $file . '.' . wp_generate_password( 8, false ) . '.tmp';
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
            if ( false === @file_put_contents( $tmp, $php, LOCK_EX ) ) {
                return false;
            }
            if ( ! @rename( $tmp, $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged
                wp_delete_file( $tmp );

                return false;
            }
            @chmod( $file, 0644 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod

            return true;
        } finally {
            if ( false !== $lock ) {
                flock( $lock, LOCK_UN );
                fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function read( string $file ): array
    {
        if ( ! is_file( $file ) ) {
            return [];
        }
        require_once EarlyServePaths::runtimeFile();

        return \Beky_CachePilot_Early_Serve::read_config_file( $file );
    }
}
