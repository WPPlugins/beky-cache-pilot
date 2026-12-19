<?php

namespace Beky\CachePilot\Cache\External;

defined( 'ABSPATH' ) || exit;

/**
 * Outcome of one provider's purge, shown in the dashboard.
 */
final class ExternalPurgeResult
{
    public string $provider;

    public string $label;

    public bool $ok;

    public string $message;

    /** True when the provider had nothing to do for this request. */
    public bool $skipped;

    public function __construct( string $provider, string $label, bool $ok, string $message = '', bool $skipped = false )
    {
        $this->skipped = $skipped;
        $this->provider = $provider;
        $this->label = $label;
        $this->ok = $ok;
        $this->message = $message;
    }

    /**
     * @return array{provider: string, label: string, ok: bool, message: string, skipped: bool}
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'label' => $this->label,
            'ok' => $this->ok,
            'message' => $this->message,
            'skipped' => $this->skipped,
        ];
    }
}
