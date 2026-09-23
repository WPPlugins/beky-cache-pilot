<?php

namespace Beky\CachePilot\Cache\Page\Capture;

defined( 'ABSPATH' ) || exit;

final class PageCaptureState
{
    public bool $bufferStarted = false;

    public int $captureBufferFloor = 0;

    public string $accumulator = '';

    public bool $outputDelivered = false;

    public bool $usesChunkHandler = false;
}
