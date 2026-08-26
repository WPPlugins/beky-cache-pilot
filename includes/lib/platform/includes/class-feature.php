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
	public string $menu_label;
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

	/** When false, the plugin is free — no license, updater, credits, or settings sync. */
	public bool $requires_license;

	public function __construct( array $cfg ) {
		$this->slug            = (string) ( $cfg['slug']            ?? '' );
		$this->name            = (string) ( $cfg['name']            ?? $this->slug );
		$this->version         = (string) ( $cfg['version']         ?? '0.0.0' );
		$this->file            = (string) ( $cfg['file']            ?? '' );
		$this->basename        = $this->file ? plugin_basename( $this->file ) : '';
		$this->url             = $this->file ? plugin_dir_url( $this->file ) : '';
		$this->menu_label      = (string) ( $cfg['menu_label']      ?? $this->name );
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
}
