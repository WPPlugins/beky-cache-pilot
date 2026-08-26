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
