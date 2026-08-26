<?php

namespace Beky\CachePilot\Admin;

/**
 * Beky CachePilot logo for the WordPress admin sidebar menu.
 */
final class AdminMenuIcon
{
    private const SVG_RELATIVE = 'assets/images/menu-icon.svg';

    private const PNG_RELATIVE = 'assets/images/Beky-Logo.png';

    public static function getIcon( string $pluginFile ): string
    {
        $base = plugin_dir_path( $pluginFile );

        foreach ( [ self::PNG_RELATIVE, self::SVG_RELATIVE ] as $relative ) {
            if ( file_exists( $base . $relative ) ) {
                return plugin_dir_url( $pluginFile ) . $relative;
            }
        }

        return self::fallbackDataUri();
    }

    private static function fallbackDataUri(): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">'
            . '<ellipse cx="10" cy="11.2" rx="7.6" ry="7.1" fill="#9DB4E0"/>'
            . '<circle cx="3.1" cy="10.8" r="2.1" fill="#9DB4E0"/>'
            . '<circle cx="16.9" cy="10.8" r="2.1" fill="#9DB4E0"/>'
            . '<path fill="#F5B8CC" d="M5.2 8.4c0-2.2 2.1-3.8 4.8-3.8s4.8 1.6 4.8 3.8c0 2.1-1.8 3.5-4.2 3.6l-.6 1.5-.9-1.5c-2.2-.2-3.9-1.6-3.9-3.6z"/>'
            . '<ellipse cx="8.1" cy="8.5" rx="0.75" ry="1.15" fill="#1A1A1A"/>'
            . '<ellipse cx="11.9" cy="8.5" rx="0.75" ry="1.15" fill="#1A1A1A"/>'
            . '<path stroke="#9DB4E0" stroke-width="1.1" stroke-linecap="round" d="M10 4.2V1.6"/>'
            . '<circle cx="10" cy="1.1" r="1.05" fill="#9DB4E0"/>'
            . '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode( $svg );
    }
}
