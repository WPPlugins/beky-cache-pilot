<?php
/**
 * Value object describing one registered feature plugin.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Feature' ) ) {
	return;
}

class Feature {

	public string $slug;
	public string $name;
	public string $version;
	public string $file;          // absolute path to the feature plugin's main file
	public string $basename;
	public string $url;           // plugin URL for asset enqueues
	/**
	 * Menu label. A plain string, or a callable returning one — pass a
	 * callable when the label needs translating, so the translation
	 * function only runs when the label is actually displayed (after
	 * `init`) instead of at registration time (`plugins_loaded`), which
	 * WordPress 6.7+ flags via `_doing_it_wrong()`.
	 *
	 * @var string|callable
	 */
	public $menu_label;
	public string $menu_icon;
	/** Optional admin submenu icon URL (PNG/SVG) shown beside the menu label. */
	public string $menu_icon_url;
	/** Optional short description for the platform dashboard plugin card. */
	public string $description;
	public array  $sections;      // [ key => [ 'label' => str, 'view' => path ] ]
	public array  $settings_schema;

	/** @var callable|null  fn ( REST $rest, Feature $feature ) — feature-side REST registration */
	public $rest_routes;

	/** @var array{ handle: string, src: string, deps?: string[] }|null */
	public ?array $editor_assets;

	/** When false, the plugin is free — no license, credits, or settings sync. */
	public bool $requires_license;

	public function __construct( array $cfg ) {
		$this->slug            = (string) ( $cfg['slug']            ?? '' );
		$this->name            = (string) ( $cfg['name']            ?? $this->slug );
		$this->version         = (string) ( $cfg['version']         ?? '0.0.0' );
		$this->file            = (string) ( $cfg['file']            ?? '' );
		$this->basename        = $this->file ? plugin_basename( $this->file ) : '';
		$this->url             = $this->file ? plugin_dir_url( $this->file ) : '';
		$menu_label            = $cfg['menu_label'] ?? $this->name;
		$this->menu_label      = is_callable( $menu_label ) ? $menu_label : (string) $menu_label;
		$this->menu_icon       = (string) ( $cfg['menu_icon']       ?? 'dashicons-admin-plugins' );
		$this->menu_icon_url   = (string) ( $cfg['menu_icon_url']   ?? '' );
		$this->description     = (string) ( $cfg['description']     ?? '' );
		$this->sections        = is_array( $cfg['sections'] ?? null ) ? $cfg['sections'] : [];
		$this->settings_schema = is_array( $cfg['settings_schema'] ?? null ) ? $cfg['settings_schema'] : [];
		$this->rest_routes     = is_callable( $cfg['rest_routes'] ?? null ) ? $cfg['rest_routes'] : null;
		$this->editor_assets   = is_array( $cfg['editor_assets'] ?? null ) ? $cfg['editor_assets'] : null;
		$this->requires_license = ! array_key_exists( 'requires_license', $cfg ) || ! empty( $cfg['requires_license'] );
	}

	public function section_keys(): array {
		return array_keys( $this->sections );
	}

	/**
	 * Resolve a label that may be a plain string or a callable. A feature
	 * plugin registers a callable returning the translated label, so the
	 * translation runs only when the label is actually rendered rather
	 * than at registration time on `plugins_loaded` — see the menu_label
	 * and section labels in each feature plugin's main file.
	 *
	 * @param mixed $value
	 */
	public static function resolve_label( $value ): string {
		return is_callable( $value ) ? (string) call_user_func( $value ) : (string) $value;
	}
}
