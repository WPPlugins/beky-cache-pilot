<?php
/**
 * Beky Cache Pilot: serve cached pages before WordPress loads.
 *
 * Loaded by wp-content/advanced-cache.php (when WP_CACHE is true), so it runs before
 * WordPress, plugins or the theme load: no WordPress functions are available here.
 * It only answers when it can do so exactly as the plugin would; anything unusual
 * (a login or cart cookie, an unusual URL, a missing or stale file) falls through to
 * WordPress, where the plugin's normal cache path still runs.
 *
 * @package Beky\CachePilot
 */

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky_CachePilot_Early_Serve', false ) ) {
	return;
}

/**
 * Decision logic is pure (arrays in, array out) so it can be unit-tested.
 */
final class Beky_CachePilot_Early_Serve {

	/** Bumped when the site config format changes; older configs are ignored. */
	const CONFIG_VERSION = 1;

	const HEADER = 'X-Beky-Cache';

	/**
	 * Version of the .headers file written with each page. Pages without a file of this
	 * version (e.g. stored by an older plugin version) are left to WordPress.
	 */
	const HEADERS_VERSION = 2;

	/**
	 * Response headers never replayed from a stored page: per-response, hop-by-hop,
	 * set by the server or by this drop-in itself.
	 */
	const SKIP_HEADERS = array(
		'set-cookie', 'content-length', 'content-encoding', 'transfer-encoding', 'connection',
		'keep-alive', 'date', 'location', 'status', 'refresh', 'x-powered-by', 'content-type',
		'last-modified', 'etag', 'age', 'www-authenticate', 'proxy-authenticate', 'trailer',
		'upgrade', 'te', 'server', 'accept-ranges', 'content-range', 'expires', 'pragma',
	);

	/** Requests to these paths are never served from the cache. */
	const BYPASS_PATH_PREFIXES = array(
		'/wp-admin',
		'/wp-login.php',
		'/wp-json',
		'/wp-cron.php',
		'/xmlrpc.php',
		'/wp-comments-post.php',
		'/wp-content/',
		'/wp-includes/',
		'/feed',
		'/comments/feed',
	);

	/** Cookies that mean a personalised response. */
	const BYPASS_COOKIE_PREFIXES = array(
		'wordpress_logged_in_',
		'wp-postpass_',
		'comment_author_',
		'woocommerce_items_in_cart',
		'woocommerce_cart_hash',
		'wp_woocommerce_session_',
		'edd_items_in_cart',
	);

	/**
	 * Entry point called by advanced-cache.php.
	 *
	 * @param string $config_dir Directory holding the site config files.
	 */
	public static function run( $config_dir ) {
		// Output-buffer depth before any plugin loads: buffers opened above it by other
		// plugins mark the pages they wrap as not servable here (see OutputBuffers).
		if ( ! defined( 'BEKY_CACHEPILOT_OB_BASELINE' ) ) {
			define( 'BEKY_CACHEPILOT_OB_BASELINE', ob_get_level() );
		}

		// WordPress (and its sanitize functions) is not loaded yet. The host is reduced to
		// host-name characters here; the URI is only ever used after normalize_request_uri()
		// accepted it against a strict character whitelist.
		$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( (string) preg_replace( '/[^A-Za-z0-9.:\-]/', '', (string) $_SERVER['HTTP_HOST'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated by normalize_request_uri().

		$config = self::load_site_config( $config_dir, $host, $uri );
		if ( null === $config ) {
			return;
		}

		$decision = self::decide( $_SERVER, $_COOKIE, $config, time() );
		if ( empty( $decision['serve'] ) ) {
			if ( ! defined( 'BEKY_CACHEPILOT_EARLY_MISS' ) ) {
				define( 'BEKY_CACHEPILOT_EARLY_MISS', (string) $decision['reason'] );
			}
			return;
		}

		self::send( $decision, $config, $_SERVER );
	}

	/**
	 * Find this request's site config: the longest path prefix registered for the host.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function load_site_config( $config_dir, $host, $uri ) {
		if ( '' === $host || ! preg_match( '/^[a-z0-9.\-]+(:[0-9]+)?$/', $host ) ) {
			return null;
		}

		$file = rtrim( (string) $config_dir, '/' ) . '/site-' . self::host_file_slug( $host ) . '.php';
		if ( ! is_file( $file ) ) {
			return null;
		}

		$sites = self::read_config_file( $file );
		if ( array() === $sites ) {
			return null;
		}

		return self::pick_site( $sites, $uri );
	}

	/** First line of a config file: a web request for the file runs it and gets nothing. */
	const CONFIG_GUARD = "<?php exit; ?>\n";

	/**
	 * Read a config file as data (never include()d, so opcache never serves an old copy).
	 *
	 * @return array<string, array<string, mixed>> Sites keyed by path prefix.
	 */
	public static function read_config_file( $file ) {
		$raw = @file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_string( $raw ) || 0 !== strpos( $raw, self::CONFIG_GUARD ) ) {
			return array();
		}
		$data = json_decode( substr( $raw, strlen( self::CONFIG_GUARD ) ), true );

		return is_array( $data ) && isset( $data['sites'] ) && is_array( $data['sites'] ) ? $data['sites'] : array();
	}

	/**
	 * @param array<string, array<string, mixed>> $sites Keyed by path prefix ("/", "/blog/").
	 * @return array<string, mixed>|null
	 */
	public static function pick_site( array $sites, $uri ) {
		$path = (string) parse_url( '/' . ltrim( (string) $uri, '/' ), PHP_URL_PATH );
		$best = null;
		$best_len = -1;
		foreach ( $sites as $prefix => $site ) {
			$prefix = (string) $prefix;
			if ( ! is_array( $site ) || 0 !== strpos( $path . ( '/' === substr( $path, -1 ) ? '' : '/' ), $prefix ) ) {
				continue;
			}
			if ( strlen( $prefix ) > $best_len ) {
				$best = $site;
				$best_len = strlen( $prefix );
			}
		}

		if ( null === $best || (int) ( isset( $best['version'] ) ? $best['version'] : 0 ) !== self::CONFIG_VERSION || empty( $best['enabled'] ) ) {
			return null;
		}

		return $best;
	}

	public static function host_file_slug( $host ) {
		return preg_replace( '/[^a-z0-9.\-]/', '_', strtolower( (string) $host ) );
	}

	/**
	 * Decide whether to serve, and from which file.
	 *
	 * @param array<string, mixed> $server
	 * @param array<string, mixed> $cookies
	 * @param array<string, mixed> $config
	 * @return array{serve: bool, reason: string, path?: string, gz_path?: string, mtime?: int}
	 */
	public static function decide( array $server, array $cookies, array $config, $now ) {
		$method = isset( $server['REQUEST_METHOD'] ) ? strtoupper( (string) $server['REQUEST_METHOD'] ) : 'GET';
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return array( 'serve' => false, 'reason' => 'method' );
		}

		$host = isset( $server['HTTP_HOST'] ) ? strtolower( (string) $server['HTTP_HOST'] ) : '';
		if ( '' === $host || $host !== (string) $config['host_header'] ) {
			return array( 'serve' => false, 'reason' => 'host' );
		}

		if ( isset( $config['https'] ) && null !== $config['https'] && (bool) $config['https'] !== self::is_https( $server ) ) {
			return array( 'serve' => false, 'reason' => 'scheme' );
		}

		$cookie_prefixes = array_merge( self::BYPASS_COOKIE_PREFIXES, isset( $config['bypass_cookies'] ) ? (array) $config['bypass_cookies'] : array() );
		if ( self::has_bypass_cookie( $cookies, $cookie_prefixes ) ) {
			return array( 'serve' => false, 'reason' => 'cookie' );
		}

		$uri = isset( $server['REQUEST_URI'] ) ? (string) $server['REQUEST_URI'] : '/';
		$normalized = self::normalize_request_uri(
			$uri,
			isset( $config['ignored_query_keys'] ) ? (array) $config['ignored_query_keys'] : array(),
			isset( $config['excluded_query_keys'] ) ? (array) $config['excluded_query_keys'] : array()
		);
		if ( null === $normalized ) {
			return array( 'serve' => false, 'reason' => 'uri' );
		}

		$key = self::cache_key( (string) $config['key_host'], $normalized );
		$variant = self::is_mobile( $server ) ? 'mobile' : 'desktop';
		$path = rtrim( (string) $config['root'], '/' ) . '/' . $variant . '/' . $key . '.html';

		$mtime = @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $mtime ) {
			return array( 'serve' => false, 'reason' => 'miss' );
		}
		if ( ( (int) $now - (int) $mtime ) > (int) $config['lifetime'] ) {
			return array( 'serve' => false, 'reason' => 'expired' );
		}

		$result = array(
			'serve'  => true,
			'reason' => 'hit',
			'path'   => $path,
			'mtime'  => (int) $mtime,
		);

		// Headers WordPress sent with this page when it was stored. Without that record
		// (or when the page set a cookie) WordPress serves it, so nothing is lost.
		$headers_file = $path . '.headers';
		$headers_mtime = @filemtime( $headers_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$stored = ( false !== $headers_mtime && $headers_mtime >= $mtime ) ? self::read_headers_file( $headers_file ) : null;
		if ( null === $stored ) {
			return array( 'serve' => false, 'reason' => 'headers' );
		}
		if ( ! empty( $stored['cookies'] ) ) {
			return array( 'serve' => false, 'reason' => 'cookie_page' );
		}
		// Another plugin's output filter rewrote this page when WordPress sent it.
		if ( ! empty( $stored['outer'] ) ) {
			return array( 'serve' => false, 'reason' => 'outer_buffer' );
		}
		// The page must be exactly as written (a damaged or partly written file never goes out).
		if ( $stored['size'] !== (int) @filesize( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return array( 'serve' => false, 'reason' => 'size' );
		}
		$result['headers'] = $stored['headers'];

		if ( ! empty( $config['gzip'] ) && self::accepts_gzip( $server ) ) {
			$gz = $path . '.gz';
			$gz_mtime = @filemtime( $gz ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			// Only the copy written with this exact page (never an older or damaged one).
			if ( false !== $gz_mtime && $gz_mtime >= $mtime && $stored['gz_size'] > 0 && $stored['gz_size'] === (int) @filesize( $gz ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$result['gz_path'] = $gz;
			}
		}

		return $result;
	}

	/**
	 * Rebuild the plugin's normalized cache-key URI, or null when the URI is one the
	 * plugin would transform differently (percent-encoding, spaces, slashes...).
	 *
	 * Mirrors CacheManager::normalizeRequestUriForKey() for the URIs it accepts.
	 *
	 * @param string[] $ignored_keys  Query keys dropped from the key.
	 * @param string[] $excluded_keys Query keys that bypass the cache.
	 */
	public static function normalize_request_uri( $uri, array $ignored_keys, array $excluded_keys ) {
		$uri = (string) $uri;
		if ( '' === $uri || '/' !== $uri[0] || 0 === strpos( $uri, '//' ) ) {
			return null;
		}
		// Only plain URIs: sanitize_text_field() on the plugin side is the identity for these.
		if ( ! preg_match( '#^/[A-Za-z0-9\-._~!$&\'()*+,;=:@/?]*$#', $uri ) ) {
			return null;
		}

		$path = parse_url( $uri, PHP_URL_PATH );
		$path = ( is_string( $path ) && '' !== $path ) ? $path : '/';
		foreach ( self::BYPASS_PATH_PREFIXES as $prefix ) {
			if ( 0 === strpos( $path, $prefix ) ) {
				return null;
			}
		}
		if ( preg_match( '#\.(xml|txt|php|xsl|json)$#i', $path ) || false !== strpos( $path, '/feed/' ) ) {
			return null;
		}

		$query = parse_url( $uri, PHP_URL_QUERY );
		$query = is_string( $query ) ? $query : '';
		if ( '' === $query ) {
			return $path;
		}

		$args = array();
		parse_str( $query, $args );
		$excluded = array_flip( array_map( 'strtolower', $excluded_keys ) );
		foreach ( array_keys( $args ) as $key ) {
			if ( isset( $excluded[ strtolower( (string) $key ) ] ) ) {
				return null;
			}
		}
		foreach ( $ignored_keys as $key ) {
			unset( $args[ $key ] );
		}
		foreach ( array_keys( $args ) as $key ) {
			if ( 0 === stripos( (string) $key, 'utm_' ) ) {
				unset( $args[ $key ] );
			}
		}
		ksort( $args, SORT_STRING );
		$filtered = http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );

		return $path . ( '' !== $filtered ? '?' . $filtered : '' );
	}

	/** Same material as CacheManager: "host[:port]|<normalized uri>|guest". */
	public static function cache_key( $key_host, $normalized ) {
		$core = '' === (string) $key_host ? (string) $normalized : $key_host . '|' . $normalized;

		return md5( $core . '|guest' );
	}

	/** Copy of WordPress core's wp_is_mobile() (without its filter). */
	public static function is_mobile( array $server ) {
		if ( isset( $server['HTTP_SEC_CH_UA_MOBILE'] ) ) {
			return '?1' === $server['HTTP_SEC_CH_UA_MOBILE'];
		}
		if ( empty( $server['HTTP_USER_AGENT'] ) ) {
			return false;
		}
		$ua = (string) $server['HTTP_USER_AGENT'];
		foreach ( array( 'Mobile', 'Android', 'Silk/', 'Kindle', 'BlackBerry', 'Opera Mini', 'Opera Mobi' ) as $needle ) {
			if ( false !== strpos( $ua, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $cookies
	 * @param string[]             $prefixes
	 */
	public static function has_bypass_cookie( array $cookies, array $prefixes ) {
		foreach ( array_keys( $cookies ) as $name ) {
			foreach ( $prefixes as $prefix ) {
				if ( '' !== $prefix && 0 === strpos( (string) $name, (string) $prefix ) ) {
					return true;
				}
			}
		}

		return false;
	}

	public static function accepts_gzip( array $server ) {
		if ( ini_get( 'zlib.output_compression' ) ) {
			return false;
		}
		$accept = isset( $server['HTTP_ACCEPT_ENCODING'] ) ? strtolower( (string) $server['HTTP_ACCEPT_ENCODING'] ) : '';

		return false !== strpos( $accept, 'gzip' );
	}

	public static function is_https( array $server ) {
		if ( isset( $server['HTTPS'] ) && '' !== $server['HTTPS'] && 'off' !== strtolower( (string) $server['HTTPS'] ) ) {
			return true;
		}
		if ( isset( $server['SERVER_PORT'] ) && '443' === (string) $server['SERVER_PORT'] ) {
			return true;
		}
		if ( isset( $server['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( (string) $server['HTTP_X_FORWARDED_PROTO'] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Send the cached page and stop.
	 *
	 * @param array<string, mixed> $decision
	 * @param array<string, mixed> $config
	 * @param array<string, mixed> $server
	 */
	private static function send( array $decision, array $config, array $server ) {
		$use_gz = isset( $decision['gz_path'] );
		$file   = $use_gz ? $decision['gz_path'] : $decision['path'];
		$size   = @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $size || headers_sent() ) {
			return;
		}

		$last_modified = gmdate( 'D, d M Y H:i:s', (int) $decision['mtime'] ) . ' GMT';
		$charset = isset( $config['charset'] ) && '' !== $config['charset'] ? (string) $config['charset'] : 'UTF-8';

		header( 'Content-Type: text/html; charset=' . $charset );
		header( 'Last-Modified: ' . $last_modified );
		header( 'Vary: Accept-Encoding' );
		foreach ( isset( $decision['headers'] ) ? (array) $decision['headers'] : array() as $line ) {
			header( $line[0] . ': ' . $line[1], false );
		}
		if ( ! empty( $config['status_header'] ) ) {
			header( self::HEADER . ': HIT; early' );
		}

		$since = isset( $server['HTTP_IF_MODIFIED_SINCE'] ) ? strtotime( (string) $server['HTTP_IF_MODIFIED_SINCE'] ) : false;
		if ( false !== $since && $since >= (int) $decision['mtime'] ) {
			self::record_stat( $config, 'hit' );
			http_response_code( 304 );
			exit;
		}

		if ( $use_gz ) {
			header( 'Content-Encoding: gzip' );
		}
		header( 'Content-Length: ' . $size );
		http_response_code( 200 );

		self::record_stat( $config, 'hit' );

		$method = isset( $server['REQUEST_METHOD'] ) ? strtoupper( (string) $server['REQUEST_METHOD'] ) : 'GET';
		if ( 'HEAD' !== $method ) {
			readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		}
		exit;
	}

	/**
	 * Allowlisted headers stored with a page (file.html.headers, JSON).
	 *
	 * @return array<string, string>
	 */
	public static function read_headers_file( $file ) {
		$data = json_decode( (string) @file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $data ) || ! isset( $data['v'] ) || self::HEADERS_VERSION !== (int) $data['v'] || ! isset( $data['headers'] ) || ! is_array( $data['headers'] ) ) {
			return null;
		}

		if ( ! isset( $data['size'] ) || ! is_int( $data['size'] ) || $data['size'] < 1 ) {
			return null;
		}

		return array(
			'cookies' => ! empty( $data['cookies'] ),
			'outer'   => ! empty( $data['outer'] ),
			'headers' => self::filter_headers( $data['headers'] ),
			'size'    => $data['size'],
			'gz_size' => isset( $data['gz_size'] ) && is_int( $data['gz_size'] ) ? $data['gz_size'] : -1,
		);
	}

	/**
	 * Keep the headers that may be replayed, as [name, value] pairs.
	 *
	 * @param array<int, mixed> $lines "Name: value" strings or [name, value] pairs.
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function filter_headers( array $lines ) {
		$out = array();
		foreach ( $lines as $line ) {
			if ( is_string( $line ) && false !== strpos( $line, ':' ) ) {
				$line = explode( ':', $line, 2 );
			}
			if ( ! is_array( $line ) || 2 !== count( $line ) || ! is_string( $line[0] ) || ! is_string( $line[1] ) ) {
				continue;
			}
			$name  = trim( $line[0] );
			$value = trim( str_replace( array( "\r", "\n", "\0" ), '', $line[1] ) );
			$lower = strtolower( $name );
			if ( '' === $value || ! preg_match( '/^[A-Za-z0-9-]{1,64}$/', $name ) || in_array( $lower, self::SKIP_HEADERS, true ) || 0 === strpos( $lower, 'x-beky' ) || 0 === strpos( $lower, 'x-litespeed' ) ) {
				continue;
			}
			$out[] = array( $name, $value );
		}

		return $out;
	}

	/**
	 * One byte per hit, appended to a per-day file: counting is a file size, no database.
	 *
	 * @param array<string, mixed> $config
	 */
	public static function record_stat( array $config, $kind ) {
		if ( empty( $config['stats_dir'] ) || ! is_dir( (string) $config['stats_dir'] ) ) {
			return;
		}
		$file = rtrim( (string) $config['stats_dir'], '/' ) . '/' . gmdate( 'Y-m-d' ) . '-' . ( 'hit' === $kind ? 'hit' : 'miss' ) . '.log';
		@file_put_contents( $file, '.', FILE_APPEND ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
}
