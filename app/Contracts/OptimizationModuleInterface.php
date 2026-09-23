<?php

namespace Beky\CachePilot\Contracts;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Intelligence\OptimizationContext;
use Beky\CachePilot\Intelligence\OptimizationResult;

/**
 * Contract for Optimization Intelligence Engine modules (Phase 15 shape).
 *
 * Third parties can register implementations via
 * {@see beky_cachepilot_register_optimization_modules}.
 */
interface OptimizationModuleInterface
{
    public function id(): string;

    public function priority(): int;

    /**
     * @return string[] Module ids that must run / be available first.
     */
    public function dependencies(): array;

    /**
     * @return string[] Module ids that must not run together with this one.
     */
    public function conflicts(): array;

    public function isApplicable( OptimizationContext $ctx ): bool;

    public function apply( OptimizationContext $ctx ): OptimizationResult;

    public function rollback( OptimizationContext $ctx ): OptimizationResult;
}
