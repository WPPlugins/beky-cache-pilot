import { useState } from '@wordpress/element';
import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { Panel } from '../components/Panel';
import { useToast } from '../components/ToastProvider';

export function RefreshDashboardPanel( { onReload } ) {
	const toast = useToast();
	const [ busy, setBusy ] = useState( false );

	return (
		<Panel
			title={ __( 'Tools', 'beky-cache-pilot' ) }
			description={ __(
				'Refresh dashboard data from the server (settings, cache stats, system).',
				'beky-cache-pilot'
			) }
		>
			<Button
				variant="primary"
				className="beky-cachepilot-btn"
				isBusy={ busy }
				onClick={ async () => {
					setBusy( true );
					try {
						await onReload();
						toast.success(
							__( 'Dashboard refreshed.', 'beky-cache-pilot' )
						);
					} catch ( error ) {
						toast.error(
							error?.message ||
								__( 'Refresh failed.', 'beky-cache-pilot' )
						);
					} finally {
						setBusy( false );
					}
				} }
			>
				{ __( 'Refresh dashboard', 'beky-cache-pilot' ) }
			</Button>
		</Panel>
	);
}
