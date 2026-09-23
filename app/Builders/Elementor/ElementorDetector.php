<?php

namespace Beky\CachePilot\Builders\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Safe detection helpers for Elementor. All Elementor API access is guarded.
 */
class ElementorDetector
{
    public function isAvailable(): bool
    {
        return class_exists( '\Elementor\Plugin', false ) || class_exists( '\Elementor\Plugin' );
    }

    public function isEditMode(): bool
    {
        if ( ! $this->isAvailable() ) {
            return false;
        }

        try {
            $plugin = \Elementor\Plugin::instance();
            if ( ! isset( $plugin->editor ) || ! is_object( $plugin->editor ) ) {
                return false;
            }

            return method_exists( $plugin->editor, 'is_edit_mode' ) && $plugin->editor->is_edit_mode();
        } catch ( \Throwable $e ) {
            return false;
        }
    }

    public function isPreviewMode(): bool
    {
        if ( ! $this->isAvailable() ) {
            return false;
        }

        try {
            $plugin = \Elementor\Plugin::instance();
            if ( ! isset( $plugin->preview ) || ! is_object( $plugin->preview ) ) {
                return false;
            }

            return method_exists( $plugin->preview, 'is_preview_mode' ) && $plugin->preview->is_preview_mode();
        } catch ( \Throwable $e ) {
            return false;
        }
    }

    /**
     * True when the current HTTP request is clearly Elementor editor or preview UI.
     */
    public function isEditorOrPreviewRequest(): bool
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Builder editor detection via public query args.
        if ( is_admin() && isset( $_GET['action'] ) && 'elementor' === sanitize_key( wp_unslash( (string) $_GET['action'] ) ) ) {
            return true;
        }

        if ( ! empty( $_GET['elementor-preview'] ) ) {
            return true;
        }

        if ( ! empty( $_GET['preview_id'] ) && ! empty( $_GET['preview_nonce'] ) ) {
            return true;
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        return $this->isEditMode() || $this->isPreviewMode();
    }

    public function isBuiltWithElementor( int $postId ): bool
    {
        if ( $postId < 1 ) {
            return false;
        }

        $flag = get_post_meta( $postId, '_elementor_edit_mode', true );

        return 'builder' === $flag;
    }

    public function isElementorFrontendPage( ?int $postId = null ): bool
    {
        if ( ! $this->isAvailable() ) {
            return false;
        }

        if ( null === $postId ) {
            $postId = $this->resolveFrontendContentPostId();
            if ( $postId < 1 ) {
                return false;
            }
        }

        if ( $postId < 1 ) {
            return false;
        }

        if ( ! $this->isBuiltWithElementor( $postId ) ) {
            return false;
        }

        try {
            $plugin = \Elementor\Plugin::instance();
            if ( ! isset( $plugin->documents ) || ! is_object( $plugin->documents ) ) {
                return $this->isBuiltWithElementor( $postId );
            }

            if ( ! method_exists( $plugin->documents, 'get' ) ) {
                return $this->isBuiltWithElementor( $postId );
            }

            $document = $plugin->documents->get( $postId );
            if ( ! $document || ! is_object( $document ) ) {
                return $this->isBuiltWithElementor( $postId );
            }

            return method_exists( $document, 'is_built_with_elementor' ) && $document->is_built_with_elementor();
        } catch ( \Throwable $e ) {
            return $this->isBuiltWithElementor( $postId );
        }
    }

    /**
     * Resolves the post ID for the current front-end document (singular, static front page, or WooCommerce shop).
     */
    public function resolveFrontendContentPostId(): int
    {
        if ( is_singular() ) {
            $id = (int) get_queried_object_id();

            return $id > 0 ? $id : 0;
        }

        if ( is_front_page() && ! is_home() ) {
            $id = (int) get_option( 'page_on_front' );

            return $id > 0 ? $id : 0;
        }

        if ( function_exists( 'is_shop' ) && is_shop() ) {
            $id = (int) get_option( 'woocommerce_shop_page_id' );

            return $id > 0 ? $id : 0;
        }

        return (int) apply_filters( 'beky_cachepilot_elementor_resolve_frontend_post_id', 0, $this );
    }

    /**
     * True on singular Elementor-built views or when Elementor is driving the response (e.g. canvas).
     */
    public function isElementorRuntimeContext(): bool
    {
        if ( $this->isEditorOrPreviewRequest() ) {
            return true;
        }

        if ( $this->isEditMode() || $this->isPreviewMode() ) {
            return true;
        }

        $postId = $this->resolveFrontendContentPostId();
        if ( $postId > 0 && $this->isElementorFrontendPage( $postId ) ) {
            return true;
        }

        return (bool) apply_filters( 'beky_cachepilot_elementor_is_runtime_context', false, $this );
    }

    /**
     * True when Elementor Pro Theme Builder has published location templates
     * (header/footer/archive/single) that may render on pages without Elementor body content.
     * Templates alone (popups, sections, kits) do not count — those are not site-wide layout.
     */
    public function hasActiveThemeBuilderTemplates(): bool
    {
        if ( ! $this->isAvailable() ) {
            return false;
        }

        static $cached = null;
        if ( null !== $cached ) {
            return $cached;
        }

        if ( $this->hasThemeBuilderLocationDocuments() ) {
            $cached = true;

            return true;
        }

        $cached = (bool) apply_filters( 'beky_cachepilot_elementor_has_theme_builder_templates', false, $this );

        return $cached;
    }

    /**
     * True when Elementor Site Settings / Kit is active (global styles apply site-wide).
     */
    public function hasActiveKit(): bool
    {
        if ( ! $this->isAvailable() ) {
            return false;
        }

        static $cached = null;
        if ( null !== $cached ) {
            return $cached;
        }

        try {
            $plugin = \Elementor\Plugin::instance();
            if ( ! isset( $plugin->kits_manager ) || ! is_object( $plugin->kits_manager ) ) {
                $cached = false;

                return false;
            }

            if ( ! method_exists( $plugin->kits_manager, 'get_active_id' ) ) {
                $cached = false;

                return false;
            }

            $cached = (int) $plugin->kits_manager->get_active_id() > 0;

            return $cached;
        } catch ( \Throwable $e ) {
            $cached = false;

            return false;
        }
    }

    /**
     * True when Elementor Theme Builder location templates drive shared layout.
     * Active kits alone do not count — kits apply global styles without requiring
     * every Elementor widget CSS/JS handle site-wide.
     */
    public function usesSiteWideLayout(): bool
    {
        return $this->hasActiveThemeBuilderTemplates()
            || (bool) apply_filters( 'beky_cachepilot_elementor_uses_site_wide_layout', false, $this );
    }

    /**
     * Published Theme Builder document IDs for known layout locations (for widget scans).
     *
     * @return int[]
     */
    public function getThemeBuilderLocationDocumentIds(): array
    {
        if ( ! class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
            return [];
        }

        static $ids = null;
        if ( null !== $ids ) {
            return $ids;
        }

        $ids = [];

        try {
            $module = \ElementorPro\Modules\ThemeBuilder\Module::instance();
            if ( ! is_object( $module ) || ! method_exists( $module, 'get_locations_manager' ) ) {
                return $ids;
            }

            $locations = $module->get_locations_manager();
            if ( ! is_object( $locations ) || ! method_exists( $locations, 'get_location' ) ) {
                return $ids;
            }

            foreach ( [ 'header', 'footer', 'archive', 'single', 'product_archive' ] as $location ) {
                $documents = $locations->get_location( $location );
                if ( ! is_array( $documents ) ) {
                    continue;
                }
                foreach ( $documents as $document ) {
                    if ( is_object( $document ) && method_exists( $document, 'get_main_id' ) ) {
                        $id = (int) $document->get_main_id();
                        if ( $id > 0 ) {
                            $ids[] = $id;
                        }
                    } elseif ( is_numeric( $document ) ) {
                        $id = (int) $document;
                        if ( $id > 0 ) {
                            $ids[] = $id;
                        }
                    }
                }
            }
        } catch ( \Throwable $e ) {
            return [];
        }

        $ids = array_values( array_unique( $ids ) );

        return $ids;
    }

    private function hasThemeBuilderLocationDocuments(): bool
    {
        if ( ! class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
            return false;
        }

        try {
            $module = \ElementorPro\Modules\ThemeBuilder\Module::instance();
            if ( ! is_object( $module ) || ! method_exists( $module, 'get_locations_manager' ) ) {
                return false;
            }

            $locations = $module->get_locations_manager();
            if ( ! is_object( $locations ) || ! method_exists( $locations, 'get_location' ) ) {
                return false;
            }

            foreach ( [ 'header', 'footer', 'archive', 'single', 'product_archive' ] as $location ) {
                $documents = $locations->get_location( $location );
                if ( is_array( $documents ) && [] !== $documents ) {
                    return true;
                }
            }
        } catch ( \Throwable $e ) {
            return false;
        }

        return false;
    }
}
