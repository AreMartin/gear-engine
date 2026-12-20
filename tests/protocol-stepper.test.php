<?php
/**
 * Tests for Protocol Viewer Stepper:
 * Verifies interactive step-by-step layout, tabs, video embeds, and view mode switching.
 *
 * Run with: php tests/protocol-stepper.test.php
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/../' );
define( 'GEAR_ENGINE_PATH', ABSPATH );
define( 'GEAR_ENGINE_URL', 'http://example.com/wp-content/plugins/gear-engine/' );
define( 'GEAR_ENGINE_VERSION', '1.0.0' );

// Mock WordPress environment.
function __( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
function esc_attr__( $s ) { return $s; }
function esc_html_e( $s ) { echo $s; }
function esc_attr_e( $s ) { echo esc_attr( $s ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s ) { return (string) $s; }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_title( $t ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $t ) ), '-' ); }
function wp_parse_url( $u ) { return parse_url( (string) $u ); }
function wp_http_validate_url( $u ) { return filter_var( $u, FILTER_VALIDATE_URL ) ? (string) $u : false; }

require_once GEAR_ENGINE_PATH . 'modules/exercises/class-gear-engine-exercises-cpt.php';
require_once GEAR_ENGINE_PATH . 'modules/exercises/class-gear-engine-exercise-service.php';
require_once GEAR_ENGINE_PATH . 'modules/exercises/class-gear-engine-protocols.php';
require_once GEAR_ENGINE_PATH . 'modules/exercises/class-gear-engine-protocol-viewer.php';

$tests_passed = 0;
function assert_test( $condition, $message ) {
	global $tests_passed;
	if ( ! $condition ) {
		echo " [FAIL] {$message}\n";
		exit( 1 );
	}
	echo " [PASS] {$message}\n";
	$tests_passed++;
}

echo "========================================================\n";
echo "Testing Protocol Viewer Stepper & Video Integration...\n";
echo "========================================================\n";

// Sample test data for 2 phases.
$protocol = array(
	'name'      => 'Test Løperkne Protokoll',
	'summary'   => 'Gradvis opptrening av hofte- og knestabilitet.',
	'dosage'    => '3 ganger i uken',
	'red_flags' => 'Akutt hevelse eller låsning.',
	'slug'      => 'loperkne',
);

$groups = array(
	array(
		'name'        => 'Fase 1: Akutt avlastning',
		'description' => 'Mål: Ro ned vevsirritasjon og start skånsom aktivering.',
		'exercises'   => array(
			array(
				'id'                => 101,
				'title'             => 'Sideliggende benløft',
				'description'       => "Ligg på siden med strake ben.\nLøft det øverste benet rolig opp mot taket.\nHold i 1 sekund og senk kontrollert.",
				'summary'           => 'Aktivering av gluteus medius.',
				'dosage'            => '10–12 repetisjoner × 3 sett',
				'equipment'         => array( 'matte' ),
				'equipment_details' => array(
					array(
						'key'           => 'matte',
						'title'         => 'Treningsmatte / Yogamatte',
						'free_alt'      => 'Et mykt teppe på gulvet',
						'picker_type'   => '',
						'picker_url'    => '',
						'picker_label'  => '',
						'is_bodyweight' => false,
					),
				),
				'video_url'         => 'https://www.youtube.com/watch?v=B7bV4mK4WbY',
				'exorlive_id'       => '',
				'attribution_text'  => '',
				'attribution_url'   => '',
				'role'              => 'activation',
			),
			array(
				'id'                => 102,
				'title'             => 'Muslingen (Clamshell) med miniband',
				'description'       => 'Ligg på siden med bøyde knær. Åpne det øverste kneet kontrollert som et skjell.',
				'summary'           => 'Målrettet styrke for hoftens utadrotatorer.',
				'dosage'            => '12 repetisjoner × 3 sett',
				'equipment'         => array( 'strikk' ),
				'equipment_details' => array(
					array(
						'key'           => 'strikk',
						'title'         => 'Treningsstrikk / Miniband',
						'free_alt'      => 'Oppklippet strømpebukse eller elastisk skjerf',
						'picker_type'   => 'rehab-guide',
						'picker_url'    => 'http://example.com/utstyrsvelgere/?type=rehab-guide',
						'picker_label'  => 'Se treningsstrikker i Rehab-guiden',
						'is_bodyweight' => false,
					),
				),
				'video_url'         => 'https://www.youtube.com/watch?v=npkG0n2Q3Qk',
				'exorlive_id'       => '',
				'attribution_text'  => '',
				'attribution_url'   => '',
				'role'              => 'strength',
			),
		),
	),
	array(
		'name'        => 'Fase 2: Oppbygging',
		'description' => 'Mål: Øke styrke og toleranse.',
		'exercises'   => array(
			array(
				'id'                => 103,
				'title'             => 'Knebøy til stol med kontroll',
				'description'       => 'Plasser en stol bak deg. Bøy knærne kontrollert og reis deg opp.',
				'summary'           => 'Funksjonell styrke for forside lår.',
				'dosage'            => '10 repetisjoner × 3 sett',
				'equipment'         => array( 'stol' ),
				'equipment_details' => array(),
				'video_url'         => 'https://www.youtube.com/watch?v=aclHkVaku9U',
				'exorlive_id'       => '',
				'attribution_text'  => '',
				'attribution_url'   => '',
				'role'              => 'strength',
			),
		),
	),
);

$change_url = 'http://example.com/endre-svar/';

// Render protocol view template.
ob_start();
include GEAR_ENGINE_PATH . 'modules/exercises/templates/protocol-view.php';
$html = ob_get_clean();

// 1. Root element has stepper mode attribute.
assert_test( false !== strpos( $html, 'data-active-mode="stepper"' ), 'Program container has data-active-mode="stepper"' );

// 2. Mode switcher buttons exist.
assert_test( false !== strpos( $html, 'data-view-mode="stepper"' ), 'View mode toggle has stepper option' );
assert_test( false !== strpos( $html, 'data-view-mode="list"' ), 'View mode toggle has list option' );

// 3. Phase tabs exist for multi-phase program.
assert_test( false !== strpos( $html, 'gear-engine-program__phase-tabs' ), 'Phase tabs container is rendered' );
assert_test( false !== strpos( $html, 'Fase 1: Akutt avlastning' ), 'Phase 1 tab name is rendered' );
assert_test( false !== strpos( $html, 'Fase 2: Oppbygging' ), 'Phase 2 tab name is rendered' );

// 4. Stepper exercise navigation tabs exist.
assert_test( false !== strpos( $html, 'gear-engine-program__stepper-tabs' ), 'Horizontal stepper exercise tabs exist' );
assert_test( false !== strpos( $html, 'Øvelse 1' ), 'Exercise 1 tab is rendered' );
assert_test( false !== strpos( $html, 'Øvelse 2' ), 'Exercise 2 tab is rendered' );

// 5. Video embed exists and uses privacy-enhanced youtube-nocookie.com.
assert_test( false !== strpos( $html, 'www.youtube-nocookie.com/embed/B7bV4mK4WbY' ), 'Exercise 1 has valid youtube-nocookie embed iframe' );
assert_test( false !== strpos( $html, 'www.youtube-nocookie.com/embed/npkG0n2Q3Qk' ), 'Exercise 2 has valid youtube-nocookie embed iframe' );

// 6. Step counter label exists (and floating video overlay counter is removed).
assert_test( false !== strpos( $html, 'Øvelse 1 av 2' ), 'Step counter label Øvelse 1 av 2 is rendered' );
assert_test( false === strpos( $html, 'gear-engine-program__step-counter-tag' ), 'Floating video overlay counter tag is removed' );

// 7. Navigation buttons exist.
assert_test( false !== strpos( $html, 'data-nav="prev"' ), 'Previous exercise button exists' );
assert_test( false !== strpos( $html, 'data-nav="next"' ), 'Next exercise button exists' );
assert_test( false !== strpos( $html, 'data-nav="finish"' ), 'Finish workout button exists' );

// 8. Completion screen exists with grounded clinical copy.
assert_test( false !== strpos( $html, 'gear-engine-program__completion-card' ), 'Completion card is present' );
assert_test( false !== strpos( $html, 'Økten er fullført' ), 'Completion message is present' );

// 9. Translated Norwegian role labels are rendered and raw English role slugs are absent.
assert_test( false !== strpos( $html, 'Aktivering' ) && false !== strpos( $html, 'Styrke' ), 'Norwegian role labels are rendered' );
assert_test( false === strpos( $html, 'Activation' ), 'Raw English role label Activation is not rendered' );

// 10. AI-boilerplate badge and decorative status dots are removed.
assert_test( false === strpos( $html, 'Kvalitetssikret treningsprogram' ), 'Boilerplate badge text is removed' );
assert_test( false === strpos( $html, 'gear-engine-program__badge-dot' ), 'Header badge dot is removed' );
assert_test( false === strpos( $html, 'gear-engine-program__phase-tab-dot' ), 'Phase tab decorative dot is removed' );

// 11. Discreet consolidated equipment section at program level, gated on relevant gear pickers.
assert_test( false !== strpos( $html, 'Gratis alternativ:' ), 'Gratis alternativ label is present' );
assert_test( false === strpos( $html, 'Gratis hjemme:' ), 'Old Gratis hjemme label is removed' );
assert_test( false !== strpos( $html, 'Se treningsstrikker i Rehab-guiden' ), 'Equipment with relevant picker is present' );
assert_test( false === strpos( $html, 'Treningsmatte / Yogamatte' ), 'Equipment without relevant picker is omitted' );
assert_test( 1 === substr_count( $html, 'gear-engine-program__gear-section' ), 'Equipment section appears once at program level' );
assert_test( false === strpos( $html, 'M6 5v14' ), 'Dumbbell icon is removed everywhere' );

$collected_equipment = Gear_Engine_Protocol_Viewer::collect_program_equipment(
	array(
		array(
			'exercises' => array(
				array(
					'equipment_details' => array(
						array( 'key' => 'matte', 'title' => 'Treningsmatte', 'picker_type' => '', 'picker_url' => '', 'is_bodyweight' => false ),
						array( 'key' => 'kategori', 'title' => 'Kategori-lenke', 'picker_type' => '', 'picker_url' => 'http://example.com/utstyrsvelgere/?kategori=styrke', 'is_bodyweight' => false ),
						array( 'key' => 'ukjent', 'title' => 'Ukjent', 'picker_type' => 'finnes-ikke', 'picker_url' => 'http://example.com/utstyrsvelgere/?type=finnes-ikke', 'is_bodyweight' => false ),
						array( 'key' => 'egenvekt', 'title' => 'Egenvekt', 'picker_type' => '', 'picker_url' => '', 'is_bodyweight' => true ),
					),
				),
				array(
					'equipment_details' => array(
						array( 'key' => 'strikk', 'title' => 'Treningsstrikk', 'picker_type' => 'rehab-guide', 'picker_url' => 'http://example.com/utstyrsvelgere/?type=rehab-guide', 'is_bodyweight' => false ),
						array( 'key' => 'strikk', 'title' => 'Treningsstrikk', 'picker_type' => 'rehab-guide', 'picker_url' => 'http://example.com/utstyrsvelgere/?type=rehab-guide', 'is_bodyweight' => false ),
						array( 'key' => 'balansepute', 'title' => 'Balansepute', 'picker_type' => 'balanse', 'picker_url' => 'http://example.com/utstyrsvelgere/?type=balanse', 'is_bodyweight' => false ),
					),
				),
			),
		),
	)
);
assert_test( 2 === count( $collected_equipment ) && 'strikk' === $collected_equipment[0]['key'] && 'balansepute' === $collected_equipment[1]['key'], 'collect_program_equipment deduplicates equipment and only keeps items with existing gear pickers' );

// 12. List view container exists (for print and list toggle) and renders numbered instruction steps too.
assert_test( false !== strpos( $html, 'gear-engine-program__list-view' ), 'List view container is present' );
assert_test( false !== strpos( $html, 'data-jump-step' ), 'Start step button from list view is present' );
assert_test( substr_count( $html, 'gear-engine-program__m3-steps' ) >= 6, 'Numbered step lists are rendered in both stepper and list views' );

// 13. Shared step parser handles both multiline and single-paragraph descriptions cleanly.
$multiline_steps = Gear_Engine_Protocol_Viewer::parse_instruction_steps(
	array(
		'description' => "1. Ligg på siden.\n- Løft benet rolig.",
		'summary'     => '',
	)
);
assert_test( array( 'Ligg på siden.', 'Løft benet rolig.' ) === $multiline_steps, 'parse_instruction_steps strips prefixes on multiline descriptions' );

$sentence_steps = Gear_Engine_Protocol_Viewer::parse_instruction_steps(
	array(
		'description' => 'Plasser en stol bak deg. Bøy knærne kontrollert og reis deg opp.',
		'summary'     => '',
	)
);
assert_test( array( 'Plasser en stol bak deg.', 'Bøy knærne kontrollert og reis deg opp.' ) === $sentence_steps, 'parse_instruction_steps splits long single-paragraph sentences' );

echo "========================================================\n";
echo "ALL STEPPER TESTS PASSED ({$tests_passed}/{$tests_passed})!\n";
echo "========================================================\n";
