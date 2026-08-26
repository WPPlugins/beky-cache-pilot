<?php

namespace Beky\CachePilot\Assets\Images;

/**
 * Resolves attachment metadata, srcset, and best-fit sizes from the WordPress media library.
 */
final class AttachmentImageHelper
{
    public static function attachmentIdFromUrl( string $url ): int
    {
        $url = self::normalizeUrl( $url );
        if ( '' === $url ) {
            return 0;
        }

        $id = attachment_url_to_postid( $url );
        if ( $id > 0 ) {
            return (int) $id;
        }

        $stripped = preg_replace( '/-\d+x\d+(\.[^.]+)$/i', '$1', $url );
        if ( is_string( $stripped ) && $stripped !== $url ) {
            $id = attachment_url_to_postid( $stripped );

            return $id > 0 ? (int) $id : 0;
        }

        return 0;
    }

    /**
     * @return array{width: int, height: int}|null
     */
    public static function intrinsicDimensionsForUrl( string $url ): ?array
    {
        $attachmentId = self::attachmentIdFromUrl( $url );
        if ( $attachmentId < 1 ) {
            return self::dimensionsFromFile( $url );
        }

        $meta = wp_get_attachment_metadata( $attachmentId );
        if ( ! is_array( $meta ) ) {
            return null;
        }

        $width = self::widthForUrlInAttachment( $url, $attachmentId, $meta );
        $height = self::heightForUrlInAttachment( $url, $attachmentId, $meta, $width );

        if ( $width < 1 || $height < 1 ) {
            return null;
        }

        return [
            'width' => $width,
            'height' => $height,
        ];
    }

    /**
     * @param array<string, mixed> $meta
     */
    public static function widthForUrlInAttachment( string $url, int $attachmentId, array $meta ): int
    {
        $basename = basename( wp_parse_url( $url, PHP_URL_PATH ) ?? '' );
        if ( '' === $basename ) {
            return (int) ( $meta['width'] ?? 0 );
        }

        if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
            foreach ( $meta['sizes'] as $size ) {
                if ( is_array( $size ) && isset( $size['file'] ) && (string) $size['file'] === $basename ) {
                    return (int) ( $size['width'] ?? 0 );
                }
            }
        }

        return (int) ( $meta['width'] ?? 0 );
    }

    /**
     * @param array<string, mixed> $meta
     */
    public static function heightForUrlInAttachment( string $url, int $attachmentId, array $meta, int $width ): int
    {
        $basename = basename( wp_parse_url( $url, PHP_URL_PATH ) ?? '' );
        if ( '' !== $basename && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
            foreach ( $meta['sizes'] as $size ) {
                if ( is_array( $size ) && isset( $size['file'] ) && (string) $size['file'] === $basename ) {
                    return (int) ( $size['height'] ?? 0 );
                }
            }
        }

        $fullWidth = (int) ( $meta['width'] ?? 0 );
        $fullHeight = (int) ( $meta['height'] ?? 0 );
        if ( $fullWidth > 0 && $fullHeight > 0 && $width > 0 && $width < $fullWidth ) {
            return (int) round( $fullHeight * ( $width / $fullWidth ) );
        }

        return $fullHeight;
    }

    public static function pickBestSizeName( int $attachmentId, int $targetWidth ): ?string
    {
        if ( $attachmentId < 1 || $targetWidth < 1 ) {
            return null;
        }

        $meta = wp_get_attachment_metadata( $attachmentId );
        if ( ! is_array( $meta ) ) {
            return null;
        }

        $candidates = [];
        $fullWidth = (int) ( $meta['width'] ?? 0 );
        if ( $fullWidth > 0 ) {
            $candidates[] = [
                'name' => 'full',
                'width' => $fullWidth,
            ];
        }

        if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
            foreach ( $meta['sizes'] as $name => $data ) {
                if ( ! is_array( $data ) ) {
                    continue;
                }
                $w = (int) ( $data['width'] ?? 0 );
                if ( $w > 0 ) {
                    $candidates[] = [
                        'name' => (string) $name,
                        'width' => $w,
                    ];
                }
            }
        }

        if ( [] === $candidates ) {
            return null;
        }

        usort(
            $candidates,
            static function ( array $a, array $b ): int {
                return $a['width'] <=> $b['width'];
            }
        );

        $chosen = null;
        foreach ( $candidates as $candidate ) {
            if ( $candidate['width'] >= $targetWidth ) {
                return $candidate['name'];
            }
            $chosen = $candidate['name'];
        }

        return $chosen;
    }

    public static function urlForSize( int $attachmentId, string $sizeName ): string
    {
        $url = wp_get_attachment_image_url( $attachmentId, $sizeName );

        return is_string( $url ) ? $url : '';
    }

    public static function buildSrcset( int $attachmentId, string $sizeName = 'full' ): string
    {
        if ( ! function_exists( 'wp_get_attachment_image_srcset' ) ) {
            return '';
        }

        $srcset = wp_get_attachment_image_srcset( $attachmentId, $sizeName );

        return is_string( $srcset ) ? $srcset : '';
    }

    public static function buildSizes( int $attachmentId, int $renderedWidth, string $sizeName = 'full' ): string
    {
        if ( $renderedWidth > 0 ) {
            return sprintf( '(max-width: %1$dpx) 100vw, %1$dpx', $renderedWidth );
        }

        if ( function_exists( 'wp_get_attachment_image_sizes' ) ) {
            $sizes = wp_get_attachment_image_sizes( $sizeName, null, $attachmentId );
            if ( is_string( $sizes ) && '' !== $sizes ) {
                return $sizes;
            }
        }

        return '(max-width: 768px) 100vw, (max-width: 1200px) 50vw, 33vw';
    }

    public static function fileSizeForUrl( string $url, int $attachmentId = 0 ): int
    {
        $path = self::pathFromUploadUrl( $url );
        if ( '' !== $path && is_readable( $path ) ) {
            $size = filesize( $path );

            return false !== $size ? (int) $size : 0;
        }

        if ( $attachmentId < 1 ) {
            $attachmentId = self::attachmentIdFromUrl( $url );
        }

        if ( $attachmentId > 0 ) {
            $file = get_attached_file( $attachmentId );
            if ( is_string( $file ) && is_readable( $file ) ) {
                $size = filesize( $file );

                return false !== $size ? (int) $size : 0;
            }
        }

        return 0;
    }

    private static function dimensionsFromFile( string $url ): ?array
    {
        $path = self::pathFromUploadUrl( $url );
        if ( '' === $path || ! is_readable( $path ) ) {
            return null;
        }

        $info = wp_getimagesize( $path );
        if ( ! is_array( $info ) ) {
            return null;
        }

        return [
            'width' => (int) ( $info[0] ?? 0 ),
            'height' => (int) ( $info[1] ?? 0 ),
        ];
    }

    private static function pathFromUploadUrl( string $url ): string
    {
        $uploads = wp_get_upload_dir();
        if ( empty( $uploads['baseurl'] ) || empty( $uploads['basedir'] ) ) {
            return '';
        }

        $baseurl = trailingslashit( (string) $uploads['baseurl'] );
        $basedir = trailingslashit( (string) $uploads['basedir'] );
        $normalized = self::normalizeUrl( $url );

        if ( 0 !== strpos( $normalized, $baseurl ) ) {
            return '';
        }

        $relative = ltrim( substr( $normalized, strlen( $baseurl ) ), '/' );

        return $basedir . str_replace( '/', DIRECTORY_SEPARATOR, $relative );
    }

    private static function normalizeUrl( string $url ): string
    {
        $url = trim( $url );
        if ( '' === $url ) {
            return '';
        }

        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) ) {
            return $url;
        }

        $path = isset( $parts['path'] ) ? (string) $parts['path'] : '';
        $scheme = isset( $parts['scheme'] ) ? (string) $parts['scheme'] : 'https';
        $host = isset( $parts['host'] ) ? (string) $parts['host'] : '';

        if ( '' === $host && '' !== $path ) {
            return $url;
        }

        return $scheme . '://' . $host . $path;
    }
}
