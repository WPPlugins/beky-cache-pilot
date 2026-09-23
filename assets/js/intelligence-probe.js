/**
 * Beky Cache Pilot — Intelligence probe (lab + RUM).
 * Collects LayoutShift + LCP via PerformanceObserver and posts a beacon.
 */
( function ( w, d ) {
	'use strict';

	var cfg = w.bekyCachepilotIntel || null;
	if ( ! cfg || ! cfg.beaconUrl ) {
		return;
	}

	var source = cfg.source === 'lab' ? 'lab' : 'rum';
	var shifts = [];
	var lcpEntry = null;
	var metrics = { lcp: null, cls: 0, inp: null, fcp: null, ttfb: null };
	var sent = false;
	var clsValue = 0;

	function deviceClass() {
		try {
			var wdt = w.innerWidth || 0;
			if ( wdt < 768 ) {
				return 'mobile';
			}
			if ( wdt < 1024 ) {
				return 'tablet';
			}
			return 'desktop';
		} catch ( e ) {
			return 'unknown';
		}
	}

	function cssPath( el ) {
		if ( ! el || el.nodeType !== 1 ) {
			return '';
		}
		var parts = [];
		var cur = el;
		var depth = 0;
		while ( cur && cur.nodeType === 1 && depth < 6 && cur !== d.body ) {
			var part = cur.tagName.toLowerCase();
			if ( cur.id ) {
				part += '#' + cur.id;
				parts.unshift( part );
				break;
			}
			if ( cur.classList && cur.classList.length ) {
				part +=
					'.' +
					Array.prototype.slice
						.call( cur.classList, 0, 3 )
						.join( '.' );
			}
			parts.unshift( part );
			cur = cur.parentElement;
			depth += 1;
		}
		return parts.join( ' > ' );
	}

	function describeNode( node ) {
		if ( ! node || node.nodeType !== 1 ) {
			return {
				tag: '',
				id: '',
				classes: '',
				selector: '',
				mediaUrl: '',
				width: 0,
				height: 0,
				snippet: '',
			};
		}
		var mediaUrl = '';
		var tag = node.tagName ? node.tagName.toLowerCase() : '';
		if ( tag === 'img' ) {
			mediaUrl = node.currentSrc || node.src || '';
		} else if ( tag === 'video' ) {
			mediaUrl = node.poster || node.currentSrc || '';
		} else if ( tag === 'iframe' ) {
			mediaUrl = node.src || '';
		} else {
			try {
				var bg = w.getComputedStyle( node ).backgroundImage || '';
				var m = bg.match( /url\(["']?([^"')]+)["']?\)/i );
				if ( m && m[ 1 ] ) {
					mediaUrl = m[ 1 ];
				}
			} catch ( e ) {
				/* ignore */
			}
		}

		var rect = { width: 0, height: 0 };
		try {
			rect = node.getBoundingClientRect();
		} catch ( e2 ) {
			/* ignore */
		}

		return {
			tag: tag,
			id: node.id || '',
			classes: node.className
				? String( node.className ).slice( 0, 300 )
				: '',
			selector: cssPath( node ),
			mediaUrl: mediaUrl,
			width: Math.round( rect.width || node.width || 0 ),
			height: Math.round( rect.height || node.height || 0 ),
			snippet: ( node.outerHTML || '' ).slice( 0, 240 ),
		};
	}

	function classifyLcp( entry ) {
		var el = entry && entry.element ? entry.element : null;
		var info = describeNode( el );
		var type = 'image';
		var tag = info.tag;
		if ( tag === 'img' || tag === 'image' ) {
			type = 'image';
		} else if ( tag === 'video' ) {
			type = 'video';
		} else if ( /^h[1-6]$/.test( tag ) ) {
			type = 'heading';
		} else if (
			info.classes.indexOf( 'swiper' ) !== -1 ||
			info.classes.indexOf( 'slider' ) !== -1
		) {
			type = 'slider';
		} else if ( info.mediaUrl && tag !== 'img' ) {
			type = 'background';
		}
		return {
			type: type,
			tag: tag,
			id: info.id,
			classes: info.classes,
			selector: info.selector,
			url: info.mediaUrl || ( entry && entry.url ) || '',
			srcset: el && el.srcset ? String( el.srcset ) : '',
			size: entry && entry.size ? entry.size : 0,
			renderTime: entry && entry.renderTime ? entry.renderTime : 0,
			loadTime: entry && entry.loadTime ? entry.loadTime : 0,
		};
	}

	function observe() {
		if ( ! ( 'PerformanceObserver' in w ) ) {
			return;
		}

		try {
			var poCls = new PerformanceObserver( function ( list ) {
				list.getEntries().forEach( function ( entry ) {
					if ( ! entry || entry.hadRecentInput ) {
						return;
					}
					clsValue += entry.value || 0;
					metrics.cls = clsValue;
					var sources = entry.sources || [];
					var node = null;
					if ( sources.length && sources[ 0 ].node ) {
						node = sources[ 0 ].node;
					}
					shifts.push( {
						value: entry.value || 0,
						hadRecentInput: !! entry.hadRecentInput,
						node: describeNode( node ),
					} );
				} );
			} );
			poCls.observe( { type: 'layout-shift', buffered: true } );
		} catch ( e ) {
			/* Layout Instability may be unsupported */
		}

		try {
			var poLcp = new PerformanceObserver( function ( list ) {
				var entries = list.getEntries();
				if ( ! entries.length ) {
					return;
				}
				lcpEntry = entries[ entries.length - 1 ];
				metrics.lcp = lcpEntry.renderTime || lcpEntry.startTime || null;
			} );
			poLcp.observe( { type: 'largest-contentful-paint', buffered: true } );
		} catch ( e2 ) {
			/* ignore */
		}

		try {
			var poPaint = new PerformanceObserver( function ( list ) {
				list.getEntries().forEach( function ( entry ) {
					if ( entry.name === 'first-contentful-paint' ) {
						metrics.fcp = entry.startTime;
					}
				} );
			} );
			poPaint.observe( { type: 'paint', buffered: true } );
		} catch ( e3 ) {
			/* ignore */
		}

		try {
			var nav = w.performance && w.performance.getEntriesByType
				? w.performance.getEntriesByType( 'navigation' )
				: [];
			if ( nav && nav[ 0 ] && nav[ 0 ].responseStart ) {
				metrics.ttfb = nav[ 0 ].responseStart;
			}
		} catch ( e4 ) {
			/* ignore */
		}

		try {
			var poInp = new PerformanceObserver( function ( list ) {
				list.getEntries().forEach( function ( entry ) {
					if ( entry.duration != null ) {
						if ( metrics.inp == null || entry.duration > metrics.inp ) {
							metrics.inp = entry.duration;
						}
					}
				} );
			} );
			poInp.observe( { type: 'event', buffered: true, durationThreshold: 16 } );
		} catch ( e5 ) {
			/* INP observer optional */
		}
	}

	function payload() {
		return {
			url: w.location.href,
			urlPath: w.location.pathname || '/',
			source: source,
			deviceClass: deviceClass(),
			metrics: metrics,
			layoutShifts: shifts.slice( 0, 25 ),
			lcp: lcpEntry ? classifyLcp( lcpEntry ) : null,
			labNonce: cfg.labNonce || '',
		};
	}

	function send() {
		if ( sent ) {
			return;
		}
		sent = true;
		var body = JSON.stringify( payload() );
		try {
			if ( navigator.sendBeacon ) {
				var blob = new Blob( [ body ], { type: 'application/json' } );
				if ( navigator.sendBeacon( cfg.beaconUrl, blob ) ) {
					return;
				}
			}
		} catch ( e ) {
			/* fall through */
		}
		try {
			fetch( cfg.beaconUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: body,
				keepalive: true,
				credentials: 'same-origin',
			} );
		} catch ( e2 ) {
			/* ignore */
		}
	}

	observe();

	var delay = source === 'lab' ? 2500 : 4000;
	w.setTimeout( send, delay );
	d.addEventListener( 'visibilitychange', function () {
		if ( d.visibilityState === 'hidden' ) {
			send();
		}
	} );
	w.addEventListener( 'pagehide', send );
} )( window, document );
