<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

/**
 * Runtime context passed to optimization modules.
 */
final class OptimizationContext
{
    private string $urlPath;

    private string $fullUrl;

    /** @var array<string, mixed> */
    private array $report;

    /** @var array<string, mixed> */
    private array $vitals;

    /** @var array<string, mixed> */
    private array $meta;

    /**
     * @param array<string, mixed> $report
     * @param array<string, mixed> $vitals
     * @param array<string, mixed> $meta
     */
    public function __construct(
        string $urlPath,
        string $fullUrl = '',
        array $report = [],
        array $vitals = [],
        array $meta = []
    ) {
        $this->urlPath = $urlPath;
        $this->fullUrl = $fullUrl;
        $this->report = $report;
        $this->vitals = $vitals;
        $this->meta = $meta;
    }

    public function urlPath(): string
    {
        return $this->urlPath;
    }

    public function fullUrl(): string
    {
        return $this->fullUrl;
    }

    /**
     * @return array<string, mixed>
     */
    public function report(): array
    {
        return $this->report;
    }

    /**
     * @return array<string, mixed>
     */
    public function vitals(): array
    {
        return $this->vitals;
    }

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return $this->meta;
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public function metaValue( string $key, $default = null )
    {
        return $this->meta[ $key ] ?? $default;
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function withMeta( array $meta ): self
    {
        return new self( $this->urlPath, $this->fullUrl, $this->report, $this->vitals, array_merge( $this->meta, $meta ) );
    }
}
