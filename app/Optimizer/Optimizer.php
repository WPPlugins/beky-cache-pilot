<?php

namespace Beky\CachePilot\Optimizer;

defined( 'ABSPATH' ) || exit;

class Optimizer
{
    public function optimizeHtml( string $html ): string
    {
        return $this->minifyHtml( $html );
    }

    protected function minifyHtml( string $html ): string
    {
        $html = preg_replace( '/\s+/', ' ', $html );
        $html = str_replace( [ '> <', "\n" ], [ '><', '' ], $html );
        return trim( $html );
    }
}
