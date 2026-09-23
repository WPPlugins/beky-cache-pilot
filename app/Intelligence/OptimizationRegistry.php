<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Contracts\OptimizationModuleInterface;

/**
 * Registry for Optimization Intelligence modules.
 *
 * Future phases (3–14) plug in here without rebuilding the pipeline.
 * Third parties: filter `beky_cachepilot_register_optimization_modules`.
 */
final class OptimizationRegistry
{
    /** @var array<string, OptimizationModuleInterface> */
    private array $modules = [];

    private bool $booted = false;

    public function register( OptimizationModuleInterface $module ): void
    {
        $this->modules[ $module->id() ] = $module;
    }

    public function boot(): void
    {
        if ( $this->booted ) {
            return;
        }

        $this->booted = true;

        /**
         * Allow third parties to register optimization modules.
         *
         * @param OptimizationRegistry $registry
         */
        do_action( 'beky_cachepilot_register_optimization_modules', $this );
    }

    public function get( string $id ): ?OptimizationModuleInterface
    {
        $this->boot();

        return $this->modules[ $id ] ?? null;
    }

    /**
     * @return OptimizationModuleInterface[]
     */
    public function all(): array
    {
        $this->boot();
        $modules = array_values( $this->modules );
        usort(
            $modules,
            static function ( OptimizationModuleInterface $a, OptimizationModuleInterface $b ): int {
                return $a->priority() <=> $b->priority();
            }
        );

        return $modules;
    }

    /**
     * @return string[]
     */
    public function ids(): array
    {
        $this->boot();

        return array_keys( $this->modules );
    }

    public function apply( string $moduleId, OptimizationContext $ctx ): OptimizationResult
    {
        $module = $this->get( $moduleId );
        if ( ! $module instanceof OptimizationModuleInterface ) {
            return OptimizationResult::fail( __( 'Unknown optimization module.', 'beky-cache-pilot' ) );
        }

        if ( ! $module->isApplicable( $ctx ) ) {
            return OptimizationResult::fail( __( 'Module is not applicable for this context.', 'beky-cache-pilot' ) );
        }

        foreach ( $module->conflicts() as $conflictId ) {
            // Soft check only; Phase 9 can harden.
            unset( $conflictId );
        }

        return $module->apply( $ctx );
    }

    public function rollback( string $moduleId, OptimizationContext $ctx ): OptimizationResult
    {
        $module = $this->get( $moduleId );
        if ( ! $module instanceof OptimizationModuleInterface ) {
            return OptimizationResult::fail( __( 'Unknown optimization module.', 'beky-cache-pilot' ) );
        }

        return $module->rollback( $ctx );
    }
}
