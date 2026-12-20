/**
 * Gear picker scoring tests. Run with: node tests/gear-picker/scoring.test.js
 */
const assert = require( 'assert' );
const fs = require( 'fs' );
const path = require( 'path' );
const Scoring = require( '../../modules/gear-picker/assets/js/gear-picker-scoring.js' );
const config = require( '../../modules/gear-picker/configs/treadmill.json' );

const BASE = { speed: 16, weight: 120, incline: null, motor_incline: false, foldable: false, app: false, screen: false, cushion: false, rehab: false };
const item = ( id, price, specs, extra = {} ) => Object.assign( { id, name: 'M' + id, shop: 'Annen', price, old: 0, specs: Object.assign( {}, BASE, specs ) }, extra );
const answers = ( over = {} ) => Object.assign( { goal: 'walk', freq: 'light', cushion: 'standard', space: 'any', incline: 'no', tech: 'none', w: 90, b: 35000 }, over );
const ids = ( r ) => r.items.map( ( p ) => p.id );

let n = 0;
const test = ( name, fn ) => { fn(); n++; console.log( '[PASS] ' + name ); };

const items = [
	item( 1, 9000, { speed: 16, weight: 130, foldable: true } ),
	item( 2, 15000, { speed: 20, weight: 150, cushion: true, motor_incline: true, app: true } ),
	item( 3, 30000, { speed: 22, weight: 200, screen: true, app: true, rehab: true, cushion: true } ),
	item( 4, 4000, { speed: 12, weight: 90 } ),
	item( 5, 3000, { speed: 16, weight: 120 } ),
];

test( 'defaults come from slider steps', () => {
	assert.deepStrictEqual( Scoring.defaults( config ), { w: 90, b: 35000 } );
} );

test( 'budget: price cap limits max price without excluding cheaper models', () => {
	assert.deepStrictEqual( ids( Scoring.rank( config, items, answers( { b: 10000 } ) ) ).sort(), [ 1, 4, 5 ] );
	const r = Scoring.rank( Object.assign( {}, config, { limit: 10 } ), items, answers( { b: 35000 } ) );
	assert.strictEqual( r.isFallback, false );
	assert.deepStrictEqual( ids( r ).sort(), [ 1, 2, 3, 4, 5 ] );
} );

test( 'weight must cover user weight, with extra buffer for frequent use', () => {
	assert.ok( ids( Scoring.rank( config, items, answers( { w: 130, b: 20000 } ) ) ).includes( 1 ) );
	assert.ok( ! ids( Scoring.rank( config, items, answers( { w: 130, freq: 'active', b: 20000 } ) ) ).includes( 1 ) );
} );

test( 'heavy use excludes cheap machines', () => {
	assert.ok( ! ids( Scoring.rank( config, items, answers( { freq: 'heavy', b: 10000 } ) ) ).includes( 4 ) );
} );

test( 'goal sets minimum speed', () => {
	assert.deepStrictEqual( ids( Scoring.rank( config, items, answers( { goal: 'interval', w: 90 } ) ) ).sort(), [ 2, 3 ] );
} );

test( 'cushion, space, incline and tech requirements', () => {
	assert.deepStrictEqual( ids( Scoring.rank( config, items, answers( { cushion: 'soft' } ) ) ).sort(), [ 2, 3 ] );
	assert.deepStrictEqual( ids( Scoring.rank( config, items, answers( { cushion: 'rehab' } ) ) ).sort(), [ 1, 2, 3 ] );
	assert.deepStrictEqual( ids( Scoring.rank( config, items, answers( { space: 'foldable', b: 20000 } ) ) ), [ 1 ] );
	assert.deepStrictEqual( ids( Scoring.rank( config, items, answers( { incline: 'yes', b: 20000 } ) ) ), [ 2 ] );
	assert.deepStrictEqual( ids( Scoring.rank( config, items, answers( { tech: 'screen' } ) ) ), [ 3 ] );
	assert.deepStrictEqual( ids( Scoring.rank( config, items, answers( { tech: 'app' } ) ) ).sort(), [ 2, 3 ] );
} );

test( 'unknown numeric values do not fail hard rules', () => {
	const r = Scoring.rank( config, [ item( 9, 9000, { weight: null, speed: null } ) ], answers( { goal: 'run' } ) );
	assert.deepStrictEqual( ids( r ), [ 9 ] );
} );

test( 'best match is highest score; scores are deterministic', () => {
	const a = Scoring.rank( config, items, answers( { b: 35000 } ) );
	const b = Scoring.rank( config, items, answers( { b: 35000 } ) );
	assert.deepStrictEqual( a.items.map( ( p ) => [ p.id, p.matchPercentage ] ), b.items.map( ( p ) => [ p.id, p.matchPercentage ] ) );
	assert.strictEqual( a.items[ 0 ].isBestMatch, true );
	assert.ok( a.items.every( ( p ) => p.matchPercentage >= 70 && p.matchPercentage <= 99 ) );
	assert.ok( a.items[ 0 ].rawScore >= a.items[ 1 ].rawScore );
} );

test( 'cheaper than budget scores higher, bonus applies for rehab', () => {
	const cheap = Scoring.rank( config, [ item( 1, 7000, {} ) ], answers( { b: 20000 } ) ).items[ 0 ].rawScore;
	const dear = Scoring.rank( config, [ item( 1, 19000, {} ) ], answers( { b: 20000 } ) ).items[ 0 ].rawScore;
	assert.ok( cheap > dear );
	const base = Scoring.rank( config, [ item( 1, 12000, { weight: 130, rehab: true } ) ], answers( { cushion: 'standard' } ) ).items[ 0 ].rawScore;
	const withBonus = Scoring.rank( config, [ item( 1, 12000, { weight: 130, rehab: true } ) ], answers( { cushion: 'rehab' } ) ).items[ 0 ].rawScore;
	assert.strictEqual( Math.round( withBonus - base ), 5 );
} );

test( 'ranking is shop-neutral: identical products from different shops score identically', () => {
	const scoreWith = ( cfg, shop ) => Scoring.rank( cfg, [ item( 1, 12000, {}, { shop } ) ], answers() ).items[ 0 ].rawScore;
	const base = scoreWith( config, 'Annen' );
	assert.strictEqual( scoreWith( config, 'Treningspartner' ), base );
	assert.strictEqual( scoreWith( config, 'Maxa' ), base );

	const biased = JSON.parse( JSON.stringify( config ) );
	biased.scoring.shop_bias = { treningspartner: 3.5, maxa: -2 };
	assert.strictEqual( scoreWith( biased, 'Treningspartner' ), base );
	assert.strictEqual( scoreWith( biased, 'Maxa' ), base );
} );

test( 'best offer is the biggest discount >= 5% that is not the best match', () => {
	const list = [ item( 1, 9000, {}, { old: 9100 } ), item( 2, 12000, { weight: 140 }, { old: 15000 } ), item( 3, 14000, {}, { old: 14100 } ) ];
	const r = Scoring.rank( config, list, answers( { b: 20000 } ) );
	const offer = r.items.filter( ( p ) => p.isBestOffer );
	assert.strictEqual( offer.length, 1 );
	assert.strictEqual( offer[ 0 ].id, 2 );
	assert.strictEqual( r.items[ 0 ].isBestMatch, true );
	assert.notStrictEqual( r.items[ 0 ].id, 2 );
} );

test( 'at most 4 results, no duplicates', () => {
	const many = [];
	for ( let i = 1; i <= 8; i++ ) {
		many.push( item( i, 12000 + i * 500, {}, { old: i % 2 ? 30000 : 0 } ) );
	}
	const r = Scoring.rank( config, many, answers() );
	assert.strictEqual( r.items.length, 4 );
	assert.strictEqual( new Set( ids( r ) ).size, 4 );
} );

test( 'all picker configs are shop-neutral (no shop_bias or feature_shop) and feature_shop is ignored', () => {
	const configDir = path.join( __dirname, '../../modules/gear-picker/configs' );
	const files = fs.readdirSync( configDir ).filter( ( f ) => f.endsWith( '.json' ) && ! f.endsWith( '_enriched.json' ) );
	assert.ok( files.length > 0 );
	files.forEach( ( file ) => {
		const cfg = JSON.parse( fs.readFileSync( path.join( configDir, file ), 'utf8' ) );
		assert.strictEqual( cfg.feature_shop, undefined, file + ' must not define feature_shop' );
		assert.strictEqual( cfg.scoring && cfg.scoring.shop_bias, undefined, file + ' must not define scoring.shop_bias' );
	} );

	const many = [];
	for ( let i = 1; i <= 6; i++ ) {
		many.push( item( i, 6000 + i * 500, {}, { shop: 'Maxa' } ) );
	}
	many.push( item( 99, 20000, { weight: 120 }, { shop: 'Treningspartner' } ) );
	const featuredCfg = JSON.parse( JSON.stringify( config ) );
	featuredCfg.feature_shop = 'treningspartner';
	const r = Scoring.rank( featuredCfg, many, answers( { b: 25000 } ) );
	assert.strictEqual( r.items.length, 4 );
	assert.ok( ! r.items.some( ( p ) => p.id === 99 ) );
	assert.deepStrictEqual( ids( r ), [ 1, 2, 3, 4 ] );
	assert.ok( r.items[ 0 ].isBestMatch );
} );

test( 'fallback relaxes to budget +20%, weight and speed >= 14, at a flat 70%', () => {
	const r = Scoring.rank( config, [ item( 1, 21000, { speed: 15, weight: 100 } ), item( 2, 30000, { speed: 15, weight: 100 } ) ], answers( { goal: 'interval', b: 20000 } ) );
	assert.strictEqual( r.isFallback, true );
	assert.deepStrictEqual( ids( r ), [ 1 ] );
	assert.strictEqual( r.items[ 0 ].matchPercentage, 70 );
} );

test( 'empty when nothing fits even the fallback', () => {
	const r = Scoring.rank( config, items, answers( { b: 5000, w: 180 } ) );
	assert.deepStrictEqual( r, { items: [], isFallback: true, totalMatched: 0 } );
} );

test( 'expert notes: personalized for best match/offer, alt comparison or pool otherwise', () => {
	const list = [ item( 1, 9000, { weight: 130 } ), item( 2, 12000, { weight: 150, screen: true }, { old: 15000 } ), item( 3, 14000, { screen: true, weight: 100 } ) ];
	const r = Scoring.rank( config, list, answers( { b: 20000 } ) );
	const byId = Object.fromEntries( r.items.map( ( p ) => [ p.id, p ] ) );
	const topNote = byId[ r.items[ 0 ].id ].note;
	assert.ok( topNote.includes( 'gåing hjemme' ) && topNote.includes( '16 km/t' ) && ! /\{|\}/.test( topNote ) );
	assert.ok( byId[ 2 ].note.includes( '20 %' ) && byId[ 2 ].note.includes( '3 000 kr' ) );
	assert.ok( r.items.every( ( p ) => p.note && ! /\{|\}/.test( p.note ) ) );
	const third = r.items.find( ( p ) => ! p.isBestMatch && ! p.isBestOffer );
	assert.ok( third.note.length > 0 );
} );

test( 'legacy configs without personalize still use best_match_rules, best_match, and raw best_offer', () => {
	const legacy = JSON.parse( JSON.stringify( config ) );
	delete legacy.notes.personalize;
	delete legacy.notes.alt_compare;
	legacy.notes.best_offer = 'Fast tilbudstekst';
	const list = [ item( 1, 9000, { weight: 130 } ), item( 2, 12000, { weight: 150, screen: true }, { old: 15000 } ), item( 3, 14000, { screen: true, weight: 100 } ) ];
	const r = Scoring.rank( legacy, list, answers( { b: 20000 } ) );
	assert.strictEqual( r.items[ 0 ].note, legacy.notes.best_match );
	const offer = r.items.find( ( p ) => p.isBestOffer );
	assert.strictEqual( offer.note, 'Fast tilbudstekst' );
	const rRule = Scoring.rank( legacy, [ item( 10, 15000, { speed: 20, weight: 130 }, { est: [] } ) ], answers( { goal: 'interval', b: 20000 } ) );
	assert.strictEqual( rRule.items[ 0 ].note, legacy.notes.best_match_rules[ 2 ].text );
} );

test( 'best_match_rules personalize top pick note before falling back to best_match', () => {
	const kneeCfg = require( '../../modules/gear-picker/configs/knestotte.json' );
	const kneeItems = [
		{ id: 1, name: 'Sleeve', shop: 'Test', price: 399, old: 0, specs: { hinged: false, side_support: false, sleeve: true, patella: false, wrap: false } },
		{ id: 2, name: 'Mellomting', shop: 'Test', price: 849, old: 0, specs: { hinged: false, side_support: true, sleeve: true, patella: true, wrap: false } },
		{ id: 3, name: 'Hengslet', shop: 'Test', price: 1890, old: 0, specs: { hinged: true, side_support: true, sleeve: false, patella: true, wrap: true } },
	];
	const rHigh = Scoring.rank( kneeCfg, kneeItems, { condition: 'ligament', instability: 'high', fit: 'any', b: 2500 } );
	assert.ok( rHigh.items[ 0 ].note.includes( 'mekanisk sidestabilitet' ) );
	const rMod = Scoring.rank( kneeCfg, kneeItems, { condition: 'meniscus_oa', instability: 'moderate', fit: 'any', b: 1200 } );
	assert.ok( rMod.items[ 0 ].note.includes( 'fleksible sideavstivere' ) );
} );

test( 'estimated values (item.est): still pass hard rules by default, but never earn bonus or notes', () => {
	const kneeCfg = require( '../../modules/gear-picker/configs/knestotte.json' );
	const real = { id: 1, name: 'Ekte', shop: 'T', price: 1900, old: 0, specs: { hinged: true, side_support: true, sleeve: false, patella: false, wrap: false }, est: [] };
	const guessed = { id: 2, name: 'Gjettet', shop: 'T', price: 1900, old: 0, specs: { hinged: true, side_support: true, sleeve: false, patella: false, wrap: false }, est: [ 'hinged' ] };
	const a = { condition: 'ligament', instability: 'high', fit: 'any', b: 2500 };

	// Unchanged hard-rule behaviour: both pass "hinged is true".
	assert.deepStrictEqual( Scoring.rank( kneeCfg, [ real, guessed ], a ).items.map( ( p ) => p.id ).sort(), [ 1, 2 ] );

	// But the guessed one gets no bonus points and no "mekanisk sidestabilitet" note.
	const r = Scoring.rank( kneeCfg, [ real, guessed ], a );
	const rReal = r.items.filter( ( p ) => p.id === 1 )[ 0 ];
	const rGuess = r.items.filter( ( p ) => p.id === 2 )[ 0 ];
	assert.ok( rReal.rawScore > rGuess.rawScore );
	assert.ok( rReal.isBestMatch && /mekanisk sidestabilitet/.test( rReal.note ) );
	assert.ok( ! /mekanisk sidestabilitet/.test( rGuess.note ) );
} );

test( 'a hard rule with "verified": true is not satisfied by an estimate', () => {
	const cfg = JSON.parse( JSON.stringify( require( '../../modules/gear-picker/configs/knestotte.json' ) ) );
	cfg.steps.filter( ( s ) => s.id === 'instability' )[ 0 ].options[ 0 ].require[ 0 ].verified = true;
	const base = { shop: 'T', price: 1900, old: 0, specs: { hinged: true, side_support: true, sleeve: false, patella: false, wrap: false } };
	const items2 = [ Object.assign( { id: 1, name: 'A', est: [] }, base ), Object.assign( { id: 2, name: 'B', est: [ 'hinged' ] }, base ) ];
	const a = { condition: 'ligament', instability: 'high', fit: 'any', b: 2500 };
	assert.deepStrictEqual( Scoring.rank( cfg, items2, a ).items.map( ( p ) => p.id ), [ 1 ] );
	assert.strictEqual( Scoring.isEstimated( items2[ 1 ], 'hinged' ), true );
	assert.strictEqual( Scoring.isEstimated( items2[ 0 ], 'hinged' ), false );
} );

test( 'estimated numbers earn no margin points', () => {
	const mk = ( est ) => item( 9, 9000, { speed: 16, weight: 200 }, { est } );
	const fact = Scoring.rank( config, [ mk( [] ) ], answers( { b: 35000 } ) ).items[ 0 ].rawScore;
	const guess = Scoring.rank( config, [ mk( [ 'weight' ] ) ], answers( { b: 35000 } ) ).items[ 0 ].rawScore;
	assert.ok( fact >= guess );
} );

test( 'a numeric hard rule with "verified": true rejects both null and estimated values', () => {
	const cfg = JSON.parse( JSON.stringify( config ) );
	const wStep = cfg.steps.filter( ( s ) => s.id === 'w' )[ 0 ];
	const wRule = wStep.rules.filter( ( r ) => r.field === 'weight' )[ 0 ];
	wRule.verified = true;

	const unknown = item( 1, 15000, { speed: 16, weight: null }, { est: [] } );
	const guessed = item( 2, 15000, { speed: 16, weight: 150 }, { est: [ 'weight' ] } );
	const verified = item( 3, 15000, { speed: 16, weight: 150 }, { est: [] } );
	const a = answers( { w: 130, b: 35000 } );

	assert.strictEqual( Scoring.evaluate( wRule, unknown, a ), false );
	assert.strictEqual( Scoring.evaluate( wRule, guessed, a ), false );
	assert.strictEqual( Scoring.evaluate( wRule, verified, a ), true );

	const rVerified = Scoring.rank( cfg, [ unknown, guessed, verified ], a );
	assert.strictEqual( rVerified.isFallback, false );
	assert.deepStrictEqual( ids( rVerified ), [ 3 ] );

	const rCompat = Scoring.rank( config, [ unknown ], a );
	assert.strictEqual( rCompat.isFallback, false );
	assert.deepStrictEqual( ids( rCompat ), [ 1 ] );
} );

test( 'ergometersykkel upright excludes spinning/recumbent, scores verified flywheel margin, and selects low-step note', () => {
	const bikeConfig = require( '../../modules/gear-picker/configs/ergometersykkel.json' );
	const bikeAnswers = {
		bike_type: 'upright',
		access: 'any',
		use: 'active',
		resistance: 'any',
		tech: 'none',
		w: 80,
		b: 10000,
	};

	const uprightLight = item( 10, 7000, {
		weight: 120,
		flywheel: 6,
		low_step: false,
		spinning: false,
		recumbent: false,
		magnetic: false,
		quiet: false,
		app: false,
	}, { est: [] } );
	const uprightHeavy = item( 11, 7000, {
		weight: 120,
		flywheel: 14,
		low_step: true,
		spinning: false,
		recumbent: false,
		magnetic: false,
		quiet: false,
		app: false,
	}, { est: [] } );
	const spinBike = item( 12, 7000, {
		weight: 120,
		flywheel: 18,
		low_step: false,
		spinning: true,
		recumbent: false,
		magnetic: false,
		quiet: false,
		app: false,
	}, { est: [] } );
	const recumbentBike = item( 13, 7000, {
		weight: 120,
		flywheel: 12,
		low_step: true,
		spinning: false,
		recumbent: true,
		magnetic: false,
		quiet: false,
		app: false,
	}, { est: [] } );

	const rUpright = Scoring.rank( bikeConfig, [ uprightLight, uprightHeavy, spinBike, recumbentBike ], bikeAnswers );
	assert.strictEqual( rUpright.isFallback, false );
	assert.deepStrictEqual( ids( rUpright ), [ 11, 10 ] );
	assert.ok( rUpright.items[ 0 ].rawScore > rUpright.items[ 1 ].rawScore );
	assert.ok( Math.abs( ( rUpright.items[ 0 ].rawScore - rUpright.items[ 1 ].rawScore ) - 5.2 ) < 1e-9 );
	assert.ok( rUpright.items[ 0 ].note.includes( '14 kg svinghjul' ) && ! /\{|\}/.test( rUpright.items[ 0 ].note ) );

	const rLowStep = Scoring.rank(
		bikeConfig,
		[ uprightHeavy ],
		Object.assign( {}, bikeAnswers, { access: 'low' } )
	);
	assert.strictEqual( rLowStep.isFallback, false );
	assert.ok( rLowStep.items[ 0 ].note.includes( 'lavt innsteg' ) && ! /\{|\}/.test( rLowStep.items[ 0 ].note ) );
} );

test( 'treadmill personalized winner note adapts to interval runners and user choices', () => {
	const runner = item( 20, 15000, {
		speed: 20,
		weight: 130,
		incline: 12,
		motor_incline: true,
		foldable: false,
		cushion: false,
		rehab: false,
		app: false,
		screen: false,
	}, { est: [] } );

	const rInterval = Scoring.rank(
		config,
		[ runner ],
		answers( { goal: 'interval', b: 20000 } )
	);
	assert.strictEqual( rInterval.isFallback, false );
	assert.ok( rInterval.items[ 0 ].note.includes( 'tøffe intervaller' ) );
	assert.ok( rInterval.items[ 0 ].note.includes( '20 km/t toppfart' ) );
	assert.ok( ! /\{|\}/.test( rInterval.items[ 0 ].note ) );
} );

test( 'treadmill criteria responsiveness: goal, space, tech and budget change winner and note', () => {
	const catalog = [
		item( 1, 5999, { speed: 12, weight: 100, motor_incline: false, foldable: true, app: true, screen: false }, { name: 'WalkPad', est: [] } ),
		item( 2, 27999, { speed: 20, weight: 159, incline: 15, motor_incline: true, foldable: true, app: true, screen: true, cushion: true }, { name: 'F80 ENT', est: [] } ),
		item( 3, 39999, { speed: 22, weight: 170, incline: 15, motor_incline: true, foldable: true, app: true, screen: true, cushion: true }, { name: 'F85 ENT', est: [] } ),
		item( 4, 59999, { speed: 25, weight: 180, incline: null, motor_incline: true, foldable: false, app: true, screen: true, cushion: true }, { name: 'Elite T 950', est: [] } ),
		item( 5, 63990, { speed: 22, weight: 205, incline: 15, motor_incline: true, foldable: false, app: true, screen: false, cushion: true }, { name: 'Spirit CT850+', est: [] } ),
	];

	const rScreenshot = Scoring.rank( config, catalog, { goal: 'interval', freq: 'heavy', cushion: 'standard', space: 'any', incline: 'yes', tech: 'screen', w: 90, b: 80000 } );
	const rFoldable = Scoring.rank( config, catalog, { goal: 'interval', freq: 'heavy', cushion: 'standard', space: 'foldable', incline: 'yes', tech: 'screen', w: 90, b: 80000 } );
	const rBudget = Scoring.rank( config, catalog, { goal: 'interval', freq: 'heavy', cushion: 'standard', space: 'any', incline: 'yes', tech: 'screen', w: 90, b: 30000 } );
	const rNoScreen = Scoring.rank( config, catalog, { goal: 'interval', freq: 'heavy', cushion: 'standard', space: 'any', incline: 'yes', tech: 'none', w: 90, b: 80000 } );
	const rWalker = Scoring.rank( config, catalog, { goal: 'walk', freq: 'light', cushion: 'standard', space: 'foldable', incline: 'no', tech: 'none', w: 70, b: 15000 } );

	assert.strictEqual( rScreenshot.items[ 0 ].id, 4 );
	assert.strictEqual( rFoldable.items[ 0 ].id, 3 );
	assert.strictEqual( rBudget.items[ 0 ].id, 2 );
	assert.strictEqual( rNoScreen.items[ 0 ].id, 5 );
	assert.strictEqual( rWalker.items[ 0 ].id, 1 );

	assert.ok( rFoldable.items[ 0 ].note.includes( 'sammenleggbar ramme' ) );
	assert.ok( rScreenshot.items[ 0 ].note.includes( 'fast ramme' ) );
	assert.ok( rBudget.items[ 0 ].note.includes( '20 km/t toppfart' ) );
	assert.ok( rWalker.items[ 0 ].note.includes( '12 km/t tilpasset rolig tempo' ) );
	[ rScreenshot, rFoldable, rBudget, rNoScreen, rWalker ].forEach( ( r ) => {
		r.items.forEach( ( p ) => assert.ok( ! /\{|\}/.test( p.note ), 'Unresolved token in note: ' + p.note ) );
	} );
} );

test( 'conditional margins: walk ignores extra speed and gentle ignores extra flywheel', () => {
	const slow = item( 1, 10000, { speed: 12, weight: 120, foldable: true }, { est: [] } );
	const fast = item( 2, 10000, { speed: 22, weight: 120, foldable: true }, { est: [] } );
	const rWalk = Scoring.rank( config, [ slow, fast ], answers( { goal: 'walk', freq: 'light', b: 15000 } ) );
	assert.strictEqual( rWalk.items[ 0 ].id, 1 );

	const bikeConfig = require( '../../modules/gear-picker/configs/ergometersykkel.json' );
	const fly8 = item( 3, 7000, { weight: 120, flywheel: 8, low_step: true, spinning: false, recumbent: false, magnetic: true, quiet: true, app: false }, { est: [] } );
	const fly16 = item( 4, 7000, { weight: 120, flywheel: 16, low_step: true, spinning: false, recumbent: false, magnetic: true, quiet: true, app: false }, { est: [] } );
	const rGentle = Scoring.rank( bikeConfig, [ fly8, fly16 ], { bike_type: 'upright', access: 'low', use: 'gentle', resistance: 'magnetic', tech: 'none', w: 80, b: 10000 } );
	assert.strictEqual( rGentle.items[ 0 ].rawScore, rGentle.items[ 1 ].rawScore );
} );

test( 'Scoring.whyPoints prioritizes matched choices, blocks estimated specs, and surfaces neutral caveats', () => {
	const fixedHeavy = item( 1, 27999, { speed: 20, weight: 159, incline: 15, motor_incline: true, foldable: true, app: true, screen: true, cushion: true }, { est: [] } );
	const why = Scoring.whyPoints( config, fixedHeavy, { goal: 'interval', freq: 'heavy', cushion: 'standard', space: 'any', incline: 'yes', tech: 'screen', w: 90, b: 30000 } );
	assert.strictEqual( why.length, 4 );
	assert.ok( why[ 0 ].t.includes( '20 km/t toppfart' ) );
	assert.ok( why[ 1 ].t.includes( '15 %' ) );
	assert.ok( why[ 2 ].t.includes( 'touchskjerm' ) );
	assert.strictEqual( why[ 3 ].neutral, true );
	assert.ok( why[ 3 ].t.includes( 'Sammenleggbar konstruksjon' ) );
	why.forEach( ( w ) => assert.ok( ! /\{|\}/.test( w.t ) ) );

	const estimatedOnly = item( 2, 20000, { speed: 20, weight: 150, incline: 15, motor_incline: true, foldable: false, screen: true }, { est: [ 'speed', 'screen' ] } );
	const whyEst = Scoring.whyPoints( config, estimatedOnly, { goal: 'interval', freq: 'light', space: 'any', incline: 'yes', tech: 'screen', w: 90, b: 25000 } );
	assert.ok( whyEst.every( ( w ) => ! w.t.includes( '20 km/t' ) && ! w.t.includes( 'touchskjerm' ) && ! /\{|\}/.test( w.t ) ) );
} );

test( 'alt_compare explains how runner-up products differ from the #1 recommendation', () => {
	const list = [
		item( 1, 59999, { speed: 25, weight: 180, incline: 10, motor_incline: true, foldable: false, app: true, screen: true }, { est: [] } ),
		item( 2, 39999, { speed: 22, weight: 170, incline: 15, motor_incline: true, foldable: true, app: true, screen: true }, { est: [] } ),
	];
	const r = Scoring.rank( config, list, { goal: 'interval', freq: 'heavy', cushion: 'standard', space: 'any', incline: 'yes', tech: 'screen', w: 90, b: 80000 } );
	assert.strictEqual( r.items[ 0 ].id, 1 );
	assert.ok( r.items[ 1 ].note.includes( 'Rimeligere alternativ' ) && r.items[ 1 ].note.includes( '20 000 kr' ) );
	assert.ok( ! /\{|\}/.test( r.items[ 1 ].note ) );
} );

test( 'knestotte and ankelstotte produce distinct personalized notes and whyPoints across profiles', () => {
	const kneeCfg = require( '../../modules/gear-picker/configs/knestotte.json' );
	const kneeItems = [
		{ id: 1, name: 'Sleeve', shop: 'Test', price: 299, old: 0, specs: { hinged: false, side_support: false, sleeve: true, patella: true, wrap: false }, est: [] },
		{ id: 2, name: 'WrapSide', shop: 'Test', price: 999, old: 0, specs: { hinged: false, side_support: true, sleeve: false, patella: false, wrap: true }, est: [] },
		{ id: 3, name: 'Hinged', shop: 'Test', price: 1899, old: 0, specs: { hinged: true, side_support: true, sleeve: false, patella: true, wrap: true }, est: [] },
	];
	const rk1 = Scoring.rank( kneeCfg, kneeItems, { condition: 'ligament', instability: 'high', fit: 'wrap', b: 2500 } );
	const rk2 = Scoring.rank( kneeCfg, kneeItems, { condition: 'patella', instability: 'none', fit: 'pull_on', b: 1000 } );
	assert.notStrictEqual( rk1.items[ 0 ].id, rk2.items[ 0 ].id );
	assert.notStrictEqual( rk1.items[ 0 ].note, rk2.items[ 0 ].note );
	assert.ok( rk2.items[ 0 ].note.includes( 'patella' ) && ! /\{|\}/.test( rk2.items[ 0 ].note ) );
	const kw1 = Scoring.whyPoints( kneeCfg, rk1.items[ 0 ], { condition: 'ligament', instability: 'high', fit: 'wrap', b: 2500 } );
	assert.ok( kw1.some( ( w ) => w.t.includes( 'Hengslede skinner' ) ) );

	const ankleCfg = require( '../../modules/gear-picker/configs/ankelstotte.json' );
	const ankleItems = [
		{ id: 1, name: 'Soft', shop: 'Test', price: 349, old: 0, specs: { shell: false, straps: false, inversion: false, sleeve: true }, est: [] },
		{ id: 2, name: 'Straps', shop: 'Test', price: 629, old: 0, specs: { shell: false, straps: true, inversion: true, sleeve: false }, est: [] },
		{ id: 3, name: 'Shell', shop: 'Test', price: 1499, old: 0, specs: { shell: true, straps: true, inversion: true, sleeve: false }, est: [] },
	];
	const ra1 = Scoring.rank( ankleCfg, ankleItems, { problem: 'chronic', strength: 'max', situation: 'sport', b: 3000 } );
	const ra2 = Scoring.rank( ankleCfg, ankleItems, { problem: 'daily', strength: 'light', situation: 'everyday', b: 800 } );
	assert.strictEqual( ra1.items[ 0 ].id, 3 );
	assert.strictEqual( ra2.items[ 0 ].id, 1 );
	assert.ok( ra1.items[ 0 ].note.includes( 'halvstiv skinne' ) );
	assert.ok( ra2.items[ 0 ].note.includes( 'elastisk kompresjon' ) );
	assert.ok( ! /\{|\}/.test( ra1.items[ 0 ].note ) && ! /\{|\}/.test( ra2.items[ 0 ].note ) );
} );

test( 'ergometersykkel comfort preset never falls back to a spinning bike when catalog only has spinners', () => {
	const bikeConfig = require( '../../modules/gear-picker/configs/ergometersykkel.json' );
	const spinnersOnly = [
		item( 1, 4999, { weight: 130, flywheel: 22, low_step: false, spinning: true, recumbent: false, magnetic: false, quiet: true, app: false }, { name: 'Racer 2.1 Spinningsykkel', est: [] } ),
		item( 2, 5999, { weight: 120, flywheel: 20, low_step: false, spinning: true, recumbent: false, magnetic: false, quiet: false, app: false }, { name: 'Racer 20 Spinningsykkel', est: [] } ),
	];
	const r = Scoring.rank( bikeConfig, spinnersOnly, { bike_type: 'upright', access: 'low', use: 'gentle', w: 80, b: 8000 } );
	assert.strictEqual( r.isFallback, true );
	assert.deepStrictEqual( r.items, [] );
} );

test( 'ergometersykkel fallback keeps bike_type and low_step, stretches budget, and reports over-budget gap', () => {
	const bikeConfig = require( '../../modules/gear-picker/configs/ergometersykkel.json' );
	const catalog = [
		item( 1, 4999, { weight: 130, flywheel: 22, low_step: false, spinning: true, recumbent: false, magnetic: false, quiet: true, app: false }, { name: 'Racer 2.1 Spinningsykkel', est: [] } ),
		item( 2, 5499, { weight: 110, flywheel: 6, low_step: true, spinning: false, recumbent: false, magnetic: true, quiet: true, app: false }, { name: 'Abilica Bike 20', est: [] } ),
		item( 3, 6499, { weight: 130, flywheel: 7, low_step: false, spinning: false, recumbent: false, magnetic: true, quiet: true, app: true }, { name: 'WinMag Cruise', est: [] } ),
	];
	const a = { bike_type: 'upright', access: 'low', use: 'gentle', w: 80, b: 5000 };
	const r = Scoring.rank( bikeConfig, catalog, a );
	assert.strictEqual( r.isFallback, true );
	assert.deepStrictEqual( ids( r ), [ 2 ] );
	assert.strictEqual( r.items[ 0 ].matchPercentage, 70 );
	assert.ok( r.items[ 0 ].note.includes( 'ligger 499 kr over maksbudsjettet på 5 000 kr' ), 'Expected gap note, got: ' + r.items[ 0 ].note );
	assert.ok( ! /\{|\}/.test( r.items[ 0 ].note ) );
	const whys = Scoring.whyPoints( bikeConfig, r.items[ 0 ], a );
	assert.ok( whys.some( ( w ) => w.neutral === true && w.t.includes( '499 kr over maksbudsjettet' ) ) );
} );

test( 'fallback sorts by matched hard rules and functional score before lower price while keeping flat 70%', () => {
	const pool = [
		item( 1, 14000, { speed: 16, weight: 130, motor_incline: false, foldable: false, screen: false, cushion: false }, { name: 'Bare14k', est: [] } ),
		item( 2, 16000, { speed: 16, weight: 130, motor_incline: true, foldable: true, screen: true, cushion: true }, { name: 'BetterMatch16k', est: [] } ),
	];
	const a = { goal: 'interval', freq: 'light', cushion: 'standard', space: 'foldable', incline: 'yes', tech: 'screen', w: 90, b: 20000 };
	const r = Scoring.rank( config, pool, a );
	assert.strictEqual( r.isFallback, true );
	assert.strictEqual( r.items[ 0 ].id, 2 );
	assert.strictEqual( r.items[ 0 ].matchPercentage, 70 );
	assert.ok( r.items[ 0 ].note.includes( 'lavere toppfart enn 18 km/t' ) );
	assert.ok( ! /\{|\}/.test( r.items[ 0 ].note ) );
	const whys = Scoring.whyPoints( config, r.items[ 0 ], a );
	assert.ok( whys.some( ( w ) => w.neutral === true && w.t.includes( 'lavere toppfart enn 18 km/t' ) ) );
} );

test( 'whyPoints suppresses pills that contradict forbidden fields in active hard rules', () => {
	const bikeConfig = require( '../../modules/gear-picker/configs/ergometersykkel.json' );
	const weirdItem = item( 99, 5000, { weight: 120, flywheel: 10, low_step: false, spinning: true, recumbent: false, magnetic: false, quiet: false, app: false }, { est: [] } );
	const whys = Scoring.whyPoints( bikeConfig, weirdItem, { bike_type: 'upright', access: 'any', use: 'gentle', resistance: 'any', tech: 'none', w: 80, b: 8000 } );
	assert.ok( whys.every( ( w ) => ! /Spinningsykkel/i.test( w.t ) ) );
} );

test( 'rank() returns totalMatched across the full pool even when items is capped at limit', () => {
	const many = [];
	for ( let i = 1; i <= 8; i++ ) {
		many.push( item( i, 10000 + i * 500, { speed: 16, weight: 130 } ) );
	}
	const r = Scoring.rank( config, many, answers( { b: 35000 } ) );
	assert.strictEqual( r.items.length, 4 );
	assert.strictEqual( r.totalMatched, 8 );
	assert.strictEqual( r.isFallback, false );
} );

test( 'countMatches() counts all matching products (> 4) without capping at limit', () => {
	const many = [];
	for ( let i = 1; i <= 10; i++ ) {
		many.push( item( i, 10000 + i * 500, { speed: 16, weight: 130 } ) );
	}
	const res = Scoring.countMatches( config, many, answers( { b: 35000 } ) );
	assert.deepStrictEqual( res, { count: 10, totalMatched: 10, isFallback: false, allOverBudget: false } );
} );

test( 'countMatches() with activeStepIds ignores unseen slider defaults (e.g. ankelstotte default budget on step 2)', () => {
	const ankleCfg = require( '../../modules/gear-picker/configs/ankelstotte.json' );
	const shellBrace = {
		id: 50,
		name: 'Halvstiv ankelskinne',
		shop: 'Test',
		price: 2900,
		old: 0,
		specs: { shell: true, straps: true, sleeve: false, inversion: true },
		est: [],
	};
	const a = { problem: 'sprain', strength: 'max', b: 1000 };

	const beforeBudget = Scoring.countMatches( ankleCfg, [ shellBrace ], a, [ 'problem', 'strength' ] );
	assert.deepStrictEqual( beforeBudget, { count: 1, totalMatched: 1, isFallback: false, allOverBudget: false } );

	const withBudget = Scoring.countMatches( ankleCfg, [ shellBrace ], a, [ 'problem', 'strength', 'situation', 'b' ] );
	assert.strictEqual( withBudget.isFallback, true );
	assert.strictEqual( withBudget.allOverBudget, true );
} );

test( 'baseValue() supports from.value fallback in margins', () => {
	const synth = {
		id: 'synth',
		label: 'Synth',
		limit: 4,
		steps: [
			{ id: 'b', type: 'slider', min: 100, max: 1000, step: 100, default: 1000, rules: [] },
		],
		fallback: [],
		scoring: {
			base: 70,
			fallback_score: 60,
			margins: [
				{ field: 'weight', from: { value: 100 }, per: 0.1, cap: 5 },
			],
		},
		notes: {},
	};
	const low = { id: 1, name: 'Low', shop: 'T', price: 500, old: 0, specs: { weight: 100 }, est: [] };
	const high = { id: 2, name: 'High', shop: 'T', price: 500, old: 0, specs: { weight: 140 }, est: [] };
	const r = Scoring.rank( synth, [ low, high ], { b: 1000 } );
	assert.strictEqual( r.items[ 0 ].id, 2 );
	assert.ok( Math.abs( r.items[ 0 ].rawScore - 74 ) < 1e-9 );
	assert.ok( Math.abs( r.items[ 1 ].rawScore - 70 ) < 1e-9 );
} );

test( 'all 14 picker configs schema: Gen 2 notes, balanced price_margin <= 5, no from.value margins, no dead steps', () => {
	const configDir = path.join( __dirname, '../../modules/gear-picker/configs' );
	const files = fs.readdirSync( configDir ).filter( ( f ) => f.endsWith( '.json' ) && ! f.endsWith( '_enriched.json' ) ).sort();
	assert.strictEqual( files.length, 14, 'Expected 14 picker config files, got ' + files.length );
	files.forEach( ( file ) => {
		const cfg = JSON.parse( fs.readFileSync( path.join( configDir, file ), 'utf8' ) );
		if ( cfg.scoring && cfg.scoring.price_margin ) {
			assert.ok( cfg.scoring.price_margin.factor <= 5, file + ' price_margin too high' );
		}
		( ( cfg.scoring && cfg.scoring.margins ) || [] ).forEach( ( m ) => {
			assert.strictEqual( m.from && m.from.value, undefined, file + ' margin ' + m.field + ' must not use from.value' );
		} );
		( cfg.steps || [] ).forEach( ( st ) => {
			if ( st.type === 'choice' ) {
				const hasLogic = ( st.options || [] ).some( ( o ) => ( o.require && o.require.length ) || ( o.bonus && o.bonus.length ) );
				assert.ok( hasLogic, file + ' dead choice step: ' + st.id );
			}
		} );
		assert.ok( cfg.notes && cfg.notes.personalize, file + ' missing notes.personalize' );
		assert.ok( Array.isArray( cfg.notes.why_rules ) && cfg.notes.why_rules.length > 0, file + ' missing notes.why_rules' );
		assert.ok( Array.isArray( cfg.notes.alt_compare ) && cfg.notes.alt_compare.length > 0, file + ' missing notes.alt_compare' );
		assert.ok( Array.isArray( cfg.notes.gap_rules ) && cfg.notes.gap_rules.length > 0, file + ' missing notes.gap_rules' );
		assert.ok( typeof cfg.notes.fallback_notice === 'string' && cfg.notes.fallback_notice.length > 0, file + ' missing fallback_notice' );
	} );
} );

test( 'balanse: goal step (rehab vs core) changes winner over lower price and produces personalized note & whyPoints', () => {
	const cfg = require( '../../modules/gear-picker/configs/balanse.json' );
	const list = [
		{ id: 1, name: 'Billig Brett', shop: 'T', price: 299, old: 0, specs: { weight: 100, bosu: false, board: true, pad: false, nonslip: false }, est: [] },
		{ id: 2, name: 'Myk Pute Antiskli', shop: 'T', price: 699, old: 0, specs: { weight: 140, bosu: false, board: false, pad: true, nonslip: true }, est: [] },
		{ id: 3, name: 'BOSU Pro', shop: 'T', price: 1899, old: 0, specs: { weight: 160, bosu: true, board: false, pad: false, nonslip: true }, est: [] },
	];

	const rRehab = Scoring.rank( cfg, list, { equipment_type: 'any', goal: 'rehab', b: 2500 } );
	assert.strictEqual( rRehab.items[ 0 ].id, 2 );
	assert.ok( rRehab.items[ 0 ].note.includes( 'trygg opptrening' ) && ! /\{|\}/.test( rRehab.items[ 0 ].note ) );
	assert.ok( Scoring.whyPoints( cfg, rRehab.items[ 0 ], { equipment_type: 'any', goal: 'rehab', b: 2500 } ).length > 0 );

	const rCore = Scoring.rank( cfg, list, { equipment_type: 'any', goal: 'core', b: 2500 } );
	assert.strictEqual( rCore.items[ 0 ].id, 3 );
	assert.ok( rCore.items[ 0 ].note.includes( 'kjernestyrke og stabilitet' ) && ! /\{|\}/.test( rCore.items[ 0 ].note ) );
} );

test( 'ellipsetrener: stride margin and use/drive choices beat cheaper basic model, with personalized note and alt_compare', () => {
	const cfg = require( '../../modules/gear-picker/configs/ellipsetrener.json' );
	assert.ok( ! cfg.specs.front_drive.keywords.includes( 'foran' ) );
	const list = [
		{ id: 1, name: 'Basis Ellipse', shop: 'T', price: 9000, old: 0, specs: { weight: 120, stride: 46, flywheel: 11, front_drive: false, magnetic: false, incline: false, foldable: false, app: false }, est: [] },
		{ id: 2, name: 'Pro Front Drive', shop: 'T', price: 16000, old: 0, specs: { weight: 150, stride: 51, flywheel: 14, front_drive: true, magnetic: true, incline: true, foldable: false, app: true }, est: [] },
	];
	const a = { use: 'heavy', drive: 'any', space: 'any', tech: 'none', w: 80, b: 20000 };
	const r = Scoring.rank( cfg, list, a );
	assert.strictEqual( r.items[ 0 ].id, 2 );
	assert.ok( r.items[ 0 ].note.includes( '51 cm steglengde' ) && ! /\{|\}/.test( r.items[ 0 ].note ) );
	assert.ok( r.items[ 1 ].note.includes( '7 000 kr' ) && ! /\{|\}/.test( r.items[ 1 ].note ) );
} );

test( 'pedaltrener: drive_type=manual excludes electric models, magnetic wins over cheaper basic model, personalized note works', () => {
	const cfg = require( '../../modules/gear-picker/configs/pedaltrener.json' );
	assert.ok( ! cfg.specs.arms_legs.keywords.includes( 'bord' ) );
	const list = [
		{ id: 1, name: 'Enkel Manuell', shop: 'T', price: 499, old: 0, specs: { electric: false, magnetic: false, display: false, foldable: false, arms_legs: false }, est: [] },
		{ id: 2, name: 'Magnetisk Manuell', shop: 'T', price: 1199, old: 0, specs: { electric: false, magnetic: true, display: true, foldable: true, arms_legs: false }, est: [] },
		{ id: 3, name: 'Motorisert Senior', shop: 'T', price: 1999, old: 0, specs: { electric: true, magnetic: false, display: true, foldable: false, arms_legs: true }, est: [] },
	];
	const a = { drive_type: 'manual', usage: 'any', storage: 'any', b: 2500 };
	const r = Scoring.rank( cfg, list, a );
	assert.deepStrictEqual( ids( r ), [ 2, 1 ] );
	assert.ok( r.items[ 0 ].note.includes( 'stillegående magnetmotstand' ) && ! /\{|\}/.test( r.items[ 0 ].note ) );
} );

test( 'romaskin: goal/resistance choices drive ranking over lower price, no "romfølelse" typo, personalized note works', () => {
	const raw = fs.readFileSync( path.join( __dirname, '../../modules/gear-picker/configs/romaskin.json' ), 'utf8' );
	assert.ok( ! raw.includes( 'romfølelse' ) );
	assert.ok( ! raw.includes( 'luftrormaskin' ) );
	assert.ok( ! raw.includes( 'vannrormaskin' ) );
	const cfg = JSON.parse( raw );
	const list = [
		{ id: 1, name: 'Billig Magnet', shop: 'T', price: 3999, old: 0, specs: { weight: 110, magnetic: true, air: false, water: false, quiet: false, foldable: false, app: false, screen: false }, est: [] },
		{ id: 2, name: 'Stille Vann', shop: 'T', price: 11990, old: 0, specs: { weight: 150, magnetic: false, air: false, water: true, quiet: true, foldable: true, app: true, screen: false }, est: [] },
	];
	const a = { goal: 'cardio', resistance: 'any', noise: 'quiet', space: 'any', tech: 'none', w: 85, b: 15000 };
	const r = Scoring.rank( cfg, list, a );
	assert.strictEqual( r.items[ 0 ].id, 2 );
	assert.ok( r.items[ 0 ].note.includes( 'naturlig vannmotstand' ) && ! /\{|\}/.test( r.items[ 0 ].note ) );
} );

test( 'skaansom-kondisjon: posture=standing requires whole_body (excludes seated bike), personalized note works', () => {
	const cfg = require( '../../modules/gear-picker/configs/skaansom-kondisjon.json' );
	const list = [
		{ id: 1, name: 'Sittesykkel', shop: 'T', price: 5999, old: 0, specs: { weight: 130, low_step: true, back_support: true, magnetic: true, no_impact: true, whole_body: false }, est: [] },
		{ id: 2, name: 'Ellipsetrener Comfort', shop: 'T', price: 9999, old: 0, specs: { weight: 140, low_step: false, back_support: false, magnetic: true, no_impact: true, whole_body: true }, est: [] },
	];
	const a = { posture: 'standing', joint_focus: 'knees', w: 80, b: 15000 };
	const r = Scoring.rank( cfg, list, a );
	assert.strictEqual( r.isFallback, false );
	assert.deepStrictEqual( ids( r ), [ 2 ] );
	assert.ok( r.items[ 0 ].note.includes( 'støtfri helkroppstrening' ) && ! /\{|\}/.test( r.items[ 0 ].note ) );
} );

test( 'kneboystativ: keyword fixes, max_load margin + choices beat cheaper basic rack, personalized note & alt_compare', () => {
	const cfg = require( '../../modules/gear-picker/configs/kneboystativ.json' );
	assert.ok( ! cfg.specs.pulley.keywords.includes( 'lat' ) );
	assert.ok( ! cfg.specs.power_rack.keywords.includes( 'bur' ) );
	const list = [
		{ id: 1, name: 'Enkelt Stativ', shop: 'T', price: 3000, old: 0, specs: { max_load: 150, power_rack: false, pullup_bar: false, spotter_arms: false, pulley: false, foldable: false }, est: [] },
		{ id: 2, name: 'Pro Power Rack', shop: 'T', price: 7500, old: 0, specs: { max_load: 400, power_rack: true, pullup_bar: true, spotter_arms: true, pulley: true, foldable: false }, est: [] },
	];
	const a = { rack_type: 'any', features: 'any', safety: 'any', b: 10000 };
	const r = Scoring.rank( cfg, list, a );
	assert.strictEqual( r.items[ 0 ].id, 2 );
	assert.ok( r.items[ 0 ].note.includes( 'Power Rack' ) && ! /\{|\}/.test( r.items[ 0 ].note ) );
	assert.ok( Scoring.whyPoints( cfg, r.items[ 0 ], a ).some( ( w ) => w.t.includes( '400 kg' ) ) );
	assert.ok( r.items[ 1 ].note.includes( '4 500 kr' ) && ! /\{|\}/.test( r.items[ 1 ].note ) );
} );

test( 'manualer: removes spinlock/justerbar false positives, heavy quick-adjust wins over cheaper model, personalized note works', () => {
	const cfg = require( '../../modules/gear-picker/configs/manualer.json' );
	assert.ok( ! cfg.specs.quick_adjust.keywords.includes( 'spinlock' ) );
	assert.ok( ! cfg.specs.quick_adjust.keywords.includes( 'justerbar' ) );
	const list = [
		{ id: 1, name: 'Basis 30kg', shop: 'T', price: 4500, old: 0, specs: { max_weight: 30, pair: false, quick_adjust: true, stand_included: false, compact: false }, est: [] },
		{ id: 2, name: 'Pro Dial 40kg Par', shop: 'T', price: 8500, old: 0, specs: { max_weight: 40, pair: true, quick_adjust: true, stand_included: true, compact: true }, est: [] },
	];
	const a = { level: 'heavy', adjust: 'quick', set_type: 'any', b: 12000 };
	const r = Scoring.rank( cfg, list, a );
	assert.strictEqual( r.items[ 0 ].id, 2 );
	assert.ok( r.items[ 0 ].note.includes( 'tung styrke' ) && ! /\{|\}/.test( r.items[ 0 ].note ) );
	assert.ok( Scoring.whyPoints( cfg, r.items[ 0 ], a ).length > 0 );
} );

test( 'multigym: removes kneboy false positive from smith, stack_weight margin beats cheaper model, personalized note uses user_weight cleanly', () => {
	const cfg = require( '../../modules/gear-picker/configs/multigym.json' );
	assert.ok( ! cfg.specs.smith.keywords.includes( 'knebøy' ) );
	const list = [
		{ id: 1, name: 'Basis Gym 50', shop: 'T', price: 9000, old: 0, specs: { stack_weight: 50, user_weight: 100, cable_pulley: true, leg_press: false, smith: false, compact: false }, est: [] },
		{ id: 2, name: 'Pro Gym 95', shop: 'T', price: 18000, old: 0, specs: { stack_weight: 95, user_weight: 150, cable_pulley: true, leg_press: true, smith: true, compact: false }, est: [] },
	];
	const a = { goal: 'allround', space: 'any', w: 90, b: 25000 };
	const r = Scoring.rank( cfg, list, a );
	assert.strictEqual( r.items[ 0 ].id, 2 );
	assert.ok( r.items[ 0 ].note.includes( '95 kg vektmagasin' ) && ! /\{|\}/.test( r.items[ 0 ].note ) );
	assert.ok( Scoring.whyPoints( cfg, r.items[ 0 ], a ).length > 0 );
} );

test( 'treningsbenk: max_load margin + load=heavy beat cheaper bench, personalized note & alt_compare work', () => {
	const cfg = require( '../../modules/gear-picker/configs/treningsbenk.json' );
	const list = [
		{ id: 1, name: 'Billig Benk 250', shop: 'T', price: 1500, old: 0, specs: { max_load: 250, adjustable: true, decline: false, foldable: false, wheels: false }, est: [] },
		{ id: 2, name: 'Kraftbenk 350', shop: 'T', price: 3200, old: 0, specs: { max_load: 350, adjustable: true, decline: true, foldable: false, wheels: true }, est: [] },
	];
	const a = { bench_type: 'adjustable', load: 'heavy', space: 'any', b: 5000 };
	const r = Scoring.rank( cfg, list, a );
	assert.strictEqual( r.items[ 0 ].id, 2 );
	assert.ok( r.items[ 0 ].note.includes( '350 kg' ) && ! /\{|\}/.test( r.items[ 0 ].note ) );
	assert.ok( r.items[ 1 ].note.includes( '1 700 kr' ) && ! /\{|\}/.test( r.items[ 1 ].note ) );
} );

test( 'rehab-guide: typo fixed and personalized note, whyPoints, and alt_compare render cleanly', () => {
	const raw = fs.readFileSync( path.join( __dirname, '../../modules/gear-picker/configs/rehab-guide.json' ), 'utf8' );
	assert.ok( ! raw.includes( 'ømte' ) );
	assert.ok( ! raw.includes( 'Leddbandstøtte' ) );
	const cfg = JSON.parse( raw );
	const list = [
		{ id: 1, name: 'Knebandasje', shop: 'T', price: 399, old: 0, specs: { weight: null, support: true, pedal: false, balance: false, massage: false, cushion: false, heat_cold: false, area_knee: true, area_back: false, area_ankle: false, area_shoulder: false, resistance: false }, est: [] },
		{ id: 2, name: 'Knestøtte Gel', shop: 'T', price: 699, old: 0, specs: { weight: null, support: true, pedal: false, balance: false, massage: false, cushion: true, heat_cold: true, area_knee: true, area_back: false, area_ankle: false, area_shoulder: false, resistance: false }, est: [] },
	];
	const a = { goal: 'support', area: 'knee', situation: 'daily', w: 80, b: 1200 };
	const r = Scoring.rank( cfg, list, a );
	assert.strictEqual( r.isFallback, false );
	assert.ok( r.items[ 0 ].note.includes( 'målrettet leddstøtte' ) && ! /\{|\}/.test( r.items[ 0 ].note ) );
	assert.ok( Scoring.whyPoints( cfg, r.items[ 0 ], a ).length > 0 );
	assert.ok( r.items[ 1 ].note && ! /\{|\}/.test( r.items[ 1 ].note ) );
} );

test( 'profile-normalized matchPercentage scores ideal normal-profile treadmill >= 93 and sparse lower (84..89)', () => {
	const ideal = item( 1, 14000, { speed: 20, weight: 160, incline: 12, motor_incline: true, foldable: true, cushion: true, app: true, screen: false }, { est: [] } );
	const sparse = item( 2, 14000, { speed: 16, weight: 120, foldable: true }, { est: [ 'speed', 'weight', 'foldable' ] } );
	const normalAns = answers( { goal: 'run', freq: 'active', cushion: 'standard', space: 'foldable', incline: 'no', tech: 'none', w: 80, b: 18000 } );
	const r = Scoring.rank( config, [ ideal, sparse ], normalAns );
	assert.strictEqual( r.items[ 0 ].id, 1 );
	assert.ok( r.items[ 0 ].matchPercentage >= 93 && r.items[ 0 ].matchPercentage <= 99, 'Expected ideal >= 93, got ' + r.items[ 0 ].matchPercentage );
	assert.ok( r.items[ 1 ].matchPercentage >= 84 && r.items[ 1 ].matchPercentage <= 89, 'Expected sparse 84..89, got ' + r.items[ 1 ].matchPercentage );
	assert.ok( r.items[ 0 ].matchPercentage > r.items[ 1 ].matchPercentage );
} );

test( 'sparse item without verified reasons keeps personalized context and budget note', () => {
	const sparse = item( 1, 14000, {}, { est: [ 'speed', 'weight' ] } );
	const r = Scoring.rank( config, [ sparse ], answers( { goal: 'run', freq: 'active', space: 'any', incline: 'no', tech: 'none', b: 18000 } ) );
	assert.strictEqual( r.isFallback, false );
	assert.ok( r.items[ 0 ].note.includes( 'regelmessig løping' ), 'Expected context in sparse note: ' + r.items[ 0 ].note );
	assert.ok( r.items[ 0 ].note.includes( '4 000 kr' ), 'Expected budget tail in sparse note: ' + r.items[ 0 ].note );
} );

test( 'alt_compare deduplicates repeated rules across runner-up cards', () => {
	const list = [
		item( 1, 59999, { speed: 25, weight: 180, incline: 10, motor_incline: true, foldable: false, app: true, screen: true }, { est: [] } ),
		item( 2, 39999, { speed: 22, weight: 170, incline: 15, motor_incline: true, foldable: true, app: true, screen: true }, { est: [] } ),
		item( 3, 29999, { speed: 20, weight: 160, incline: 12, motor_incline: true, foldable: true, app: true, screen: true }, { est: [] } ),
	];
	const r = Scoring.rank( config, list, { goal: 'interval', freq: 'heavy', cushion: 'standard', space: 'any', incline: 'yes', tech: 'screen', w: 90, b: 80000 } );
	assert.strictEqual( r.items.length, 3 );
	assert.ok( r.items[ 1 ].note.includes( 'Rimeligere alternativ' ) );
	assert.ok( ! r.items[ 2 ].note.includes( 'Rimeligere alternativ' ), 'Expected distinct alt_compare on #3, got: ' + r.items[ 2 ].note );
} );

test( 'all 14 configs have zero context/reason echoes and zero robotic "vektmargin for" strings', () => {
	const dir = path.join( __dirname, '../../modules/gear-picker/configs' );
	const files = fs.readdirSync( dir ).filter( ( f ) => f.endsWith( '.json' ) && ! f.endsWith( '_enriched.json' ) );
	files.forEach( ( f ) => {
		const raw = fs.readFileSync( path.join( dir, f ), 'utf8' );
		assert.ok( ! raw.includes( 'vektmargin for' ), f + ' still contains robotic "vektmargin for"' );
		const cfg = JSON.parse( raw );
		const p = ( cfg.notes && cfg.notes.personalize ) || {};
		( p.context_parts || [] ).forEach( ( c ) => {
			( p.reasons || [] ).forEach( ( r ) => {
				const ct = c.text.toLowerCase();
				const rt = r.text.toLowerCase();
				const overlap = ct === rt || ( ct.length > 10 && rt.includes( ct ) ) || ( rt.length > 10 && ct.includes( rt ) );
				assert.ok( ! overlap, f + ' echo: "' + c.text + '" <-> "' + r.text + '"' );
			} );
		} );
	} );
} );

test( 'ankelstotte achilles profile never claims inversion sprain protection', () => {
	const ankleCfg = require( '../../modules/gear-picker/configs/ankelstotte.json' );
	const ankle = { id: 1, name: 'Ankel', shop: 'Test', price: 699, old: 0, specs: { shell: false, straps: true, inversion: true, sleeve: true }, est: [] };
	const r = Scoring.rank( ankleCfg, [ ankle ], { problem: 'achilles', strength: 'any', situation: 'everyday', b: 1000 } );
	assert.strictEqual( r.isFallback, false );
	assert.ok( ! r.items[ 0 ].note.includes( 'sikring mot nye vridninger' ), 'Achilles note should not mention sprain protection: ' + r.items[ 0 ].note );
} );

console.log( n + ' passed' );
