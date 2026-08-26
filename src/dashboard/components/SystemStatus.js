import { Badge } from './Badge';

export function SystemStatus( { system } ) {
	const items = [
		{ label: 'PHP', value: system.phpVersion },
		{ label: 'WordPress', value: system.wordpressVersion },
		{ label: 'Cache Pilot', value: system.pluginVersion },
		{ label: 'Memory limit', value: system.memoryLimit },
		{ label: 'Max execution (s)', value: system.maxExecutionTime },
		{ label: 'Timezone', value: system.timezone },
		{ label: 'Site URL', value: system.homeUrl, wide: true },
		{
			label: 'Uploads writable',
			value: system.uploadsWritable ? 'Yes' : 'No',
			badge: system.uploadsWritable ? 'yes' : 'no',
		},
		{
			label: 'HTTPS',
			value: system.ssl ? 'Yes' : 'No',
			badge: system.ssl ? 'yes' : 'warning',
		},
	];

	return (
		<div className="beky-cachepilot-panel beky-cachepilot-panel--system">
			<header className="beky-cachepilot-panel__head">
				<h3 className="beky-cachepilot-panel__title">System status</h3>
				<p className="beky-cachepilot-panel__desc">
					Environment details for troubleshooting and support.
				</p>
			</header>
			<div className="beky-cachepilot-system-grid">
				{ items.map( ( item ) => (
					<div
						key={ item.label }
						className={
							'beky-cachepilot-system-item' +
							( item.wide ? ' is-wide' : '' )
						}
					>
						<span className="beky-cachepilot-system-item__label">
							{ item.label }
						</span>
						<span className="beky-cachepilot-system-item__value">
							{ item.badge ? (
								<Badge label={ String( item.value ) } variant={ item.badge } />
							) : (
								String( item.value ?? '' )
							) }
						</span>
					</div>
				) ) }
			</div>
		</div>
	);
}
