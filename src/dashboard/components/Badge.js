export function Badge( { label, variant = 'neutral' } ) {
	return (
		<span className={ `beky-cachepilot-badge beky-cachepilot-badge--${ variant }` }>
			{ label }
		</span>
	);
}
