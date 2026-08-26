export function Panel( { title, description, children, className = '', headerActions } ) {
	return (
		<section className={ `beky-cachepilot-panel ${ className }`.trim() }>
			<header className="beky-cachepilot-panel__head">
				<div className="beky-cachepilot-panel__head-row">
					<h3 className="beky-cachepilot-panel__title">{ title }</h3>
					{ headerActions ? (
						<div className="beky-cachepilot-panel__head-actions">
							{ headerActions }
						</div>
					) : null }
				</div>
				{ description ? (
					<p className="beky-cachepilot-panel__desc">{ description }</p>
				) : null }
			</header>
			<div className="beky-cachepilot-panel__body">{ children }</div>
		</section>
	);
}
