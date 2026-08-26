import { getDashboardConfig } from './context';
import { PAGE_SLUG_TO_TAB, VALID_TABS } from './constants';

export function getAdminUrls() {
	const { adminUrls = {} } = getDashboardConfig();

	return {
		cache: adminUrls.cache || adminUrls.dashboard,
		optimization: adminUrls.optimization,
		'asset-unloading': adminUrls.assetUnloading,
		preload: adminUrls.preload,
		compatibility: adminUrls.compatibility,
		'performance-audit': adminUrls.performanceAudit,
		tools: adminUrls.tools,
	};
}

export function getInitialTab() {
	const initialTab = getDashboardConfig().initialTab || 'cache';
	return VALID_TABS.has( initialTab ) ? initialTab : 'cache';
}

export function scrollDashboardIntoView() {
	requestAnimationFrame( () => {
		const target =
			document.getElementById( 'beky-cachepilot-dashboard-top' ) ||
			document.getElementById( 'beky-cachepilot-dashboard' );
		target?.scrollIntoView( { block: 'start' } );
	} );
}

export function handleSidebarClick( event, tab, url, navigate ) {
	if (
		event.metaKey ||
		event.ctrlKey ||
		event.shiftKey ||
		event.altKey ||
		event.button !== 0
	) {
		return;
	}

	event.preventDefault();
	navigate( tab, url );
}

export function tabFromLocation( href ) {
	const urls = getAdminUrls();
	const base = href.split( '#' )[ 0 ];

	for ( const [ tab, url ] of Object.entries( urls ) ) {
		if ( url && base === url.split( '#' )[ 0 ] ) {
			return tab;
		}
	}

	try {
		const page = new URL( href, window.location.origin ).searchParams.get( 'page' );
		if ( page && PAGE_SLUG_TO_TAB[ page ] ) {
			return PAGE_SLUG_TO_TAB[ page ];
		}
	} catch {
		// Ignore invalid URLs.
	}

	return null;
}

export function formatBytes( bytes ) {
	if ( ! bytes || bytes < 1 ) {
		return '—';
	}

	if ( bytes < 1024 ) {
		return `${ bytes } B`;
	}

	if ( bytes < 1048576 ) {
		return `${ ( bytes / 1024 ).toFixed( 1 ) } KB`;
	}

	return `${ ( bytes / 1048576 ).toFixed( 1 ) } MB`;
}

export function parseMultilineList( value ) {
	return value
		.split( /[\n,]+/ )
		.map( ( item ) => item.trim() )
		.filter( Boolean );
}
