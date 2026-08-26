import { __ } from '@wordpress/i18n';
import { Panel } from '../components/Panel';
import { SettingRow } from '../components/SettingRow';
import { useSaveSettings } from '../hooks/useSettings';

export function PreloadTab( { settings, preload, onSaved } ) {
	const saveSetting = useSaveSettings( onSaved );

	return (
		<div className="beky-cachepilot-tab-layout">
			<Panel
				title={ __( 'Preload', 'beky-cache-pilot' ) }
				description={ String( preload.message || '' ) }
			>
				<SettingRow
					label={ __( 'Enable preload features', 'beky-cache-pilot' ) }
					help={ __(
						'Reserved for future preload rules and warm-up jobs.',
						'beky-cache-pilot'
					) }
					checked={ !! settings.preload_enabled }
					onChange={ ( value ) => saveSetting( { preload_enabled: value } ) }
				/>
			</Panel>
		</div>
	);
}
