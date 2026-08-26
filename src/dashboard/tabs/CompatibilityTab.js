import { __ } from '@wordpress/i18n';
import { Badge } from '../components/Badge';

export function CompatibilityTab( { builders } ) {
	return (
		<div className="beky-cachepilot-tab-layout">
			<section className="beky-cachepilot-panel">
				<header className="beky-cachepilot-panel__head">
					<h3 className="beky-cachepilot-panel__title">
						{ __( 'Builder detection', 'beky-cache-pilot' ) }
					</h3>
					<p className="beky-cachepilot-panel__desc">
						{ __(
							'Installed integrations and the adapter Beky Cache Pilot activates first.',
							'beky-cache-pilot'
						) }
					</p>
				</header>
				<div className="beky-cachepilot-panel__body">
					<div className="beky-cachepilot-builder-list">
						{ builders.map( ( builder ) => (
							<div
								key={ builder.id }
								className={
									'beky-cachepilot-builder' +
									( builder.primary ? ' is-primary' : '' ) +
									( builder.installed ? ' is-installed' : '' )
								}
							>
								<div className="beky-cachepilot-builder__info">
									<strong>{ builder.label }</strong>
									<span className="beky-cachepilot-builder__id">
										{ builder.id }
									</span>
								</div>
								<div className="beky-cachepilot-builder__status">
									<Badge
										label={
											builder.installed
												? __( 'Installed', 'beky-cache-pilot' )
												: __( 'Not detected', 'beky-cache-pilot' )
										}
										variant={ builder.installed ? 'yes' : 'neutral' }
									/>
									{ builder.primary ? (
										<Badge
											label={ __(
												'Active adapter',
												'beky-cache-pilot'
											) }
											variant="on"
										/>
									) : null }
								</div>
							</div>
						) ) }
					</div>
				</div>
			</section>
		</div>
	);
}
