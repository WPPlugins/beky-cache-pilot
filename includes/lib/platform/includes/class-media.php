<?php
/**
 * Sideload AI-generated images into the WordPress media library and
 * record provider metadata for audit + cleanup. Used by any feature
 * plugin that produces media via the central server.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Media' ) ) {
	return;
}

class Media {

	private Logger $logger;

	public function __construct( Logger $logger ) {
		$this->logger = $logger;
		add_action( 'delete_attachment', [ $this, 'delete_clean_copy' ] );
	}

	/**
	 * Where the un-stamped copy of a logo-stamped image lives: beside it, named
	 * after it. Image editing starts from this copy so the logo is never redrawn
	 * or stamped twice. A file renamed by WordPress's own editor simply has none.
	 */
	public static function clean_copy_path( string $file_path ): string {
		$info = pathinfo( $file_path );
		$ext  = isset( $info['extension'] ) ? '.' . $info['extension'] : '';
		return $info['dirname'] . '/' . $info['filename'] . '-oaclean' . $ext;
	}

	/** WordPress only deletes the files it knows about, so remove the clean copy with its image. */
	public function delete_clean_copy( int $attachment_id ): void {
		$file_path = get_attached_file( $attachment_id );
		if ( ! is_string( $file_path ) || '' === $file_path ) {
			return;
		}
		$clean = self::clean_copy_path( $file_path );
		if ( file_exists( $clean ) ) {
			wp_delete_file( $clean );
		}
	}

	/**
	 * Sideload a remote image URL into the library.
	 *
	 * @param string   $url      Signed URL returned by /ai/image.
	 * @param int|null $post_id  Post to attach to (optional).
	 * @param array    $meta     Provider metadata to record.
	 * @return array  {ok, attachment_id?, error?}
	 */
	public function sideload( string $url, ?int $post_id, array $meta ): array {
		$url = trim( $url );
		if ( '' === $url ) {
			return [
				'ok'    => false,
				'error' => [ 'code' => 'sideload_failed', 'message' => __( 'No image URL returned.', 'beky-cache-pilot' ) ],
			];
		}

		if ( ! function_exists( 'media_sideload_image' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$desc = $meta['alt'] ?? ( $meta['prompt'] ?? '' );

		// WordPress media_sideload_image() only accepts http(s) URLs; the central
		// server returns data: URLs (legacy) or inline_b64 when object storage is off.
		if ( 0 === stripos( $url, 'data:' ) ) {
			return $this->sideload_data_url( $url, $post_id, $meta, $desc );
		}

		$id = media_sideload_image( $url, $post_id ?: 0, $desc, 'id' );

		if ( is_wp_error( $id ) ) {
			$this->logger->error( 'sideload failed', [ 'url' => $this->url_for_log( $url ), 'error' => $id->get_error_message() ] );
			return [ 'ok' => false, 'error' => [ 'code' => 'sideload_failed', 'message' => $id->get_error_message() ] ];
		}

		$file_path = get_attached_file( (int) $id );
		if ( $file_path && $this->maybe_stamp_brand_logo( $file_path, $meta ) ) {
			$metadata = wp_generate_attachment_metadata( (int) $id, $file_path );
			if ( is_array( $metadata ) ) {
				wp_update_attachment_metadata( (int) $id, $metadata );
			}
		}

		$this->record_attachment_meta( (int) $id, $meta );
		return [ 'ok' => true, 'attachment_id' => (int) $id ];
	}

	/**
	 * Stamp the saved brand logo onto an AI-sideloaded image (bottom-right).
	 *
	 * @param string               $file_path Absolute path to the image file.
	 * @param array<string, mixed> $meta      Sideload metadata (must be AI-generated).
	 * @return bool True when the file was modified.
	 */
	public function maybe_stamp_brand_logo( string $file_path, array $meta ): bool {
		if ( ! $this->is_ai_sideload( $meta ) ) {
			return false; // Not an AI-generated image — nothing to stamp.
		}
		// Per-image opt-out: hero images are generated as clean text-to-image and
		// must never be stamped (the overlay would recompress / alter the bytes).
		if ( array_key_exists( 'stamp_logo', $meta ) && ! $meta['stamp_logo'] ) {
			return false;
		}
		if ( ! class_exists( Brand::class ) ) {
			$this->logger->debug( 'brand logo stamp skipped: platform Brand class unavailable' );
			return false;
		}
		$logo_url = Brand::logo_url( 'ai-blog' );
		if ( ! Brand::logo_stamp_enabled( 'ai-blog' ) ) {
			$this->logger->debug( 'brand logo stamp skipped: stamping disabled or no logo set', [ 'logo_url' => $logo_url ] );
			return false;
		}
		if ( '' === $logo_url ) {
			$this->logger->debug( 'brand logo stamp skipped: empty logo_url' );
			return false;
		}
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			$this->logger->warn( 'brand logo stamp skipped: GD (imagecreatefromstring) is not available on this host' );
			return false;
		}
		if ( ! is_readable( $file_path ) ) {
			$this->logger->warn( 'brand logo stamp skipped: generated image file is not readable', [ 'path' => $file_path ] );
			return false;
		}

		$logo_bytes = $this->fetch_logo_bytes( $logo_url );
		if ( '' === $logo_bytes ) {
			$this->logger->warn( 'brand logo stamp skipped: could not load logo bytes', [ 'url' => $logo_url ] );
			return false;
		}

		$mime = wp_check_filetype( $file_path )['type'] ?: 'image/jpeg';
		if ( str_contains( strtolower( $mime ), 'svg' ) ) {
			$this->logger->debug( 'brand logo stamp skipped: base image is SVG', [ 'path' => $file_path ] );
			return false;
		}

		$clean = self::clean_copy_path( $file_path );
		$kept  = copy( $file_path, $clean );

		$stamped = $this->stamp_logo_with_gd( $file_path, $logo_bytes, $mime );
		if ( ! $stamped && $kept ) {
			wp_delete_file( $clean ); // Nothing was stamped, so the image itself is already clean.
		}
		if ( $stamped ) {
			$this->logger->info( 'brand logo stamped onto AI image', [ 'path' => $file_path ] );
		} else {
			$this->logger->warn( 'brand logo stamp failed during GD compositing', [ 'path' => $file_path ] );
		}
		return $stamped;
	}

	/**
	 * Sideload from a central /ai/image payload (inline_b64 or url).
	 *
	 * @param array<string, mixed> $data API response data.
	 * @return array{ok: bool, attachment_id?: int, error?: array{code: string, message: string}}
	 */
	public function sideload_image_data( array $data, ?int $post_id, array $meta ): array {
		$desc = $meta['alt'] ?? ( $meta['prompt'] ?? '' );

		if ( ! empty( $data['inline_b64'] ) && is_string( $data['inline_b64'] ) ) {
			$bytes = base64_decode( $data['inline_b64'], true );
			if ( false === $bytes || '' === $bytes ) {
				return [
					'ok'    => false,
					'error' => [ 'code' => 'sideload_failed', 'message' => __( 'Could not decode image data.', 'beky-cache-pilot' ) ],
				];
			}
			$mime = is_string( $data['content_type'] ?? null ) ? (string) $data['content_type'] : 'image/png';
			return $this->sideload_bytes( $bytes, $mime, $post_id, $meta, $desc );
		}

		return $this->sideload( (string) ( $data['url'] ?? '' ), $post_id, $meta );
	}

	/**
	 * Write raw image bytes into the media library.
	 *
	 * @return array{ok: bool, attachment_id?: int, error?: array{code: string, message: string}}
	 */
	public function sideload_bytes( string $bytes, string $mime, ?int $post_id, array $meta, string $desc = '' ): array {
		if ( '' === $bytes ) {
			return [
				'ok'    => false,
				'error' => [ 'code' => 'sideload_failed', 'message' => __( 'Empty image data.', 'beky-cache-pilot' ) ],
			];
		}

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		if ( '' === $desc ) {
			$desc = $meta['alt'] ?? ( $meta['prompt'] ?? '' );
		}

		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['error'] ) ) {
			return [
				'ok'    => false,
				'error' => [ 'code' => 'sideload_failed', 'message' => (string) $upload_dir['error'] ],
			];
		}

		$mime      = strtolower( trim( $mime ) );
		$ext       = $this->extension_for_mime( $mime );
		$filename  = wp_unique_filename( $upload_dir['path'], 'beky-ai' . $ext );
		$upload    = wp_upload_bits( $filename, null, $bytes );
		if ( ! empty( $upload['error'] ) ) {
			$this->logger->error( 'sideload bytes upload failed', [ 'error' => $upload['error'] ] );
			return [
				'ok'    => false,
				'error' => [ 'code' => 'sideload_failed', 'message' => (string) $upload['error'] ],
			];
		}

		$file_path  = $upload['file'];
		$this->maybe_stamp_brand_logo( $file_path, $meta );
		$file_type  = wp_check_filetype( basename( $file_path ), null );
		$attachment = [
			'post_mime_type' => $file_type['type'] ?: $mime,
			'post_title'     => sanitize_file_name( pathinfo( $filename, PATHINFO_FILENAME ) ),
			'post_content'   => $desc,
			'post_status'    => 'inherit',
		];
		if ( $post_id ) {
			$attachment['post_parent'] = $post_id;
		}

		$attachment_id = wp_insert_attachment( $attachment, $file_path, $post_id ?: 0 );
		if ( is_wp_error( $attachment_id ) ) {
			$this->logger->error( 'sideload bytes insert failed', [ 'error' => $attachment_id->get_error_message() ] );
			return [
				'ok'    => false,
				'error' => [ 'code' => 'sideload_failed', 'message' => $attachment_id->get_error_message() ],
			];
		}

		$metadata = wp_generate_attachment_metadata( $attachment_id, $file_path );
		if ( is_array( $metadata ) ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}

		$this->record_attachment_meta( (int) $attachment_id, $meta );
		return [ 'ok' => true, 'attachment_id' => (int) $attachment_id ];
	}

	/**
	 * Sideload a base64 data URL (dev / no-S3 responses from the central server).
	 *
	 * @return array{ok: bool, attachment_id?: int, error?: array{code: string, message: string}}
	 */
	private function sideload_data_url( string $data_url, ?int $post_id, array $meta, string $desc ): array {
		if ( ! preg_match( '/^data:([^;]+);base64,(.+)$/is', $data_url, $matches ) ) {
			return [
				'ok'    => false,
				'error' => [ 'code' => 'sideload_failed', 'message' => __( 'Invalid image data URL.', 'beky-cache-pilot' ) ],
			];
		}

		$mime  = strtolower( trim( $matches[1] ) );
		$bytes = base64_decode( $matches[2], true );
		if ( false === $bytes || '' === $bytes ) {
			return [
				'ok'    => false,
				'error' => [ 'code' => 'sideload_failed', 'message' => __( 'Could not decode image data.', 'beky-cache-pilot' ) ],
			];
		}

		return $this->sideload_bytes( $bytes, $mime, $post_id, $meta, $desc );
	}

	private function record_attachment_meta( int $attachment_id, array $meta ): void {
		update_post_meta( $attachment_id, '_beky_plugin', sanitize_text_field( (string) ( $meta['plugin_slug'] ?? '' ) ) );
		update_post_meta( $attachment_id, '_beky_provider', sanitize_text_field( (string) ( $meta['provider'] ?? '' ) ) );
		update_post_meta( $attachment_id, '_beky_model', sanitize_text_field( (string) ( $meta['model'] ?? '' ) ) );
		update_post_meta( $attachment_id, '_beky_prompt', sanitize_textarea_field( (string) ( $meta['prompt'] ?? '' ) ) );
		update_post_meta( $attachment_id, '_beky_credits_used', (int) ( $meta['credits_used'] ?? 0 ) );
		update_post_meta( $attachment_id, '_beky_image_id', sanitize_text_field( (string) ( $meta['image_id'] ?? '' ) ) );

		if ( ! empty( $meta['alt'] ) ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $meta['alt'] ) );
		}
	}

	private function extension_for_mime( string $mime ): string {
		$map = [
			'image/png'  => '.png',
			'image/jpeg' => '.jpg',
			'image/jpg'  => '.jpg',
			'image/webp' => '.webp',
			'image/gif'  => '.gif',
		];
		return $map[ $mime ] ?? '.png';
	}

	/** Avoid logging full data URLs (can be megabytes of base64). */
	private function url_for_log( string $url ): string {
		if ( 0 === stripos( $url, 'data:' ) ) {
			return 'data:…;base64,(redacted)';
		}
		return $url;
	}

	public function set_featured( int $post_id, int $attachment_id ): bool {
		return (bool) set_post_thumbnail( $post_id, $attachment_id );
	}

	/**
	 * @param array<string, mixed> $meta
	 */
	private function is_ai_sideload( array $meta ): bool {
		return ! empty( $meta['provider'] ) || ! empty( $meta['plugin_slug'] );
	}

	/**
	 * Load the raw bytes of the brand logo, ready for GD compositing.
	 *
	 * GD cannot read SVG, which is a very common logo format, so SVG sources
	 * are rasterized to PNG via Imagick first. Returns '' when the logo cannot
	 * be loaded or rasterized; the caller logs the skip.
	 */
	private function fetch_logo_bytes( string $url ): string {
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url ) {
			return '';
		}

		$is_svg = (bool) preg_match( '/\.svg(\?|$)/i', $url );
		$bytes  = '';

		// Prefer reading the file straight off disk — robust against hosts where
		// the site can't HTTP-fetch its own uploads (containers, internal URLs).
		$local = $this->local_path_for_url( $url );
		if ( '' !== $local && is_readable( $local ) ) {
			$contents = file_get_contents( $local );
			if ( is_string( $contents ) ) {
				$bytes = $contents;
			}
			$path_type = (string) ( wp_check_filetype( $local )['type'] ?? '' );
			if ( str_contains( strtolower( $path_type ), 'svg' ) ) {
				$is_svg = true;
			}
		}

		if ( '' === $bytes ) {
			$response = wp_remote_get( $url, [ 'timeout' => 15 ] );
			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				return '';
			}
			$content_type = (string) wp_remote_retrieve_header( $response, 'content-type' );
			if ( str_contains( strtolower( $content_type ), 'svg' ) ) {
				$is_svg = true;
			}
			$bytes = (string) wp_remote_retrieve_body( $response );
		}

		if ( '' === $bytes ) {
			return '';
		}

		return $is_svg ? $this->rasterize_svg( $bytes ) : $bytes;
	}

	/**
	 * Resolve a media URL to its file on disk. Tries the attachment lookup
	 * first, then maps an uploads URL directly to the uploads dir — covering
	 * size-suffixed or CDN-rewritten URLs that attachment_url_to_postid misses.
	 */
	private function local_path_for_url( string $url ): string {
		$attachment_id = attachment_url_to_postid( $url );
		if ( $attachment_id ) {
			$path = get_attached_file( $attachment_id );
			if ( is_string( $path ) && '' !== $path ) {
				return $path;
			}
		}

		$uploads = wp_get_upload_dir();
		if ( empty( $uploads['baseurl'] ) || empty( $uploads['basedir'] ) ) {
			return '';
		}
		// Compare scheme-relative so http/https mismatches don't defeat the map.
		$baseurl = (string) preg_replace( '#^https?:#', '', (string) $uploads['baseurl'] );
		$target  = (string) preg_replace( '#^https?:#', '', $url );
		if ( ! str_starts_with( $target, $baseurl ) ) {
			return '';
		}
		$relative  = ltrim( substr( $target, strlen( $baseurl ) ), '/' );
		$relative  = explode( '?', $relative )[0];
		$candidate = trailingslashit( (string) $uploads['basedir'] ) . $relative;
		return is_readable( $candidate ) ? $candidate : '';
	}

	/**
	 * Rasterize SVG markup to transparent PNG bytes via Imagick so GD can
	 * composite it. Returns '' when Imagick (with an SVG delegate) is missing
	 * or rendering fails — the caller then skips stamping gracefully.
	 */
	private function rasterize_svg( string $svg_bytes ): string {
		if ( '' === $svg_bytes ) {
			return '';
		}
		if ( ! class_exists( '\Imagick' ) ) {
			$this->logger->warn( 'brand logo is SVG but Imagick is unavailable to rasterize it; upload a PNG logo to enable the overlay' );
			return '';
		}
		try {
			$im = new \Imagick();
			$im->setBackgroundColor( new \ImagickPixel( 'transparent' ) );
			// Set before reading so the SVG is rasterized at a crisp size.
			$im->setResolution( 300, 300 );
			$im->readImageBlob( $svg_bytes );
			$im->setImageFormat( 'png32' );
			$png = $im->getImageBlob();
			$im->clear();
			$im->destroy();
			return is_string( $png ) ? $png : '';
		} catch ( \Throwable $e ) {
			$this->logger->warn( 'brand logo SVG rasterization failed', [ 'error' => $e->getMessage() ] );
			return '';
		}
	}

	private function stamp_logo_with_gd( string $file_path, string $logo_bytes, string $mime ): bool {
		$base_bytes = file_get_contents( $file_path );
		if ( ! is_string( $base_bytes ) || '' === $base_bytes ) {
			return false;
		}

		$base = @imagecreatefromstring( $base_bytes );
		$logo = @imagecreatefromstring( $logo_bytes );
		if ( ! $base || ! $logo ) {
			if ( $base ) {
				imagedestroy( $base );
			}
			if ( $logo ) {
				imagedestroy( $logo );
			}
			return false;
		}

		$base_w = imagesx( $base );
		$base_h = imagesy( $base );
		$logo_w = imagesx( $logo );
		$logo_h = imagesy( $logo );
		if ( $base_w < 1 || $base_h < 1 || $logo_w < 1 || $logo_h < 1 ) {
			imagedestroy( $base );
			imagedestroy( $logo );
			return false;
		}

		// Keep the stamp small and subtle — a branding mark, not a focal point.
		$max_logo_w = (int) max( 36, round( $base_w * 0.09 ) );
		$scale      = min( 1.0, $max_logo_w / $logo_w );
		$target_w   = (int) max( 1, round( $logo_w * $scale ) );
		$target_h   = (int) max( 1, round( $logo_h * $scale ) );
		$padding    = (int) max( 10, round( $base_w * 0.025 ) );
		$dest_x     = $base_w - $target_w - $padding;
		$dest_y     = $base_h - $target_h - $padding;

		imagealphablending( $base, true );
		imagesavealpha( $base, true );

		$resized = imagecreatetruecolor( $target_w, $target_h );
		imagealphablending( $resized, false );
		imagesavealpha( $resized, true );
		$transparent = imagecolorallocatealpha( $resized, 0, 0, 0, 127 );
		imagefill( $resized, 0, 0, $transparent );
		imagecopyresampled( $resized, $logo, 0, 0, 0, 0, $target_w, $target_h, $logo_w, $logo_h );
		imagecopy( $base, $resized, $dest_x, $dest_y, 0, 0, $target_w, $target_h );

		imagedestroy( $logo );
		imagedestroy( $resized );

		$saved = $this->save_gd_image( $base, $file_path, $mime );
		imagedestroy( $base );
		return $saved;
	}

	private function save_gd_image( $image, string $file_path, string $mime ): bool {
		$mime = strtolower( $mime );
		switch ( $mime ) {
			case 'image/jpeg':
			case 'image/jpg':
				return imagejpeg( $image, $file_path, 82 );
			case 'image/webp':
				return function_exists( 'imagewebp' ) ? imagewebp( $image, $file_path, 80 ) : false;
			case 'image/gif':
				return imagegif( $image, $file_path );
			case 'image/png':
			default:
				imagealphablending( $image, false );
				imagesavealpha( $image, true );
				return imagepng( $image, $file_path, 6 );
		}
	}
}
