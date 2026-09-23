<?php

namespace Beky\CachePilot\Intelligence\Modules;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Contracts\OptimizationModuleInterface;
use Beky\CachePilot\Intelligence\ModuleStateRepository;
use Beky\CachePilot\Intelligence\OptimizationContext;
use Beky\CachePilot\Intelligence\OptimizationResult;
use Beky\CachePilot\Intelligence\ReportRepository;
use Beky\CachePilot\Intelligence\VitalsRepository;

/**
 * Marks a measured LCP element as the site-wide target for existing LcpOptimizer.
 */
final class MeasuredLcpTargetModule implements OptimizationModuleInterface
{
    private const OPTION = 'beky_cachepilot_intel_lcp_targets';

    private ReportRepository $reports;

    private ModuleStateRepository $states;

    private VitalsRepository $vitals;

    public function __construct(
        ?ReportRepository $reports = null,
        ?ModuleStateRepository $states = null,
        ?VitalsRepository $vitals = null
    ) {
        $this->reports = $reports ?? new ReportRepository();
        $this->states = $states ?? new ModuleStateRepository();
        $this->vitals = $vitals ?? new VitalsRepository();
    }

    public function id(): string
    {
        return 'measured_lcp_target';
    }

    public function priority(): int
    {
        return 10;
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
        if ( 'lcp' !== ( $report['report_type'] ?? '' ) ) {
            return false;
        }

        $type = (string) ( $report['category'] ?? '' );

        return in_array( $type, [ 'image', 'background', 'video', 'slider', 'heading' ], true )
            || '' !== (string) ( $report['media_url'] ?? '' );
    }

    public function apply( OptimizationContext $ctx ): OptimizationResult
    {
        $report = $ctx->report();
        $reportId = (int) ( $report['id'] ?? 0 );
        $urlPath = $ctx->urlPath();
        $type = (string) ( $report['category'] ?? 'image' );
        $mediaUrl = (string) ( $report['media_url'] ?? '' );

        if ( $reportId <= 0 ) {
            return OptimizationResult::fail( __( 'Missing LCP report.', 'beky-cache-pilot' ) );
        }

        if ( 'heading' === $type ) {
            $this->reports->updateStatus( $reportId, 'applied' );

            return OptimizationResult::ok(
                __( 'LCP is a heading. Keep font-display and critical CSS enabled; no image preload applied.', 'beky-cache-pilot' ),
                [ 'recommendation' => true ]
            );
        }

        if ( '' === $mediaUrl ) {
            return OptimizationResult::fail( __( 'Measured LCP has no media URL to optimize.', 'beky-cache-pilot' ) );
        }

        $target = [
            'report_id' => $reportId,
            'url' => esc_url_raw( $mediaUrl ),
            'type' => sanitize_key( $type ),
            'tag' => (string) ( $report['element_tag'] ?? 'img' ),
            'selector' => (string) ( $report['element_selector'] ?? '' ),
            'srcset' => (string) ( is_array( $report['payload'] ?? null ) ? ( $report['payload']['srcset'] ?? '' ) : '' ),
            'source' => 'measured',
            'updated_at' => time(),
        ];

        $all = $this->allTargets();
        $all[ $urlPath ] = $target;
        update_option( self::OPTION, $all, false );

        $baseline = $this->vitals->snapshot( $urlPath );
        $stateId = $this->states->recordApply(
            [
                'module_id' => $this->id(),
                'report_id' => $reportId,
                'url_path' => $urlPath,
                'rollback_payload' => $target,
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
            __( 'Measured LCP target stored. Existing LCP optimizer will prefer this element. Verification pending.', 'beky-cache-pilot' ),
            [
                'stateId' => $stateId,
                'target' => $target,
                'verification' => 'pending',
            ]
        );
    }

    public function rollback( OptimizationContext $ctx ): OptimizationResult
    {
        $report = $ctx->report();
        $reportId = (int) ( $report['id'] ?? 0 );
        $urlPath = $ctx->urlPath();

        $all = $this->allTargets();
        unset( $all[ $urlPath ] );
        update_option( self::OPTION, $all, false );

        $state = $this->states->findActiveForReport( $reportId );
        if ( is_array( $state ) ) {
            $this->states->markRolledBack( (int) $state['id'] );
        }

        if ( $reportId > 0 ) {
            $this->reports->updateStatus( $reportId, 'open' );
        }

        return OptimizationResult::ok( __( 'Rolled back measured LCP target.', 'beky-cache-pilot' ) );
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function targetForPath( string $urlPath ): ?array
    {
        $all = get_option( self::OPTION, [] );
        if ( ! is_array( $all ) || ! isset( $all[ $urlPath ] ) || ! is_array( $all[ $urlPath ] ) ) {
            return null;
        }

        return $all[ $urlPath ];
    }

    public static function deleteOption(): void
    {
        delete_option( self::OPTION );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function allTargets(): array
    {
        $raw = get_option( self::OPTION, [] );

        return is_array( $raw ) ? $raw : [];
    }
}
