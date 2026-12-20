/**
 * Gear Engine gear picker: Material Design 3 interactive engine.
 * Built strictly on Material Design 3 and Fysionett.no visual identity.
 * 100% parity with material3-prototype.html.
 *
 * @package GearEngine
 */
( function () {
	'use strict';

	var Scoring = window.GearEnginePickerScoring;

	var PLACEHOLDER_SVG = '<svg viewBox="0 0 140 90" width="120" height="78" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" opacity="0.7"><rect x="20" y="22" width="100" height="46" rx="8" stroke-dasharray="4 3"/><circle cx="50" cy="45" r="10"/><path d="M70 45h20M90 38v14"/></svg>';

	/* =========================================================
	   Icons (Material Symbols, stroke controlled by CSS)
	   ========================================================= */
	var ICONS = {
		back:       '<path d="M19 12H5M12 19l-7-7 7-7"/>',
		close:      '<path d="M18 6L6 18M6 6l12 12"/>',
		check:      '<path d="M5 12l5 5 9-10"/>',
		chevR:      '<path d="M9 18l6-6-6-6"/>',
		ext:        '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14L21 3"/>',
		compare:    '<path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7m0-18H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h7m0-18v18"/>',
		speedLow:   '<circle cx="12" cy="12" r="9"/><path d="M12 12L8 9"/><circle cx="12" cy="12" r="2" fill="currentColor"/>',
		speedMid:   '<circle cx="12" cy="12" r="9"/><path d="M12 12V6.5"/><circle cx="12" cy="12" r="2" fill="currentColor"/>',
		speedHigh:  '<circle cx="12" cy="12" r="9"/><path d="M12 12l4.5-3.5"/><circle cx="12" cy="12" r="2" fill="currentColor"/>',
		fold:       '<path d="M4 19h16M7 19l4-11 4 11M14 6l3 2-3 2"/><circle cx="11" cy="8" r="1.5"/>',
		fixed:      '<rect x="3" y="16" width="18" height="3" rx="1.5"/><path d="M6 16V6a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v10"/><line x1="6" y1="10" x2="18" y2="10"/>',
		incline:    '<path d="M4 19h16L20 8l-8 5-8 6z"/><path d="M12 5l3 3-3 3"/>',
		flat:       '<line x1="3" y1="17" x2="21" y2="17"/><path d="M5 14h14M8 11h8"/>',
		sliders:    '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
		medical:    '<circle cx="12" cy="12" r="9.5"/><line x1="12" y1="7.5" x2="12" y2="16.5"/><line x1="7.5" y1="12" x2="16.5" y2="12"/>',
		info:       '<circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/>',
		refresh:    '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
		minus:      '<line x1="5" y1="12" x2="19" y2="12"/>',
		tag:        '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
		screen:     '<rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/>',
		app:        '<rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/>',
		clock:      '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		edit:       '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>'
	};

	function ic( name, size ) {
		var sz = size || 24;
		var path = ICONS[ name ] || ICONS.info;
		return '<svg width="' + sz + '" height="' + sz + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + path + '</svg>';
	}

	/* Material Symbols (ligature font, self-hosted subset). Maps config icon keys to symbol names. */
	var MS_ICONS = {
		tag:       'sell',
		sliders:   'tune',
		fold:      'apartment',
		speedHigh: 'speed',
		medical:   'medical_services',
		shield:    'shield',
		zap:       'bolt',
		flame:     'local_fire_department',
		activity:  'monitor_heart',
		target:    'target',
		chevR:     'arrow_forward'
	};

	function ms( name, size ) {
		var sym = MS_ICONS[ name ] || name || 'tune';
		return '<span class="material-symbols-outlined" aria-hidden="true" style="font-size:' + ( size || 18 ) + 'px">' + sym + '</span>';
	}

	/* Filled inline SVGs for preset use-case tiles (no external icon font dependency). */
	var TILE_ICONS = {
		compact:  '<path d="M17 11V3H7v4H3v14h8v-4h2v4h8V11h-4zM7 19H5v-2h2v2zm0-4H5v-2h2v2zm0-4H5V9h2v2zm4 4H9v-2h2v2zm0-4H9V9h2v2zm0-4H9V5h2v2zm4 8h-2v-2h2v2zm0-4h-2V9h2v2zm0-4h-2V5h2v2zm4 12h-2v-2h2v2zm0-4h-2v-2h2v2z"/>',
		budget:   '<path d="M21.41 11.58l-9-9C12.05 2.22 11.55 2 11 2H4c-1.1 0-2 .9-2 2v7c0 .55.22 1.05.59 1.42l9 9c.36.36.86.58 1.41.58s1.05-.22 1.41-.59l7-7c.37-.36.59-.86.59-1.41s-.23-1.06-.59-1.42zM5.5 7C4.67 7 4 6.33 4 5.5S4.67 4 5.5 4 7 4.67 7 5.5 6.33 7 5.5 7z"/>',
		sprint:   '<path d="M11 21h-1l1-7H7.5c-.58 0-.57-.32-.38-.66.19-.34.05-.08.07-.12C8.48 10.94 10.42 7.54 13 3h1l-1 7h3.5c.49 0 .56.33.47.51l-.07.15C12.96 17.55 11 21 11 21z"/>',
		gentle:   '<path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/>',
		water:    '<path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/>',
		quiet:    '<path d="M16.5 12A4.5 4.5 0 0 0 14 7.97v2.21l2.45 2.45c.03-.2.05-.41.05-.63zm2.5 0c0 .94-.2 1.82-.54 2.64l1.51 1.51C20.63 14.91 21 13.5 21 12c0-4.28-2.99-7.86-7-8.77v2.06c2.89.86 5 3.54 5 6.71zM4.27 3L3 4.27 7.73 9H3v6h4l5 5v-6.73l4.25 4.25c-.67.52-1.42.93-2.25 1.18v2.06c1.38-.31 2.63-.95 3.69-1.81L19.73 21 21 19.73l-9-9L4.27 3zM12 4L9.91 6.09 12 8.18V4z"/>',
		shield:   '<path d="M12 2L4 5v6.09c0 5.05 3.41 9.76 8 10.91 4.59-1.15 8-5.86 8-10.91V5l-8-3zm-1 14l-3.5-3.5 1.41-1.41L11 13.17l4.59-4.59L17 10l-6 6z"/>',
		target:   '<path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 16c-3.31 0-6-2.69-6-6s2.69-6 6-6 6 2.69 6 6-2.69 6-6 6zm0-9c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/>',
		flame:    '<path d="M13.5.67s.74 2.65.74 4.8c0 2.06-1.35 3.73-3.41 3.73-2.07 0-3.63-1.67-3.63-3.73l.03-.36C5.21 7.51 4 10.62 4 14c0 4.42 3.58 8 8 8s8-3.58 8-8C20 8.61 17.41 3.8 13.5.67zM11.71 19c-1.78 0-3.22-1.4-3.22-3.14 0-1.62 1.05-2.76 2.81-3.12 1.77-.36 3.6-1.21 4.62-2.58.39 1.29.59 2.65.59 4.04 0 2.65-2.15 4.8-4.8 4.8z"/>',
		heavy:    '<path d="M20.57 14.86L22 13.43 20.57 12 17 15.57 8.43 7 12 3.43 10.57 2 9.14 3.43 7.71 2 5.57 4.14 4.14 2.71 2.71 4.14l1.43 1.43L2 7.71l1.43 1.43L2 10.57 3.43 12 7 8.43 15.57 17 12 20.57 13.43 22l1.43-1.43L16.29 22l2.14-2.14 1.43 1.43 1.43-1.43-1.43-1.43L22 16.29z"/>',
		check:    '<path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>'
	};

	function resolvePresets( config ) {
		var presets = config.presets;
		if ( Array.isArray( presets ) ) {
			return presets;
		}
		if ( presets && presets.from ) {
			var step = ( config.steps || [] ).filter( function ( s ) { return s.id === presets.from; } )[ 0 ];
			if ( step && Array.isArray( step.options ) ) {
				return step.options.map( function ( o ) {
					var answers = {};
					answers[ step.id ] = o.val;
					return { key: o.val, label: o.title, lead: o.desc, icon: o.icon || presets.icon || 'check', answers: answers };
				} );
			}
		}
		return [];
	}

	function tileMeta( pr ) {		var key = ( pr && pr.key ) || '';
		var icon = ( pr && pr.icon ) || '';
		var byKey = {
			compact:      { icon: 'compact', tone: 'blue' },
			foldable_15k: { icon: 'compact', tone: 'blue' },
			quiet:        { icon: 'quiet',   tone: 'blue' },
			budget:       { icon: 'budget',  tone: 'green' },
			sprint:       { icon: 'sprint',  tone: 'amber' },
			speed_20:     { icon: 'sprint',  tone: 'amber' },
			air:          { icon: 'sprint',  tone: 'amber' },
			rehab:        { icon: 'gentle',  tone: 'purple' },
			gentle:       { icon: 'gentle',  tone: 'purple' },
			knee_support: { icon: 'shield',  tone: 'purple' },
			water:        { icon: 'water',   tone: 'teal' },
			circulation:  { icon: 'gentle',  tone: 'teal' },
			balance:      { icon: 'target',  tone: 'blue' },
			resistance:   { icon: 'target',  tone: 'teal' },
			heavy:        { icon: 'heavy',   tone: 'navy' }
		};
		var byIcon = {
			fold:      { icon: 'compact', tone: 'blue' },
			sliders:   { icon: 'budget',  tone: 'green' },
			tag:       { icon: 'budget',  tone: 'green' },
			speedHigh: { icon: 'sprint',  tone: 'amber' },
			zap:       { icon: 'sprint',  tone: 'amber' },
			flame:     { icon: 'flame',   tone: 'amber' },
			medical:   { icon: 'gentle',  tone: 'purple' },
			activity:  { icon: 'gentle',  tone: 'teal' },
			shield:    { icon: 'shield',  tone: 'purple' },
			target:    { icon: 'target',  tone: 'blue' },
			check:     { icon: 'check',   tone: 'blue' }
		};
		var meta = byKey[ key ] || byIcon[ icon ] || { icon: 'budget', tone: 'blue' };
		var path = TILE_ICONS[ meta.icon ] || TILE_ICONS.budget;
		return {
			tone: ( pr && pr.tone ) || meta.tone,
			svg: '<svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">' + path + '</svg>'
		};
	}

	function decodeEntities( s ) {
		if ( typeof s !== 'string' || s.indexOf( '&' ) === -1 ) {
			return s;
		}
		try {
			var txt = document.createElement( 'textarea' );
			txt.innerHTML = s;
			return txt.value || s;
		} catch ( e ) {
			return s.replace( /&#(\d+);/g, function ( m, d ) { return String.fromCharCode( d ); } )
				.replace( /&ndash;/g, '–' )
				.replace( /&mdash;/g, '—' )
				.replace( /&amp;/g, '&' )
				.replace( /&quot;/g, '"' )
				.replace( /&#039;/g, "'" );
		}
	}

	function esc( v ) {
		var s = decodeEntities( String( v == null ? '' : v ) );
		return s.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /"/g, '&quot;' );
	}

	function money( n, cur ) {
		var val = Number( n ) || 0;
		if ( val <= 0 ) {
			return 'Sjekk pris';
		}
		return Math.round( val ).toLocaleString( 'nb-NO' ) + ' ' + ( cur || 'kr' );
	}

	function cleanShopName( raw ) {
		var s = decodeEntities( String( raw || '' ) ).trim();
		var m = s.match( /\(([^)]+)\)$/ );
		return m ? m[ 1 ].trim() : s;
	}

	function brandEyebrow( p ) {
		return ( p && p.brand ) ? '<div class="brand-eyebrow">' + esc( p.brand ) + '</div>' : '';
	}

	function initials( n ) {
		var clean = cleanShopName( n ).replace( /[()[\]{}_-]/g, ' ' ).trim();
		var parts = clean.split( /\s+/ ).filter( Boolean );
		if ( ! parts.length ) { return 'GE'; }
		return ( parts.length > 1 ? parts[ 0 ][ 0 ] + parts[ 1 ][ 0 ] : parts[ 0 ].slice( 0, 2 ) ).toUpperCase();
	}

	var KNOWN_MERCHANT_DOMAINS = {
		'treningspartner':  'treningspartner.no',
		'gymgrossisten':    'gymgrossisten.no',
		'sportgymbutikken': 'sportgymbutikken.no',
		'maxa':             'maxa.no',
		'bandasjeshop':     'bandasjeshop.no',
		'loepeshop':        'loepeshop.no',
		'løpeshop':         'loepeshop.no',
		'fjellsport':       'fjellsport.no',
		'sportmann':        'sportmann.no',
		'sportsmaster':     'sportsmaster.no',
		'mylna':            'mylnasport.no',
		'mylnasport':       'mylnasport.no',
		'ewheels':          'e-wheels.no',
		'xxl':              'xxl.no',
		'antonsport':       'antonsport.no',
		'tights':           'tights.no',
		'milrab':           'milrab.no',
		'farmasiet':        'farmasiet.no',
		'proteinfabrikken': 'proteinfabrikken.no',
		'xlife':            'x-life.no',
		'abilica':          'abilica.no',
		'fysiopartner':     'fysiopartner.no'
	};

	function getMerchantLogo( item ) {
		if ( item && item.shop_logo ) {
			return item.shop_logo;
		}
		var shopName = cleanShopName( ( item && item.shop ) || '' );
		var lower = shopName.toLowerCase().replace( /[^a-z0-9]/g, '' );
		var domain = null;

		if ( lower ) {
			for ( var key in KNOWN_MERCHANT_DOMAINS ) {
				if ( lower.indexOf( key ) !== -1 || key.indexOf( lower ) !== -1 ) {
					domain = KNOWN_MERCHANT_DOMAINS[ key ];
					break;
				}
			}
		}

		if ( ! domain && shopName && shopName.indexOf( '.' ) !== -1 && ! /\s/.test( shopName ) ) {
			domain = shopName.toLowerCase().trim();
		}

		if ( ! domain && item && item.url && /^https?:\/\//i.test( item.url ) ) {
			try {
				var u = new URL( item.url );
				var destUrl = u.searchParams.get( 'url' ) || u.searchParams.get( 'u' ) || '';
				var host = u.hostname;
				if ( destUrl && /^https?:\/\//i.test( destUrl ) ) {
					host = new URL( destUrl ).hostname;
				}
				host = host.replace( /^(?:(?:www|on|do|go|partner|click|track|links|link|t|s|redirect|offer|pdt|imp|secure)\.)+/i, '' );
				if ( host && host.indexOf( 'adtr.co' ) === -1 && host.indexOf( 'adtraction' ) === -1 && host.indexOf( 'tradetracker' ) === -1 && host.indexOf( 'tradedoubler' ) === -1 && host.indexOf( 'addrevenue' ) === -1 && host.indexOf( 'awin' ) === -1 && host.indexOf( 'example.com' ) === -1 ) {
					domain = host;
				}
			} catch ( e ) {}
		}

		if ( ! domain && lower.length > 0 ) {
			domain = lower + '.no';
		}

		return domain ? 'https://www.google.com/s2/favicons?domain=' + encodeURIComponent( domain ) + '&sz=128' : null;
	}

	function renderShopAvatar( item, small ) {
		var shopName = cleanShopName( item.shop || '' );
		var inits = initials( shopName );
		var logoUrl = getMerchantLogo( item );
		var style = small ? ' style="width:28px;height:28px;font-size:11px"' : '';

		if ( logoUrl ) {
			return '<span class="avatar"' + style + '>' +
				'<img src="' + esc( logoUrl ) + '" alt="' + esc( shopName ) + '" loading="lazy" referrerpolicy="no-referrer" onerror="this.style.display=\'none\';if(this.nextElementSibling){this.nextElementSibling.style.display=\'grid\';}">' +
				'<span class="avatar-inits" style="display:none;width:100%;height:100%;place-items:center">' + inits + '</span>' +
				'</span>';
		}
		return '<span class="avatar"' + style + '><span class="avatar-inits">' + inits + '</span></span>';
	}

	function safeUrl( url ) {
		var s = String( url == null ? '' : url ).trim();
		if ( ! /^https?:\/\//i.test( s ) || /["'<>`\s\\]/.test( s ) ) {
			return '#';
		}
		return esc( s );
	}

	function getSpec( item, key ) {
		if ( ! item || ! item.specs ) { return null; }
		return item.specs[ key ];
	}

	// Guessed values (item.est, e.g. from price) are used for internal scoring only, never displayed as facts.
	function isEst( item, key ) {
		return !! ( item && item.est && item.est.indexOf( key ) !== -1 );
	}

	// Spec value only when it was read from the product text.
	function getFact( item, key ) {
		return isEst( item, key ) ? null : getSpec( item, key );
	}

	function renderProductPills( config, item, isCompact ) {
		var defs = ( config && config.pills ) || [];
		var pills = [];
		var activeFields = {};

		defs.forEach( function ( p ) {
			if ( p.unless && activeFields[ p.unless ] ) {
				return;
			}
			var val = getSpec( item, p.field );
			if ( val === null || val === undefined || val === false ) {
				return;
			}
			var guessed = isEst( item, p.field );
			if ( guessed ) {
				return;
			}
			activeFields[ p.field ] = true;
			var text = p.text || String( val );
			if ( typeof val === 'number' || typeof val === 'string' ) {
				text = text.replace( '{v}', val );
			}
			pills.push( text );
		} );

		if ( ! pills.length ) {
			var sp = getFact( item, 'speed' );
			var wt = getFact( item, 'weight' );
			var fd = getFact( item, 'foldable' );
			if ( sp ) { pills.push( 'Toppfart: ' + sp + ' km/t' ); }
			if ( wt ) { pills.push( 'Maks brukervekt: ' + wt + ' kg' ); }
			if ( fd ) { pills.push( 'Sammenleggbar' ); }
		}

		if ( isCompact && pills.length > 3 ) {
			pills = pills.slice( 0, 3 );
		}

		return pills.map( function ( txt ) {
			return '<span class="spec">' + esc( txt ) + '</span>';
		} ).join( '' );
	}

	/* =========================================================
	   Picker Component
	   ========================================================= */
	function init( root ) {
		var dataNode = root.querySelector( '.gear-engine-picker__data' );
		var app = root.querySelector( '.gear-engine-picker__app' );
		if ( ! dataNode || ! app ) {
			return;
		}

		var data;
		try {
			data = JSON.parse( dataNode.textContent );
		} catch ( e ) {
			return;
		}

		var config = data.config;
		var steps = config.steps || [];
		var items = data.items || [];
		var filters = Scoring.defaults( config );

		// Dynamic presets mapping from config with fallback
		var PRESET_LIST = resolvePresets( config );
		var PRESETS = {};
		if ( PRESET_LIST.length ) {
			PRESET_LIST.forEach( function ( p ) {
				PRESETS[ p.key ] = p.filters || p.answers || {};
			} );
		} else {
			PRESETS = {
				budget:       { b: 15000, w: 80 },
				sprint:       { goal: 'interval', w: 80 },
				compact:      { space: 'foldable', b: 20000, w: 80 },
				rehab:        { cushion: 'rehab', w: 80 },
				foldable_15k: { space: 'foldable', b: 15000, w: 80 },
				speed_20:     { goal: 'interval', w: 80 }
			};
		}

		var initialStep = parseInt( root.getAttribute( 'data-initial-step' ), 10 ) || 0;

		var state = {
			step: initialStep, // 0 = intro, 1..N = quiz steps, N+1 = results
			dir: 'forward',
			sheet: null, // null | 'detail' | 'ranking'
			detailId: null,
			view: 'quiz', // 'quiz' | 'deals'
			dealSort: 'pct', // 'pct' | 'amount'
			presetApplied: false,
			editingFromResults: false,
			advanceTimer: null,
			lastSheetTrigger: null
		};

		function trackEvent( eventName, detail ) {
			var payload = Object.assign( { picker: config.id || '', event: eventName }, detail || {} );
			try {
				root.dispatchEvent( new CustomEvent( 'gear_engine_picker_event', { bubbles: true, detail: payload } ) );
			} catch ( e ) {}
			if ( Array.isArray( window.dataLayer ) ) {
				window.dataLayer.push( Object.assign( { event: 'gear_engine_picker_' + eventName }, payload ) );
			}
		}

		function detailBtnLabel( p, compact ) {
			var count = ( p && Array.isArray( p.stores ) ) ? p.stores.length : 0;
			if ( count > 1 ) {
				return compact ? ( count + ' butikker' ) : ( 'Detaljer · ' + count + ' butikker' );
			}
			return 'Detaljer';
		}

		function detailBtnAriaAttr( p ) {
			var count = ( p && Array.isArray( p.stores ) ) ? p.stores.length : 0;
			return count > 1 ? ( ' aria-label="Detaljer og sammenlign ' + count + ' butikker"' ) : '';
		}

		function affiliateDataAttrs( p ) {
			if ( ! p ) { return ''; }
			return ' data-product-id="' + esc( p.id ) + '" data-shop="' + esc( cleanShopName( p.shop ) ) + '" data-price="' + esc( Math.round( Number( p.price ) || 0 ) ) + '"';
		}

		// Helper to fetch all discounted products sorted by discount % or kr savings
		function getDeals( sortMode ) {
			var mode = sortMode || state.dealSort || 'pct';
			return items.filter( function ( p ) {
				return ( p.old && p.old > p.price ) || ( p.discount && p.discount > 0 );
			} ).sort( function ( a, b ) {
				var da = a.discount || ( ( a.old && a.old > a.price ) ? Math.round( ( ( a.old - a.price ) / a.old ) * 100 ) : 0 );
				var db = b.discount || ( ( b.old && b.old > b.price ) ? Math.round( ( ( b.old - b.price ) / b.old ) * 100 ) : 0 );
				var saveA = ( a.old && a.old > a.price ) ? ( a.old - a.price ) : 0;
				var saveB = ( b.old && b.old > b.price ) ? ( b.old - b.price ) : 0;

				if ( mode === 'amount' ) {
					if ( saveB !== saveA ) { return saveB - saveA; }
					return db - da;
				}
				if ( db !== da ) { return db - da; }
				return saveB - saveA;
			} );
		}

		function getStepIndex( id ) {
			for ( var i = 0; i < steps.length; i++ ) {
				if ( steps[ i ].id === id ) {
					return i + 1;
				}
			}
			return 1;
		}

		function getActiveStepIds() {
			if ( state.editingFromResults || state.presetApplied || state.step > steps.length ) {
				return null;
			}
			return steps.slice( 0, Math.max( 0, state.step ) ).map( function ( s ) {
				return s.id;
			} );
		}

		function getLiveCount() {
			var res = Scoring.countMatches( config, items, filters, getActiveStepIds() );
			var count = res.count || 0;
			var total = items.length || 1;
			return {
				count: count,
				isFallback: !! res.isFallback,
				allOverBudget: !! res.allOverBudget,
				pct: Math.round( ( count / total ) * 100 )
			};
		}

		function go( next, dir ) {
			state.dir = dir || ( next < state.step ? 'backward' : 'forward' );
			state.step = next;
			state.sheet = null;
			render();
			var stage = app.querySelector( '.gear-engine-picker__stage' );
			if ( stage && stage.focus ) {
				stage.focus( { preventScroll: true } );
			}
			if ( root.scrollIntoView && state.step > 0 ) {
				var rect = root.getBoundingClientRect();
				if ( rect.top < -30 ) {
					var targetTop = window.scrollY + rect.top - 24;
					window.scrollTo( { top: Math.max( 0, targetTop ), behavior: 'smooth' } );
				}
			}
		}

		function applyPreset( key ) {
			if ( state.advanceTimer ) {
				window.clearTimeout( state.advanceTimer );
				state.advanceTimer = null;
			}
			state.view = 'quiz';
			state.presetApplied = true;
			state.editingFromResults = false;
			filters = Scoring.defaults( config );
			var p = PRESETS[ key ] || PRESETS.budget;
			Object.assign( filters, p );
			trackEvent( 'preset', { preset: key } );
			// Jump straight to recommended results for this preset
			go( steps.length + 1, 'forward' );
		}

		function openDeals() {
			state.view = 'deals';
			state.editingFromResults = false;
			state.dir = 'forward';
			state.sheet = null;
			render();
			var stage = app.querySelector( '.gear-engine-picker__stage' );
			if ( stage ) { stage.focus(); }
			if ( root.scrollIntoView ) {
				root.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			}
		}

		/* =========================================================
		   HTML Generators
		   ========================================================= */

		function renderAppbar( title, mode ) {
			var rightHtml = '';
			if ( mode === 'step' ) {
				rightHtml = '<span class="appbar-step num">Steg ' + state.step + ' av ' + steps.length + '</span>' +
					'<button type="button" class="ibtn sl" data-action="reset" aria-label="Avslutt og gå til start" title="Avslutt og gå til start">' + ic( 'close', 20 ) + '</button>';
			} else if ( mode === 'results' ) {
				rightHtml = '<button type="button" class="btn text sl appbar-reset" data-action="how-we-rank" aria-label="Slik rangerer vi" title="Slik rangerer vi">' + ic( 'info', 16 ) + '<span>Slik rangerer vi</span></button>' +
					'<button type="button" class="btn text sl appbar-reset" data-action="reset" aria-label="Start på nytt" title="Start på nytt">' + ic( 'refresh', 16 ) + '<span>Start på nytt</span></button>';
			} else if ( mode === 'deals' ) {
				rightHtml = '<button type="button" class="btn filled primary sl" data-action="start" style="height:34px;padding:0 14px;font-size:13px;gap:5px;font-weight:600">' +
					'Start utstyrsvelger' + ic( 'chevR', 14 ) + '</button>';
			} else {
				rightHtml = '<button type="button" class="ibtn sl" data-action="reset" aria-label="Avslutt" title="Gå til start">' + ic( 'close', 20 ) + '</button>';
			}

			var backTitle = state.step === 1
				? 'Tilbake til start'
				: ( state.editingFromResults ? 'Tilbake til anbefalinger' : 'Tilbake' );

			return '<div class="appbar">' +
				'<button type="button" class="ibtn sl" data-action="back" aria-label="' + esc( backTitle ) + '" title="' + esc( backTitle ) + '"' + ( state.step === 0 && state.view !== 'deals' ? ' disabled' : '' ) + '>' + ic( 'back', 20 ) + '</button>' +
				'<div class="title-l">' + esc( title ) + '</div>' +
				'<div class="appbar-actions">' + rightHtml + '</div>' +
				'</div>';
		}

		function renderProgressBar() {
			var n = steps.length;
			var pct = Math.round( ( state.step / n ) * 100 );
			return '<div class="steps-track" role="progressbar" aria-valuenow="' + pct + '" aria-valuemin="0" aria-valuemax="100">' +
				'<div class="steps-fill" style="width:' + pct + '%"></div>' +
				'</div>';
		}

		function liveTextHtml( live, total ) {
			if ( live.count === 0 ) {
				return 'Ingen treff: <b id="ge-live-lbl">juster et krav eller budsjett</b>';
			}
			if ( live.isFallback ) {
				var curStep = steps[ state.step - 1 ];
				if ( curStep && curStep.id === 'b' && filters.b != null && live.allOverBudget ) {
					var isSupportPicker = config.id === 'knestotte' || config.id === 'ankelstotte';
					var budgetPrefix = isSupportPicker ? 'Ingen trygge alternativer under ' : 'Ingen modeller under ';
					return budgetPrefix + esc( money( filters.b ) ) + ' – <b id="ge-live-lbl">viser rimeligste</b>';
				}
				return 'Ingen eksakt match – <b id="ge-live-lbl">viser nærmeste alternativ</b>';
			}
			return 'Finner modeller: <b id="ge-live-lbl">' + ( live.count === 1 ? '1 modell matcher valgene dine' : live.count + ' av ' + total + ' matcher valgene dine' ) + '</b>';
		}

		function renderLiveCard() {
			var live = getLiveCount();
			var total = items.length;
			var cls = 'live' + ( live.count === 0 ? ' live--empty' : ( live.isFallback ? ' live--fallback' : '' ) );
			return '<div class="' + cls + '" id="ge-live-card">' +
				'<span class="dotp"></span>' +
				'<span class="body-s" id="ge-live-text" style="color:var(--md-sys-color-on-surface,#0C2340);flex:1">' + liveTextHtml( live, total ) + '</span>' +
				'<div class="lp"><i id="ge-live-bar" style="width:' + live.pct + '%"></i></div>' +
				'</div>';
		}

		function updateLiveElements() {
			var live = getLiveCount();
			var total = items.length;
			var card = root.querySelector( '#ge-live-card' );
			var txt = root.querySelector( '#ge-live-text' );
			var bar = root.querySelector( '#ge-live-bar' );
			if ( card ) {
				card.classList.toggle( 'live--empty', live.count === 0 );
				card.classList.toggle( 'live--fallback', live.count > 0 && live.isFallback );
			}
			if ( txt ) {
				txt.innerHTML = liveTextHtml( live, total );
			}
			if ( bar ) { bar.style.width = live.pct + '%'; }
		}

		/* --- Intro View --- */
		function renderIntro() {
			var intro = config.intro || {};
			var allDeals = getDeals( 'pct' );
			var deals = allDeals.slice( 0, 2 );

			/* Top section mirrors the hub header: badge → H1 → ingress → actions → quick chips. */
			var introTitle = String( intro.title || ( 'Finn riktig ' + ( config.label || 'utstyr' ).toLowerCase() ) ).replace( /\.\s*$/, '' );

			var h = '<header class="intro-head">' +
				'<div class="intro-badge"><span class="intro-dot"></span>Utstyrsvelger · 1 minutt</div>' +
				'<h1 class="intro-title">' + esc( introTitle ) + '</h1>' +
				'<p class="intro-ingress">' + esc( intro.desc || 'Svar på noen enkle spørsmål om behov og budsjett. Vår algoritme finner de beste modellene for deg.' ) + '</p>' +
				'<div class="intro-actions">' +
					'<button type="button" class="btn filled primary sl intro-cta" data-action="start">' +
					esc( intro.start || 'Start utstyrsvelger' ) + ms( 'chevR', 18 ) + '</button>' +
					( allDeals.length
						? '<button type="button" class="btn outlined sl intro-deals-btn" data-action="deals">' +
							ic( 'tag', 17 ) + '<span>Dagens tilbud</span></button>'
						: ''
					) +
				'</div>' +
			'</header>';

			var introPresets = resolvePresets( config );
			if ( introPresets.length ) {
				h += '<div class="sec-head"><div><h3 class="title-l">Velg etter bruksområde</h3>' +
					'<p class="sec-sub">Hopp rett til anbefalinger som passer ditt behov.</p></div></div>' +
					'<div class="tiles">';
				introPresets.forEach( function ( pr ) {
					var meta = tileMeta( pr );
					var presetFilters = Object.assign( {}, Scoring.defaults( config ), pr.filters || pr.answers || {} );
					var matched = items.length ? Scoring.countMatches( config, items, presetFilters ) : null;
					var count = matched ? matched.count : items.length;
					var isEmpty = items.length > 0 && count === 0;
					var desc = pr.desc || pr.lead || '';
					h += '<button type="button" class="tile" data-action="quick" data-preset="' + esc( pr.key ) + '" data-tone="' + esc( meta.tone ) + '"' + ( isEmpty ? ' disabled' : '' ) + '>' +
						'<span class="ti">' + meta.svg + '</span>' +
						'<span class="tile-body">' +
							'<span class="tile-head"><b>' + esc( pr.label ) + '</b>' + ( isEmpty ? '<span class="tile-empty">Ingen treff</span>' : '' ) + '</span>' +
							'<small>' + esc( desc ) + '</small>' +
						'</span>' +
						'<span class="tile-arrow">' + ic( 'chevR', 18 ) + '</span>' +
					'</button>';
				} );
				h += '</div>';
			}

			if ( deals.length ) {
				h += '<div class="sec-head" style="margin-top:34px"><h3 class="title-l">Mest populære tilbud</h3><button type="button" class="btn text sl" data-action="deals">Se alle →</button></div>';
				h += '<div class="deal-grid">';
				deals.forEach( function ( d ) {
					var disc = d.old > d.price ? Math.round( ( ( d.old - d.price ) / d.old ) * 100 ) : ( d.discount || 0 );
					var save = ( d.old && d.old > d.price ) ? ( d.old - d.price ) : 0;

					h += '<a class="fp-deal-card" href="' + safeUrl( d.url ) + '" target="_blank" rel="noopener nofollow sponsored"' + affiliateDataAttrs( d ) + '>' +
						'<div class="fp-deal-card__media">' +
							( disc ? '<span class="fp-deal-card__badge">-' + disc + ' %</span>' : '' ) +
							( d.img ? '<img src="' + esc( d.img ) + '" alt="' + esc( d.name ) + '" loading="lazy">' : PLACEHOLDER_SVG ) +
						'</div>' +
						'<div class="fp-deal-card__title">' + esc( d.name ) + '</div>' +
						'<div class="fp-deal-card__price-row">' +
							'<span class="fp-deal-card__price num">' + money( d.price, d.cur ) + '</span>' +
							( d.old > d.price ? '<span class="fp-deal-card__old-price num">' + money( d.old, d.cur ) + '</span>' : '' ) +
						'</div>' +
						'<div class="fp-deal-card__meta-row">' +
							( save > 0 ? '<span class="fp-deal-card__save num">Spar ' + money( save, d.cur ) + '</span>' : '<span></span>' ) +
							'<span class="fp-deal-card__merchant">' + esc( cleanShopName( d.shop ) ) + ' ' + ic( 'ext', 13 ) + '</span>' +
						'</div>' +
					'</a>';
				} );
				h += '</div>';
			}

			return h;
		}

		function isOptionDisabled( o ) {
			return !! ( o && o.disable_if && Scoring.evaluate( o.disable_if.when, {}, filters ) === true );
		}

		function sanitizeDisabledFilters() {
			var firstInvalid = 0;
			steps.forEach( function ( st, idx ) {
				if ( st.type !== 'choice' ) { return; }
				var cur = filters[ st.id ];
				if ( cur === undefined || cur === null ) { return; }
				var matched = ( st.options || [] ).filter( function ( o ) { return o.val === cur; } )[ 0 ];
				if ( matched && isOptionDisabled( matched ) ) {
					delete filters[ st.id ];
					if ( ! firstInvalid ) {
						firstInvalid = idx + 1;
					}
				}
			} );
			return firstInvalid;
		}

		/* --- Step / Quiz View --- */
		function renderStep() {
			sanitizeDisabledFilters();
			var s = steps[ state.step - 1 ];
			var n = steps.length;
			var isLast = state.step === n;
			var hasAnswer = filters[ s.id ] !== undefined && filters[ s.id ] !== null;
			var guideTitle = config.label || 'Utstyrsvelger';
			var backLabel = state.editingFromResults
				? 'Tilbake til anbefalinger'
				: ( state.step === 1 ? 'Tilbake til start' : 'Forrige spørsmål' );

			var stepSub = s.subtitle || '';
			if ( Array.isArray( s.hints ) ) {
				for ( var hi = 0; hi < s.hints.length; hi++ ) {
					if ( s.hints[ hi ] && s.hints[ hi ].text && Scoring.evaluate( s.hints[ hi ].when, {}, filters ) === true ) {
						stepSub = s.hints[ hi ].text;
						break;
					}
				}
			}

			var h = renderAppbar( guideTitle, 'step' ) +
				renderProgressBar();

			h += '<h2 class="headline-s quiz-question-title">' + esc( s.title ) + '</h2>';

			if ( s.type === 'choice' ) {
				if ( stepSub ) {
					h += '<p class="body-m muted quiz-question-sub">' + esc( stepSub ) + '</p>';
				}
				h += '<div class="opts" role="group" aria-label="' + esc( s.title ) + '">';
				( s.options || [] ).forEach( function ( o ) {
					var isDisabled = isOptionDisabled( o );
					var on = ! isDisabled && filters[ s.id ] === o.val;
					var badgeText = isDisabled
						? ( o.disable_if.text || 'Ikke tilgjengelig' )
						: ( ( o.warn_if && o.warn_if.text && Scoring.evaluate( o.warn_if.when, {}, filters ) === true ) ? o.warn_if.text : '' );
					var titleHtml = badgeText
						? '<span class="opt-title-row"><b>' + esc( o.title ) + '</b><span class="opt-warn">' + esc( badgeText ) + '</span></span>'
						: '<b>' + esc( o.title ) + '</b>';

					h += '<button type="button" class="opt sl' + ( on ? ' is-active' : '' ) + ( isDisabled ? ' is-disabled' : '' ) + '" data-action="choice" data-id="' + s.id + '" data-val="' + esc( o.val ) + '" aria-pressed="' + on + '"' + ( isDisabled ? ' disabled' : '' ) + '>' +
						'<span class="ot">' + titleHtml + ( o.desc ? '<small>' + esc( o.desc ) + '</small>' : '' ) + '</span>' +
						'<span class="ctl">' + ( on ? ic( 'check', 14 ) : '' ) + '</span>' +
						'</button>';
				} );
				h += '</div>' + renderLiveCard();

				// Single-choice steps auto-advance on click, so keep bottom nav lightweight & uncluttered
				h += '<div class="dock dock--auto">' +
					'<button type="button" class="btn text btn-back sl" data-action="back">' + ic( 'back', 18 ) + '<span>' + esc( backLabel ) + '</span></button>' +
					'<button type="button" class="btn text btn-next-inline sl" data-action="next"' + ( hasAnswer ? '' : ' hidden disabled' ) + '><span>' + ( state.editingFromResults || isLast ? 'Se anbefalinger' : 'Neste' ) + '</span>' + ic( 'chevR', 18 ) + '</button>' +
					'</div>';
			} else {
				var val = filters[ s.id ] != null ? filters[ s.id ] : ( s.default || s.min );
				var pct = Math.max( 0, Math.min( 100, ( ( val - s.min ) / ( s.max - s.min ) ) * 100 ) );
				var formatted = s.format ? Number( val ).toLocaleString( 'nb-NO' ) : val;

				h += ( stepSub ? '<p class="body-m muted quiz-question-sub">' + esc( stepSub ) + '</p>' : '' ) +
					'<div class="card outlined slider-card">' +
						'<div class="big-val">' +
							'<div class="overline muted" style="margin-bottom:4px">' + ( s.id === 'b' ? 'Valgt maksgrense' : 'Valgt vekt' ) + '</div>' +
							'<div class="display-m num"><span id="ge-slider-display">' + formatted + '</span><small>' + esc( s.unit ) + '</small></div>' +
						'</div>' +
						'<input class="slider" type="range" min="' + s.min + '" max="' + s.max + '" step="' + s.step + '" value="' + val + '" data-action="slider" data-id="' + s.id + '" style="--p:' + pct + '%" aria-label="' + esc( s.title ) + '">' +
						'<div class="ticks"><span>' + ( s.format ? Number( s.min ).toLocaleString( 'nb-NO' ) : s.min ) + ' ' + esc( s.unit ) + '</span><span>' + ( s.format ? Number( s.max ).toLocaleString( 'nb-NO' ) : s.max ) + '+ ' + esc( s.unit ) + '</span></div>' +
					'</div>';

				if ( s.id === 'b' ) {
					var bPresets = Array.isArray( s.presets ) ? s.presets : ( function () {
						var minB = s.min || 0;
						var maxB = s.max || 30000;
						var unit = maxB >= 50000 ? 5000 : ( maxB >= 15000 ? 1000 : ( maxB >= 4000 ? 500 : 100 ) );
						var seen = {};
						return [ 0.15, 0.35, 0.60, 0.85 ].map( function ( frac ) {
							var raw = minB + ( maxB - minB ) * frac;
							var snapped = Math.round( raw / unit ) * unit;
							return Math.max( minB, Math.min( maxB, snapped ) );
						} ).filter( function ( v ) {
							if ( seen[ v ] ) { return false; }
							seen[ v ] = true;
							return true;
						} );
					}() );
					if ( bPresets.length ) {
						h += '<div class="chips-row" style="margin-top:14px;justify-content:center">' +
							bPresets.map( function ( x ) {
								var lbl = x >= 10000 ? ( '≈ ' + ( x / 1000 ) + 'k kr' ) : ( Number( x ).toLocaleString( 'nb-NO' ) + ' kr' );
								return '<button type="button" class="chip sl' + ( val === x ? ' sel' : '' ) + '" data-action="bpreset" data-val="' + x + '">' + esc( lbl ) + '</button>';
							} ).join( '' ) +
							'</div>';
					}
				}

				h += renderLiveCard();

				h += '<div class="dock">' +
					'<button type="button" class="btn outlined btn-back sl" data-action="back">' + ic( 'back', 18 ) + '<span>' + ( state.editingFromResults ? 'Avbryt' : 'Forrige' ) + '</span></button>' +
					'<button type="button" class="btn filled primary sl" data-action="next"' + ( hasAnswer ? '' : ' disabled' ) + '>' + ( state.editingFromResults || isLast ? 'Se dine anbefalinger' : 'Neste steg' ) + ' ' + ic( 'chevR', 18 ) + '</button>' +
					'</div>';
			}

			return h;
		}

		/* --- Why points helper --- */
		function generateWhyPoints( item, a ) {
			if ( Scoring && typeof Scoring.whyPoints === 'function' ) {
				return Scoring.whyPoints( config, item, a || {} );
			}
			return [];
		}

		/* --- Results View --- */
		function renderResults() {
			var ranked = Scoring.rank( config, items, filters );
			var results = ranked.items || [];
			var best = results[ 0 ] || null;
			var others = results.slice( 1 );

			trackEvent( 'results', {
				isFallback: !! ranked.isFallback,
				totalMatched: ranked.totalMatched != null ? ranked.totalMatched : results.length,
				shown: results.length
			} );

			var h = renderAppbar( config.label || 'Utstyrsvelger', 'results' ) +
				'<div class="results-head">' +
					'<div class="results-head__title">' +
						'<h2 class="headline-s" style="margin:0">Dine anbefalinger</h2>' +
						'<span class="pill tert num">' + results.length + ' treff</span>' +
					'</div>' +
				'</div>';

			// Active filter criteria chips (clean icon-free pills with subtle edit icon)
			h += '<div class="criteria-bar">' +
				'<div class="chips-row">';

			steps.forEach( function ( s, idx ) {
				var val = filters[ s.id ];
				if ( val === undefined || val === null || val === 'any' || val === '' ) {
					return;
				}
				var stepNum = idx + 1;
				var chipLabel = '';

				if ( s.type === 'choice' ) {
					var opt = null;
					( s.options || [] ).forEach( function ( o ) {
						if ( o.val === val ) { opt = o; }
					} );
					if ( ! opt ) { return; }
					chipLabel = opt.title;

					h += '<button type="button" class="chip sl sel criteria-chip" data-action="jump" data-step="' + stepNum + '" title="Trykk for å endre: ' + esc( s.title ) + '">' +
						'<span>' + esc( chipLabel ) + '</span><span class="chip-edit">' + ic( 'edit', 12 ) + '</span></button>';
				} else if ( s.type === 'slider' ) {
					if ( s.id === 'b' ) {
						if ( state.presetApplied && val >= ( s.max || 80000 ) ) {
							return;
						}
						chipLabel = 'Maks ' + money( val );
					} else if ( s.id === 'w' ) {
						chipLabel = state.presetApplied ? ( 'Standardvekt (' + val + ' kg)' ) : ( val + ' kg' );
					} else {
						chipLabel = val + ( s.unit ? ' ' + s.unit : '' );
					}

					var sTitle = ( state.presetApplied && s.id === 'w' ) ? 'Trykk for å oppgi din faktiske vekt' : ( 'Trykk for å endre: ' + s.title );
					h += '<button type="button" class="chip sl sel criteria-chip" data-action="jump" data-step="' + stepNum + '" title="' + esc( sTitle ) + '">' +
						'<span>' + esc( chipLabel ) + '</span><span class="chip-edit">' + ic( 'edit', 12 ) + '</span></button>';
				}
			} );
			h += '</div></div>';

			var hasWeightStep = steps.some( function ( s ) { return s.id === 'w'; } );
			if ( state.presetApplied && hasWeightStep ) {
				h += '<div class="results-notice results-notice--info">' +
					'<span class="results-notice__icon">' + ic( 'info', 18 ) + '</span>' +
					'<span class="body-s">' +
						'<b>Beregnet med standardvekt (' + ( filters.w || 80 ) + ' kg):</b> Veier du mer? <button type="button" class="btn text sl" data-action="jump" data-step="' + getStepIndex( 'w' ) + '" style="padding:0;text-decoration:underline;height:auto;font-size:13px;display:inline;font-weight:600;color:var(--md-sys-color-primary,#0C2340)">Juster vekten din her</button> for optimal sikkerhetsmargin.' +
					'</span>' +
				'</div>';
			}

			if ( ranked.isFallback && results.length ) {
				var fallbackMsg = ( config.notes && config.notes.fallback_notice )
					|| 'Ingen modell oppfylte absolutt alle enkeltkrav samtidig, så vi viser det nærmeste alternativet som dekker vekt og budsjett.';
				h += '<div class="results-notice results-notice--warn">' +
					'<span class="results-notice__icon">' + ic( 'info', 18 ) + '</span>' +
					'<span class="body-s"><b>Utvidet søk:</b> ' + esc( fallbackMsg ) + '</span>' +
				'</div>';
			}

			if ( ! best ) {
				return h + '<div class="card filled xl" style="margin-top:20px;text-align:center"><h3 class="title-l">Ingen modeller matcher</h3><p class="body-m muted" style="margin:8px 0 16px">Prøv å øke budsjettet eller justere kravene.</p><button type="button" class="btn filled sl" data-action="reset">Start på nytt</button></div>';
			}

			// Best Match featured card
			var dDisc = best.discount || ( ( best.old && best.old > best.price ) ? Math.round( ( ( best.old - best.price ) / best.old ) * 100 ) : 0 );
			var bestSave = ( best.old && best.old > best.price ) ? ( best.old - best.price ) : 0;
			var whyList = generateWhyPoints( best, filters );

			h += '<article class="card elevated xl result-card-featured">' +
				'<div class="head-row">' +
					'<div class="shop">' + renderShopAvatar( best ) + '<div><b>' + esc( cleanShopName( best.shop ) ) + '</b></div></div>' +
					( ranked.isFallback
						? '<span class="pill deal">Nærmeste alternativ</span>'
						: '<span class="pill tert num">' + best.matchPercentage + '% Match</span>' ) +
				'</div>' +
				'<div class="best-grid">' +
					'<div class="art">' +
						'<span class="pill best badge-top-left">Beste match</span>' +
						( dDisc ? '<span class="pill disc">-' + dDisc + ' %</span>' : '' ) +
						( best.img ? '<img src="' + esc( best.img ) + '" alt="' + esc( best.name ) + '" loading="lazy">' : PLACEHOLDER_SVG ) +
					'</div>' +
					'<div class="best-body">' + brandEyebrow( best ) + '<h3 class="title-l" style="line-height:1.35;margin:0">' + esc( best.name ) + '</h3>' +
						( best.note ? '<p class="best-reason">' + esc( best.note ) + '</p>' : '' ) +
						'<ul class="why">' +
							whyList.map( function ( x ) {
								return '<li class="' + ( x.neutral ? 'neutral' : '' ) + '">' + ic( x.neutral ? 'minus' : 'check', 18 ) + '<span>' + esc( x.t ) + '</span></li>';
							} ).join( '' ) +
						'</ul>' +
					'</div>' +
				'</div>' +
				'<div class="pricebar row">' +
					'<div class="price">' +
						'<b class="num">' + money( best.price, best.cur ) + '</b>' +
						( best.old > best.price ? '<s class="num">' + money( best.old, best.cur ) + '</s>' : '' ) +
						( bestSave > 0 ? '<span class="pill tert num">Spar ' + money( bestSave, best.cur ) + '</span>' : '' ) +
					'</div>' +
					'<div class="actions">' +
						'<button type="button" class="btn outlined sl" data-action="detail" data-id="' + esc( best.id ) + '">' + ic( 'info', 18 ) + esc( detailBtnLabel( best ) ) + '</button>' +
						'<a class="btn filled sl" href="' + safeUrl( best.url ) + '" target="_blank" rel="noopener nofollow sponsored"' + affiliateDataAttrs( best ) + '>Til butikk' + ic( 'ext', 16 ) + '</a>' +
					'</div>' +
				'</div>' +
				'</article>';

			// Alternatives Grid
			if ( others.length ) {
				var altHeading = ranked.isFallback ? 'Flere relevante alternativer' : 'Gode alternativer innen budsjett';
				h += '<h3 class="title-l" style="margin:28px 0 14px">' + altHeading + '</h3><div class="alt-grid">';
				others.forEach( function ( o ) {
					var oDisc = o.discount || ( ( o.old && o.old > o.price ) ? Math.round( ( ( o.old - o.price ) / o.old ) * 100 ) : 0 );
					var oSave = ( o.old && o.old > o.price ) ? ( o.old - o.price ) : 0;

					h += '<div class="card elevated alt"><div>' +
						'<div class="head-row">' +
							'<div class="shop">' + renderShopAvatar( o, true ) + '<div><b>' + esc( cleanShopName( o.shop ) ) + '</b></div></div>' +
							( ranked.isFallback
								? '<span class="pill deal">Nærmeste alternativ</span>'
								: '<span class="pill tert num">' + o.matchPercentage + '% Match</span>' ) +
						'</div>' +
						'<div class="art" style="height:155px">' +
							( o.isBestOffer ? '<span class="pill deal badge-top-left">Beste tilbud</span>' : '' ) +
							( oDisc ? '<span class="pill disc">-' + oDisc + ' %</span>' : '' ) +
							( o.img ? '<img src="' + esc( o.img ) + '" alt="' + esc( o.name ) + '" loading="lazy">' : PLACEHOLDER_SVG ) +
						'</div>' +
						brandEyebrow( o ) + '<h4>' + esc( o.name ) + '</h4>' +
						( o.note ? '<p class="alt-reason">' + esc( o.note ) + '</p>' : '' ) +
						'<div class="specs">' + renderProductPills( config, o, true ) + '</div></div>' +
						'<div class="pricebar">' +
							'<div class="price">' +
								'<b class="num" style="font-size:21px;line-height:26px">' + money( o.price, o.cur ) + '</b>' +
								( o.old > o.price ? '<s class="num">' + money( o.old, o.cur ) + '</s>' : '' ) +
								( oSave > 0 ? '<span class="pill tert num" style="margin-left:auto">Spar ' + money( oSave, o.cur ) + '</span>' : '' ) +
							'</div>' +
							'<div class="actions"><button type="button" class="btn outlined sl" data-action="detail" data-id="' + esc( o.id ) + '"' + detailBtnAriaAttr( o ) + '>' + ic( 'info', 18 ) + esc( detailBtnLabel( o, true ) ) + '</button><a class="btn filled sl" href="' + safeUrl( o.url ) + '" target="_blank" rel="noopener nofollow sponsored"' + affiliateDataAttrs( o ) + '>Butikk' + ic( 'ext', 16 ) + '</a></div>' +
						'</div></div>';
				} );
				h += '</div>';
			} else if ( ! ranked.isFallback ) {
				var budgetStep = steps.filter( function ( s ) { return s.id === 'b'; } )[ 0 ];
				var budgetCap = filters.b || ( budgetStep && budgetStep.max ) || 35000;
				h += '<div class="results-notice results-notice--subtle">' +
					'<span>Kun 1 modell oppfyller alle valgene dine innenfor ' + money( budgetCap ) + '.</span>' +
					'<button type="button" class="btn text sl" style="height:30px;font-size:13px;padding:0 10px;font-weight:600" data-action="jump" data-step="' + getStepIndex( 'b' ) + '">Juster budsjett →</button>' +
				'</div>';
			}

			// Compact disclosure line
			h += '<p class="results-disclosure">Prisene oppdateres automatisk fra forhandlerne. Lenkene er annonselenker uten ekstra kostnad for deg.</p>';

			return h;
		}

		/* --- Deals View (Dagens tilbud) --- */
		function renderDeals() {
			var deals = getDeals();
			var best = deals[ 0 ] || null;
			var others = deals.slice( 1 );

			var h = renderAppbar( 'Dagens tilbud', 'deals' ) +
				'<div class="results-head">' +
					'<div class="results-head__title">' +
						'<h2 class="headline-s" style="margin:0">Dagens beste tilbud</h2>' +
						'<span class="pill warn num" style="font-weight:700">' + deals.length + ' tilbud</span>' +
					'</div>' +
				'</div>';

			// Interactive sort toggles
			var isAmountSort = state.dealSort === 'amount';
			h += '<div class="criteria-bar">' +
				'<div class="chips-row" role="group" aria-label="Sortering av tilbud">' +
					'<button type="button" class="chip sl' + ( ! isAmountSort ? ' sel' : '' ) + '" data-action="deal-sort" data-sort="pct" aria-pressed="' + ( ! isAmountSort ) + '" title="Sorter etter prosentvis prisavslag">' +
						'% Størst rabatt' +
					'</button>' +
					'<button type="button" class="chip sl' + ( isAmountSort ? ' sel' : '' ) + '" data-action="deal-sort" data-sort="amount" aria-pressed="' + isAmountSort + '" title="Sorter etter kroner spart">' +
						'kr Størst kroneavslag' +
					'</button>' +
				'</div></div>';

			if ( ! best ) {
				return h + '<div class="card filled xl" style="margin-top:20px;text-align:center"><h3 class="title-l">Ingen aktive tilbud akkurat nå</h3><p class="body-m muted" style="margin:8px 0 16px">Bruk utstyrsvelgeren for å finne de beste modellene til ordinær pris.</p><button type="button" class="btn filled sl" data-action="start">Start utstyrsvelger</button></div>';
			}

			// Featured top deal card
			var bestDisc = best.discount || ( ( best.old && best.old > best.price ) ? Math.round( ( ( best.old - best.price ) / best.old ) * 100 ) : 0 );
			var bestSave = ( best.old && best.old > best.price ) ? ( best.old - best.price ) : 0;
			var topWhyPoints = generateWhyPoints( best, {} );

			var topBadgeLabel = isAmountSort
				? ( 'Størst kroneavslag' + ( bestSave ? ' (-' + money( bestSave, best.cur ) + ')' : '' ) )
				: ( 'Størst rabatt (-' + bestDisc + ' %)' );

			var topWhyPoint = isAmountSort
				? ( 'Største besparelse i kroner og øre i dag (Spar ' + money( bestSave, best.cur ) + ')' )
				: ( 'Største prosentvise priskutt i dag (-' + bestDisc + ' %)' );

			h += '<article class="card elevated xl result-card-featured">' +
				'<div class="head-row">' +
					'<div class="shop">' + renderShopAvatar( best ) + '<div><b>' + esc( cleanShopName( best.shop ) ) + '</b></div></div>' +
					'<span class="pill warn num" style="font-weight:700">' + esc( topBadgeLabel ) + '</span>' +
				'</div>' +
				'<div class="best-grid">' +
					'<div class="art">' +
						'<span class="pill deal badge-top-left">Beste tilbud</span>' +
						( bestDisc ? '<span class="pill disc">-' + bestDisc + ' %</span>' : '' ) +
						( best.img ? '<img src="' + esc( best.img ) + '" alt="' + esc( best.name ) + '" loading="lazy">' : PLACEHOLDER_SVG ) +
					'</div>' +
					'<div class="best-body">' + brandEyebrow( best ) + '<h3 class="title-l" style="line-height:1.35;margin:0">' + esc( best.name ) + '</h3>' +
						'<ul class="why">' +
							( bestSave ? '<li>' + ic( 'check', 18 ) + '<span>' + esc( topWhyPoint ) + '</span></li>' : '' ) +
							topWhyPoints.map( function ( x ) {
								return '<li class="' + ( x.neutral ? 'neutral' : '' ) + '">' + ic( x.neutral ? 'minus' : 'check', 18 ) + '<span>' + esc( x.t ) + '</span></li>';
							} ).join( '' ) +
						'</ul>' +
					'</div>' +
				'</div>' +
				'<div class="pricebar row">' +
					'<div class="price">' +
						'<b class="num">' + money( best.price, best.cur ) + '</b>' +
						( best.old > best.price ? '<s class="num">' + money( best.old, best.cur ) + '</s>' : '' ) +
						( bestSave ? '<span class="pill tert num">Spar ' + money( bestSave, best.cur ) + '</span>' : '' ) +
					'</div>' +
					'<div class="actions">' +
						'<button type="button" class="btn outlined sl" data-action="detail" data-id="' + esc( best.id ) + '">' + ic( 'info', 18 ) + esc( detailBtnLabel( best ) ) + '</button>' +
						'<a class="btn filled sl" href="' + safeUrl( best.url ) + '" target="_blank" rel="noopener nofollow sponsored"' + affiliateDataAttrs( best ) + '>Til butikk' + ic( 'ext', 16 ) + '</a>' +
					'</div>' +
				'</div>' +
				'</article>';

			// Other deals grid
			if ( others.length ) {
				h += '<h3 class="title-l" style="margin:28px 0 14px">Flere gode tilbud</h3><div class="alt-grid">';
				others.forEach( function ( o ) {
					var oDisc = o.discount || ( ( o.old && o.old > o.price ) ? Math.round( ( ( o.old - o.price ) / o.old ) * 100 ) : 0 );
					var oSave = ( o.old && o.old > o.price ) ? ( o.old - o.price ) : 0;

					h += '<div class="card elevated alt"><div>' +
						'<div class="head-row">' +
							'<div class="shop">' + renderShopAvatar( o, true ) + '<div><b>' + esc( cleanShopName( o.shop ) ) + '</b></div></div>' +
							( oSave ? '<span class="pill tert num">Spar ' + money( oSave, o.cur ) + '</span>' : '' ) +
						'</div>' +
						'<div class="art" style="height:155px">' +
							( oDisc ? '<span class="pill disc">-' + oDisc + ' %</span>' : '' ) +
							( o.img ? '<img src="' + esc( o.img ) + '" alt="' + esc( o.name ) + '" loading="lazy">' : PLACEHOLDER_SVG ) +
						'</div>' +
						brandEyebrow( o ) + '<h4>' + esc( o.name ) + '</h4>' +
						( o.note ? '<p class="alt-reason">' + esc( o.note ) + '</p>' : '' ) +
						'<div class="specs">' + renderProductPills( config, o, true ) + '</div></div>' +
						'<div class="pricebar"><div class="price"><b class="num" style="font-size:21px;line-height:26px">' + money( o.price, o.cur ) + '</b>' + ( o.old > o.price ? '<s class="num">' + money( o.old, o.cur ) + '</s>' : '' ) + '</div>' +
						'<div class="actions"><button type="button" class="btn outlined sl" data-action="detail" data-id="' + esc( o.id ) + '"' + detailBtnAriaAttr( o ) + '>' + ic( 'info', 18 ) + esc( detailBtnLabel( o, true ) ) + '</button><a class="btn filled sl" href="' + safeUrl( o.url ) + '" target="_blank" rel="noopener nofollow sponsored"' + affiliateDataAttrs( o ) + '>Butikk' + ic( 'ext', 16 ) + '</a></div></div></div>';
				} );
				h += '</div>';
			}

			// Compact disclosure line
			h += '<p class="results-disclosure">Prisene oppdateres automatisk fra forhandlerne. Lenkene er annonselenker uten ekstra kostnad for deg.</p>';

			return h;
		}

		function canonicalSpecKey( label ) {
			var norm = String( label || '' ).toLowerCase().replace( /\s+/g, ' ' ).trim();
			var aliases = {
				'maks brukervekt': 'weight',
				'brukervekt': 'weight',
				'maks vekt': 'weight',
				'toppfart': 'speed',
				'hastighet': 'speed',
				'topphastighet': 'speed',
				'stigning': 'incline',
				'maks stigning': 'incline',
				'justerbar stigning': 'incline',
				'motorisert stigning': 'motor_incline',
				'svinghjul': 'flywheel',
				'sammenleggbar': 'foldable',
				'plassbesparende': 'foldable',
				'veggmontert / foldbar': 'foldable',
				'app / bt': 'app',
				'app / bluetooth': 'app',
				'app-støtte': 'app',
				'touchskjerm': 'screen',
				'skjerm': 'screen',
				'med lcd-display': 'screen',
				'steglengde': 'stride',
				'magnetisk motstand': 'magnetic',
				'myk magnetmotstand': 'magnetic',
				'stillegående': 'quiet',
				'stillegående drift': 'quiet',
				'maks belastning': 'max_load',
				'vannmotstand': 'water',
				'luftmotstand': 'air',
				'støtdemping': 'cushion',
				'rehabilitering': 'rehab'
			};
			return Object.prototype.hasOwnProperty.call( aliases, norm ) ? aliases[ norm ] : norm;
		}

		function buildDetailSpecs( prod ) {
			var rows = [];
			var seenCanonical = {};
			var resistTypes = [];
			var resistMap = {
				air: 'Luftmotstand',
				water: 'Vannmotstand',
				magnetic: 'Magnetisk motstand'
			};
			var keepFalseCanonical = { foldable: true };
			if ( ! prod ) { return rows; }

			// 1. Primary source: prod.specs (manual meta -> curated *_enriched.json -> verified regex).
			( ( config && config.pills ) || [] ).forEach( function ( pDef ) {
				var val = getSpec( prod, pDef.field );
				if ( val === null || val === undefined || val === '' ) { return; }
				var guessed = isEst( prod, pDef.field );
				if ( guessed ) { return; }
				if ( Object.prototype.hasOwnProperty.call( resistMap, pDef.field ) ) {
					if ( val === true ) {
						resistTypes.push( resistMap[ pDef.field ] );
					}
					seenCanonical[ pDef.field ] = true;
					return;
				}
				var rawLabel = pDef.label || ( pDef.text ? pDef.text.replace( /:\s*\{v\}.*$/, '' ).replace( /\{v\}%?\s*/, '' ) : pDef.field );
				var label = rawLabel.charAt( 0 ).toUpperCase() + rawLabel.slice( 1 );
				var canon = canonicalSpecKey( label );
				if ( typeof val === 'boolean' && val === false && ! keepFalseCanonical[ pDef.field ] && ! keepFalseCanonical[ canon ] ) {
					seenCanonical[ pDef.field ] = true;
					seenCanonical[ canon ] = true;
					return;
				}
				var txt;
				if ( typeof val === 'boolean' ) {
					txt = val ? 'Ja' : 'Nei';
				} else {
					var tpl = pDef.text || String( val );
					var colonIdx = tpl.indexOf( ':' );
					if ( colonIdx !== -1 && tpl.indexOf( '{v}' ) > colonIdx ) {
						tpl = tpl.slice( colonIdx + 1 ).trim();
					}
					txt = tpl.replace( '{v}', String( val ) );
					var suffix = ' ' + rawLabel.trim();
					if ( suffix.length > 1 && txt.toLowerCase().slice( -suffix.length ) === suffix.toLowerCase() ) {
						txt = txt.slice( 0, txt.length - suffix.length ).trim();
					}
				}
				rows.push( { label: label, value: txt } );
				seenCanonical[ pDef.field ] = true;
				seenCanonical[ canon ] = true;
			} );

			if ( resistTypes.length > 0 ) {
				var resistLabel = resistTypes.length === 1
					? resistTypes[ 0 ]
					: resistTypes.map( function ( r ) { return r.replace( /\s*motstand$/i, '' ); } ).join( ' / ' ) + 'motstand';
				rows.unshift( { label: 'Motstand', value: resistLabel } );
				seenCanonical.motstand = true;
				seenCanonical.air = true;
				seenCanonical.water = true;
				seenCanonical.magnetic = true;
			}

			// 2. Append only non-duplicate extra fields from prod.modal_specs.
			if ( prod.modal_specs && typeof prod.modal_specs === 'object' ) {
				Object.keys( prod.modal_specs ).forEach( function ( label ) {
					if ( label === 'Kategori' || label === 'Merke' ) { return; }
					var rawVal = prod.modal_specs[ label ];
					if ( rawVal === null || rawVal === undefined || rawVal === '' ) { return; }
					var txt = typeof rawVal === 'boolean' ? ( rawVal ? 'Ja' : 'Nei' ) : String( rawVal ).trim();
					if ( ! txt ) { return; }
					if ( label === 'Kvalitet' && txt === 'Testet og godkjent' ) { return; }
					if ( label === 'Garanti' && txt === 'Norsk forbrukergaranti' ) { return; }
					var canon = canonicalSpecKey( label );
					if ( txt === 'Nei' && ! keepFalseCanonical[ canon ] ) { return; }
					if ( seenCanonical[ canon ] ) { return; }
					if ( prod.enriched && prod.specs && Object.prototype.hasOwnProperty.call( prod.specs, canon ) && ( prod.specs[ canon ] === null || prod.specs[ canon ] === false ) ) {
						return;
					}
					seenCanonical[ canon ] = true;
					rows.push( { label: label, value: txt } );
				} );
			}

			return rows;
		}

		/* --- Product Detail Bottom Sheet Modal (self-contained, no price-comparison dep) --- */
		function renderDetailSheet() {
			if ( state.sheet !== 'detail' || ! state.detailId ) { return ''; }
			var prod = items.filter( function ( item ) {
				return String( item.id ) === String( state.detailId );
			} )[ 0 ] || null;
			if ( ! prod ) { return ''; }

			var disc = prod.discount || ( ( prod.old && prod.old > prod.price ) ? Math.round( ( ( prod.old - prod.price ) / prod.old ) * 100 ) : 0 );
			var save = ( prod.old && prod.old > prod.price ) ? ( prod.old - prod.price ) : 0;

			var storesHtml = '';
			if ( Array.isArray( prod.stores ) && prod.stores.length > 1 ) {
				var sortedStores = prod.stores.slice().sort( function ( a, b ) {
					return ( Number( a.price ) || 0 ) - ( Number( b.price ) || 0 );
				} );
				storesHtml = '<div class="ge-detail-section">' +
					'<h4 class="ge-detail-section-title">Sammenlign pris hos ' + sortedStores.length + ' butikker</h4>' +
					'<div class="ge-detail-stores">' +
					sortedStores.map( function ( st, idx ) {
						var inStock = st.inStock !== false;
						var stPrice = Number( st.price ) || 0;
						var stShop = cleanShopName( st.shop || 'Nettbutikk' );
						return '<div class="ge-detail-store-row' + ( idx === 0 ? ' is-best' : '' ) + '">' +
							'<div class="ge-detail-store-meta">' +
								'<b>' + esc( stShop ) + '</b>' +
								'<span class="ge-detail-stock ' + ( inStock ? 'in-stock' : 'out-of-stock' ) + '">' + ( inStock ? 'På lager' : 'Utsolgt' ) + '</span>' +
							'</div>' +
							'<div class="ge-detail-store-right">' +
								'<span class="num ge-detail-store-price">' + ( stPrice > 0 ? money( stPrice, prod.cur ) : 'Sjekk pris' ) + '</span>' +
								'<a class="btn ' + ( idx === 0 ? 'filled' : 'outlined' ) + ' sl ge-detail-store-btn" href="' + safeUrl( st.url ) + '" target="_blank" rel="noopener nofollow sponsored" data-product-id="' + esc( prod.id ) + '" data-shop="' + esc( stShop ) + '" data-price="' + esc( Math.round( stPrice ) ) + '">Til butikk' + ic( 'ext', 14 ) + '</a>' +
							'</div>' +
						'</div>';
					} ).join( '' ) +
					'</div></div>';
			}

			var specRows = buildDetailSpecs( prod ).map( function ( row ) {
				return '<tr><th>' + esc( row.label ) + '</th><td>' + esc( row.value ) + '</td></tr>';
			} );

			var specsHtml = specRows.length
				? '<div class="ge-detail-section"><h4 class="ge-detail-section-title">Spesifikasjoner</h4><table class="cmp"><tbody>' + specRows.join( '' ) + '</tbody></table></div>'
				: '';

			return '<div class="scrim" data-action="close-sheet"></div>' +
				'<div class="sheet" role="dialog" aria-modal="true" aria-labelledby="ge-detail-title" tabindex="-1">' +
					'<div class="grabber"></div>' +
					'<div class="head-row" style="margin-bottom:12px">' +
						'<h3 class="title-l" id="ge-detail-title" style="margin:0">Produktdetaljer</h3>' +
						'<button type="button" class="ibtn tonal sl" data-action="close-sheet" aria-label="Lukk">' + ic( 'close', 18 ) + '</button>' +
					'</div>' +
					'<div class="ge-detail-hero">' +
						'<div class="ge-detail-media">' +
							( prod.img ? '<img src="' + esc( prod.img ) + '" alt="' + esc( prod.name ) + '" loading="lazy">' : PLACEHOLDER_SVG ) +
						'</div>' +
						'<div class="ge-detail-info">' +
							brandEyebrow( prod ) +
							'<h4 class="title-m" style="margin:0 0 8px;line-height:1.3">' + esc( prod.name ) + '</h4>' +
							'<div class="ge-detail-price-row">' +
								'<b class="num">' + money( prod.price, prod.cur ) + '</b>' +
								( prod.old > prod.price ? '<s class="num">' + money( prod.old, prod.cur ) + '</s>' : '' ) +
								( disc ? '<span class="pill warn num">-' + disc + ' %</span>' : '' ) +
								( save > 0 ? '<span class="pill tert num">Spar ' + money( save, prod.cur ) + '</span>' : '' ) +
							'</div>' +
							'<div class="body-s muted" style="margin-top:4px">Laveste pris hos ' + esc( cleanShopName( prod.shop ) ) + '</div>' +
						'</div>' +
					'</div>' +
					storesHtml +
					specsHtml +
					'<div style="display:flex;gap:10px;margin-top:22px;justify-content:flex-end">' +
						'<button type="button" class="btn text sl" data-action="close-sheet">Lukk</button>' +
						'<a class="btn filled sl" href="' + safeUrl( prod.url ) + '" target="_blank" rel="noopener nofollow sponsored"' + affiliateDataAttrs( prod ) + '>Til ' + esc( cleanShopName( prod.shop ) ) + ic( 'ext', 16 ) + '</a>' +
					'</div>' +
				'</div>';
		}

		/* --- Ranking Transparency Bottom Sheet Modal --- */
		function renderRankingSheet() {
			var customFirst = config && config.notes && config.notes.ranking_first;
			var hasWeight = steps.some( function ( s ) { return s.id === 'w'; } );
			var firstTitle = ( customFirst && customFirst.title )
				|| ( config.id === 'treadmill'
					? '1. Faglige sikkerhetsmarginer først'
					: ( hasWeight ? '1. Faglige krav og sikkerhetsmarginer først' : '1. Faglige behov og riktig funksjon først' ) );
			var firstDesc = ( customFirst && customFirst.desc )
				|| ( config.id === 'treadmill'
					? 'Vi beregner motorkraft, toppfart og legger automatisk inn en sikkerhetsmargin på 10–20 kg over din oppgitte kroppsvekt så motoren ikke overbelastes under hard bruk.'
					: ( hasWeight
						? 'Vi vurderer først om produktet oppfyller kravene dine til funksjon og stabilitet, og legger automatisk inn en sikkerhetsmargin over din oppgitte kroppsvekt.'
						: 'Vi prioriterer først modellene som faktisk dekker de fysiske og funksjonelle kravene dine, før pris og tilbud avgjør rekkefølgen.' ) );

			return '<div class="scrim" data-action="close-sheet"></div>' +
				'<div class="sheet" role="dialog" aria-modal="true" aria-labelledby="ge-rank-title" tabindex="-1">' +
					'<div class="grabber"></div>' +
					'<div class="head-row" style="margin-bottom:14px">' +
						'<h3 class="title-l" id="ge-rank-title" style="margin:0">Slik fungerer rangeringen</h3>' +
						'<button type="button" class="ibtn tonal sl" data-action="close-sheet" aria-label="Lukk">' + ic( 'close', 18 ) + '</button>' +
					'</div>' +
					'<div class="rank-guide" style="display:flex;flex-direction:column;gap:16px;color:var(--md-sys-color-on-surface,#0C2340)">' +
						'<div style="display:flex;gap:12px">' +
							'<span style="flex:none;color:var(--md-sys-color-tertiary,#005236);margin-top:2px">' + ic( 'check', 20 ) + '</span>' +
							'<div>' +
								'<b style="display:block;margin-bottom:2px">' + esc( firstTitle ) + '</b>' +
								'<span class="body-s muted" style="line-height:19px;display:block">' + esc( firstDesc ) + '</span>' +
							'</div>' +
						'</div>' +
						'<div style="display:flex;gap:12px">' +
							'<span style="flex:none;color:var(--md-sys-color-primary,#0C2340);margin-top:2px">' + ic( 'sliders', 20 ) + '</span>' +
							'<div>' +
								'<b style="display:block;margin-bottom:2px">2. Laveste dagspris vinner ved lik match</b>' +
								'<span class="body-s muted" style="line-height:19px;display:block">Dersom to modeller har identisk matchprosent eller flere nettbutikker fører samme modell, rangeres alltid forhandleren med lavest dagspris øverst.</span>' +
							'</div>' +
						'</div>' +
						'<div style="display:flex;gap:12px">' +
							'<span style="flex:none;color:var(--md-ext-color-on-warning-container,#92400E);margin-top:2px">' + ic( 'tag', 20 ) + '</span>' +
							'<div>' +
								'<b style="display:block;margin-bottom:2px">3. Beste tilbud</b>' +
								'<span class="body-s muted" style="line-height:19px;display:block">Merkelappen «Beste tilbud» tildeles modellen innenfor budsjettet ditt med størst reelt prosentvis prisavslag mot veiledende førpris.</span>' +
							'</div>' +
						'</div>' +
						'<div style="display:flex;gap:12px">' +
							'<span style="flex:none;color:var(--md-sys-color-primary,#0C2340);margin-top:2px">' + ic( 'info', 20 ) + '</span>' +
							'<div>' +
								'<b style="display:block;margin-bottom:2px">4. 100 % uavhengig utvelgelse</b>' +
								'<span class="body-s muted" style="line-height:19px;display:block">Rangeringen beregnes rent algoritmisk basert på dine svar. Nettbutikker kan ikke betale for opprykk eller bedre plassering.</span>' +
							'</div>' +
						'</div>' +
					'</div>' +
					'<div style="display:flex;margin-top:22px;justify-content:flex-end">' +
						'<button type="button" class="btn filled primary sl" data-action="close-sheet">Forstått</button>' +
					'</div>' +
				'</div>';
		}

		/* =========================================================
		   Event Delegator
		   ========================================================= */
		function bindEvents( stage ) {
			stage.addEventListener( 'click', function ( e ) {
				var outLink = e.target.closest( 'a[target="_blank"][rel*="sponsored"]' );
				if ( outLink ) {
					trackEvent( 'outbound_click', {
						productId: outLink.getAttribute( 'data-product-id' ) || '',
						shop: outLink.getAttribute( 'data-shop' ) || '',
						price: Number( outLink.getAttribute( 'data-price' ) || 0 )
					} );
					return;
				}
				var target = e.target.closest( '[data-action]' );
				if ( ! target ) { return; }

				var act = target.getAttribute( 'data-action' );

				if ( act === 'start' ) {
					if ( state.advanceTimer ) {
						window.clearTimeout( state.advanceTimer );
						state.advanceTimer = null;
					}
					filters = Scoring.defaults( config );
					state.view = 'quiz';
					state.presetApplied = false;
					state.editingFromResults = false;
					trackEvent( 'start' );
					go( 1, 'forward' );
				} else if ( act === 'deals' ) {
					if ( state.advanceTimer ) {
						window.clearTimeout( state.advanceTimer );
						state.advanceTimer = null;
					}
					openDeals();
				} else if ( act === 'deal-sort' ) {
					var sortType = target.getAttribute( 'data-sort' );
					if ( sortType && state.dealSort !== sortType ) {
						state.dealSort = sortType;
						render();
					}
				} else if ( act === 'back' ) {
					if ( state.advanceTimer ) {
						window.clearTimeout( state.advanceTimer );
						state.advanceTimer = null;
					}
					if ( state.view === 'deals' ) {
						state.view = 'quiz';
						state.editingFromResults = false;
						go( 0, 'backward' );
					} else if ( state.editingFromResults ) {
						state.editingFromResults = false;
						go( steps.length + 1, 'forward' );
					} else if ( state.presetApplied && state.step > steps.length ) {
						state.presetApplied = false;
						go( 0, 'backward' );
					} else if ( state.step > 0 ) {
						go( state.step - 1, 'backward' );
					}
				} else if ( act === 'next' ) {
					if ( state.advanceTimer ) {
						window.clearTimeout( state.advanceTimer );
						state.advanceTimer = null;
					}
					var invalidNextStep = sanitizeDisabledFilters();
					if ( invalidNextStep ) {
						go( invalidNextStep, 'forward' );
					} else if ( state.editingFromResults ) {
						state.editingFromResults = false;
						go( steps.length + 1, 'forward' );
					} else if ( state.step <= steps.length ) {
						go( state.step + 1, 'forward' );
					}
				} else if ( act === 'reset' ) {
					if ( state.advanceTimer ) {
						window.clearTimeout( state.advanceTimer );
						state.advanceTimer = null;
					}
					filters = Scoring.defaults( config );
					state.view = 'quiz';
					state.presetApplied = false;
					state.editingFromResults = false;
					go( 0, 'backward' );
				} else if ( act === 'quick' ) {
					var presetKey = target.getAttribute( 'data-preset' );
					applyPreset( presetKey );
				} else if ( act === 'jump' ) {
					if ( state.advanceTimer ) {
						window.clearTimeout( state.advanceTimer );
						state.advanceTimer = null;
					}
					state.view = 'quiz';
					state.editingFromResults = ( state.step > steps.length );
					var stepIdx = parseInt( target.getAttribute( 'data-step' ), 10 ) || 0;
					go( stepIdx, 'backward' );
				} else if ( act === 'detail' ) {
					var detailId = target.getAttribute( 'data-id' ) || '';
					var prod = items.filter( function ( item ) {
						return String( item.id ) === String( detailId );
					} )[ 0 ] || null;
					if ( detailId ) {
						trackEvent( 'detail_open', { productId: detailId } );
					}
					var openedRichModal = false;
					if ( prod && window.GearEnginePriceComparison && typeof window.GearEnginePriceComparison.openProductModal === 'function' ) {
						var formattedSpecs = {};
						buildDetailSpecs( prod ).forEach( function ( row ) {
							formattedSpecs[ row.label ] = row.value;
						} );
						openedRichModal = !! window.GearEnginePriceComparison.openProductModal(
							{
								id: prod.id,
								name: prod.name,
								brand: prod.brand,
								shop: prod.shop,
								category: prod.category || ( config && config.label ) || '',
								ean: prod.ean || '',
								price: prod.price,
								old: prod.old,
								discount: prod.discount || 0,
								img: prod.img,
								url: prod.url,
								inStock: prod.inStock !== false,
								stores: prod.stores || null,
								altIds: Array.isArray( prod.alt_ids ) ? prod.alt_ids : null,
								modalSpecs: formattedSpecs
							},
							{ hidePickerLink: true }
						);
					}
					if ( ! openedRichModal && detailId ) {
						state.lastSheetTrigger = target;
						state.detailId = detailId;
						state.sheet = 'detail';
						renderSheetOverlay();
					}
				} else if ( act === 'how-we-rank' ) {
					state.lastSheetTrigger = target;
					state.sheet = 'ranking';
					renderSheetOverlay();
				} else if ( act === 'close-sheet' ) {
					closeSheet();
				} else if ( act === 'bpreset' ) {
					var val = parseInt( target.getAttribute( 'data-val' ), 10 );
					filters.b = val;
					var slider = stage.querySelector( '.slider' );
					if ( slider ) {
						slider.value = val;
						var sObj = steps[ state.step - 1 ];
						var pct = Math.max( 0, Math.min( 100, ( ( val - sObj.min ) / ( sObj.max - sObj.min ) ) * 100 ) );
						slider.style.setProperty( '--p', pct + '%' );
					}
					var disp = stage.querySelector( '#ge-slider-display' );
					if ( disp ) { disp.textContent = Number( val ).toLocaleString( 'nb-NO' ); }
					stage.querySelectorAll( '[data-action="bpreset"]' ).forEach( function ( b ) {
						b.classList.toggle( 'sel', b.getAttribute( 'data-val' ) === String( val ) );
					} );
					updateLiveElements();
				} else if ( act === 'choice' ) {
					if ( target.disabled ) {
						return;
					}
					state.presetApplied = false;

					var qId = target.getAttribute( 'data-id' );
					var qVal = target.getAttribute( 'data-val' );
					filters[ qId ] = qVal;
					var invalidStep = sanitizeDisabledFilters();

					// Immediate Option tactile feedback
					stage.querySelectorAll( '.opt' ).forEach( function ( o ) {
						o.classList.remove( 'is-active' );
						o.setAttribute( 'aria-pressed', 'false' );
						var c = o.querySelector( '.ctl' );
						if ( c ) { c.innerHTML = ''; }
					} );
					target.classList.add( 'is-active' );
					target.setAttribute( 'aria-pressed', 'true' );
					var ctl = target.querySelector( '.ctl' );
					if ( ctl ) { ctl.innerHTML = ic( 'check', 14 ); }

					// Immediately enable next button in the dock
					var nextBtn = stage.querySelector( '[data-action="next"]' );
					if ( nextBtn ) {
						nextBtn.hidden = false;
						nextBtn.removeAttribute( 'disabled' );
					}

					var liveAfter = getLiveCount();
					updateLiveElements();

					// Smooth, deliberate pacing (450ms gives user time to see selection register)
					// Skip auto-advance on fallback or empty matches so the user can read the notice.
					if ( state.advanceTimer ) {
						window.clearTimeout( state.advanceTimer );
						state.advanceTimer = null;
					}
					if ( liveAfter.count > 0 && ! liveAfter.isFallback ) {
						state.advanceTimer = window.setTimeout( function () {
							state.advanceTimer = null;
							if ( invalidStep ) {
								go( invalidStep, 'forward' );
							} else if ( state.editingFromResults ) {
								state.editingFromResults = false;
								go( steps.length + 1, 'forward' );
							} else if ( state.step <= steps.length ) {
								go( state.step + 1, 'forward' );
							}
						}, 450 );
					}
				}
			} );

			// Slider input handling
			var sliderInput = stage.querySelector( '.slider' );
			if ( sliderInput ) {
				sliderInput.addEventListener( 'input', function () {
					var qId = sliderInput.getAttribute( 'data-id' );
					var numVal = Number( sliderInput.value );
					filters[ qId ] = numVal;
					if ( qId === 'w' ) {
						state.presetApplied = false;
					}

					var sObj = steps[ state.step - 1 ];
					var pct = Math.max( 0, Math.min( 100, ( ( numVal - sObj.min ) / ( sObj.max - sObj.min ) ) * 100 ) );
					sliderInput.style.setProperty( '--p', pct + '%' );

					var disp = stage.querySelector( '#ge-slider-display' );
					if ( disp ) {
						disp.textContent = sObj.format ? Number( numVal ).toLocaleString( 'nb-NO' ) : numVal;
					}

					// Update budget chips selection
					if ( qId === 'b' ) {
						stage.querySelectorAll( '[data-action="bpreset"]' ).forEach( function ( b ) {
							b.classList.toggle( 'sel', b.getAttribute( 'data-val' ) === String( numVal ) );
						} );
					}

					updateLiveElements();
				} );
			}
		}

		function closeSheet() {
			state.sheet = null;
			renderSheetOverlay();
			var trigger = state.lastSheetTrigger;
			state.lastSheetTrigger = null;
			if ( trigger && trigger.isConnected && typeof trigger.focus === 'function' ) {
				trigger.focus();
			}
		}

		function renderSheetOverlay() {
			var existing = root.querySelector( '.ge-sheet-overlay' );
			if ( ! existing ) {
				existing = document.createElement( 'div' );
				existing.className = 'ge-sheet-overlay';
				root.appendChild( existing );
			}
			if ( state.sheet === 'detail' ) {
				existing.innerHTML = renderDetailSheet();
			} else if ( state.sheet === 'ranking' ) {
				existing.innerHTML = renderRankingSheet();
			} else {
				existing.innerHTML = '';
			}
			existing.querySelectorAll( 'a[target="_blank"][rel*="sponsored"]' ).forEach( function ( outLink ) {
				outLink.addEventListener( 'click', function () {
					trackEvent( 'outbound_click', {
						productId: outLink.getAttribute( 'data-product-id' ) || '',
						shop: outLink.getAttribute( 'data-shop' ) || '',
						price: Number( outLink.getAttribute( 'data-price' ) || 0 )
					} );
				} );
			} );
			existing.querySelectorAll( '[data-action="close-sheet"]' ).forEach( function ( btn ) {
				btn.addEventListener( 'click', closeSheet );
			} );
			if ( state.sheet ) {
				var sheetEl = existing.querySelector( '.sheet' );
				if ( sheetEl && typeof sheetEl.focus === 'function' ) {
					sheetEl.focus();
				}
			}
		}

		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && state.sheet ) {
				closeSheet();
			}
		} );

		/* =========================================================
		   Main Render
		   ========================================================= */
		function render() {
			var stage = document.createElement( 'div' );
			stage.className = 'gear-engine-picker__stage gear-engine-picker__stage--' + state.dir;
			stage.tabIndex = -1;

			var isIntro = ( state.view !== 'deals' && state.step === 0 );
			root.classList.toggle( 'is-in-flow', ! isIntro );
			var hubBackBar = root.previousElementSibling;
			if ( hubBackBar && hubBackBar.classList && hubBackBar.classList.contains( 'gear-engine-hub__back-bar' ) ) {
				hubBackBar.style.display = isIntro ? '' : 'none';
			}

			if ( state.view === 'deals' ) {
				stage.innerHTML = renderDeals();
			} else if ( state.step === 0 ) {
				stage.innerHTML = renderIntro();
			} else if ( state.step <= steps.length ) {
				stage.innerHTML = renderStep();
			} else {
				stage.innerHTML = renderResults();
			}

			bindEvents( stage );
			app.replaceChildren( stage );
			renderSheetOverlay();
		}

		render();
	}

	function boot() {
		document.querySelectorAll( '.gear-engine-picker' ).forEach( init );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
