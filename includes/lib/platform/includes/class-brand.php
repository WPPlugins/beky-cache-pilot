<?php
/**
 * Shared brand-voice prompt augmentation for Beky feature plugins.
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
		if ( ! empty( $brand['name'] ) )       { $lines[] = 'Brand: '       . $brand['name']; }
		if ( ! empty( $brand['tagline'] ) )    { $lines[] = 'Tagline: '     . $brand['tagline']; }
		if ( ! empty( $brand['audience'] ) )   { $lines[] = 'Audience: '    . $brand['audience']; }
		if ( ! empty( $brand['voice'] ) )      { $lines[] = 'Voice: '       . $brand['voice']; }
		if ( ! empty( $brand['niche'] ) )      { $lines[] = 'Niche: '       . $brand['niche']; }
		if ( ! empty( $brand['pain_point'] ) ) { $lines[] = 'Pain points: ' . $brand['pain_point']; }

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
		if ( ! empty( $brand['voice'] ) ) {
			$lines[] = 'Voice: ' . $brand['voice'];
		}
		if ( ! empty( $brand['tone_presets'] ) && is_array( $brand['tone_presets'] ) ) {
			$lines[] = 'Visual tone: ' . implode( ', ', $brand['tone_presets'] );
		}
		$colors = self::primary_colors_string( $slug, 8 );
		if ( $colors ) {
			$lines[] = 'Required color palette — use as dominant colors in the composition: ' . $colors;
		}
		if ( ! $lines ) {
			return '';
		}
		return "\nBrand visual identity:\n" . implode( "\n", array_map( static fn( $l ) => '  • ' . $l, $lines ) );
	}

	/**
	 * Hard visual rules for AI image prompts (no invented logos, palette lock).
	 *
	 * @param bool $with_logo When true, the real brand logo is supplied to the
	 *                        model as a reference image, so instruct it to
	 *                        reproduce that logo exactly instead of forbidding logos.
	 */
	public static function image_rules( string $slug = '', bool $with_logo = false ): string {
		if ( ! self::resolve( $slug ) ) {
			return '';
		}

		$lines = $with_logo
			? [
				'Photographic or illustrative scene only.',
				'Incorporate the brand logo supplied as the attached reference image, reproduced exactly as given — do not redraw, recolor, restyle, distort, or invent a logo.',
			]
			: [
				'Photographic or illustrative scene only.',
				'Do NOT include logos, wordmarks, watermarks, brand marks, or readable text in the image.',
			];
		if ( ! $with_logo && self::logo_stamp_enabled( $slug ) ) {
			$lines[] = 'Leave clear space at the bottom-right for a logo overlay — no graphics in that corner.';
		}
		$colors = self::primary_colors_string( $slug, 8 );
		if ( $colors ) {
			$lines[] = 'Use ONLY these brand colors as dominant tones: ' . $colors . '.';
		}

		return "\nBrand visual constraints:\n"
			. implode( "\n", array_map( static fn( $l ) => '  • ' . $l, $lines ) );
	}

	/**
	 * Combined suffix for image generation prompts.
	 *
	 * @param bool $with_logo Pass true when the real brand logo is attached as a
	 *                        reference image (see image_rules()).
	 */
	public static function image_prompt_suffix( string $slug = '', bool $with_logo = false ): string {
		return self::image_context( $slug ) . self::image_rules( $slug, $with_logo );
	}

	/**
	 * System-prompt preamble: hard brand rules for all text AI ops.
	 */
	public static function rules_block( string $slug = '' ): string {
		$brand = self::resolve( $slug );
		if ( ! $brand ) {
			return '';
		}

		$lines = [
			'Apply the saved brand voice, audience, and tone presets consistently in every response.',
			'Do not invent a new brand identity, competing voice, or off-brand messaging.',
		];

		if ( ! empty( $brand['avoid_words'] ) && is_array( $brand['avoid_words'] ) ) {
			$lines[] = 'Never use these words/phrases: ' . implode( ', ', $brand['avoid_words'] ) . '.';
		}
		if ( ! empty( $brand['favor_words'] ) && is_array( $brand['favor_words'] ) ) {
			$lines[] = 'Prefer these words/phrases where natural: ' . implode( ', ', $brand['favor_words'] ) . '.';
		}

		$colors = self::primary_colors_string( $slug, 8 );
		if ( $colors ) {
			$lines[] = 'When describing visuals or color, use only this palette: ' . $colors . '.';
		}

		return "BRAND RULES (mandatory — apply to every response):\n"
			. implode( "\n", array_map( static fn( $l ) => '  • ' . $l, $lines ) )
			. "\n\n";
	}

	/**
	 * @return array<int, array{name: string, hex: string, slug?: string}>
	 */
	public static function primary_colors( string $slug = '', int $limit = 8 ): array {
		$brand = self::resolve( $slug );
		if ( empty( $brand['colors'] ) || ! is_array( $brand['colors'] ) ) {
			return [];
		}

		$out  = [];
		$seen = [];
		foreach ( $brand['colors'] as $color ) {
			if ( ! is_array( $color ) ) {
				continue;
			}
			$hex = self::normalize_color_hex( (string) ( $color['hex'] ?? $color['color'] ?? '' ) );
			if ( ! $hex || isset( $seen[ $hex ] ) ) {
				continue;
			}
			$seen[ $hex ] = true;
			$entry = [
				'name' => sanitize_text_field( (string) ( $color['name'] ?? 'Color' ) ) ?: 'Color',
				'hex'  => $hex,
			];
			if ( ! empty( $color['slug'] ) ) {
				$entry['slug'] = sanitize_key( (string) $color['slug'] );
			}
			$out[] = $entry;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Flat color string for prompts (capped).
	 */
	public static function primary_colors_string( string $slug = '', int $limit = 8 ): string {
		$swatches = array_map(
			static fn( $c ) => $c['hex'] . ( ! empty( $c['name'] ) ? ' (' . $c['name'] . ')' : '' ),
			self::primary_colors( $slug, $limit )
		);
		return implode( ', ', array_filter( $swatches ) );
	}

	/**
	 * Whether post-save logo stamping is enabled (requires logo_url).
	 */
	public static function logo_stamp_enabled( string $slug = '' ): bool {
		$brand = self::resolve( $slug );
		if ( empty( $brand['logo_url'] ) ) {
			return false;
		}
		if ( array_key_exists( 'logo_stamp_enabled', $brand ) ) {
			return ! empty( $brand['logo_stamp_enabled'] );
		}
		return true;
	}

	/**
	 * @return string Normalized hex or empty.
	 */
	public static function logo_url( string $slug = '' ): string {
		$brand = self::resolve( $slug );
		return ! empty( $brand['logo_url'] ) ? esc_url_raw( (string) $brand['logo_url'] ) : '';
	}

	/**
	 * Flat color string for brand_image_colors in draft generation API payloads.
	 */
	public static function image_colors_string( string $slug = '' ): string {
		return self::primary_colors_string( $slug, 8 );
	}

	/**
	 * Prepend brand rules to a resolved system prompt payload field.
	 *
	 * rules_block() only carries the hard rules (avoid/favour words, palette) and
	 * points at "the saved brand voice" without including it. Callers whose user
	 * prompt does NOT already contain block() — e.g. the editor's Generate/Rewrite,
	 * which send just the author's text — pass $with_context so the saved voice,
	 * audience, niche, pain points and tone actually reach the model. The pipeline
	 * puts block() in its user prompts already, so it leaves this off (no duplicate).
	 *
	 * @param array<string, mixed> $payload
	 * @param bool                 $with_context Also include the full BRAND CONTEXT block.
	 * @return array<string, mixed>
	 */
	public static function prepend_system_rules( array $payload, string $slug = 'ai-blog', bool $with_context = false ): array {
		$rules = self::rules_block( $slug );
		if ( '' === $rules ) {
			return $payload;
		}
		if ( $with_context ) {
			$rules .= self::block( $slug );
		}
		$existing = trim( (string) ( $payload['system_prompt'] ?? '' ) );
		$payload['system_prompt'] = $existing ? $rules . $existing : trim( $rules );
		return $payload;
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
		foreach ( [ 'name', 'tagline', 'audience', 'voice', 'niche', 'pain_point', 'cta', 'logo_url' ] as $k ) {
			if ( ! empty( $brand[ $k ] ) ) {
				return true;
			}
		}
		foreach ( [ 'tone_presets', 'favor_words', 'avoid_words', 'colors' ] as $k ) {
			if ( ! empty( $brand[ $k ] ) && is_array( $brand[ $k ] ) ) {
				return true;
			}
		}
		return false;
	}

	private static function normalize_color_hex( string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( '#' !== $value[0] ) {
			$value = '#' . $value;
		}
		if ( ! preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value, $matches ) ) {
			return '';
		}
		if ( 3 === strlen( $matches[1] ) ) {
			return '#' . strtoupper( $matches[1][0] . $matches[1][0] . $matches[1][1] . $matches[1][1] . $matches[1][2] . $matches[1][2] );
		}
		return '#' . strtoupper( $matches[1] );
	}
}
