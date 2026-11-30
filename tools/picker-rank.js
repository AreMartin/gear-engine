/**
 * Picker coverage: rank harness.
 *
 * Runs the real client-side scoring module against deduped picker items and
 * prints the pool and shown products for every preset, plus the slider default.
 * Invoked by tools/picker-coverage.php; can also be run directly:
 *   node tools/picker-rank.js <config.json> <items.json>
 */
'use strict';

var fs = require( 'fs' );
var path = require( 'path' );

var scoring = require( path.join( __dirname, '..', 'modules', 'gear-picker', 'assets', 'js', 'gear-picker-scoring.js' ) );

var config = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
var items = JSON.parse( fs.readFileSync( process.argv[ 3 ], 'utf8' ) );

function cloneItems( list ) {
	return JSON.parse( JSON.stringify( list ) );
}

var sliderStep = ( config.steps || [] ).filter( function ( s ) { return 'slider' === s.type; } )[ 0 ];
if ( sliderStep ) {
	console.log( 'slider: min=' + sliderStep.min + ' max=' + sliderStep.max + ' default=' + sliderStep.default );
}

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

( resolvePresets( config ) ).forEach( function ( preset ) {
	var filters = Object.assign( scoring.defaults( config ), preset.answers || {} );
	var rules = scoring.hardRules( config, filters );
	var pool = items.filter( function ( item ) {
		return rules.every( function ( rule ) { return true === scoring.evaluate( rule, item, filters, false ); } );
	} );

	console.log( '\npreset ' + preset.key + ' (b=' + filters.b + ', w=' + filters.w + '): pool=' + pool.length );

	var result = scoring.rank( config, cloneItems( items ), filters );
	if ( result.isFallback ) {
		console.log( '  [FALLBACK ACTIVE — strict pool was empty]' );
	}
	result.items.forEach( function ( p ) {
		var flags = Object.keys( p.specs || [] ).filter( function ( k ) { return true === p.specs[ k ]; } ).join( '+' );
		console.log( '  ' + ( p.isBestMatch ? '*' : ' ' ) + ' ' + p.name + ' | ' + p.price + ' kr | match ' + p.matchPercentage + '%' + ( p.isEstimated ? ' | est' : '' ) + ( flags ? ' | ' + flags : '' ) + ( p.note ? '\n      note: ' + p.note : '' ) );
	} );
} );
