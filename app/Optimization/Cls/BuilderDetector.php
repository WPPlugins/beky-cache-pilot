<?php

namespace Beky\CachePilot\Optimization\Cls;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Optimization\Cls\Handlers\BeaverBuilderHandler;
use Beky\CachePilot\Optimization\Cls\Handlers\BricksHandler;
use Beky\CachePilot\Optimization\Cls\Handlers\DiviHandler;
use Beky\CachePilot\Optimization\Cls\Handlers\ElementorHandler;
use Beky\CachePilot\Optimization\Cls\Handlers\GutenbergHandler;
use Beky\CachePilot\Optimization\Cls\Handlers\PageWideHandler;
use Beky\CachePilot\Optimization\Cls\Handlers\ThemeHandler;

/**
 * Registers page-builder handlers and resolves which handlers apply to a page.
 */
final class BuilderDetector
{
    /** @var ClsLayoutHandlerInterface[] */
    private array $handlers;

    /**
     * @param ClsLayoutHandlerInterface[]|null $handlers
     */
    public function __construct( ?array $handlers = null )
    {
        $this->handlers = $handlers ?? self::defaultHandlers();

        $filtered = apply_filters( 'beky_cachepilot_cls_layout_handlers', $this->handlers );
        if ( is_array( $filtered ) ) {
            $this->handlers = $this->mergeLegacyHandlers( $filtered );
        } else {
            $this->handlers = $this->mergeLegacyHandlers( $this->handlers );
        }
    }

    /**
     * Handlers whose builder is present and require optimization on this page.
     *
     * @return ClsLayoutHandlerInterface[]
     */
    public function resolveActiveHandlers( string $html ): array
    {
        if ( '' === trim( $html ) ) {
            return [];
        }

        $active = [];

        foreach ( $this->handlers as $handler ) {
            if ( ! $handler instanceof ClsLayoutHandlerInterface ) {
                continue;
            }

            if ( ! $handler->isBuilderPresent( $html ) ) {
                continue;
            }

            if ( ! $handler->needsOptimization( $html ) ) {
                continue;
            }

            $active[ $handler->getBuilderId() ] = $handler;
        }

        return array_values( $active );
    }

    /**
     * @return ClsLayoutHandlerInterface[]
     */
    private static function defaultHandlers(): array
    {
        return [
            new PageWideHandler(),
            new ElementorHandler(),
            new DiviHandler(),
            new BricksHandler(),
            new BeaverBuilderHandler(),
            new GutenbergHandler(),
            new ThemeHandler(),
        ];
    }

    /**
     * @param ClsLayoutHandlerInterface[] $handlers
     * @return ClsLayoutHandlerInterface[]
     */
    private function mergeLegacyHandlers( array $handlers ): array
    {
        $indexed = [];

        foreach ( $handlers as $handler ) {
            if ( $handler instanceof ClsLayoutHandlerInterface ) {
                $indexed[ $handler->getBuilderId() ] = $handler;
            }
        }

        $legacyDetectors = apply_filters( 'beky_cachepilot_cls_layout_detectors', [] );
        $legacyGenerators = apply_filters( 'beky_cachepilot_cls_layout_generators', [] );

        if ( ! is_array( $legacyDetectors ) || ! is_array( $legacyGenerators ) ) {
            return array_values( $indexed );
        }

        $generatorsByBuilder = [];

        foreach ( $legacyGenerators as $generator ) {
            if ( $generator instanceof ClsLayoutCssGeneratorInterface ) {
                $generatorsByBuilder[ $generator->getBuilderId() ] = $generator;
            }
        }

        foreach ( $legacyDetectors as $detector ) {
            if ( ! $detector instanceof ClsLayoutDetectorInterface ) {
                continue;
            }

            $builderId = $detector->getBuilderId();
            if ( isset( $indexed[ $builderId ] ) ) {
                continue;
            }

            $generator = $generatorsByBuilder[ $builderId ] ?? null;
            if ( ! $generator instanceof ClsLayoutCssGeneratorInterface ) {
                continue;
            }

            $indexed[ $builderId ] = new LegacyClsLayoutHandlerAdapter( $detector, $generator );
        }

        return array_values( $indexed );
    }
}
