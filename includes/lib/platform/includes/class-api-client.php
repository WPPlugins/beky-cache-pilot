<?php
/**
 * Thin HTTP client to the Beky central server.
 *
 * Plugin-agnostic. The optional Bearer site_token tells the server which
 * (license, plugin) the request is for via JWT claims.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Api_Client' ) ) {
	return;
}

class Api_Client {

	/** Full blog drafts / outlines routinely exceed 20s. */
	public const LLM_TIMEOUT     = 300;
	/** Image generation via OpenRouter can be slow; allow the full 300 s for any provider. */
	public const IMAGE_TIMEOUT   = 300;
	public const DEFAULT_TIMEOUT = 30;

	private Logger $logger;

	public function __construct( Logger $logger ) {
		$this->logger = $logger;
		add_filter( 'http_api_curl', [ $this, 'enforce_curl_timeout' ], 10, 3 );
	}

	/**
	 * Paths that proxy to the central LLM (plugins/{slug}/ai/* or legacy /ai/*).
	 */
	public static function is_long_running_ai_path( string $path ): bool {
		if ( preg_match( '#/plugins/[^/]+/ai/#', $path ) ) {
			return true;
		}
		return (bool) preg_match(
			'#/ai/(outline|generate|scrape|rewrite|summarize|seo|translate|image|topics|embed)(/|$)#',
			$path
		);
	}

	/**
	 * Returns true when the path targets the image generation endpoint.
	 * Used to apply IMAGE_TIMEOUT so image calls have an explicit, independently-tunable budget.
	 */
	public static function is_image_ai_path( string $path ): bool {
		return (bool) preg_match( '#/ai/image(/|$)#', $path );
	}

	/**
	 * Some hosts ignore wp_remote_request timeout; set cURL directly for Beky API LLM calls.
	 *
	 * @param resource $handle cURL handle.
	 */
	public function enforce_curl_timeout( $handle, $request, string $url ) {
		$path = self::path_from_api_url( $url );
		if ( $path && self::is_long_running_ai_path( $path ) ) {
			$curl_timeout = self::is_image_ai_path( $path ) ? self::IMAGE_TIMEOUT : self::LLM_TIMEOUT;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- http_api_curl filter; tune timeout on WP's handle only.
			curl_setopt( $handle, CURLOPT_TIMEOUT, $curl_timeout );
		}
		return $handle;
	}

	private static function path_from_api_url( string $url ): ?string {
		$base = Platform::api_base() . '/';
		if ( strpos( $url, $base ) !== 0 ) {
			return null;
		}
		return ltrim( substr( $url, strlen( $base ) ), '/' );
	}

	private function resolve_timeout( string $path, string $method ): int {
		$timeout = self::DEFAULT_TIMEOUT;
		if ( self::is_long_running_ai_path( $path ) ) {
			// Image calls use their own dedicated constant so the budget can be
			// tuned independently from text-generation LLM calls.
			$timeout = self::is_image_ai_path( $path ) ? self::IMAGE_TIMEOUT : self::LLM_TIMEOUT;
		}
		$timeout = (int) apply_filters( 'beky_platform_http_timeout', $timeout, $path, $method );
		return max( 1, $timeout );
	}

	public function get( string $path, array $args = [], ?string $token = null ): array {
		return $this->request( 'GET', $path, $args, null, $token );
	}

	public function post( string $path, array $body = [], ?string $token = null ): array {
		return $this->request( 'POST', $path, [], $body, $token );
	}

	public function request( string $method, string $path, array $query = [], ?array $body = null, ?string $token = null ): array {
		$result = $this->send( $method, $path, $query, $body, $token );
		if ( ! empty( $result['ok'] ) ) {
			do_action( 'beky_platform_api_success', $path, $result, $token );
		} else {
			do_action( 'beky_platform_api_error', $path, $result, $token );
		}
		return $result;
	}

	private function send( string $method, string $path, array $query, ?array $body, ?string $token ): array {
		$url = trailingslashit( Platform::api_base() ) . ltrim( $path, '/' );
		if ( $query ) {
			$url = add_query_arg( $query, $url );
		}

		$headers = [
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
			'User-Agent'   => sprintf(
				'BekyPlatform/%s; WordPress/%s; +%s',
				BEKY_PLATFORM_VERSION,
				get_bloginfo( 'version' ),
				home_url( '/' )
			),
			'X-Site-Id'    => Platform::site_id(),
		];
		if ( $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		/**
		 * Lets a feature plugin attach extra request headers (for example the
		 * `X-Orthoplex-Run-*` labels that group AI calls in the server's usage
		 * log). Servers that do not read a header simply ignore it.
		 *
		 * @param array<string, string> $headers Headers about to be sent.
		 * @param string                $path    API path relative to the base URL.
		 * @param string                $method  HTTP method.
		 */
		$filtered = apply_filters( 'beky_platform_request_headers', $headers, $path, $method );
		if ( is_array( $filtered ) ) {
			// Identity and auth headers are not negotiable.
			$headers = array_merge( $filtered, array_intersect_key( $headers, array_flip( [ 'Authorization', 'X-Site-Id' ] ) ) );
		}

		$timeout = $this->resolve_timeout( $path, $method );

		$args = [
			'method'  => $method,
			'headers' => $headers,
			'timeout' => $timeout,
		];
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			$this->logger->error( 'api transport error', [ 'url' => $url, 'message' => $response->get_error_message() ] );
			return $this->error( 'transport_error', $response->get_error_message() );
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$raw     = (string) wp_remote_retrieve_body( $response );
		$decoded = json_decode( $raw, true );

		if ( ! is_array( $decoded ) ) {
			$this->logger->warn( 'api non-json response', [ 'url' => $url, 'status' => $code, 'body' => substr( $raw, 0, 200 ) ] );
			return $this->error( 'bad_response', __( 'Server returned an invalid response.', 'beky-cache-pilot' ) );
		}

		if ( $code >= 200 && $code < 300 && ! empty( $decoded['ok'] ) ) {
			$result = [
				'ok'      => true,
				'data'    => $decoded['data'] ?? [],
				'headers' => $this->extract_meta_headers( $response ),
			];
			return $result;
		}

		$err = $decoded['error'] ?? [];
		$this->logger->warn(
			'api request failed',
			[
				'path'   => $path,
				'status' => $code,
				'error'  => $err,
			]
		);
		return $this->error(
			$err['code'] ?? ( 'http_' . $code ),
			$err['message'] ?? __( 'Request failed.', 'beky-cache-pilot' ),
			$err['hint'] ?? null,
			$code,
			is_array( $err['data'] ?? null ) ? $err['data'] : []
		);
	}

	private function extract_meta_headers( $response ): array {
		$out  = [];
		$keys = [ 'X-Credits-Remaining', 'X-Credits-Used', 'X-Plan', 'X-Site-Token-Refresh', 'X-Seat-Limit', 'X-Seat-Remaining' ];
		foreach ( $keys as $k ) {
			$v = wp_remote_retrieve_header( $response, strtolower( $k ) );
			if ( '' !== $v ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	/**
	 * @param array $data Structured detail from the server, e.g. the
	 *                    remaining/required figures on `credits_exhausted`.
	 *                    Passed through so the UI can explain the failure
	 *                    rather than echo a bare English string.
	 */
	private function error( string $code, string $message, ?string $hint = null, int $status = 0, array $data = [] ): array {
		return [
			'ok'    => false,
			// array_filter drops falsy values, so an empty $data would vanish
			// anyway — collapsing it to null makes that explicit.
			'error' => array_filter( [
				'code'    => $code,
				'message' => $message,
				'hint'    => $hint,
				'status'  => $status ?: null,
				'data'    => $data ?: null,
			] ),
		];
	}
}
