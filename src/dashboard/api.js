import apiFetch from '@wordpress/api-fetch';

export function configureApiFetch() {
	const config = window.bekyCachepilotDashboard || {};

	if ( config.nonce ) {
		apiFetch.use( apiFetch.createNonceMiddleware( config.nonce ) );
	}

	if ( config.restRoot ) {
		apiFetch.use( apiFetch.createRootURLMiddleware( config.restRoot ) );
	}
}

export function getSettings() {
	return apiFetch( { path: 'beky-cachepilot/v1/settings' } );
}

export function saveSettings( data ) {
	return apiFetch( {
		path: 'beky-cachepilot/v1/settings',
		method: 'POST',
		data,
	} );
}

export function getDashboard() {
	return apiFetch( { path: 'beky-cachepilot/v1/dashboard' } );
}

export function purgePageCache( scope = 'all' ) {
	return apiFetch( {
		path: 'beky-cachepilot/v1/page-cache/purge',
		method: 'POST',
		data: { scope },
	} );
}

export function warmPageCache( limit = 50 ) {
	return apiFetch( {
		path: 'beky-cachepilot/v1/page-cache/warm',
		method: 'POST',
		data: { limit },
	} );
}

export function getAssetInventory() {
	return apiFetch( { path: 'beky-cachepilot/v1/assets/inventory' } );
}

export function getOversizedReport( url = '' ) {
	const query = url ? `?url=${ encodeURIComponent( url ) }` : '';
	return apiFetch( {
		path: `beky-cachepilot/v1/images/oversized-report${ query }`,
	} );
}

export function getPerformanceAudit( url = '' ) {
	const query = url ? `?url=${ encodeURIComponent( url ) }` : '';
	return apiFetch( {
		path: `beky-cachepilot/v1/performance-audit${ query }`,
	} );
}
