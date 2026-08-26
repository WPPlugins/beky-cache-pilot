<?php

namespace Beky\CachePilot\Cache\Page;

use Beky\CachePilot\Contracts\PageBuilderCachePolicyInterface;

/**
 * Runs multiple builder cache policies; the first bypass wins.
 */
final class CompositePageBuilderCachePolicy implements PageBuilderCachePolicyInterface
{
    /**
     * @var PageBuilderCachePolicyInterface[]
     */
    private array $policies;

    /**
     * @param PageBuilderCachePolicyInterface[] $policies
     */
    public function __construct( array $policies )
    {
        $this->policies = array_values( $policies );
    }

    public function register(): void
    {
        foreach ( $this->policies as $policy ) {
            $policy->register();
        }
    }

    /**
     * @return array{bypass: bool, reason: string, detail: string, html_note: string}|null
     */
    public function evaluateFullPageCacheBypass(): ?array
    {
        foreach ( $this->policies as $policy ) {
            $result = $policy->evaluateFullPageCacheBypass();
            if ( null !== $result && ! empty( $result['bypass'] ) ) {
                return $result;
            }
        }

        return null;
    }
}
