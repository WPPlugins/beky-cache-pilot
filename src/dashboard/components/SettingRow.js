import { ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { Badge } from './Badge';

export function SettingRow( {
	label,
	help,
	checked,
	onChange,
	disabled,
	unavailable,
} ) {
	const rowDisabled = disabled || unavailable;
	const effectiveChecked = rowDisabled ? false : checked;

	return (
		<div
			className={
				'beky-cachepilot-row' +
				( rowDisabled ? ' is-disabled' : '' ) +
				( unavailable ? ' is-unavailable' : '' )
			}
		>
			<div className="beky-cachepilot-row__content">
				<div className="beky-cachepilot-row__top">
					<span className="beky-cachepilot-row-label">{ label }</span>
					{ unavailable ? (
						<Badge
							label={ __( 'Not detected', 'beky-cache-pilot' ) }
							variant="neutral"
						/>
					) : (
						<Badge
							label={
								effectiveChecked
									? __( 'On', 'beky-cache-pilot' )
									: __( 'Off', 'beky-cache-pilot' )
							}
							variant={ effectiveChecked ? 'on' : 'off' }
						/>
					) }
				</div>
				{ help ? <p className="beky-cachepilot-row-help">{ help }</p> : null }
			</div>
			<div className="beky-cachepilot-row__control">
				<ToggleControl
					label=""
					checked={ effectiveChecked }
					onChange={ onChange }
					disabled={ rowDisabled }
				/>
			</div>
		</div>
	);
}
