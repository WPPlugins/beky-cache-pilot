import { __ } from '@wordpress/i18n';
import { Badge } from './Badge';

export function OverviewCards( { settings, cache, builders } ) {
	const primaryBuilder = builders.find(
		( builder ) => builder.primary && builder.installed
	);
	const builderLabel = primaryBuilder
		? primaryBuilder.label
		: __( 'None', 'beky-cache-pilot' );
	const fileCount = Number( cache.file_count ?? 0 );
	const sizeMb = ( Number( cache.total_bytes || 0 ) / 1048576 ).toFixed( 1 );

	const cards = [
		{
			key: 'cache',
			label: __( 'Page cache', 'beky-cache-pilot' ),
			isActive: !! settings.full_page_cache_enabled,
			value: settings.full_page_cache_enabled
				? __( 'Active', 'beky-cache-pilot' )
				: __( 'Inactive', 'beky-cache-pilot' ),
			meta: settings.full_page_cache_enabled
				? `${ fileCount } ${ __( 'files', 'beky-cache-pilot' ) } · ${ sizeMb } MB`
				: __( 'Not serving cached HTML', 'beky-cache-pilot' ),
		},
		{
			key: 'assets',
			label: __( 'Asset optimization', 'beky-cache-pilot' ),
			isActive: !! settings.assets_enabled,
			value: settings.assets_enabled
				? __( 'Enabled', 'beky-cache-pilot' )
				: __( 'Disabled', 'beky-cache-pilot' ),
			meta: settings.assets_enabled
				? __( 'CSS, JS, and image pipeline active', 'beky-cache-pilot' )
				: __( 'LCP/FCP still work with page cache', 'beky-cache-pilot' ),
		},
		{
			key: 'safe',
			label: __( 'Safe mode', 'beky-cache-pilot' ),
			isActive: !! settings.safe_mode,
			value: settings.safe_mode
				? __( 'On', 'beky-cache-pilot' )
				: __( 'Off', 'beky-cache-pilot' ),
			meta: settings.safe_mode
				? __( 'Conservative optimizations', 'beky-cache-pilot' )
				: __( 'Aggressive optimizations allowed', 'beky-cache-pilot' ),
		},
		{
			key: 'builder',
			label: __( 'Builder', 'beky-cache-pilot' ),
			isActive: !! primaryBuilder,
			value: builderLabel,
			meta: primaryBuilder
				? __( 'Active adapter', 'beky-cache-pilot' )
				: __( 'No supported builder detected', 'beky-cache-pilot' ),
		},
	];

	return (
		<div className="beky-cachepilot-overview">
			{ cards.map( ( card ) => {
				const cardClass = card.isActive
					? `beky-cachepilot-overview-card--active beky-cachepilot-overview-card--${ card.key }`
					: 'beky-cachepilot-overview-card--inactive';

				return (
					<div
						key={ card.key }
						className={ `beky-cachepilot-overview-card ${ cardClass }` }
					>
						<span className="beky-cachepilot-overview-card__label">
							{ card.label }
						</span>
						<div className="beky-cachepilot-overview-card__row">
							<strong className="beky-cachepilot-overview-card__value">
								{ card.value }
							</strong>
							<Badge
								label={
									card.isActive
										? __( 'On', 'beky-cache-pilot' )
										: __( 'Off', 'beky-cache-pilot' )
								}
								variant={ card.isActive ? 'on' : 'off' }
							/>
						</div>
						<span className="beky-cachepilot-overview-card__meta">
							{ card.meta }
						</span>
					</div>
				);
			} ) }
		</div>
	);
}
