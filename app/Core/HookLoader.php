<?php

namespace Beky\CachePilot\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Registers WordPress hooks immediately when {@see addAction()} or {@see addFilter()} is called.
 *
 * Each call maps directly to {@see add_action()} or {@see add_filter()}. Hooks are not queued for a later run step.
 */
class HookLoader
{
    private array $actions = [];

    private array $filters = [];

    public function addAction( string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1 ): void
    {
        $this->actions[] = compact( 'hook', 'callback', 'priority', 'acceptedArgs' );
        add_action( $hook, $callback, $priority, $acceptedArgs );
    }

    public function addFilter( string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1 ): void
    {
        $this->filters[] = compact( 'hook', 'callback', 'priority', 'acceptedArgs' );
        add_filter( $hook, $callback, $priority, $acceptedArgs );
    }
}
