/**
 * Beky Platform — admin UI controller.
 * Vanilla JS, no build step. Uses the WP REST namespace `beky/v1`.
 */
( function () {
	'use strict';

	const ROOT = document.querySelector( '.oab' );
	if ( ! ROOT ) {
		return;
	}
	const cfg = window.BekyPlatform || {};

	const toastEl = document.getElementById( 'oab-toast' );
	function toast( message, kind ) {
		if ( ! toastEl ) {
			return;
		}
		toastEl.textContent = message;
		toastEl.className = 'oab-toast is-show' + ( kind ? ' is-' + kind : '' );
		clearTimeout( toast._t );
		toast._t = setTimeout( () => { toastEl.className = 'oab-toast'; }, 3200 );
	}

	/**
	 * Refresh the topbar pill with THIS site's remaining credits.
	 *
	 * Reads `seat-credits`, which serves the cached licence state and is open
	 * to any edit_posts user — `credits` is admin-only and heartbeats every
	 * active plugin, so authors and editors used to get a silent 403 here and
	 * their pill never moved.
	 */
	async function refreshTopbarCredits() {
		const el = document.getElementById( 'oab-topbar-credits' );
		if ( ! el ) {
			return;
		}
		const resp = await api( 'seat-credits' );
		if ( ! resp.ok || ! resp.data ) {
			return;
		}

		// Prefer the plugin this page belongs to. Each licence has its own
		// pool, so a figure summed across licences describes none of them.
		const slug = el.dataset.slug || '';
		const plugins = resp.data.plugins || {};
		const entry = ( slug && plugins[ slug ] ) ? plugins[ slug ] : null;

		const remaining = entry ? ( entry.remaining ?? 0 ) : ( resp.data.total_limit ?? 0 ) - ( resp.data.total_credits ?? 0 );
		const limit = entry ? ( entry.total ?? 0 ) : ( resp.data.total_limit ?? 0 );
		if ( limit <= 0 ) {
			return;
		}

		el.dataset.credits = String( remaining );
		el.dataset.limit = String( limit );
		el.textContent = formatCreditsLeft( remaining, limit );

		const pill = el.closest( '.oab-pill' );
		if ( pill ) {
			pill.classList.toggle( 'is-ok', remaining > 0 );
			pill.classList.toggle( 'is-warn', remaining <= 0 );
		}
	}

	function formatCreditsLeft( remaining, limit ) {
		const tpl = ( cfg.i18n && cfg.i18n.creditsLeft ) || '%1$s of %2$s credits left';
		return tpl
			.replace( '%1$s', remaining.toLocaleString() )
			.replace( '%2$s', limit.toLocaleString() );
	}

	/**
	 * Turn an API error envelope into something worth showing a user.
	 *
	 * `credits_exhausted` arrives for two quite different reasons and the
	 * server distinguishes them in `error.data.scope`; without this the UI
	 * echoed a bare untranslated string that did not say which, nor what to
	 * do about it.
	 */
	function formatApiError( err, fallbackMessage ) {
		const fallback = fallbackMessage || ( cfg.i18n && cfg.i18n.requestFailed ) || 'Request failed';
		if ( ! err ) {
			return fallback;
		}
		// A login that expired, or a user without the capability: WordPress
		// answers with a bare 403 whose message ("Sorry, you are not allowed to
		// do that.") does not say what to do about it.
		if ( err.code === 'rest_cookie_invalid_nonce' ) {
			return ( cfg.i18n && cfg.i18n.sessionExpired )
				|| 'Your session expired. Reload the page and try again.';
		}
		if ( err.code === 'rest_forbidden' ) {
			return ( cfg.i18n && cfg.i18n.noPermission )
				|| 'You do not have permission to change these settings. Ask a site administrator.';
		}
		if ( err.code === 'credits_exhausted' ) {
			const data = err.data || {};
			if ( data.scope === 'seat' ) {
				return ( cfg.i18n && cfg.i18n.seatExhausted )
					|| 'This site has used its credit allocation for this period. Ask your account owner to raise it.';
			}
			return ( cfg.i18n && cfg.i18n.poolExhausted )
				|| 'This plan is out of credits for this period.';
		}
		return err.message || fallback;
	}

	async function api( path, options ) {
		options = options || {};
		let res;
		try {
			res = await fetch( cfg.restUrl + path.replace( /^\/+/, '' ), {
				method: options.method || 'GET',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.restNonce
				},
				body: options.body ? JSON.stringify( options.body ) : undefined
			} );
		} catch ( _e ) {
			// Offline / DNS / connection reset: fetch rejects instead of resolving.
			// Callers only ever read `{ ok, error }`, so hand them that, not an exception.
			return {
				ok: false,
				error: {
					code: 'network',
					message: ( cfg.i18n && cfg.i18n.networkError ) || 'Network error. Check your connection and try again.'
				}
			};
		}
		let body;
		try {
			body = await res.json();
		} catch ( _e ) {
			return { ok: false, error: { code: 'bad_response', message: 'Invalid response' } };
		}
		// WordPress REST errors ({ code, message, data }) carry no `ok`; fold them
		// into the envelope shape every caller already reads.
		if ( body && typeof body === 'object' && typeof body.ok !== 'boolean'
			&& typeof body.code === 'string' && typeof body.message === 'string' ) {
			return { ok: false, error: { code: body.code, message: body.message, data: body.data } };
		}
		return body;
	}

	const UNSAFE_KEYS = new Set( [ '__proto__', 'constructor', 'prototype' ] );

	// Writes via Object.defineProperty rather than bracket assignment: it always
	// creates/overwrites an *own* property and never walks up the prototype
	// chain, so a crafted `__proto__`/`constructor`/`prototype` segment can't
	// reach Object.prototype even in principle. UNSAFE_KEYS is kept as an
	// explicit, readable guard on top of that.
	function setNestedValue( obj, dottedKey, value ) {
		const parts = dottedKey.split( '.' );
		if ( parts.some( ( p ) => UNSAFE_KEYS.has( p ) ) ) return;
		let cursor = obj;
		while ( parts.length > 1 ) {
			const key = parts.shift();
			const existing = Object.prototype.hasOwnProperty.call( cursor, key ) ? cursor[ key ] : undefined;
			const next = existing && typeof existing === 'object' ? existing : {};
			Object.defineProperty( cursor, key, { value: next, enumerable: true, writable: true, configurable: true } );
			cursor = next;
		}
		Object.defineProperty( cursor, parts[ 0 ], { value, enumerable: true, writable: true, configurable: true } );
	}

	function readOwnPropertyValue( obj, key ) {
		if ( ! Object.prototype.hasOwnProperty.call( obj, key ) ) {
			return undefined;
		}
		const desc = Object.getOwnPropertyDescriptor( obj, key );
		return desc && 'value' in desc ? desc.value : undefined;
	}

	// Read-only mirror of setNestedValue: own properties only, same unsafe-key guard.
	function getNestedValue( obj, dottedKey ) {
		const parts = dottedKey.split( '.' );
		if ( parts.some( ( p ) => UNSAFE_KEYS.has( p ) ) ) return undefined;
		let cursor = obj;
		for ( const key of parts ) {
			if ( ! cursor || typeof cursor !== 'object' ) {
				return undefined;
			}
			const next = readOwnPropertyValue( cursor, key );
			if ( next === undefined ) {
				return undefined;
			}
			cursor = next;
		}
		return cursor;
	}

	/**
	 * Show what the server actually stored. The server trims, flattens newlines,
	 * clamps numbers and de-duplicates lists, so after a save the form can differ
	 * from what was typed; without this the page said "Saved" next to stale text.
	 * Mirrors collectFormFields() field-for-field. Fields the server did not
	 * return are left alone.
	 */
	function applySavedToScope( scope, saved ) {
		scope.querySelectorAll( 'input[name], select[name], textarea[name]' ).forEach( ( el ) => {
			const rawName = el.getAttribute( 'name' );
			const isList = rawName.endsWith( '[]' );
			const value = getNestedValue( saved, isList ? rawName.slice( 0, -2 ) : rawName );
			if ( value === undefined ) return;

			if ( isList ) {
				if ( el.type === 'checkbox' ) {
					el.checked = Array.isArray( value ) && value.map( String ).indexOf( el.value ) !== -1;
					const chip = el.closest( '.oab-chip' );
					if ( chip ) chip.classList.toggle( 'is-on', el.checked );
				}
			} else if ( el.type === 'checkbox' ) {
				el.checked = !! value;
			} else if ( el.type === 'radio' ) {
				el.checked = String( value ) === el.value;
			} else if ( Array.isArray( value ) && /_words$/.test( rawName ) ) {
				el.value = value.join( ', ' ); // CSV text input, see collectFormFields().
			} else if ( value !== null && typeof value === 'object' ) {
				el.value = JSON.stringify( value ); // JSON hidden input (e.g. brand.colors).
			} else {
				el.value = null === value ? '' : String( value );
			}
		} );
	}

	function saveScopeFor( node ) {
		return node.closest( '.oab-section' ) || node.closest( '[data-form]' ) || ROOT;
	}

	// ---- Unsaved-changes tracking -------------------------------------------
	const saveScopes = new Map(); // scope element -> its [data-save] button
	const dirtyScopes = new Set();
	let allowUnload = false;

	function markDirty( target ) {
		const scope = target && target.nodeType === 1 ? saveScopeFor( target ) : null;
		if ( ! scope || ! saveScopes.has( scope ) || dirtyScopes.has( scope ) ) return;
		dirtyScopes.add( scope );
		scope.setAttribute( 'data-dirty', '1' );
		const btn = saveScopes.get( scope );
		btn.classList.add( 'is-dirty' );
		const foot = btn.parentElement;
		if ( foot && ! foot.querySelector( '.oab-unsaved' ) ) {
			const note = document.createElement( 'span' );
			note.className = 'oab-unsaved';
			note.setAttribute( 'role', 'status' );
			note.textContent = ( cfg.i18n && cfg.i18n.unsavedChanges ) || 'Unsaved changes';
			foot.insertBefore( note, btn );
		}
	}

	function clearDirty( scope ) {
		if ( ! dirtyScopes.delete( scope ) ) return;
		scope.removeAttribute( 'data-dirty' );
		const btn = saveScopes.get( scope );
		if ( btn ) {
			btn.classList.remove( 'is-dirty' );
			const note = btn.parentElement && btn.parentElement.querySelector( '.oab-unsaved' );
			if ( note ) note.remove();
		}
	}

	function onFieldEdited( e ) {
		// Real user edits only: scripts dispatch synthetic input/change events to
		// keep widgets in step (e.g. image-size selects), and those are not edits.
		// Scripts that fill a form on the user's behalf (brand auto-detect) call
		// BekyAdminForms.markDirty() explicitly.
		if ( ! e.isTrusted ) return;
		const el = e.target;
		if ( el && el.getAttribute && el.getAttribute( 'name' ) ) {
			markDirty( el );
		}
	}
	ROOT.addEventListener( 'input', onFieldEdited );
	ROOT.addEventListener( 'change', onFieldEdited );
	window.addEventListener( 'beforeunload', ( e ) => {
		if ( dirtyScopes.size && ! allowUnload ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );
	window.BekyAdminForms = {
		markDirty,
		hasUnsaved: () => dirtyScopes.size > 0,
		// For "Discard changes": the reload is deliberate, don't prompt twice.
		allowUnload: () => { allowUnload = true; },
	};

	function collectFormFields( scope ) {
		const data = {};

		// 1) Multi-value fields like `brand.tone_presets[]`. Collect every
		//    checked checkbox under the same trimmed name into an array.
		const arrays = {};
		scope.querySelectorAll( 'input[type=checkbox][name$="[]"]' ).forEach( ( el ) => {
			const key = el.getAttribute( 'name' ).replace( /\[\]$/, '' );
			if ( ! arrays[ key ] ) arrays[ key ] = [];
			if ( el.checked ) arrays[ key ].push( el.value );
		} );
		Object.entries( arrays ).forEach( ( [ k, v ] ) => setNestedValue( data, k, v ) );

		// 2) Single-value fields. CSV-style `_words` text inputs split into arrays.
		scope.querySelectorAll( 'input[name], select[name], textarea[name]' ).forEach( ( el ) => {
			const rawName = el.getAttribute( 'name' );
			if ( rawName.endsWith( '[]' ) ) return; // already handled above
			let value;
			if ( el.type === 'checkbox' ) {
				value = el.checked;
			} else if ( el.type === 'radio' ) {
				if ( ! el.checked ) return;
				value = el.value;
			} else {
				value = el.value;
			}
			if ( /_words$/.test( rawName ) && typeof value === 'string' ) {
				value = value.split( ',' ).map( ( s ) => s.trim() ).filter( Boolean );
			}
			setNestedValue( data, rawName, value );
		} );
		return data;
	}

	function activeSlug() {
		return ROOT.getAttribute( 'data-plugin' ) || '';
	}

	// Save buttons (per-feature settings forms).
	ROOT.querySelectorAll( '[data-save]' ).forEach( ( btn ) => {
		saveScopes.set( saveScopeFor( btn ), btn );
		btn.addEventListener( 'click', async ( e ) => {
			e.preventDefault();
			if ( btn.disabled ) return;
			const slug = activeSlug();
			if ( ! slug ) {
				toast( 'No active plugin', 'error' );
				return;
			}
			const scope = saveScopeFor( btn );
			const data = collectFormFields( scope );
			const original = btn.textContent;
			btn.disabled = true;
			btn.textContent = '…';
			let resp;
			try {
				resp = await api( 'plugins/' + slug + '/settings', { method: 'POST', body: data } );
			} catch ( _err ) {
				resp = null; // api() resolves for every transport/HTTP failure; this is a last line of defence.
			} finally {
				// Whatever happened, the button must never stay stuck on "…".
				btn.disabled = false;
				btn.textContent = original;
			}

			if ( resp && resp.ok ) {
				if ( resp.data && scope.hasAttribute( 'data-sync-after-save' ) ) {
					applySavedToScope( scope, resp.data );
					// Widgets the generic sync can't redraw (colour swatches, logo preview…) listen for this.
					document.dispatchEvent( new CustomEvent( 'oab:settings-saved', {
						detail: { section: btn.getAttribute( 'data-save' ), scope, data: resp.data }
					} ) );
				}
				clearDirty( scope );
				toast( cfg.i18n.saved, 'success' );
			} else {
				toast( formatApiError( resp && resp.error, cfg.i18n.saveFailed ), 'error' );
			}
		} );
	} );

	// AI mode toggle.
	ROOT.querySelectorAll( 'input[name="ai_mode"]' ).forEach( ( input ) => {
		input.addEventListener( 'change', () => {
			ROOT.querySelectorAll( '.oab-segmented label' ).forEach( ( l ) => l.classList.remove( 'is-active' ) );
			input.closest( 'label' ).classList.add( 'is-active' );
		} );
	} );

	// License activate / deactivate / release-other (slug-aware).
	ROOT.querySelectorAll( '[data-license-activate]' ).forEach( ( btn ) => {
		btn.addEventListener( 'click', async () => {
			const slug = btn.getAttribute( 'data-license-activate' );
			const input = ROOT.querySelector( '[data-license-input="' + slug + '"]' );
			const key = ( input && input.value || '' ).trim();
			if ( ! key ) {
				toast( 'Enter a license key.', 'error' );
				return;
			}
			btn.disabled = true;
			btn.textContent = cfg.i18n.activating;
			const resp = await api( 'plugins/' + slug + '/license/activate', {
				method: 'POST',
				body: { license_key: key }
			} );
			if ( resp.ok ) {
				toast( 'License activated.', 'success' );
				setTimeout( () => window.location.reload(), 600 );
			} else {
				toast( ( resp.error && resp.error.message ) || 'Activation failed', 'error' );
				btn.disabled = false;
				btn.textContent = 'Activate';
			}
		} );
	} );

	ROOT.querySelectorAll( '[data-license-deactivate]' ).forEach( ( btn ) => {
		btn.addEventListener( 'click', async () => {
			if ( ! window.confirm( cfg.i18n.confirmDeactivate || cfg.i18n.confirmRelease ) ) {
				return;
			}
			const slug = btn.getAttribute( 'data-license-deactivate' );
			const originalText = btn.textContent;
			btn.disabled = true;
			btn.textContent = cfg.i18n.removing || cfg.i18n.releasing;
			const resp = await api( 'plugins/' + slug + '/license/deactivate', { method: 'POST' } );
			if ( resp.ok ) {
				toast( 'License removed.', 'success' );
				setTimeout( () => window.location.reload(), 600 );
			} else {
				toast( ( resp.error && resp.error.message ) || 'Could not remove license', 'error' );
				btn.disabled = false;
				btn.textContent = originalText;
			}
		} );
	} );

	ROOT.querySelectorAll( '[data-release-site-id]' ).forEach( ( btn ) => {
		btn.addEventListener( 'click', async () => {
			if ( ! window.confirm( cfg.i18n.confirmReleaseOther ) ) {
				return;
			}
			const slug = btn.getAttribute( 'data-release-slug' );
			const siteId = btn.getAttribute( 'data-release-site-id' );
			// The raw license key is intentionally NOT in the DOM
			// anymore. The REST handler reads it from the server-side
			// option store, so we only send the site_id here.
			btn.disabled = true;
			const resp = await api( 'plugins/' + slug + '/license/release-other', {
				method: 'POST',
				body: { release_site_id: siteId }
			} );
			if ( resp.ok ) {
				toast( 'Seat released.', 'success' );
				setTimeout( () => window.location.reload(), 600 );
			} else {
				toast( ( resp.error && resp.error.message ) || 'Failed', 'error' );
				btn.disabled = false;
			}
		} );
	} );

	// Full license release — terminal action. Distinct from
	// `data-license-deactivate` (which only frees this site's seat) and
	// `data-release-site-id` (which frees a different site's seat). This
	// invalidates the license server-side; reactivation requires a new
	// license key from operations.
	ROOT.querySelectorAll( '[data-license-release]' ).forEach( ( btn ) => {
		btn.addEventListener( 'click', async () => {
			if ( ! window.confirm( cfg.i18n.confirmReleaseLicense ) ) {
				return;
			}
			const slug = btn.getAttribute( 'data-license-release' );
			const originalText = btn.textContent;
			btn.disabled = true;
			btn.textContent = cfg.i18n.releasingLicense || 'Releasing…';
			const resp = await api( 'plugins/' + slug + '/license/release', { method: 'POST' } );
			if ( resp.ok ) {
				toast( 'License released.', 'success' );
				setTimeout( () => window.location.reload(), 600 );
			} else {
				toast( ( resp.error && resp.error.message ) || 'Could not release license', 'error' );
				btn.disabled = false;
				btn.textContent = originalText;
			}
		} );
	} );

	// Remove a released license record — local-only. Clears the retained
	// usage snapshot so the card returns to its activate state and a new
	// license key can be entered.
	ROOT.querySelectorAll( '[data-license-remove]' ).forEach( ( btn ) => {
		btn.addEventListener( 'click', async () => {
			if ( ! window.confirm( cfg.i18n.confirmRemoveLicense ) ) {
				return;
			}
			const slug = btn.getAttribute( 'data-license-remove' );
			const originalText = btn.textContent;
			btn.disabled = true;
			btn.textContent = cfg.i18n.removing || 'Removing…';
			const resp = await api( 'plugins/' + slug + '/license/remove', { method: 'POST' } );
			if ( resp.ok ) {
				toast( 'Removed.', 'success' );
				setTimeout( () => window.location.reload(), 600 );
			} else {
				toast( ( resp.error && resp.error.message ) || 'Could not remove', 'error' );
				btn.disabled = false;
				btn.textContent = originalText;
			}
		} );
	} );

	// Reveal & Copy handlers were intentionally removed — the masked
	// license key is the only representation we render. End users who
	// need the raw key must look it up in their activation email or
	// the Beky account portal.

	// Billing portal.
	const portalBtn = document.getElementById( 'oab-billing-portal' );
	if ( portalBtn ) {
		portalBtn.addEventListener( 'click', async () => {
			portalBtn.disabled = true;
			const resp = await api( 'billing/portal', { method: 'POST' } );
			portalBtn.disabled = false;
			if ( resp.ok && resp.data && resp.data.url ) {
				window.open( resp.data.url, '_blank', 'noopener' );
			} else {
				toast( ( resp.error && resp.error.message ) || 'Portal unavailable', 'error' );
			}
		} );
	}

	// Plan checkout.
	ROOT.querySelectorAll( '[data-plan-id]' ).forEach( ( btn ) => {
		btn.addEventListener( 'click', async () => {
			btn.disabled = true;
			const resp = await api( 'billing/checkout', {
				method: 'POST',
				body: {
					plugin_slug: btn.getAttribute( 'data-plugin-slug' ),
					plan_id: btn.getAttribute( 'data-plan-id' ),
					interval: btn.getAttribute( 'data-checkout' ) || 'month'
				}
			} );
			btn.disabled = false;
			if ( resp.ok && resp.data && resp.data.url ) {
				window.location.href = resp.data.url;
			} else {
				toast( ( resp.error && resp.error.message ) || 'Checkout unavailable', 'error' );
			}
		} );
	} );

	// Topup checkout.
	ROOT.addEventListener( 'click', async ( e ) => {
		const btn = e.target.closest( '.oab-topup-btn' );
		if ( ! btn ) return;

		btn.disabled = true;
		btn.classList.add( 'is-loading' );
		const originalText = btn.textContent;
		btn.textContent = '...';

		const resp = await api( 'billing/topup', {
			method: 'POST',
			body: {
				plugin_slug: btn.getAttribute( 'data-plugin-slug' ),
				pack_id: btn.getAttribute( 'data-pack-id' )
			}
		} );

		btn.disabled = false;
		btn.classList.remove( 'is-loading' );
		btn.textContent = originalText;

		if ( resp.ok && resp.data && resp.data.url ) {
			window.location.href = resp.data.url;
		} else {
			toast( ( resp.error && resp.error.message ) || 'Checkout unavailable', 'error' );
		}
	} );

	// Audit log loader.
	const auditTable = document.getElementById( 'oab-audit-table' );
	const auditTbody = document.getElementById( 'oab-audit-tbody' );
	const auditStatus = document.getElementById( 'oab-audit-status' );
	const auditFilter = document.getElementById( 'oab-audit-filter' );
	const auditRefresh = document.getElementById( 'oab-audit-refresh' );

	const HTML_ESCAPES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
	function escapeHtml( s ) {
		return String( s ).replace( /[&<>"']/g, ( c ) => HTML_ESCAPES[ c ] );
	}

	async function loadAudit() {
		if ( ! auditTable || ! auditTbody || ! auditStatus ) {
			return;
		}
		auditTable.style.display = 'none';
		auditStatus.style.display = '';
		auditStatus.textContent = 'Loading…';
		const resp = await api( 'audit' );
		if ( ! resp.ok ) {
			auditStatus.textContent = ( resp.error && resp.error.message ) || 'Audit log unavailable';
			return;
		}
		const events = ( resp.data && resp.data.events ) || [];
		const filter = auditFilter ? auditFilter.value : '';
		const filtered = filter ? events.filter( ( e ) => e.actor === filter ) : events;
		if ( ! filtered.length ) {
			auditStatus.textContent = events.length ? 'No events match this filter.' : 'No events yet — activity will show up here.';
			return;
		}
		auditTbody.innerHTML = filtered.map( ( e ) => {
			const ts = new Date( e.created_at * 1000 ).toLocaleString();
			const meta = e.meta && Object.keys( e.meta ).length ? JSON.stringify( e.meta ) : '';
			const tone = e.outcome === 'ok' ? 'oab-tag-info' : ( e.outcome === 'denied' ? 'oab-tag-warn' : 'oab-tag-error' );
			return [
				'<tr>',
				`<td>${ escapeHtml( ts ) }</td>`,
				`<td><span class="oab-tag">${ escapeHtml( e.actor ) }</span></td>`,
				`<td>${ escapeHtml( e.action ) }</td>`,
				`<td><span class="oab-tag ${ tone }">${ escapeHtml( e.outcome ) }</span></td>`,
				`<td><code style="font-size:11px;color:#666;">${ escapeHtml( meta ).slice( 0, 200 ) }</code></td>`,
				'</tr>',
			].join( '' );
		} ).join( '' );
		auditStatus.style.display = 'none';
		auditTable.style.display = '';
	}
	if ( auditTable ) {
		loadAudit();
		if ( auditRefresh ) auditRefresh.addEventListener( 'click', loadAudit );
		if ( auditFilter ) auditFilter.addEventListener( 'change', loadAudit );
	}

	// Onboarding dismiss.
	const dismissBtn = document.getElementById( 'oab-onboarding-dismiss' );
	if ( dismissBtn ) {
		dismissBtn.addEventListener( 'click', async () => {
			dismissBtn.disabled = true;
			await api( 'onboarding/dismiss', { method: 'POST' } );
			const card = dismissBtn.closest( '.oab-card' );
			if ( card ) card.style.display = 'none';
		} );
	}

	// Logs controls.
	const refreshBtn = document.getElementById( 'oab-logs-refresh' );
	if ( refreshBtn ) {
		refreshBtn.addEventListener( 'click', () => window.location.reload() );
	}

	window.BekyPlatform = window.BekyPlatform || cfg;
	window.BekyPlatform.refreshCredits = refreshTopbarCredits;
	window.BekyPlatform.formatApiError = formatApiError;
	window.OrthoplexPlatform = Object.assign( {}, window.BekyPlatform || {}, {
		restUrl: ( window.BekyPlatform && window.BekyPlatform.restUrl ) ? window.BekyPlatform.restUrl.replace( '/beky/v1/', '/orthoplex/v1/' ) : ''
	} );
	refreshTopbarCredits();
} )();
