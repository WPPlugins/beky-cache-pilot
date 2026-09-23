<?php

namespace Beky\CachePilot\Intelligence\Modules;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;
use Beky\CachePilot\Contracts\OptimizationModuleInterface;
use Beky\CachePilot\Intelligence\AppliedFixStore;
use Beky\CachePilot\Intelligence\ModuleStateRepository;
use Beky\CachePilot\Intelligence\OptimizationContext;
use Beky\CachePilot\Intelligence\OptimizationResult;
use Beky\CachePilot\Intelligence\ReportRepository;
use Beky\CachePilot\Intelligence\VitalsRepository;

/**
 * One-click measured CLS fixes (dimensions / aspect-ratio / Elementor bg video).
 */
final class MeasuredClsFixModule implements OptimizationModuleInterface
{
    private ReportRepository $reports;

    private ModuleStateRepository $states;

    private VitalsRepository $vitals;

    private AppliedFixStore $fixes;

    private AssetSettings $settings;

    public function __construct(
        ?ReportRepository $reports = null,
        ?ModuleStateRepository $states = null,
        ?VitalsRepository $vitals = null,
        ?AppliedFixStore $fixes = null,
        ?AssetSettings $settings = null
    ) {
        $this->reports = $reports ?? new ReportRepository();
        $this->states = $states ?? new ModuleStateRepository();
        $this->vitals = $vitals ?? new VitalsRepository();
        $this->fixes = $fixes ?? new AppliedFixStore();
        $this->settings = $settings ?? new AssetSettings();
    }

    public function id(): string
    {
        return 'measured_cls_fix';
    }

    public function priority(): int
    {
        return 20;
    }

    public function dependencies(): array
    {
        return [];
    }

    public function conflicts(): array
    {
        return [];
    }

    public function isApplicable( OptimizationContext $ctx ): bool
    {
        $report = $ctx->report();
        if ( 'cls' !== ( $report['report_type'] ?? '' ) ) {
            return false;
        }

        $fix = (string) ( $report['suggested_fix'] ?? '' );

        return in_array(
            $fix,
            [ 'image_dimensions', 'media_aspect_ratio', 'elementor_bg_video', 'font_display' ],
            true
        );
    }

    public function apply( OptimizationContext $ctx ): OptimizationResult
    {
        $report = $ctx->report();
        $reportId = (int) ( $report['id'] ?? 0 );
        $urlPath = $ctx->urlPath();
        $fix = (string) ( $report['suggested_fix'] ?? '' );
        $selector = (string) ( $report['element_selector'] ?? '' );

        if ( $reportId <= 0 ) {
            return OptimizationResult::fail( __( 'Missing CLS report.', 'beky-cache-pilot' ) );
        }

        if ( 'font_display' === $fix ) {
            if ( $this->settings->isFontDisplaySwapEnabled() ) {
                $this->reports->updateStatus( $reportId, 'applied' );

                return OptimizationResult::ok(
                    __( 'Font-display swap is already enabled.', 'beky-cache-pilot' ),
                    [ 'recommendation' => true ]
                );
            }

            return OptimizationResult::fail(
                __( 'Enable Font Display Swap under Optimization, then re-check.', 'beky-cache-pilot' )
            );
        }

        if ( 'elementor_bg_video' === $fix ) {
            $this->enableElementorBgVideoSetting();
            $baseline = $this->vitals->snapshot( $urlPath );
            $stateId = $this->states->recordApply(
                [
                    'module_id' => $this->id(),
                    'report_id' => $reportId,
                    'url_path' => $urlPath,
                    'rollback_payload' => [ 'fix_id' => $fix, 'setting' => 'elementor_bg_video_cls_enabled' ],
                    'baseline_lcp' => $baseline['lcp'],
                    'baseline_cls' => $baseline['cls'],
                    'baseline_fcp' => $baseline['fcp'],
                    'baseline_inp' => $baseline['inp'],
                    'baseline_ttfb' => $baseline['ttfb'],
                    'verification_status' => 'pending',
                    'meta' => [ 'setting_toggled' => true ],
                ]
            );
            $this->reports->updateStatus( $reportId, 'applied' );

            return OptimizationResult::ok(
                __( 'Enabled Elementor background-video CLS reservation.', 'beky-cache-pilot' ),
                [ 'stateId' => $stateId, 'verification' => 'pending' ]
            );
        }

        if ( '' === $selector || ! $this->isSafeSelector( $selector ) ) {
            return OptimizationResult::fail(
                __( 'No safe CSS selector available for a one-click fix. Recommendation only.', 'beky-cache-pilot' )
            );
        }

        $css = $this->buildCss( $fix, $selector, $report );
        if ( '' === $css ) {
            return OptimizationResult::fail( __( 'Could not build a safe CSS fix for this element.', 'beky-cache-pilot' ) );
        }

        $this->fixes->add(
            $urlPath,
            [
                'report_id' => $reportId,
                'fix_id' => $fix,
                'css' => $css,
                'selector' => $selector,
            ]
        );

        $baseline = $this->vitals->snapshot( $urlPath );
        $stateId = $this->states->recordApply(
            [
                'module_id' => $this->id(),
                'report_id' => $reportId,
                'url_path' => $urlPath,
                'rollback_payload' => [
                    'fix_id' => $fix,
                    'css' => $css,
                    'selector' => $selector,
                ],
                'baseline_lcp' => $baseline['lcp'],
                'baseline_cls' => $baseline['cls'],
                'baseline_fcp' => $baseline['fcp'],
                'baseline_inp' => $baseline['inp'],
                'baseline_ttfb' => $baseline['ttfb'],
                'verification_status' => 'pending',
                'meta' => [],
            ]
        );

        $this->reports->updateStatus( $reportId, 'applied' );

        return OptimizationResult::ok(
            __( 'Applied measured CLS fix. Verification pending.', 'beky-cache-pilot' ),
            [
                'stateId' => $stateId,
                'css' => $css,
                'verification' => 'pending',
            ]
        );
    }

    public function rollback( OptimizationContext $ctx ): OptimizationResult
    {
        $report = $ctx->report();
        $reportId = (int) ( $report['id'] ?? 0 );
        $urlPath = $ctx->urlPath();

        if ( $reportId <= 0 ) {
            return OptimizationResult::fail( __( 'Missing CLS report.', 'beky-cache-pilot' ) );
        }

        $this->fixes->remove( $urlPath, $reportId );
        $state = $this->states->findActiveForReport( $reportId );
        if ( is_array( $state ) ) {
            $this->states->markRolledBack( (int) $state['id'] );
        }

        $this->reports->updateStatus( $reportId, 'open' );

        return OptimizationResult::ok( __( 'Rolled back measured CLS fix.', 'beky-cache-pilot' ) );
    }

    /**
     * @param array<string, mixed> $report
     */
    private function buildCss( string $fix, string $selector, array $report ): string
    {
        $safe = $this->escapeSelector( $selector );
        if ( '' === $safe ) {
            return '';
        }

        if ( 'image_dimensions' === $fix ) {
            $payload = is_array( $report['payload'] ?? null ) ? $report['payload'] : [];
            $node = is_array( $payload['node'] ?? null ) ? $payload['node'] : [];
            $w = isset( $node['width'] ) ? (int) $node['width'] : 0;
            $h = isset( $node['height'] ) ? (int) $node['height'] : 0;

            if ( $w > 0 && $h > 0 ) {
                return sprintf(
                    '%s{aspect-ratio:%d / %d;width:100%%;height:auto;max-width:100%%;}',
                    $safe,
                    $w,
                    $h
                );
            }

            return sprintf( '%s{aspect-ratio:16 / 9;width:100%%;height:auto;}', $safe );
        }

        if ( 'media_aspect_ratio' === $fix ) {
            return sprintf(
                '%s{aspect-ratio:16 / 9;width:100%%;max-width:100%%;height:auto;display:block;}',
                $safe
            );
        }

        return '';
    }

    private function isSafeSelector( string $selector ): bool
    {
        if ( strlen( $selector ) > 400 ) {
            return false;
        }

        if ( preg_match( '/[{};@]|expression|javascript:/i', $selector ) ) {
            return false;
        }

        return (bool) preg_match( '/^[a-zA-Z0-9\s\-_\.#\[\]="\'>~+:,\(\)]+$/', $selector );
    }

    private function escapeSelector( string $selector ): string
    {
        return preg_replace( '/[^\w\s\-_\.#\[\]="\'>~+:,\(\)]/', '', $selector ) ?: '';
    }

    private function enableElementorBgVideoSetting(): void
    {
        $settings = get_option( 'beky_cachepilot_settings', [] );
        if ( ! is_array( $settings ) ) {
            $settings = [];
        }
        $settings['elementor_bg_video_cls_enabled'] = true;
        update_option( 'beky_cachepilot_settings', $settings );
    }
}
