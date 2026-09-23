<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

/**
 * Outcome of apply() / rollback() for an optimization module.
 */
final class OptimizationResult
{
    private bool $success;

    private string $message;

    /** @var array<string, mixed> */
    private array $data;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct( bool $success, string $message = '', array $data = [] )
    {
        $this->success = $success;
        $this->message = $message;
        $this->data = $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function ok( string $message = '', array $data = [] ): self
    {
        return new self( true, $message, $data );
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fail( string $message, array $data = [] ): self
    {
        return new self( false, $message, $data );
    }

    public function success(): bool
    {
        return $this->success;
    }

    public function message(): string
    {
        return $this->message;
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return $this->data;
    }

    /**
     * @return array{success: bool, message: string, data: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'success' => $this->success,
            'message' => $this->message,
            'data' => $this->data,
        ];
    }
}
