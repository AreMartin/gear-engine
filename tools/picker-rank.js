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

( config.presets || [] ).forEach( function ( preset ) {
	var filters = Object.assign( scoring.defaults( config ), preset.answers || {} );
	var rules = scoring.hardRules( config, filters );
	var pool = items.filter( function ( item ) {
		return rules.every( function ( rule ) { return true === scoring.evaluate( rule, item, filters, true ); } );
	} );

	console.log( '\npreset ' + preset.key + ' (b=' + ( preset.answers && preset.answers.b ) + '): pool=' + pool.length );

	var result = scoring.rank( config, cloneItems( items ), preset.answers || {} );
	if ( result.isFallback ) {
		console.log( '  [FALLBACK ACTIVE — strict pool was empty]' );
	}
	result.items.forEach( function ( p ) {
		var flags = Object.keys( p.specs || [] ).filter( function ( k ) { return true === p.specs[ k ]; } ).join( '+' );
		console.log( '  ' + ( p.isBestMatch ? '*' : ' ' ) + ' ' + p.name + ' | ' + p.price + ' kr | match ' + p.matchPercentage + '%' + ( p.isEstimated ? ' | est' : '' ) + ( flags ? ' | ' + flags : '' ) );
	} );
} );
