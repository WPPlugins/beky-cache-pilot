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

		$this->record_attachment_meta( (int) $id, $meta );
		return [ 'ok' => true, 'attachment_id' => (int) $id ];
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
}
