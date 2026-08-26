<?php
/**
 * Holds the set of registered feature plugins and the per-slug services
 * (License, Settings, Updater, Settings_Sync, Credits) created for each.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Registry' ) ) {
	return;
}

class Registry {

	/** @var array<string, Feature> */
	private array $features = [];

	/** @var array<string, array<string, object>> slug => [ key => service ] */
	private array $services = [];

	public function add( Feature $feature, array $services ): void {
		$this->features[ $feature->slug ] = $feature;
		$this->services[ $feature->slug ] = $services;
	}

	public function has( string $slug ): bool {
		return isset( $this->features[ $slug ] );
	}

	public function get( string $slug ): ?Feature {
		return $this->features[ $slug ] ?? null;
	}

	/** @return array<string, Feature> */
	public function all(): array {
		return $this->features;
	}

	public function service( string $slug, string $key ): ?object {
		return $this->services[ $slug ][ $key ] ?? null;
	}

	/** @return array<string, object> */
	public function services_for( string $slug ): array {
		return $this->services[ $slug ] ?? [];
	}
}
