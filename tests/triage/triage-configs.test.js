/**
 * Triage config tests. Run with: node tests/triage/triage-configs.test.js
 *
 * 1. Every config is structurally sound (rules, scoring, visibleIf, option ids exist).
 * 2. Clinical vignettes verify rule precedence, weighted scoring, confidence and differentials.
 * 3. Clinical code sanity checks guard against known ICPC-2 / ICD-10 errors.
 * 4. Every diagnosis is reachable from the UI answers.
 */
const assert = require( 'assert' );
const fs = require( 'fs' );
const path = require( 'path' );
const Rules = require( '../../modules/triage/assets/js/triage-rules.js' );

const configsDir = path.join( __dirname, '../../modules/triage/configs' );
let failures = 0;

function check( name, fn ) {
	try {
		fn();
		console.log( 'PASS ' + name );
	} catch ( e ) {
		failures++;
		console.log( 'FAIL ' + name + '\n     ' + e.message );
	}
}

function collectFields( cond, out ) {
	if ( cond.all ) { cond.all.forEach( ( c ) => collectFields( c, out ) ); }
	else if ( cond.any ) { cond.any.forEach( ( c ) => collectFields( c, out ) ); }
	else if ( cond.not ) { collectFields( cond.not, out ); }
	else { out.push( cond ); }
	return out;
}

fs.readdirSync( configsDir ).filter( ( f ) => f.endsWith( '.json' ) ).forEach( ( file ) => {
	const config = JSON.parse( fs.readFileSync( path.join( configsDir, file ), 'utf8' ) );

	check( file + ': structure', () => {
		assert( config.diagnoses[ config.defaultDiagnosis ], 'default diagnosis missing' );
		const stepIds = config.steps.map( ( s ) => s.id );
		assert.strictEqual( new Set( stepIds ).size, stepIds.length, 'duplicate step ids' );
		const checkCondition = ( label, cond ) => {
			collectFields( cond, [] ).forEach( ( c ) => {
				const step = config.steps.find( ( s ) => s.id === c.field );
				assert( step, label + ' uses unknown field ' + c.field );
				if ( step.options && c.value !== undefined ) {
					[].concat( c.value ).forEach( ( v ) => {
						assert( step.options.some( ( o ) => o.id === v ), label + ' unknown option ' + v + ' for ' + c.field );
					} );
				}
			} );
		};
		config.steps.forEach( ( step ) => {
			if ( step.visibleIf ) {
				checkCondition( 'visibleIf on ' + step.id, step.visibleIf );
			}
		} );
		config.rules.forEach( ( rule ) => {
			assert( config.diagnoses[ rule.diagnosis ], 'rule targets unknown diagnosis ' + rule.diagnosis );
			checkCondition( 'rule ' + rule.diagnosis, rule.when );
		} );
		if ( config.scoring ) {
			assert( Array.isArray( config.scoring ), 'scoring must be an array' );
			config.scoring.forEach( ( entry ) => {
				assert( config.diagnoses[ entry.diagnosis ], 'scoring targets unknown diagnosis ' + entry.diagnosis );
				assert( Array.isArray( entry.criteria ), 'scoring criteria missing for ' + entry.diagnosis );
				if ( entry.required ) {
					checkCondition( 'scoring.required ' + entry.diagnosis, entry.required );
				}
				entry.criteria.forEach( ( crit ) => {
					assert.strictEqual( typeof crit.weight, 'number', 'criterion weight must be numeric for ' + entry.diagnosis );
					checkCondition( 'scoring.criterion ' + entry.diagnosis, crit.when );
				} );
			} );
		}
		Object.keys( config.defaultAnswers ).forEach( ( k ) => {
			assert( stepIds.includes( k ), 'defaultAnswers key without step: ' + k );
		} );
		Object.entries( config.diagnoses ).forEach( ( [ id, d ] ) => {
			[ 'title', 'category', 'severity', 'patientDesc', 'clinicalHypothesis', 'icpc2', 'icd10' ].forEach( ( k ) => {
				assert( d[ k ], id + ' missing ' + k );
			} );
		} );
	} );
} );

/**
 * Walks the cartesian product of answers the UI can produce.
 * Singles: null plus every option. Multis: [], exclusive none, and every subset of real options
 * (or the given `multiOverride` values). Steps listed in `ignore` stay at their defaults.
 */
function walkAnswers( config, ignore, multiOverride, callback ) {
	const isNone = ( o ) => o === 'ingen' || o === 'none';
	const values = ( step, answers ) => {
		if ( ignore.includes( step.id ) ) { return [ config.defaultAnswers[ step.id ] ]; }
		if ( step.visibleIf && ! Rules.matches( step.visibleIf, answers ) ) { return [ config.defaultAnswers[ step.id ] ]; }
		if ( step.type === 'slider' ) { return [ 5 ]; }
		if ( step.type === 'single' ) { return [ null, ...step.options.map( ( o ) => o.id ) ]; }
		if ( multiOverride[ step.id ] ) { return multiOverride[ step.id ]; }
		const real = step.options.map( ( o ) => o.id ).filter( ( o ) => ! isNone( o ) );
		const none = step.options.map( ( o ) => o.id ).find( isNone );
		const sets = none ? [ [], [ none ] ] : [ [] ];
		for ( let mask = 1; mask < 1 << real.length; mask++ ) {
			sets.push( real.filter( ( _, i ) => mask & ( 1 << i ) ) );
		}
		return sets;
	};

	let count = 0;
	const walk = ( i, answers ) => {
		if ( i === config.steps.length ) {
			callback( answers );
			count++;
			return;
		}
		values( config.steps[ i ], answers ).forEach( ( v ) => walk( i + 1, Object.assign( {}, answers, { [ config.steps[ i ].id ]: v } ) ) );
	};
	walk( 0, {} );
	return count;
}

function loadConfig( region ) {
	return JSON.parse( fs.readFileSync( path.join( configsDir, region + '.json' ), 'utf8' ) );
}

function testVignette( region, name, answers, expectedId, expectedSeverity ) {
	check( region + ' vignette: ' + name, () => {
		const config = loadConfig( region );
		const fullAnswers = Object.assign( {}, config.defaultAnswers, answers );
		const gotId = Rules.resolveDiagnosis( config, fullAnswers );
		assert.strictEqual( gotId, expectedId, 'expected ' + expectedId + ', got ' + gotId );
		if ( expectedSeverity ) {
			assert.strictEqual(
				config.diagnoses[ gotId ].severity,
				expectedSeverity,
				'expected severity ' + expectedSeverity + ', got ' + config.diagnoses[ gotId ].severity
			);
		}
	} );
}

// Clinical vignettes across all 7 regions.
testVignette( 'rygg', '68yo gradual staa_gaa radiating below knee -> spinal_stenosis', { age: 'over55', onset: 'gradvis', radiation: 'forbi_kneet', pain_behavior: [ 'staa_gaa' ], redFlags: [ 'ingen' ] }, 'spinal_stenosis', 'Lav' );
testVignette( 'rygg', '35yo radiating below knee -> sciatica', { age: '20-55', onset: 'gradvis', radiation: 'forbi_kneet', pain_behavior: [ 'sitte_boye' ], redFlags: [ 'ingen' ] }, 'sciatica', 'Moderat' );
testVignette( 'rygg', 'cauda equina red flag -> cauda_equina (Kritisk)', { redFlags: [ 'cauda' ] }, 'cauda_equina', 'Kritisk' );
testVignette( 'rygg', 'acute lift -> acute_lumbago', { age: '20-55', onset: 'akutt_loft', radiation: 'ingen', redFlags: [ 'ingen' ] }, 'acute_lumbago', 'Lav' );
testVignette( 'rygg', '30yo gradual morning stiffness ultra_acute -> unspecific_lbp (not inflammatory)', { age: '20-55', onset: 'gradvis', duration: 'ultra_acute', pain_behavior: [ 'morgen' ], redFlags: [ 'ingen' ] }, 'unspecific_lbp', 'Lav' );
testVignette( 'rygg', '30yo gradual morning stiffness chronic -> inflammatory_back_pain', { age: '20-55', onset: 'gradvis', duration: 'chronic', pain_behavior: [ 'morgen' ], redFlags: [ 'ingen' ] }, 'inflammatory_back_pain', 'Moderat' );

testVignette( 'skulder', 'acute out_of_socket + weakness -> acute_cuff_tear (Høy)', { age: 'over55', onset: 'acute', trauma_details: [ 'out_of_socket' ], functional_loss: [ 'weakness' ], red_flags: [ 'none' ] }, 'acute_cuff_tear', 'Høy' );
testVignette( 'skulder', 'acute out_of_socket without weakness -> instability', { age: 'under30', onset: 'acute', trauma_details: [ 'out_of_socket' ], functional_loss: [ 'none' ], red_flags: [ 'none' ] }, 'instability', 'Moderat' );
testVignette( 'skulder', '25yo acute stiffness -> NOT frozen_shoulder', { age: 'under30', onset: 'acute', functional_loss: [ 'stiffness' ], location: [ 'lateral' ], red_flags: [ 'none' ] }, 'non_specific', 'Lav' );
testVignette( 'skulder', '45yo gradual stiffness -> frozen_shoulder', { age: '30-55', onset: 'gradual', functional_loss: [ 'stiffness' ], red_flags: [ 'none' ] }, 'frozen_shoulder', 'Moderat' );
testVignette( 'skulder', 'over55 gradual stiffness -> osteoarthritis', { age: 'over55', onset: 'gradual', functional_loss: [ 'stiffness' ], red_flags: [ 'none' ] }, 'osteoarthritis', 'Lav' );

testVignette( 'hofte', 'saddle numbness -> cauda_equina (Kritisk)', { red_flags: [ 'saddle' ] }, 'cauda_equina', 'Kritisk' );
testVignette( 'hofte', 'fever red flag -> medical_referral (Høy)', { red_flags: [ 'fever' ] }, 'medical_referral', 'Høy' );
testVignette( 'hofte', 'over60 gradual groin without stiff -> hip_osteoarthritis', { age: 'over60', onset: 'gradual', location: [ 'groin' ], symptoms: [ 'none' ], red_flags: [ 'none' ] }, 'hip_osteoarthritis', 'Lav' );
testVignette( 'hofte', 'under40 gradual groin with clicking -> fai', { age: 'under40', onset: 'gradual', location: [ 'groin' ], symptoms: [ 'clicking' ], red_flags: [ 'none' ] }, 'fai', 'Moderat' );

testVignette( 'kne', '18-50 gradual jumping -> patellar_tendinopathy', { age: '18-50', onset: 'gradual', symptoms: [ 'jumping' ], red_flags: [ 'none' ] }, 'patellar_tendinopathy', 'Lav' );
testVignette( 'kne', 'under18 gradual jumping -> apophysitis', { age: 'under18', onset: 'gradual', symptoms: [ 'jumping' ], red_flags: [ 'none' ] }, 'apophysitis', 'Lav' );
testVignette( 'kne', 'over50 gradual front without morning_stiff or inner -> pfps', { age: 'over50', onset: 'gradual', location: [ 'front' ], symptoms: [ 'stairs' ], red_flags: [ 'none' ] }, 'pfps', 'Lav' );
testVignette( 'kne', 'over50 gradual inner -> osteoarthritis', { age: 'over50', onset: 'gradual', location: [ 'inner' ], symptoms: [ 'none' ], red_flags: [ 'none' ] }, 'osteoarthritis', 'Lav' );

testVignette( 'fot-ankel', 'spontaneous big_toe_attack without forefoot -> gout_suspected', { onset: 'acute_spontaneous', location: [ 'none' ], symptoms: [ 'big_toe_attack' ], red_flags: [ 'none' ] }, 'gout_suspected', 'Moderat' );
testVignette( 'fot-ankel', 'acute twist ankle_outer -> ankle_sprain', { onset: 'acute_twist', location: [ 'ankle_outer' ], weight_bearing: 'limp', red_flags: [ 'none' ] }, 'ankle_sprain', 'Lav' );

testVignette( 'nakke', 'painless arm_weakness without radiation -> radiculopathy_deficit (Høy)', { onset: 'gradual', radiation: 'none', symptoms: [ 'arm_weakness' ], red_flags: [ 'none' ] }, 'radiculopathy_deficit', 'Høy' );
testVignette( 'nakke', 'arm radiation without weakness -> radiculopathy', { onset: 'gradual', radiation: 'arm', symptoms: [ 'none' ], red_flags: [ 'none' ] }, 'radiculopathy', 'Moderat' );

testVignette( 'albue', 'lateral gradual -> tennis_elbow', { onset: 'gradual', location: [ 'lateral' ], triggers: [ 'gripping' ], red_flags: [ 'none' ] }, 'tennis_elbow', 'Lav' );
testVignette( 'albue', 'acute weak_grip -> acute_trauma_or_rupture (Høy)', { onset: 'acute', symptoms: [ 'weak_grip' ], red_flags: [ 'none' ] }, 'acute_trauma_or_rupture', 'Høy' );

// Round 2 scoring confidence, matched criteria & differential assertions.
check( 'rygg scoring: sciatica with sitte_boye has high confidence', () => {
	const c = loadConfig( 'rygg' );
	const ev = Rules.evaluate( c, Object.assign( {}, c.defaultAnswers, { age: '20-55', onset: 'gradvis', radiation: 'forbi_kneet', pain_behavior: [ 'sitte_boye' ], redFlags: [ 'ingen' ] } ) );
	assert.strictEqual( ev.diagnosis, 'sciatica' );
	assert.strictEqual( ev.source, 'scoring' );
	assert.strictEqual( ev.confidence, 'high' );
	assert( ev.matchedCriteria.length >= 2 );
} );

check( 'kne scoring: over50 inner + stairs + front -> osteoarthritis with pfps differential', () => {
	const c = loadConfig( 'kne' );
	const ev = Rules.evaluate( c, Object.assign( {}, c.defaultAnswers, { age: 'over50', onset: 'gradual', duration: 'chronic', location: [ 'inner', 'front' ], symptoms: [ 'stairs', 'morning_stiff' ], red_flags: [ 'none' ] } ) );
	assert.strictEqual( ev.diagnosis, 'osteoarthritis' );
	assert( ev.differentials.some( ( d ) => d.id === 'pfps' ), 'expected pfps in differentials, got ' + JSON.stringify( ev.differentials ) );
} );

check( 'albue scoring: lateral + forearm_wrist + gripping + desk_work -> tennis_elbow with forearm_overload differential', () => {
	const c = loadConfig( 'albue' );
	const ev = Rules.evaluate( c, Object.assign( {}, c.defaultAnswers, { age: '30-55', onset: 'gradual', duration: 'sub_acute', location: [ 'lateral', 'forearm_wrist' ], triggers: [ 'gripping', 'desk_work' ], red_flags: [ 'none' ] } ) );
	assert.strictEqual( ev.diagnosis, 'tennis_elbow' );
	assert( ev.differentials.some( ( d ) => d.id === 'forearm_overload' ), 'expected forearm_overload in differentials, got ' + JSON.stringify( ev.differentials ) );
} );

check( 'skulder scoring: over55 gradual stiffness chronic -> osteoarthritis with frozen_shoulder differential', () => {
	const c = loadConfig( 'skulder' );
	const ev = Rules.evaluate( c, Object.assign( {}, c.defaultAnswers, { age: 'over55', onset: 'gradual', duration: 'chronic', functional_loss: [ 'stiffness' ], pain_pattern: [ 'behind_back' ], red_flags: [ 'none' ] } ) );
	assert.strictEqual( ev.diagnosis, 'osteoarthritis' );
	assert( ev.differentials.some( ( d ) => d.id === 'frozen_shoulder' ), 'expected frozen_shoulder in differentials, got ' + JSON.stringify( ev.differentials ) );
} );

check( 'fot-ankel scoring: gradual achilles + tendon_morning -> achilles_tendinopathy high confidence', () => {
	const c = loadConfig( 'fot-ankel' );
	const ev = Rules.evaluate( c, Object.assign( {}, c.defaultAnswers, { onset: 'gradual', duration: 'sub_acute', location: [ 'achilles' ], symptoms: [ 'tendon_morning' ], red_flags: [ 'none' ] } ) );
	assert.strictEqual( ev.diagnosis, 'achilles_tendinopathy' );
	assert.strictEqual( ev.confidence, 'high' );
} );

check( 'red-flag step is positioned at index 1 with flags:true in every region', () => {
	fs.readdirSync( configsDir ).filter( ( f ) => f.endsWith( '.json' ) ).forEach( ( file ) => {
		const c = JSON.parse( fs.readFileSync( path.join( configsDir, file ), 'utf8' ) );
		const step2 = c.steps[ 1 ];
		assert( step2 && step2.flags === true, file + ' step 2 must have flags: true' );
	} );
} );

// Clinical code sanity checks and metadata.
check( 'clinical codes and labels sanity', () => {
	const rygg = loadConfig( 'rygg' );
	assert.strictEqual( rygg.diagnoses.sciatica.icpc2, 'L86' );
	assert.notStrictEqual( rygg.diagnoses.sciatica.icpc2, 'N86' );

	const skulder = loadConfig( 'skulder' );
	assert.strictEqual( skulder.diagnoses.osteoarthritis.icpc2, 'L91' );
	assert.notStrictEqual( skulder.diagnoses.osteoarthritis.icpc2, 'L90' );

	const kne = loadConfig( 'kne' );
	assert.notStrictEqual( kne.diagnoses.fracture_suspected.icpc2, 'L16' );
	assert.notStrictEqual( kne.diagnoses.patellar_tendinopathy.icpc2, 'L96' );
	assert.notStrictEqual( kne.diagnoses.itbs.icpc2, 'L96' );
	assert.notStrictEqual( kne.diagnoses.pfps.icpc2, 'L96' );

	const fot = loadConfig( 'fot-ankel' );
	assert.strictEqual( fot.label, 'Fot og ankel' );
	assert.notStrictEqual( fot.diagnoses.fracture_suspected.icpc2, 'L16' );

	const albue = loadConfig( 'albue' );
	assert.notStrictEqual( albue.diagnoses.acute_trauma_or_rupture.icd10, 'S56.0' );

	const nakke = loadConfig( 'nakke' );
	assert.notStrictEqual( nakke.diagnoses.radiculopathy.icd10, 'M54.12' );
	assert.notStrictEqual( nakke.diagnoses.cervicogenic_headache.icd10, 'G44.841' );
} );

// Every diagnosis must be reachable, otherwise a rule is dead or shadowed by an earlier one.
fs.readdirSync( configsDir ).filter( ( f ) => f.endsWith( '.json' ) ).forEach( ( file ) => {
	const region = file.replace( '.json', '' );
	check( region + ': every diagnosis is reachable', () => {
		const config = loadConfig( region );
		const isNone = ( o ) => o === 'ingen' || o === 'none';
		const multiOverride = {};
		const flagStep = config.steps.find( ( s ) => s.flags || s.id.toLowerCase().includes( 'flag' ) );
		if ( flagStep && flagStep.options ) {
			const none = flagStep.options.map( ( o ) => o.id ).find( isNone );
			const real = flagStep.options.map( ( o ) => o.id ).filter( ( o ) => ! isNone( o ) );
			multiOverride[ flagStep.id ] = [ [], ...( none ? [ [ none ] ] : [] ), ...real.map( ( f ) => [ f ] ) ];
		}
		const seen = new Set();
		walkAnswers( config, [], multiOverride, ( answers ) => seen.add( Rules.resolveDiagnosis( config, answers ) ) );
		const unreachable = Object.keys( config.diagnoses ).filter( ( id ) => ! seen.has( id ) );
		assert.deepStrictEqual( unreachable, [], 'unreachable diagnoses: ' + unreachable.join( ', ' ) );
	} );
} );

check( 'rules: operators and helpers', () => {
	const a = { x: 'a', list: [ 'p', 'q' ], none: [], pain: 7 };
	assert( Rules.matches( { field: 'x', op: 'eq', value: 'a' }, a ) );
	assert( Rules.matches( { field: 'x', op: 'in', value: [ 'a', 'b' ] }, a ) );
	assert( Rules.matches( { field: 'x', op: 'notIn', value: [ 'b' ] }, a ) );
	assert( Rules.matches( { field: 'list', op: 'includes', value: 'q' }, a ) );
	assert( Rules.matches( { field: 'missing', op: 'notIncludes', value: 'q' }, a ) );
	assert( Rules.matches( { field: 'none', op: 'empty' }, a ) );
	assert( Rules.matches( { field: 'pain', op: 'gte', value: 7 }, a ) );
	assert( ! Rules.matches( { field: 'pain', op: 'gt', value: 7 }, a ) );
	assert( Rules.matches( { field: 'pain', op: 'lte', value: 7 }, a ) );
	assert( Rules.matches( { field: 'pain', op: 'lt', value: 8 }, a ) );
	assert( Rules.matches( { any: [ { field: 'x', op: 'eq', value: 'z' }, { not: { field: 'x', op: 'eq', value: 'z' } } ] }, a ) );
	assert( ! Rules.matches( { field: 'x', op: 'bogus' }, a ) );

	const rygg = loadConfig( 'rygg' );
	assert.strictEqual( Rules.hasRedFlag( rygg, { redFlags: [ 'cauda' ] } ), true );
	assert.strictEqual( Rules.hasRedFlag( rygg, { redFlags: [ 'ingen' ] } ), false );
	assert.strictEqual( Rules.hasRedFlag( rygg, { redFlags: [] } ), false );
	const ruleRes = Rules.evaluate( rygg, { redFlags: [ 'cauda' ] } );
	assert.strictEqual( ruleRes.source, 'rule' );
	assert.strictEqual( ruleRes.confidence, 'high' );
	assert.deepStrictEqual( ruleRes.differentials, [] );
} );

process.exit( failures ? 1 : 0 );
