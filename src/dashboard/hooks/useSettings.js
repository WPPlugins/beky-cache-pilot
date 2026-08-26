import { useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { saveSettings } from '../api';
import { useToast } from '../components/ToastProvider';

export function useSaveSettings( onSaved ) {
	const toast = useToast();

	return useCallback(
		async ( patch, successMessage ) => {
			try {
				await saveSettings( patch );
				await onSaved();
				toast.success( successMessage || __( 'Settings saved.', 'beky-cache-pilot' ) );
			} catch ( error ) {
				toast.error(
					error?.message || __( 'Save failed.', 'beky-cache-pilot' )
				);
			}
		},
		[ onSaved, toast ]
	);
}
