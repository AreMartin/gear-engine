/**
 * Gear picker scoring: pure functions, no DOM. Works in the browser (window.GearEnginePickerScoring) and Node.
 *
 * Conditions are plain objects evaluated against a product and the quiz answers:
 *   { field, op: is|gte|lte|gt, value | ref (+ mul, add) }   product field vs. a value or an answer
 *   { step, op: is|gt, value }                               an answer
 *   { any: [...] } / { all: [...] }                          groups
 * Any condition may carry "if" (a condition); when that is false the condition is skipped (passes).
 * A numeric field that is unknown (null) neither fails a hard rule nor counts as a preference.
 * Fields read from product text are facts; fields in item.est were guessed (e.g. from price). Guessed values
 * still satisfy hard rules (unchanged behaviour) unless the rule has "verified": true, but never earn bonus
 * points, never trigger expert notes and are not shown as facts in the UI.
 */
( function ( root, factory ) {
	if ( typeof module === 'object' && module.exports ) {
		module.exports = factory();
	} else {
		root.GearEnginePickerScoring = factory();
	}
}( typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	function compare( op, left, right ) {
		if ( op === 'is' ) {
			return left === right;
		}
		if ( left === null || left === undefined || right === null || right === undefined ) {
			return null;
		}
		switch ( op ) {
			case 'gte': return left >= right;
			case 'lte': return left <= right;
			case 'gt': return left > right;
			default: return null;
		}
	}

	function fieldValue( item, field ) {
		if ( field === 'price' || field === 'shop' || field === 'discount' ) {
			return item[ field ];
		}
		return item.specs && field in item.specs ? item.specs[ field ] : null;
	}

	// True when the field value was guessed (e.g. from price) rather than read from the product text.
	function isEstimated( item, field ) {
		return !! ( item && item.est && item.est.indexOf( field ) !== -1 );
	}

	function targetValue( cond, filters ) {
		if ( cond.ref === undefined ) {
			return cond.value;
		}
		var v = Number( filters[ cond.ref ] );
		if ( cond.mul !== undefined ) {
			v *= cond.mul;
		}
		if ( cond.add !== undefined ) {
			v += cond.add;
		}
		return v;
	}

	// true / false / null (unknown).
	// strict = estimated product values are treated as unknown (used for bonuses and notes, never for hard rules).
	// A hard rule with "verified": true rejects both estimated values and unknown (null) values.
	function evaluate( cond, item, filters, strict ) {
		if ( cond[ 'if' ] && evaluate( cond[ 'if' ], item, filters, strict ) !== true ) {
			return true;
		}
		var results;
		if ( cond.any ) {
			results = cond.any.map( function ( c ) {
				return evaluate( c, item, filters, strict );
			} );
			return results.indexOf( true ) !== -1 ? true : ( results.indexOf( null ) !== -1 ? null : false );
		}
		if ( cond.all ) {
			results = cond.all.map( function ( c ) {
				return evaluate( c, item, filters, strict );
			} );
			return results.indexOf( false ) !== -1 ? false : ( results.indexOf( null ) !== -1 ? null : true );
		}
		if ( cond.step ) {
			var stepVal = filters ? filters[ cond.step ] : undefined;
			if ( cond.op === 'gt' || cond.op === 'gte' || cond.op === 'lte' ) {
				stepVal = ( stepVal === null || stepVal === undefined || stepVal === '' ) ? null : Number( stepVal );
			}
			return compare( cond.op, stepVal, cond.value );
		}
		if ( ( strict || cond.verified ) && isEstimated( item, cond.field ) ) {
			return strict ? null : false;
		}
		var val = fieldValue( item, cond.field );
		if ( cond.verified && ( val === null || val === undefined ) ) {
			return false;
		}
		return compare( cond.op, val, targetValue( cond, filters ) );
	}

	function passes( conds, item, filters ) {
		return ( conds || [] ).every( function ( c ) {
			return evaluate( c, item, filters ) !== false;
		} );
	}

	function selectedOption( step, filters ) {
		return ( step.options || [] ).filter( function ( o ) {
			return o.val === filters[ step.id ];
		} )[ 0 ];
	}

	function defaults( config ) {
		var filters = {};
		config.steps.forEach( function ( step ) {
			if ( step.type === 'slider' ) {
				filters[ step.id ] = step.default;
			}
		} );
		return filters;
	}

	function hardRules( config, filters, activeStepIds ) {
		var rules = [];
		config.steps.forEach( function ( step ) {
			if ( Array.isArray( activeStepIds ) && activeStepIds.indexOf( step.id ) === -1 ) {
				return;
			}
			if ( step.type === 'slider' ) {
				rules = rules.concat( step.rules || [] );
			} else {
				var opt = selectedOption( step, filters );
				rules = rules.concat( ( opt && opt.require ) || [] );
			}
		} );
		return rules;
	}

	function baseValue( from, filters ) {
		if ( from.ref ) {
			return Number( filters[ from.ref ] );
		}
		var map = from.map || {};
		var answer = filters[ from.step ];
		return answer in map ? map[ answer ] : ( from.default !== undefined ? from.default : from.value );
	}

	function score( config, item, filters ) {
		var s = config.scoring;
		var total = s.base;

		if ( s.price_margin ) {
			var budget = Number( filters[ s.price_margin.ref ] );
			var margin = ( budget - item.price ) / budget;
			if ( margin > 0 ) {
				total += margin * s.price_margin.factor;
			}
		}

		( s.margins || [] ).forEach( function ( m ) {
			if ( m[ 'if' ] && evaluate( m[ 'if' ], item, filters, true ) !== true ) {
				return;
			}
			var value = isEstimated( item, m.field ) ? null : fieldValue( item, m.field );
			if ( value === null ) {
				return;
			}
			var diff = value - baseValue( m.from, filters );
			if ( diff > 0 ) {
				total += Math.min( m.cap, diff * m.per );
			}
		} );

		config.steps.forEach( function ( step ) {
			var opt = step.type === 'choice' ? selectedOption( step, filters ) : null;
			( ( opt && opt.bonus ) || [] ).forEach( function ( b ) {
				if ( evaluate( b, item, filters, true ) === true ) {
					total += b.points;
				}
			} );
		} );

		return total;
	}

	function maxAchievableGain( config, filters ) {
		var s = ( config && config.scoring ) || {};
		var maxGain = 0;

		if ( s.price_margin && s.price_margin.factor ) {
			maxGain += Number( s.price_margin.factor ) * 0.5;
		}

		( s.margins || [] ).forEach( function ( m ) {
			if ( m[ 'if' ] && evaluate( m[ 'if' ], {}, filters, true ) === false ) {
				return;
			}
			maxGain += Number( m.cap ) || 0;
		} );

		( config.steps || [] ).forEach( function ( step ) {
			var opt = step.type === 'choice' ? selectedOption( step, filters ) : null;
			var bonuses = ( opt && opt.bonus ) || [];
			var byField = {};
			var unkeyed = 0;

			bonuses.forEach( function ( b ) {
				var pts = Number( b && b.points ) || 0;
				if ( pts <= 0 ) {
					return;
				}
				if ( b[ 'if' ] && evaluate( b[ 'if' ], {}, filters, true ) === false ) {
					return;
				}
				if ( b.field && b.op === 'is' ) {
					if ( ! byField[ b.field ] ) {
						byField[ b.field ] = {};
					}
					var valKey = String( b.value );
					byField[ b.field ][ valKey ] = Math.max( byField[ b.field ][ valKey ] || 0, pts );
				} else {
					unkeyed += pts;
				}
			} );

			Object.keys( byField ).forEach( function ( field ) {
				var maxFieldPts = 0;
				Object.keys( byField[ field ] ).forEach( function ( valKey ) {
					if ( byField[ field ][ valKey ] > maxFieldPts ) {
						maxFieldPts = byField[ field ][ valKey ];
					}
				} );
				maxGain += maxFieldPts;
			} );

			maxGain += unkeyed;
		} );

		return maxGain;
	}

	function toMatchPercentage( config, rawScore, filters ) {
		var s = ( config && config.scoring ) || {};
		var base = Number( s.base ) || 70;
		var floor = Number( s.fallback_score ) || 70;
		var gain = Math.max( 0, rawScore - base );
		var maxGain = maxAchievableGain( config, filters );

		if ( maxGain <= 0 ) {
			return Math.max( floor, Math.min( 99, Math.round( rawScore ) ) );
		}

		var ratio = Math.min( 1.08, gain / maxGain );
		var calibrated = Math.round( 84 + Math.min( 1, ratio ) * 14 + ( ratio > 1 ? 1 : 0 ) );
		return Math.max( floor, Math.min( 99, calibrated ) );
	}

	function formatNum( n ) {
		var num = Number( n );
		if ( Math.abs( num - Math.round( num ) ) < 1e-9 ) {
			return String( Math.round( num ) );
		}
		return String( Number( num.toFixed( 1 ) ) ).replace( '.', ',' );
	}

	function formatKr( n, cur ) {
		return Math.round( Number( n ) || 0 ).toString().replace( /\B(?=(\d{3})+(?!\d))/g, ' ' ) + ' ' + ( cur || 'kr' );
	}

	function joinNorwegian( parts ) {
		if ( ! parts || ! parts.length ) {
			return '';
		}
		if ( parts.length === 1 ) {
			return parts[ 0 ];
		}
		if ( parts.length === 2 ) {
			var twoConj = ( /\bog\b/i.test( parts[ 0 ] ) || /\bog\b/i.test( parts[ 1 ] ) ) ? ', samt ' : ' og ';
			return parts[ 0 ] + twoConj + parts[ 1 ];
		}
		var lastConj = /\bog\b/i.test( parts[ parts.length - 1 ] ) ? ', samt ' : ' og ';
		return parts.slice( 0, -1 ).join( ', ' ) + lastConj + parts[ parts.length - 1 ];
	}

	function factValue( item, field ) {
		if ( ! item || isEstimated( item, field ) ) {
			return null;
		}
		var val = fieldValue( item, field );
		return val === undefined ? null : val;
	}

	function calcDiscount( item ) {
		if ( ! item ) {
			return 0;
		}
		if ( item.discount > 0 ) {
			return item.discount;
		}
		return ( item.old && item.old > item.price ) ? Math.round( ( ( item.old - item.price ) / item.old ) * 100 ) : 0;
	}

	function formatSpecToken( sourceItem, field ) {
		var val = factValue( sourceItem, field );
		if ( val === null || val === undefined || val === false || val === '' ) {
			return null;
		}
		return typeof val === 'number' ? formatNum( val ) : String( val );
	}

	function formatTemplate( tpl, item, filters, best ) {
		if ( typeof tpl !== 'string' || ! tpl ) {
			return '';
		}
		if ( tpl.indexOf( '{' ) === -1 ) {
			return tpl;
		}
		var cur = item && item.cur ? item.cur : 'kr';
		var missing = false;
		var out = tpl.replace( /\{([a-zA-Z0-9_.]+)\}/g, function ( _m, key ) {
			var resolved = null;
			var dot = key.indexOf( '.' );
			if ( dot !== -1 ) {
				var prefix = key.slice( 0, dot );
				var rest = key.slice( dot + 1 );
				if ( prefix === 'spec' ) {
					resolved = formatSpecToken( item, rest );
				} else if ( prefix === 'best' ) {
					resolved = best ? formatSpecToken( best, rest ) : null;
				} else if ( prefix === 'filter' ) {
					if ( rest.slice( -3 ) === '_kr' ) {
						var fid = rest.slice( 0, -3 );
						resolved = ( filters && filters[ fid ] != null ) ? formatKr( filters[ fid ], cur ) : null;
					} else {
						resolved = ( filters && filters[ rest ] != null ) ? String( filters[ rest ] ) : null;
					}
				}
			} else if ( key === 'price_kr' ) {
				resolved = ( item && item.price != null ) ? formatKr( item.price, cur ) : null;
			} else if ( key === 'budget_diff_kr' ) {
				resolved = ( filters && filters.b != null && item && item.price != null && ( Number( filters.b ) - item.price ) > 0 )
					? formatKr( Number( filters.b ) - item.price, cur )
					: null;
			} else if ( key === 'over_budget_kr' ) {
				resolved = ( filters && filters.b != null && item && item.price != null && item.price > Number( filters.b ) )
					? formatKr( item.price - Number( filters.b ), cur )
					: null;
			} else if ( key === 'weight_margin' ) {
				var wt = factValue( item, 'weight' );
				var diff = ( typeof wt === 'number' && filters && filters.w != null ) ? ( wt - Number( filters.w ) ) : null;
				resolved = ( diff !== null && diff > 0 ) ? formatNum( diff ) : null;
			} else if ( key === 'discount_pct' ) {
				var disc = calcDiscount( item );
				resolved = disc > 0 ? String( disc ) : null;
			} else if ( key === 'save_kr' ) {
				resolved = ( item && item.old > item.price ) ? formatKr( item.old - item.price, cur ) : null;
			} else if ( key === 'diff_price_kr' ) {
				resolved = ( best && item && best.price != null && item.price != null && Math.abs( best.price - item.price ) > 0 )
					? formatKr( Math.abs( best.price - item.price ), cur )
					: null;
			}
			if ( resolved === null || resolved === undefined || resolved === '' ) {
				missing = true;
				return '';
			}
			return resolved;
		} );
		return missing ? '' : out;
	}

	function matchesVsBest( vs, item, best ) {
		if ( ! vs || ! item || ! best || ! vs.field ) {
			return false;
		}
		var a = vs.field === 'price' ? item.price : factValue( item, vs.field );
		var b = vs.field === 'price' ? best.price : factValue( best, vs.field );
		if ( a === null || a === undefined || b === null || b === undefined ) {
			return false;
		}
		var minDiff = vs.min_diff || 0;
		switch ( vs.op ) {
			case 'lt':
				return typeof a === 'number' && typeof b === 'number' && a < b && ( b - a ) >= minDiff;
			case 'gt':
				return typeof a === 'number' && typeof b === 'number' && a > b && ( a - b ) >= minDiff;
			case 'is':
				return a === vs.value && b !== vs.value;
			case 'is_not':
				return a !== b;
			default:
				return false;
		}
	}

	function countMatchedRules( rules, item, filters ) {
		var count = 0;
		( rules || [] ).forEach( function ( r ) {
			if ( evaluate( r, item, filters ) !== false ) {
				count++;
			}
		} );
		return count;
	}

	function collectForbiddenFields( rules, filters ) {
		var forbidden = {};
		function walk( cond ) {
			if ( ! cond ) {
				return;
			}
			if ( cond[ 'if' ] && evaluate( cond[ 'if' ], {}, filters ) !== true ) {
				return;
			}
			if ( cond.all ) {
				cond.all.forEach( walk );
				return;
			}
			if ( cond.field && cond.op === 'is' && cond.value === false ) {
				forbidden[ cond.field ] = true;
			}
		}
		( rules || [] ).forEach( walk );
		return forbidden;
	}

	function collectGaps( config, item, filters ) {
		var notes = ( config && config.notes ) || {};
		var rules = notes.gap_rules || [];
		var gaps = [];
		var usedGroups = {};
		var cur = item && item.cur ? item.cur : 'kr';

		rules.forEach( function ( r ) {
			if ( ! r || ! r.text ) {
				return;
			}
			if ( r.group && usedGroups[ r.group ] ) {
				return;
			}
			if ( r.when && evaluate( r.when, item, filters, false ) !== true ) {
				return;
			}
			var txt = formatTemplate( r.text, item, filters, null );
			if ( ! txt ) {
				return;
			}
			if ( r.group ) {
				usedGroups[ r.group ] = true;
			}
			gaps.push( txt );
		} );

		if ( ! usedGroups.budget && filters && filters.b != null && item && item.price != null && item.price > Number( filters.b ) ) {
			gaps.push( 'ligger ' + formatKr( item.price - Number( filters.b ), cur ) + ' over maksbudsjettet på ' + formatKr( filters.b, cur ) );
		}

		return gaps;
	}

	function capFirst( s ) {
		return s ? s.charAt( 0 ).toUpperCase() + s.slice( 1 ) : '';
	}

	function buildPersonalizedNote( pers, item, filters, best, isFallback ) {
		var maxCtx = pers.max_context || 2;
		var maxReasons = pers.max_reasons || 3;
		var ctxParts = [];
		var ctxSeen = {};
		( pers.context_parts || [] ).forEach( function ( cp ) {
			if ( ctxParts.length >= maxCtx || ! cp || ! cp.text ) {
				return;
			}
			if ( cp.when && evaluate( cp.when, item, filters, true ) !== true ) {
				return;
			}
			var txt = formatTemplate( cp.text, item, filters, best );
			if ( txt && ! ctxSeen[ txt ] ) {
				ctxSeen[ txt ] = true;
				ctxParts.push( txt );
			}
		} );

		var reasonParts = [];
		var usedGroups = {};
		var reasonSeen = {};
		( pers.reasons || [] ).forEach( function ( r ) {
			if ( reasonParts.length >= maxReasons || ! r || ! r.text ) {
				return;
			}
			if ( r.group && usedGroups[ r.group ] ) {
				return;
			}
			if ( r.when && evaluate( r.when, item, filters, true ) !== true ) {
				return;
			}
			var txt = formatTemplate( r.text, item, filters, best );
			if ( txt && ! reasonSeen[ txt ] ) {
				if ( r.group ) {
					usedGroups[ r.group ] = true;
				}
				reasonSeen[ txt ] = true;
				reasonParts.push( txt );
			}
		} );

		if ( isFallback ) {
			var gaps = ( item && Array.isArray( item.unmetGaps ) ) ? item.unmetGaps : [];
			if ( gaps.length > 0 ) {
				var fbOut = ( pers.fallback_gap_lead || 'Nærmeste alternativ, men denne {gaps}.' )
					.replace( '{gaps}', joinNorwegian( gaps.slice( 0, 2 ) ) );
				if ( reasonParts.length > 0 ) {
					if ( ! /[.!?]$/.test( fbOut ) ) {
						fbOut += '.';
					}
					fbOut += ' ' + ( pers.fallback_reasons_suffix || 'Dekker likevel {reasons}.' )
						.replace( '{reasons}', joinNorwegian( reasonParts.slice( 0, 2 ) ) );
				}
				if ( ! /[.!?]$/.test( fbOut ) ) {
					fbOut += '.';
				}
				return fbOut;
			}
		}

		var tailText = '';
		var tails = pers.tail || [];
		for ( var ti = 0; ti < tails.length; ti++ ) {
			var t = tails[ ti ];
			if ( t && t.text && ( ! t.when || evaluate( t.when, item, filters, true ) === true ) ) {
				tailText = formatTemplate( t.text, item, filters, best );
				if ( tailText ) {
					break;
				}
			}
		}

		if ( ! reasonParts.length ) {
			if ( ! isFallback && ctxParts.length ) {
				var ctxOnly = 'Passer godt for deg som prioriterer ' + joinNorwegian( ctxParts );
				if ( tailText ) {
					ctxOnly += '. ' + tailText;
				} else {
					ctxOnly += ' innenfor dine kriterier.';
				}
				if ( ! /[.!?]$/.test( ctxOnly ) ) {
					ctxOnly += '.';
				}
				return ctxOnly;
			}
			return '';
		}

		var tpl;
		if ( isFallback && pers.fallback_lead && ctxParts.length ) {
			tpl = pers.fallback_lead;
		} else if ( ctxParts.length ) {
			tpl = pers.lead || 'For deg som prioriterer {context}, treffer denne best med {reasons}.';
		} else {
			tpl = pers.lead_reasons_only || 'Anbefales for deg med {reasons}.';
		}

		var out = tpl.replace( '{context}', joinNorwegian( ctxParts ) ).replace( '{reasons}', joinNorwegian( reasonParts ) );

		if ( tailText ) {
			if ( ! /[.!?]$/.test( out ) ) {
				out += '.';
			}
			out += ' ' + tailText;
			if ( ! /[.!?]$/.test( out ) ) {
				out += '.';
			}
		}
		return out;
	}

	function expertNote( config, item, index, filters, best, isFallback, usedAltIdx ) {
		usedAltIdx = usedAltIdx || {};
		var notes = config.notes || {};
		if ( item.isBestMatch ) {
			if ( notes.personalize && typeof notes.personalize === 'object' ) {
				var pNote = buildPersonalizedNote( notes.personalize, item, filters, best, isFallback );
				if ( pNote ) {
					return pNote;
				}
			}
			if ( isFallback && item.unmetGaps && item.unmetGaps.length ) {
				return 'Nærmeste alternativ, men denne ' + joinNorwegian( item.unmetGaps.slice( 0, 2 ) ) + '.';
			}
			var rules = notes.best_match_rules || [];
			for ( var i = 0; i < rules.length; i++ ) {
				if ( rules[ i ] && rules[ i ].text && evaluate( rules[ i ].when, item, filters, true ) === true ) {
					var ruleTxt = formatTemplate( rules[ i ].text, item, filters, best );
					if ( ruleTxt ) {
						return ruleTxt;
					}
				}
			}
			if ( notes.best_match ) {
				return notes.best_match;
			}
		}
		if ( item.isBestOffer && notes.best_offer ) {
			var offerTxt = notes.best_offer;
			var isDynamicOffer = offerTxt.indexOf( '{' ) !== -1;
			if ( isDynamicOffer ) {
				var formattedOffer = formatTemplate( offerTxt, item, filters, best );
				offerTxt = formattedOffer || notes.best_offer;
			}
			if ( isDynamicOffer && notes.personalize && typeof notes.personalize === 'object' ) {
				var offerReasons = notes.personalize.reasons || [];
				for ( var ori = 0; ori < offerReasons.length; ori++ ) {
					var or = offerReasons[ ori ];
					if ( ! or || ! or.text ) {
						continue;
					}
					if ( or.when && evaluate( or.when, item, filters, true ) !== true ) {
						continue;
					}
					var reasonTxt = formatTemplate( or.text, item, filters, best );
					if ( reasonTxt && offerTxt.toLowerCase().indexOf( reasonTxt.toLowerCase() ) === -1 ) {
						if ( ! /[.!?]$/.test( offerTxt ) ) {
							offerTxt += '.';
						}
						offerTxt += ' Gir deg ' + reasonTxt + '.';
						break;
					}
				}
			}
			return offerTxt;
		}
		if ( ! item.isBestMatch && best && Array.isArray( notes.alt_compare ) ) {
			var firstMatchingAlt = '';
			for ( var ai = 0; ai < notes.alt_compare.length; ai++ ) {
				var alt = notes.alt_compare[ ai ];
				if ( ! alt || ! alt.text ) {
					continue;
				}
				if ( alt.when && evaluate( alt.when, item, filters, true ) !== true ) {
					continue;
				}
				if ( alt.vs_best && ! matchesVsBest( alt.vs_best, item, best ) ) {
					continue;
				}
				var altTxt = formatTemplate( alt.text, item, filters, best );
				if ( ! altTxt ) {
					continue;
				}
				if ( ! firstMatchingAlt ) {
					firstMatchingAlt = altTxt;
				}
				if ( ! usedAltIdx[ ai ] ) {
					usedAltIdx[ ai ] = true;
					return altTxt;
				}
			}
			if ( firstMatchingAlt ) {
				return firstMatchingAlt;
			}
		}
		var pool = ( notes.pool || [] ).filter( function ( n ) {
			return evaluate( n.when, item, filters, true ) === true;
		} ).map( function ( n ) {
			return formatTemplate( n.text, item, filters, best );
		} ).filter( function ( txt ) {
			return !! txt;
		} ).concat( notes.generic || [] );
		return pool.length ? pool[ index % pool.length ] : '';
	}

	function whyPoints( config, item, filters ) {
		filters = filters || {};
		var notes = ( config && config.notes ) || {};
		var pillsDefs = ( config && config.pills ) || [];
		var forbiddenFields = collectForbiddenFields( hardRules( config, filters ), filters );
		var fbGaps = ( item && item.isFallback )
			? ( Array.isArray( item.unmetGaps ) ? item.unmetGaps : collectGaps( config, item, filters ) )
			: [];

		if ( Array.isArray( notes.why_rules ) && notes.why_rules.length ) {
			var usedGroups = {};
			var matched = [];
			var general = [];
			var neutrals = [];

			notes.why_rules.forEach( function ( r ) {
				if ( ! r || ! r.text ) {
					return;
				}
				if ( r.group && usedGroups[ r.group ] ) {
					return;
				}
				if ( r.when && evaluate( r.when, item, filters, true ) !== true ) {
					return;
				}
				var txt = formatTemplate( r.text, item, filters, null );
				if ( ! txt ) {
					return;
				}
				if ( r.group ) {
					usedGroups[ r.group ] = true;
				}
				var entry = r.neutral ? { t: txt, neutral: true } : { t: txt };
				if ( r.neutral ) {
					neutrals.push( entry );
				} else if ( r.matched_choice ) {
					matched.push( entry );
				} else {
					general.push( entry );
				}
			} );

			if ( fbGaps.length ) {
				var gapNeutrals = [];
				var neutralSeen = {};
				fbGaps.slice( 0, 2 ).forEach( function ( g ) {
					var gTxt = capFirst( g );
					if ( gTxt && ! neutralSeen[ gTxt ] ) {
						neutralSeen[ gTxt ] = true;
						gapNeutrals.push( { t: gTxt, neutral: true } );
					}
				} );
				neutrals.forEach( function ( n ) {
					if ( n && n.t && ! neutralSeen[ n.t ] ) {
						neutralSeen[ n.t ] = true;
						gapNeutrals.push( n );
					}
				} );
				neutrals = gapNeutrals;
			}

			var maxNeutrals = ( item && item.isFallback ) ? Math.min( 2, neutrals.length ) : ( neutrals.length ? 1 : 0 );
			var maxPos = 4 - maxNeutrals;
			var list = matched.concat( general ).slice( 0, maxPos );

			if ( list.length < Math.min( 3, maxPos ) ) {
				var activeFields = {};
				pillsDefs.forEach( function ( p ) {
					if ( list.length >= maxPos ) {
						return;
					}
					if ( forbiddenFields[ p.field ] || usedGroups[ p.field ] || ( p.unless && ( usedGroups[ p.unless ] || activeFields[ p.unless ] ) ) ) {
						return;
					}
					var val = factValue( item, p.field );
					if ( val === null || val === undefined || val === false ) {
						return;
					}
					activeFields[ p.field ] = true;
					var text = p.why || p.text || String( val );
					if ( typeof val === 'number' || typeof val === 'string' ) {
						text = text.replace( '{v}', typeof val === 'number' ? formatNum( val ) : val );
					}
					list.push( { t: text } );
				} );
			}

			if ( list.length < maxPos ) {
				var disc = calcDiscount( item );
				var save = ( item && item.old > item.price ) ? ( item.old - item.price ) : 0;
				if ( disc >= 15 && save > 0 ) {
					list.push( { t: 'Prisavslag på ' + disc + ' % (Spar ' + formatKr( save, item.cur ) + ')' } );
				}
			}

			if ( maxNeutrals > 0 ) {
				neutrals.slice( 0, maxNeutrals ).forEach( function ( n ) {
					if ( list.length < 4 ) {
						list.push( n );
					}
				} );
			}

			return list.slice( 0, 4 );
		}

		// Generic fallback for configs without notes.why_rules.
		var genericList = [];
		var wt = factValue( item, 'weight' );
		var sp = factValue( item, 'speed' );

		if ( wt ) {
			var diff = filters.w ? ( wt - filters.w ) : 0;
			if ( diff >= 30 ) {
				genericList.push( { t: 'Tåler ' + formatNum( wt ) + ' kg (' + formatNum( diff ) + ' kg god sikkerhetsmargin over din vekt)' } );
			} else if ( diff > 0 ) {
				genericList.push( { t: 'Tåler ' + formatNum( wt ) + ' kg (' + formatNum( diff ) + ' kg over din vekt)' } );
			} else {
				genericList.push( { t: 'Maks brukervekt på ' + formatNum( wt ) + ' kg' } );
			}
		}

		if ( sp ) {
			var speedDesc = formatNum( sp ) + ' km/t toppfart';
			if ( filters.goal === 'walk' ) {
				speedDesc += ' – jevn og stabil gange';
			} else if ( filters.goal === 'interval' ) {
				speedDesc += ( sp >= 18 ? ' – ideell for høypuls og intervaller' : ' – god for tempo og fartsøkninger' );
			} else if ( filters.goal ) {
				speedDesc += ( sp >= 15 ? ' – solid for regelmessig løpetrening' : ' – fin for mosjon og lett jogg' );
			}
			genericList.push( { t: speedDesc } );
		}

		var genericFields = {};
		pillsDefs.forEach( function ( p ) {
			if ( p.field === 'weight' || p.field === 'speed' || forbiddenFields[ p.field ] ) {
				return;
			}
			if ( p.unless && genericFields[ p.unless ] ) {
				return;
			}
			var val = factValue( item, p.field );
			if ( val === null || val === undefined || val === false ) {
				return;
			}
			genericFields[ p.field ] = true;
			var text = p.why || p.text || String( val );
			if ( typeof val === 'number' || typeof val === 'string' ) {
				text = text.replace( '{v}', typeof val === 'number' ? formatNum( val ) : val );
			}
			genericList.push( { t: text } );
		} );

		var inc = factValue( item, 'motor_incline' );
		if ( inc && ! pillsDefs.some( function ( p ) { return p.field === 'motor_incline'; } ) ) {
			genericList.push( { t: 'Motorisert stigning for effektiv motbakketrening' } );
		}

		var fd = factValue( item, 'foldable' );
		if ( fd !== null && fd !== undefined && ! pillsDefs.some( function ( p ) { return p.field === 'foldable'; } ) ) {
			if ( fd ) {
				genericList.push( { t: 'Sammenleggbar ramme – enkel å oppbevare' } );
			} else {
				genericList.push( { t: 'Fast ramme for maksimal stabilitet under hard belastning', neutral: true } );
			}
		}

		var gDisc = calcDiscount( item );
		var gSave = ( item && item.old > item.price ) ? ( item.old - item.price ) : 0;
		if ( gDisc >= 15 && gSave > 0 ) {
			genericList.push( { t: 'Prisavslag på ' + gDisc + '% (Spar ' + formatKr( gSave, item.cur ) + ')' } );
		}

		if ( fbGaps.length ) {
			var gMaxPos = 4 - Math.min( 2, fbGaps.length );
			genericList = genericList.slice( 0, gMaxPos );
			fbGaps.slice( 0, 2 ).forEach( function ( g ) {
				if ( genericList.length < 4 ) {
					genericList.push( { t: capFirst( g ), neutral: true } );
				}
			} );
			return genericList;
		}

		return genericList.slice( 0, 4 );
	}

	/**
	 * Lightweight match counter without sorting, scoring, or note generation.
	 *
	 * @param {Object}     config        Picker config.
	 * @param {Array}      items         Products.
	 * @param {Object}     filters       Answers keyed by step id.
	 * @param {Array|null} activeStepIds Optional list of step ids to enforce; null/omitted enforces all steps.
	 * @return {{count: number, totalMatched: number, isFallback: boolean, allOverBudget: boolean}}
	 */
	function countMatches( config, items, filters, activeStepIds ) {
		var list = items || [];
		var rules = hardRules( config, filters, activeStepIds );
		var pool = list.filter( function ( item ) {
			return passes( rules, item, filters );
		} );

		if ( pool.length > 0 ) {
			return {
				count: pool.length,
				totalMatched: pool.length,
				isFallback: false,
				allOverBudget: false
			};
		}

		var sliderIds = {};
		( ( config && config.steps ) || [] ).forEach( function ( st ) {
			if ( st && st.type === 'slider' ) {
				sliderIds[ st.id ] = true;
			}
		} );

		var fbRules = ( ( config && config.fallback ) || [] ).filter( function ( r ) {
			if ( Array.isArray( activeStepIds ) && r && r.ref && sliderIds[ r.ref ] && activeStepIds.indexOf( r.ref ) === -1 ) {
				return false;
			}
			return true;
		} );

		var fbPool = list.filter( function ( item ) {
			return passes( fbRules, item, filters );
		} );

		var budgetActive = ( ! Array.isArray( activeStepIds ) || activeStepIds.indexOf( 'b' ) !== -1 ) && filters && filters.b != null;
		var allOverBudget = !! ( budgetActive && fbPool.length > 0 && fbPool.every( function ( it ) {
			return Number( it.price ) > Number( filters.b );
		} ) );

		return {
			count: fbPool.length,
			totalMatched: fbPool.length,
			isFallback: true,
			allOverBudget: allOverBudget
		};
	}

	/**
	 * Rank products for the given answers.
	 *
	 * @param {Object} config  Picker config.
	 * @param {Array}  items   Products.
	 * @param {Object} filters Answers keyed by step id.
	 * @return {{items: Array, isFallback: boolean}}
	 */
	function rank( config, items, filters ) {
		var isFallback = false;
		var rules = hardRules( config, filters );
		var pool = items.filter( function ( item ) {
			return passes( rules, item, filters );
		} );

		if ( ! pool.length ) {
			isFallback = true;
			pool = items.filter( function ( item ) {
				return passes( config.fallback, item, filters );
			} );
		}

		var fallbackScore = config.scoring.fallback_score;
		var scored = pool.map( function ( item ) {
			var fullScore = score( config, item, filters );
			var matchedCount = countMatchedRules( rules, item, filters );
			var raw = isFallback ? fallbackScore : fullScore;
			return Object.assign( {}, item, {
				rawScore: raw,
				fallbackRankScore: fullScore,
				matchedRules: matchedCount,
				isFallback: isFallback,
				discount: item.old > item.price ? Math.round( ( ( item.old - item.price ) / item.old ) * 100 ) : 0,
				matchPercentage: isFallback ? fallbackScore : toMatchPercentage( config, fullScore, filters )
			} );
		} );
		scored.sort( function ( a, b ) {
			if ( isFallback ) {
				return b.matchedRules - a.matchedRules || b.fallbackRankScore - a.fallbackRankScore || a.price - b.price;
			}
			return b.rawScore - a.rawScore || a.price - b.price;
		} );

		var limit = config.limit || 4;
		var best = scored[ 0 ] || null;
		var offer = null;
		var minDiscount = config.scoring.min_offer_discount || 0;
		scored.forEach( function ( p ) {
			if ( p !== best && p.discount >= minDiscount && p.discount > 0 && ( ! offer || p.discount > offer.discount ) ) {
				offer = p;
			}
		} );

		var results = [];
		if ( best ) {
			best.isBestMatch = true;
			results.push( best );
		}
		if ( offer ) {
			offer.isBestOffer = true;
			results.push( offer );
		}
		scored.forEach( function ( p ) {
			if ( results.length < limit && results.indexOf( p ) === -1 ) {
				results.push( p );
			}
		} );

		var usedAltIdx = {};
		results.forEach( function ( p, i ) {
			p.unmetGaps = isFallback ? collectGaps( config, p, filters ) : [];
			p.note = expertNote( config, p, i, filters, best, isFallback, usedAltIdx );
		} );

		return { items: results, isFallback: isFallback, totalMatched: pool.length };
	}

	return { rank: rank, countMatches: countMatches, defaults: defaults, evaluate: evaluate, hardRules: hardRules, isEstimated: isEstimated, whyPoints: whyPoints };
} ) );
