/* global bekyCachepilotDashboard */
(function () {
	const root = document.getElementById( 'beky-cachepilot-dashboard' );
	if ( ! root ) {
		return;
	}
	const el = document.createElement( 'div' );
	el.className = 'beky-cachepilot-placeholder';
	el.innerHTML =
		'<p><strong>Beky Cache Pilot dashboard</strong></p>' +
		'<p>Run <code>npm install</code> and <code>npm run build</code> in the plugin directory to compile the React UI.</p>' +
		'<p class="description">REST root: ' +
		( bekyCachepilotDashboard && bekyCachepilotDashboard.restRoot
			? bekyCachepilotDashboard.restRoot
			: '' ) +
		'</p>';
	root.appendChild( el );
})();
