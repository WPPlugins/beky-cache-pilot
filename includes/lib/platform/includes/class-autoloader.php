<?php
/**
 * Autoloader for Beky\Platform\* classes.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Autoloader' ) ) {
	return;
}

class Autoloader {

	public static function register(): void {
		spl_autoload_register( [ __CLASS__, 'load' ] );
		spl_autoload_register( [ __CLASS__, 'load_legacy_alias' ] );
	}

	/**
	 * Back-compat: resolve legacy Orthoplex\Platform\* class names to their
	 * Beky\Platform\* equivalents for feature plugins built before the rebrand
	 * (orthoplex-ai-blog, orthoplex-atlas, orthoplex-newsroom). Safe to remove
	 * once every feature plugin embeds a Beky-era platform library.
	 *
	 * @param string $class Fully-qualified class name being autoloaded.
	 */
	public static function load_legacy_alias( string $class ): void {
		$legacy_prefix = 'Orthoplex\\Platform\\';
		if ( strncmp( $class, $legacy_prefix, strlen( $legacy_prefix ) ) !== 0 ) {
			return;
		}
		$target = 'Beky\\Platform\\' . substr( $class, strlen( $legacy_prefix ) );
		if ( class_exists( $target ) || interface_exists( $target ) || trait_exists( $target ) ) {
			class_alias( $target, $class );
		}
	}

	public static function load( string $class ): void {
		$prefix = 'Beky\\Platform\\';
		if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		$parts    = explode( '\\', $relative );
		$last     = array_pop( $parts );
		$basename = 'class-' . strtolower( str_replace( '_', '-', $last ) ) . '.php';
		$path     = BEKY_PLATFORM_DIR . 'includes/';
		if ( $parts ) {
			$path .= strtolower( implode( '/', array_map( static fn( $p ) => str_replace( '_', '-', $p ), $parts ) ) ) . '/';
		}
		$file = $path . $basename;
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
}
