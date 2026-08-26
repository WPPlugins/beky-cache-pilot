<?php

namespace Beky\CachePilot\Cache\Page;

class CacheConfig
{
    private const OPTION_KEY = 'beky_cachepilot_settings';

    /**
     * Always excluded from cache keys / bypass (merged with user setting).
     *
     * @var string[]
     */
    private const BUILDER_QUERY_VARS = [
        'vc_action',
        'vc_editable',
        'vc_inline',
        'vc_post_id',
        'fl_builder',
        'fl_builder_id',
        'fl_builder_preview',
    ];

    public function defaults(): array
    {
        return [
            'full_page_cache_enabled' => false,
            'full_page_cache_lifetime' => HOUR_IN_SECONDS,
            'full_page_cache_warming_enabled' => true,
            'full_page_cache_warm_on_publish' => true,
            'full_page_cache_serve_logged_in' => false,
            'full_page_cache_excluded_query_vars' => 'replytocom,preview,rest_route,_wpnonce,s,orderby,add-to-cart,vc_action,vc_editable,vc_inline,vc_post_id,fl_builder,fl_builder_id,fl_builder_preview',
        ];
    }

    public function getSettings(): array
    {
        $stored = get_option( self::OPTION_KEY, [] );
        if ( ! is_array( $stored ) ) {
            $stored = [];
        }

        return array_merge( $this->defaults(), $stored );
    }

    public function isEnabled(): bool
    {
        $settings = $this->getSettings();

        return ! empty( $settings['full_page_cache_enabled'] );
    }

    public function getLifetime(): int
    {
        $settings = $this->getSettings();
        $lifetime = isset( $settings['full_page_cache_lifetime'] ) ? (int) $settings['full_page_cache_lifetime'] : HOUR_IN_SECONDS;

        return max( 60, $lifetime );
    }

    public function isWarmingEnabled(): bool
    {
        $settings = $this->getSettings();

        return ! empty( $settings['full_page_cache_warming_enabled'] );
    }

    public function isWarmOnPublishEnabled(): bool
    {
        $settings = $this->getSettings();

        return ! empty( $settings['full_page_cache_warm_on_publish'] );
    }

    /**
     * When true, logged-in visitors may receive cache HITs (admin bar injected on serve).
     */
    public function servesLoggedInVisitors(): bool
    {
        $settings = $this->getSettings();

        return (bool) apply_filters(
            'beky_cachepilot_full_page_cache_allow_logged_in',
            ! empty( $settings['full_page_cache_serve_logged_in'] )
        );
    }

    /**
     * @return string[]
     */
    public function getExcludedQueryParameters(): array
    {
        $settings = $this->getSettings();
        $raw = isset( $settings['full_page_cache_excluded_query_vars'] ) ? (string) $settings['full_page_cache_excluded_query_vars'] : '';

        $parts = array_map( 'trim', explode( ',', $raw ) );
        $parts = array_filter( $parts, 'strlen' );
        $parts = array_map( 'strtolower', $parts );
        $parts = array_merge( $parts, self::BUILDER_QUERY_VARS );

        return array_values( array_unique( $parts ) );
    }
}
