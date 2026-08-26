<?php

namespace Beky\CachePilot\Cache\Page\Capture;

final class CaptureFinalizeResult
{
    public string $html;

    public bool $shouldEcho;

    /** @var string|null Skip reason code for logs when HTML is empty. */
    public ?string $emptyReason;

    /** @var string|null Extra detail for skip logs. */
    public ?string $emptyDetail;

    public function __construct(
        string $html = '',
        bool $shouldEcho = false,
        ?string $emptyReason = null,
        ?string $emptyDetail = null
    ) {
        $this->html = $html;
        $this->shouldEcho = $shouldEcho;
        $this->emptyReason = $emptyReason;
        $this->emptyDetail = $emptyDetail;
    }

    public static function empty( string $reason, string $detail = '' ): self
    {
        return new self( '', false, $reason, $detail );
    }
}
