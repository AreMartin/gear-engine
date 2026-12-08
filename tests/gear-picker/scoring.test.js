/**
 * Gear picker scoring tests. Run with: node tests/gear-picker/scoring.test.js
 */
const assert = require( 'assert' );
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

test( 'shop bias favors Treningspartner and penalises Maxa', () => {
	const score = ( shop ) => Scoring.rank( config, [ item( 1, 12000, {}, { shop } ) ], answers() ).items[ 0 ].rawScore;
	assert.ok( Math.abs( score( 'Treningspartner' ) - score( 'Annen' ) - 3.5 ) < 1e-9 );
	assert.ok( Math.abs( score( 'Annen' ) - score( 'Maxa' ) - 2 ) < 1e-9 );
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

test( 'a Treningspartner product is featured when available', () => {
	const many = [];
	for ( let i = 1; i <= 6; i++ ) {
		many.push( item( i, 6000 + i * 500, {} ) );
	}
	many.push( item( 99, 20000, { weight: 120 }, { shop: 'Treningspartner' } ) );
	const r = Scoring.rank( config, many.map( ( p ) => ( p.id === 99 ? p : Object.assign( p, { shop: 'Maxa' } ) ) ), answers( { b: 25000 } ) );
	assert.ok( r.items.some( ( p ) => p.shop === 'Treningspartner' ) );
	assert.strictEqual( r.items.length, 4 );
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
	assert.deepStrictEqual( r, { items: [], isFallback: true } );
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

console.log( n + ' passed' );
