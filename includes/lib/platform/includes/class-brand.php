<?php
/**
 * Shared brand-voice prompt augmentation.
 *
 * The AI Blog plugin pioneered this — every prompt sent to the central
 * server gets a "BRAND CONTEXT" preamble built from the user's Brand &
 * Voice settings. Newsroom and Audience need exactly the same block, so
 * the helper lives here and any plugin's settings (under the `brand` key)
 * get picked up automatically.
 *
 * Resolution order for the brand source:
 *   1. The plugin's own `brand` settings, if any (Newsroom + Audience can
 *      opt to inherit AI Blog's brand by leaving theirs empty).
 *   2. The AI Blog plugin's `brand` settings — the canonical source for
 *      sites that have already set it up.
 *   3. Empty string when nothing is configured yet.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Brand' ) ) {
	return;
}

class Brand {

	/**
	 * Build the BRAND CONTEXT block for a given plugin slug. Returns ""
	 * when no brand settings are present anywhere — the prompt should be
	 * left untouched in that case.
	 */
	public static function block( string $slug = '' ): string {
		$brand = self::resolve( $slug );
		if ( ! $brand ) {
			return '';
		}

		$lines = [];
		if ( ! empty( $brand['name'] ) )    { $lines[] = 'Brand: '    . $brand['name']; }
		if ( ! empty( $brand['tagline'] ) ) { $lines[] = 'Tagline: '  . $brand['tagline']; }
		if ( ! empty( $brand['audience'] ) ) { $lines[] = 'Audience: ' . $brand['audience']; }
		if ( ! empty( $brand['voice'] ) )   { $lines[] = 'Voice: '    . $brand['voice']; }

		if ( ! empty( $brand['tone_presets'] ) && is_array( $brand['tone_presets'] ) ) {
			$lines[] = 'Tone: ' . implode( ', ', $brand['tone_presets'] );
		}
		if ( ! empty( $brand['favor_words'] ) && is_array( $brand['favor_words'] ) ) {
			$lines[] = 'Favor words/phrases: ' . implode( ', ', $brand['favor_words'] );
		}
		if ( ! empty( $brand['avoid_words'] ) && is_array( $brand['avoid_words'] ) ) {
			$lines[] = 'Avoid words/phrases: ' . implode( ', ', $brand['avoid_words'] );
		}
		if ( ! empty( $brand['cta'] ) ) {
			$lines[] = 'End with: ' . $brand['cta'];
		}

		if ( ! $lines ) {
			return '';
		}
		return "BRAND CONTEXT (apply consistently):\n"
			. implode( "\n", array_map( static fn( $l ) => '  • ' . $l, $lines ) )
			. "\n\n";
	}

	/**
	 * Structured brand visual block for image generation prompts.
	 */
	public static function image_context( string $slug = '' ): string {
		$brand = self::resolve( $slug );
		$lines = [];
		if ( ! empty( $brand['name'] ) ) {
			$lines[] = 'Brand: ' . $brand['name'];
		}
		if ( ! empty( $brand['tone_presets'] ) && is_array( $brand['tone_presets'] ) ) {
			$lines[] = 'Visual tone: ' . implode( ', ', $brand['tone_presets'] );
		}
		if ( ! empty( $brand['colors'] ) && is_array( $brand['colors'] ) ) {
			$swatches = array_map(
				static fn( $c ) => ( $c['hex'] ?? '' ) . ( ! empty( $c['name'] ) ? ' (' . $c['name'] . ')' : '' ),
				array_filter( $brand['colors'], static fn( $c ) => ! empty( $c['hex'] ) )
			);
			if ( $swatches ) {
				$lines[] = 'Required color palette — use as dominant colors in the composition: ' . implode( ', ', $swatches );
			}
		}
		if ( ! $lines ) {
			return '';
		}
		return "\nBrand visual identity:\n" . implode( "\n", array_map( static fn( $l ) => '  • ' . $l, $lines ) );
	}

	/**
	 * Flat color string for brand_image_colors in draft generation API payloads.
	 */
	public static function image_colors_string( string $slug = '' ): string {
		$brand = self::resolve( $slug );
		if ( empty( $brand['colors'] ) || ! is_array( $brand['colors'] ) ) {
			return '';
		}
		$swatches = array_map(
			static fn( $c ) => ( $c['hex'] ?? '' ) . ( ! empty( $c['name'] ) ? ' (' . $c['name'] . ')' : '' ),
			array_filter( $brand['colors'], static fn( $c ) => ! empty( $c['hex'] ) )
		);
		return implode( ', ', array_filter( $swatches ) );
	}

	/**
	 * Return the resolved brand array (after fallback). Useful for plugins
	 * that need raw values rather than the compiled prompt block.
	 */
	public static function resolve( string $slug = '' ): array {
		$registry = Platform::instance()->registry;

		if ( $slug ) {
			$brand = self::brand_from( $slug );
			if ( self::has_any( $brand ) ) {
				return $brand;
			}
		}

		// Fall back to AI Blog when present — it's the canonical brand store.
		if ( $slug !== 'ai-blog' && $registry->has( 'ai-blog' ) ) {
			$brand = self::brand_from( 'ai-blog' );
			if ( self::has_any( $brand ) ) {
				return $brand;
			}
		}

		return [];
	}

	private static function brand_from( string $slug ): array {
		$svc = Platform::instance()->registry->service( $slug, 'settings' );
		if ( ! $svc instanceof Settings ) {
			return [];
		}
		$state = $svc->get();
		$brand = $state['brand'] ?? [];
		return is_array( $brand ) ? $brand : [];
	}

	private static function has_any( array $brand ): bool {
		foreach ( [ 'name', 'tagline', 'audience', 'voice', 'cta' ] as $k ) {
			if ( ! empty( $brand[ $k ] ) ) {
				return true;
			}
		}
		foreach ( [ 'tone_presets', 'favor_words', 'avoid_words' ] as $k ) {
			if ( ! empty( $brand[ $k ] ) && is_array( $brand[ $k ] ) ) {
				return true;
			}
		}
		return false;
	}
}
