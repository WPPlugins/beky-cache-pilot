export function StatGrid( { items, className = '' } ) {
	return (
		<div className={ `beky-cachepilot-grid ${ className }`.trim() }>
			{ items.map( ( item ) => (
				<div
					key={ item.label }
					className={ `beky-cachepilot-stat beky-cachepilot-stat--${ item.tone || 'default' }` }
				>
					<div className="beky-cachepilot-stat-label">{ item.label }</div>
					<div className="beky-cachepilot-stat-value">{ item.value }</div>
					{ item.meta ? (
						<div className="beky-cachepilot-stat-meta">{ item.meta }</div>
					) : null }
				</div>
			) ) }
		</div>
	);
}
