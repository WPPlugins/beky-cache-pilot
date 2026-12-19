<?php

namespace Beky\CachePilot\Cache\External;

defined( 'ABSPATH' ) || exit;

/**
 * A cache layer outside CachePilot's own files: the host's page cache, an Nginx/Varnish
 * proxy cache, or a CDN such as Cloudflare.
 */
interface ExternalCacheProviderInterface
{
    public function id(): string;

    public function label(): string;

    /**
     * Whether the provider is set up (or detected) and should be purged.
     */
    public function isActive(): bool;

    /**
     * @param bool $deep True for the manual "purge everything" action.
     */
    public function purgeAll( bool $deep = false ): ExternalPurgeResult;

    /**
     * @param string[] $urls Absolute front-end URLs.
     */
    public function purgeUrls( array $urls ): ExternalPurgeResult;
}
