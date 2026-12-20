<?php
/**
 * Price comparison unit tests.
 * Run with: C:\php\php.exe tests/price-comparison.test.php
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/../' );
define( 'GEAR_ENGINE_PATH', ABSPATH );
define( 'GEAR_ENGINE_URL', 'http://example.com/' );
define( 'GEAR_ENGINE_VERSION', '1.0.0' );
define( 'HOUR_IN_SECONDS', 3600 );

$registered_assets = array();

function add_action() {}
function apply_filters( $hook_name, $value ) { return $value; }
function add_shortcode() {}
function wp_register_style( $handle, $src = '', $deps = array(), $version = false, $media = 'all' ) {
	global $registered_assets;
	$registered_assets['style'][ $handle ] = $version;
}
function wp_register_script( $handle, $src = '', $deps = array(), $version = false, $in_footer = false ) {
	global $registered_assets;
	$registered_assets['script'][ $handle ] = $version;
}
function wp_enqueue_style() {}
function wp_enqueue_script() {}
function update_option() {}
function get_option( $k, $d = null ) { return $d; }
function get_transient( $k ) { return false; }
function set_transient() {}
function esc_url_raw( $u ) { return (string) $u; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function esc_html_e( $s ) { echo esc_html( $s ); }
function esc_attr_e( $s ) { echo esc_attr( $s ); }
function __( $s ) { return $s; }
function home_url( $p = '' ) { return 'http://example.com' . $p; }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function add_query_arg( $args, $url = '' ) {
	if ( is_array( $args ) ) {
		$sep = strpos( $url, '?' ) === false ? '?' : '&';
		return $url . $sep . http_build_query( $args );
	}
	return $url;
}
function get_page_by_path( $page_path, $output = 'OBJECT', $post_type = 'page' ) { return null; }
function get_posts( $args = null ) { return array(); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function absint( $n ) { return abs( (int) $n ); }
function wp_json_encode( $d ) { return json_encode( $d ); }
function shortcode_atts( $pairs, $atts ) { return array_merge( $pairs, (array) $atts ); }
function is_wp_error( $e ) { return false; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_kses_post( $s ) { return (string) $s; }
function wp_trim_words( $s, $n = 55 ) { return (string) $s; }
function sanitize_title( $s ) { return strtolower( preg_replace( '/[^a-z0-9]/i', '-', (string) $s ) ); }
function current_time( $t ) { return '2026-11-04 12:00:00'; }

global $mock_post_meta, $mock_terms, $mock_query_posts;
$mock_post_meta   = array();
$mock_terms       = array();
$mock_query_posts = array();

function has_post_thumbnail( $id ) { return false; }
function get_the_terms( $post_id, $taxonomy ) {
	global $mock_terms;
	if ( empty( $mock_terms[ $post_id ][ $taxonomy ] ) ) {
		return false;
	}
	return $mock_terms[ $post_id ][ $taxonomy ];
}

function update_post_meta( $id, $k, $v ) {
	global $mock_post_meta;
	$mock_post_meta[ $id ][ $k ] = $v;
	return true;
}
function get_post_meta( $id, $k, $s = false ) {
	global $mock_post_meta;
	return $mock_post_meta[ $id ][ $k ] ?? ( $s ? '' : array() );
}
function delete_post_meta( $id, $k ) {
	global $mock_post_meta;
	unset( $mock_post_meta[ $id ][ $k ] );
	return true;
}
function wp_set_object_terms( $id, $terms, $taxonomy, $append = false ) {
	global $mock_terms;
	$terms = (array) $terms;
	if ( $append && isset( $mock_terms[ $id ][ $taxonomy ] ) ) {
		$mock_terms[ $id ][ $taxonomy ] = array_unique( array_merge( $mock_terms[ $id ][ $taxonomy ], $terms ) );
	} else {
		$mock_terms[ $id ][ $taxonomy ] = $terms;
	}
	return $terms;
}
function term_exists( $term, $tax = '' ) {
	return array( 'term_id' => crc32( (string) $term ) );
}
function wp_insert_term( $term, $tax = '' ) {
	return array( 'term_id' => crc32( (string) $term ) );
}

class WP_Error {}
class WP_Post {
	public $ID = 0;
	public $post_type = 'exercise_gear';
	public $post_title = '';
	public $post_content = '';
}
class WP_Query {
	public $posts = array();
	public function __construct( $args = array() ) {
		global $mock_query_posts;
		$this->posts = is_array( $mock_query_posts ) ? $mock_query_posts : array();
	}
	public function have_posts() { return ! empty( $this->posts ); }
}

require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-autoloader.php';
require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-cpt.php';
require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-product-service.php';
require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-product-upscaler.php';
require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-config-loader.php';
require_once GEAR_ENGINE_PATH . 'modules/price-comparison/class-gear-engine-price-comparison.php';
require_once GEAR_ENGINE_PATH . 'modules/gear-picker/class-gear-engine-gear-picker.php';

$passed = 0;
$failed = 0;

function assert_test( $condition, $msg ) {
	global $passed, $failed;
	if ( $condition ) {
		echo " [PASS] $msg\n";
		$passed++;
	} else {
		echo " [FAIL] $msg\n";
		$failed++;
	}
}

echo "========================================================\n";
echo "Testing Price Comparison Module...\n";
echo "========================================================\n";

// 1. Fallback products
$fallback = Gear_Engine_Price_Comparison::get_fallback_products();
assert_test( is_array( $fallback ) && count( $fallback ) === 10, 'Fallback products returns exactly 10 sample items across 4 departments' );
assert_test( $fallback[0]['brand'] === 'Concept2', 'First fallback product is Concept2' );
assert_test( $fallback[0]['currentPrice'] === 12490, 'Concept2 price is 12490' );
assert_test( $fallback[0]['discount'] === 20, 'Concept2 discount is 20%' );
assert_test( $fallback[0]['otherShops'] === 3, 'Concept2 otherShops is 3' );
assert_test( ! empty( $fallback[0]['image'] ), 'Concept2 has valid image URL' );

// 2. Shortcode registration
assert_test( Gear_Engine_Price_Comparison::SHORTCODE_TAG === 'gear_engine_price_comparison', 'Shortcode tag constant is correct' );
assert_test( Gear_Engine_Price_Comparison::SHORTCODE_ALIAS === 'fysionett_prissammenligning', 'Shortcode alias constant is correct' );

// 3. Render method with fallback data
$module = new Gear_Engine_Price_Comparison();
$module->register_assets();
$html   = $module->render( array() );

assert_test(
	$registered_assets['style']['gear-engine-omnisearch'] === (string) filemtime( GEAR_ENGINE_PATH . 'modules/price-comparison/assets/css/omnisearch-modal.css' ),
	'Omnisearch stylesheet uses file modification time for cache busting'
);
assert_test(
	$registered_assets['script']['gear-engine-omnisearch'] === (string) filemtime( GEAR_ENGINE_PATH . 'modules/price-comparison/assets/js/omnisearch-core.js' ),
	'Omnisearch script uses file modification time for cache busting'
);
assert_test(
	$registered_assets['style']['gear-engine-price-comparison'] === (string) filemtime( GEAR_ENGINE_PATH . 'modules/price-comparison/assets/css/price-comparison.css' ),
	'Price comparison stylesheet uses file modification time for cache busting'
);
assert_test(
	$registered_assets['script']['gear-engine-price-comparison'] === (string) filemtime( GEAR_ENGINE_PATH . 'modules/price-comparison/assets/js/price-comparison.js' ),
	'Price comparison script uses file modification time for cache busting'
);
assert_test( strpos( $html, 'id="fysionett-prissok-root"' ) !== false, 'Rendered HTML contains #fysionett-prissok-root' );
assert_test( strpos( $html, 'data-feed="' ) !== false, 'Rendered HTML contains encoded data-feed' );
assert_test( strpos( $html, 'ge-price-comp-guide-banner' ) !== false, 'Rendered HTML contains guide cross-link banner' );
assert_test( strpos( $html, '/utstyrsvelgere/' ) !== false, 'Rendered HTML guide banner links to /utstyrsvelgere/' );

// 4. Del 1: Sorting by savings_desc (størst kroneavslag)
$sorted_by_savings = $fallback;
usort(
	$sorted_by_savings,
	function ( $a, $b ) {
		$sav_a = ( isset( $a['originalPrice'], $a['currentPrice'] ) && $a['originalPrice'] > $a['currentPrice'] ) ? ( $a['originalPrice'] - $a['currentPrice'] ) : 0;
		$sav_b = ( isset( $b['originalPrice'], $b['currentPrice'] ) && $b['originalPrice'] > $b['currentPrice'] ) ? ( $b['originalPrice'] - $b['currentPrice'] ) : 0;
		return ( $sav_b <=> $sav_a ) ?: ( $a['currentPrice'] <=> $b['currentPrice'] );
	}
);

assert_test( $sorted_by_savings[0]['brand'] === 'Sole', 'Top savings product is Sole (4394 kr avslag)' );
assert_test( $sorted_by_savings[1]['brand'] === 'Concept2', 'Second savings product is Concept2 (3110 kr avslag)' );
$sole_savings = $sorted_by_savings[0]['originalPrice'] - $sorted_by_savings[0]['currentPrice'];
assert_test( $sole_savings === 4394, 'Sole F85 savings calculated to exactly 4394,-' );

// 5. Del 1: UI Assets & markup verification (split Omnisearch core + Catalog add-on)
$omni_css_content = file_get_contents( GEAR_ENGINE_PATH . 'modules/price-comparison/assets/css/omnisearch-modal.css' );
$omni_js_content  = file_get_contents( GEAR_ENGINE_PATH . 'modules/price-comparison/assets/js/omnisearch-core.js' );
$cat_css_content  = file_get_contents( GEAR_ENGINE_PATH . 'modules/price-comparison/assets/css/price-comparison.css' );
$cat_js_content   = file_get_contents( GEAR_ENGINE_PATH . 'modules/price-comparison/assets/js/price-comparison.js' );
$css_content      = $omni_css_content . "\n" . $cat_css_content;
$js_content       = $omni_js_content . "\n" . $cat_js_content;

assert_test(
	strpos( $omni_css_content, '.ge-m3-search-suggest' ) !== false
	&& strpos( $omni_css_content, '.ge-product-modal-card' ) !== false
	&& strpos( $omni_css_content, '.ge-prod-modal-hero' ) !== false
	&& strlen( $omni_js_content ) < 110000
	&& strlen( $omni_css_content ) < 50000,
	'Split Omnisearch bundle contains search & 840px modal styles at drastically reduced weight'
);

assert_test( strpos( $css_content, 'ge-comp-view-toggle-wrap' ) !== false, 'CSS contains .ge-comp-view-toggle-wrap' );
assert_test( strpos( $css_content, 'ge-savings-chip' ) !== false, 'CSS contains .ge-savings-chip styling' );
assert_test( strpos( $css_content, 'ge-comp-quick-filters' ) !== false, 'CSS contains .ge-comp-quick-filters' );
assert_test( strpos( $css_content, '.ge-comp-filter-panel.is-open' ) !== false && strpos( $css_content, 'transform: translateY(100%)' ) !== false, 'Filter sheet opens from the bottom on compact layouts' );
assert_test( strpos( $css_content, '@media (min-width: 840px)' ) !== false && strpos( $css_content, 'transform: translateX(100%)' ) !== false, 'Filter sheet opens from the side on desktop' );
assert_test( strpos( $css_content, 'border-radius: 9999px;' ) !== false && strpos( $css_content, '.ge-filter-pill-btn.is-active' ) !== false, 'Filter chips use rounded Material 3 shapes and selected states' );
assert_test( strpos( $css_content, '@container ge-m3-comp (max-width: 599px)' ) !== false, 'Quick filters move into the filter sheet on mobile' );
assert_test( strpos( $css_content, 'border-radius: var(--md-sys-shape-corner-full);' ) !== false, 'Search input uses Material 3 full pill shape' );
assert_test( strpos( $css_content, '.ge-card-grid-img-wrap .ge-discount-badge' ) !== false && strpos( $css_content, 'background: #FEF3C7;' ) !== false, 'Product discount badges use the unified amber deal tone' );
assert_test( strpos( $css_content, '.ge-m3-list-cta' ) !== false && strpos( $css_content, 'width: auto;' ) !== false, 'List view call-to-action keeps its compact prototype width on mobile' );
assert_test( strpos( $css_content, '@container ge-m3-comp (min-width: 840px)' ) !== false, 'CSS contains 2-column container query at >=840px' );
assert_test( strpos( $css_content, 'align-items: start' ) !== false, 'CSS list grid uses align-items: start' );

assert_test( strpos( $js_content, 'QUICK_FILTER_DEFS' ) !== false, 'JS contains QUICK_FILTER_DEFS' );
assert_test( strpos( $js_content, 'ge-savings-chip' ) !== false, 'JS conditionally renders ge-savings-chip' );
assert_test( strpos( $js_content, 'ge-list-main-row' ) !== false && strpos( $js_content, 'ge-list-shop-row' ) !== false, 'JS renders prototype list-card structure and retailer footer' );
assert_test( strpos( $js_content, 'ge-comp-list-column' ) !== false && strpos( $css_content, '@container ge-m3-comp (min-width: 840px)' ) !== false, 'List view uses the prototype two-column container breakpoint' );
assert_test( strpos( $js_content, 'ge-list-compare-box' ) !== false && strpos( $js_content, 'aria-expanded=' ) !== false, 'JS preserves accessible list comparison controls' );
assert_test( strpos( $js_content, 'Til butikk ' ) !== false, 'JS uses prototype list-card call-to-action' );
assert_test( strpos( $js_content, 'Rutenett' ) !== false, 'JS contains labeled Rutenett view button' );
assert_test( strpos( $js_content, 'Liste' ) !== false, 'JS contains labeled Liste view button' );
assert_test( strpos( $js_content, 'ge-filter-close-btn' ) !== false && strpos( $js_content, 'ge-comp-filter-scrim' ) !== false, 'JS renders modal filter sheet close and scrim controls' );
assert_test( strpos( $js_content, "filterScrim.addEventListener('click'" ) !== false && strpos( $js_content, "e.key === 'Escape'" ) !== false, 'JS closes filter sheet with backdrop and Escape key' );
assert_test( strpos( $js_content, 'root.clientWidth <= 599' ) !== false && strpos( $js_content, 'new ResizeObserver(syncQuickFiltersPlacement)' ) !== false, 'JS relocates mobile quick filters based on container width' );
assert_test( strpos( $js_content, 'ge-price-comp-filter-host-open' ) !== false && strpos( $css_content, '.ge-price-comp-wrapper.ge-price-comp-filter-host-open' ) !== false, 'Open filter sheet stacks above surrounding page content' );

// 6. Del 2: Specifications in fallback products
assert_test( isset( $fallback[0]['specs'] ) && is_array( $fallback[0]['specs'] ), 'Concept2 fallback product has specs array' );
assert_test( $fallback[0]['specs']['Motstand'] === 'Luftmotstand', 'Concept2 has Motstand = Luftmotstand' );
assert_test( isset( $fallback[1]['specs'] ) && $fallback[1]['specs']['Toppfart'] === '22 km/t', 'Sole F85 has Toppfart = 22 km/t' );
assert_test( isset( $fallback[5]['specs'] ) && $fallback[5]['specs']['Slaglengde'] === '16 mm', 'Theragun Pro has Slaglengde = 16 mm' );

// 7. Del 2: Template markup for dock and comparison modal
assert_test( strpos( $html, 'id="ge-floating-cmp-bar"' ) !== false, 'Container template contains #ge-floating-cmp-bar dock' );
assert_test( strpos( $html, 'id="ge-cmp-modal"' ) !== false, 'Container template contains #ge-cmp-modal dialog' );
assert_test( strpos( $html, 'id="ge-cmp-diff-only"' ) !== false, 'Container template contains diff-only toggle #ge-cmp-diff-only' );
assert_test( strpos( $html, 'id="ge-cmp-open-modal-btn"' ) !== false, 'Container template contains open modal button #ge-cmp-open-modal-btn' );

// 8. Del 2: CSS Comparison Matrix & Modal styling
assert_test( strpos( $css_content, '.ge-comp-dock' ) !== false, 'CSS contains .ge-comp-dock styling' );
assert_test( strpos( $css_content, '.ge-cmp-modal-scrim' ) !== false, 'CSS contains .ge-cmp-modal-scrim styling' );
assert_test( strpos( $css_content, '.ge-cmp-modal-card' ) !== false, 'CSS contains .ge-cmp-modal-card styling' );
assert_test( strpos( $css_content, '.ge-matrix-table' ) !== false, 'CSS contains .ge-matrix-table styling' );
assert_test( strpos( $css_content, '.matrix-prod-col.is-best-col' ) !== false, 'CSS contains Best Price column highlight (.is-best-col)' );
assert_test( strpos( $css_content, '.ge-matrix-best-tag' ) !== false, 'CSS contains .ge-matrix-best-tag badge' );
assert_test( strpos( $css_content, '.ge-spec-win' ) !== false, 'CSS contains numeric winner tag .ge-spec-win' );
assert_test( strpos( $css_content, '.ge-antifit-box' ) !== false, 'CSS contains anti-fit note box .ge-antifit-box' );
assert_test( strpos( $css_content, '.ge-card-cmp-label' ) !== false, 'CSS contains card compare checkbox label .ge-card-cmp-label' );

// 9. Del 2: JS Comparison Motor & Side-by-side Logic
assert_test( strpos( $js_content, 'selectedForCompare' ) !== false, 'JS state manages selectedForCompare array' );
assert_test( strpos( $js_content, 'showOnlyDiffs' ) !== false, 'JS state manages showOnlyDiffs boolean' );
assert_test( strpos( $js_content, 'renderCompareMatrix' ) !== false, 'JS defines renderCompareMatrix() function' );
assert_test( strpos( $js_content, 'updateDock' ) !== false, 'JS defines updateDock() function' );
assert_test( strpos( $js_content, 'getAntiFitNotes' ) !== false, 'JS defines getAntiFitNotes() deterministic rule engine' );
assert_test( strpos( $js_content, 'window.GearEnginePriceComparison' ) !== false, 'JS exports window.GearEnginePriceComparison API' );
assert_test( strpos( $js_content, 'Høyest' ) !== false, 'JS generates Høyest winner tag on numeric specs' );
assert_test( strpos( $js_content, 'Best pris' ) !== false, 'JS renders Best pris utheving in comparison matrix' );
assert_test( strpos( $js_content, 'Vær obs på' ) !== false, 'JS renders Vær obs på anti-fit section in comparison matrix' );

// 10. Del 3: 2-Level Departments in fallback data and infer_department helper
$valid_departments = array( 'kondisjon', 'styrke', 'rehabilitering', 'restitusjon' );
$all_have_valid_dept = true;
foreach ( $fallback as $prod ) {
	if ( empty( $prod['department'] ) || ! in_array( $prod['department'], $valid_departments, true ) ) {
		$all_have_valid_dept = false;
		break;
	}
}
assert_test( $all_have_valid_dept, 'All 10 fallback products have valid department set' );
assert_test( Gear_Engine_Price_Comparison::infer_department( 'Tredemøller' ) === 'kondisjon', 'infer_department maps Tredemøller to kondisjon' );
assert_test( Gear_Engine_Price_Comparison::infer_department( 'Manualer' ) === 'styrke', 'infer_department maps Manualer to styrke' );
assert_test( Gear_Engine_Price_Comparison::infer_department( 'Knestøtter' ) === 'rehabilitering', 'infer_department maps Knestøtter to rehabilitering' );
assert_test( Gear_Engine_Price_Comparison::infer_department( 'Massasjepistoler' ) === 'restitusjon', 'infer_department maps Massasjepistoler to restitusjon' );
assert_test( Gear_Engine_Price_Comparison::infer_department( 'Annet', 'Bauerfeind GenuTrain Knestøtte' ) === 'rehabilitering', 'infer_department detects rehabilitering from post title' );

// 11. Del 3: Shortcode attribute mapping and container data attributes
assert_test( strpos( $html, 'data-initial-department="kondisjon"' ) !== false, 'Default render sets data-initial-department="kondisjon"' );

$html_styrke = $module->render( array( 'department' => 'styrke' ) );
assert_test( strpos( $html_styrke, 'data-initial-department="styrke"' ) !== false, 'Shortcode department="styrke" sets data-initial-department="styrke"' );

$html_group = $module->render( array( 'group' => 'rehabilitering' ) );
assert_test( strpos( $html_group, 'data-initial-department="rehabilitering"' ) !== false, 'Shortcode group="rehabilitering" sets data-initial-department="rehabilitering"' );

$html_cat_infer = $module->render( array( 'category' => 'Massasjepistoler' ) );
assert_test( strpos( $html_cat_infer, 'data-initial-department="restitusjon"' ) !== false, 'Shortcode category="Massasjepistoler" automatically infers restitusjon department' );

// 12. Del 3: CSS 2-Level Navigation and Search Alert styles
assert_test( strpos( $css_content, '.ge-dept-section' ) !== false, 'CSS contains .ge-dept-section styling' );
assert_test( strpos( $css_content, '.ge-dept-track' ) !== false, 'CSS contains Level 1 track .ge-dept-track styling' );
assert_test( strpos( $css_content, '.ge-dept-btn' ) !== false, 'CSS contains Level 1 tab button .ge-dept-btn styling' );
assert_test( strpos( $css_content, '.ge-dept-badge' ) !== false, 'CSS contains department counter badge .ge-dept-badge styling' );
assert_test( strpos( $css_content, '.ge-dept-alert' ) !== false, 'CSS contains cross-department alert banner .ge-dept-alert styling' );
assert_test( strpos( $css_content, '.ge-dept-switch-btn' ) !== false, 'CSS contains alert switch button .ge-dept-switch-btn styling' );

// 13. Del 3: JS Navigation, Popstate and URL synchronization
assert_test( strpos( $js_content, 'DEPARTMENTS' ) !== false, 'JS contains DEPARTMENTS definition' );
assert_test( strpos( $js_content, 'inferDepartment' ) !== false, 'JS contains inferDepartment() function' );
assert_test( strpos( $js_content, 'renderDepartmentTabs' ) !== false, 'JS contains renderDepartmentTabs() function' );
assert_test( strpos( $js_content, 'renderCategoryChips' ) !== false, 'JS contains renderCategoryChips() function' );
assert_test( strpos( $js_content, 'switchDepartment' ) !== false, 'JS contains switchDepartment() function' );
assert_test( strpos( $js_content, 'ge-dept-alert' ) !== false, 'JS manages cross-department alert #ge-dept-alert' );
assert_test( strpos( $js_content, 'history.pushState' ) !== false, 'JS uses history.pushState for silent URL updates' );
assert_test( strpos( $js_content, 'popstate' ) !== false, 'JS handles browser popstate navigation' );

// 14. Del 4: Backend Dataflyt, CPT & Sikring av Eksisterende Moduler
class Test_Gear_Engine_Product_Upscaler extends Gear_Engine_Product_Upscaler {
	public function test_assign_category( int $post_id, string $category, string $title = '' ): void {
		$this->assign_category( $post_id, $category, $title );
	}
}

$test_upscaler = new Test_Gear_Engine_Product_Upscaler();

// Test 14.1: CPT meta constants
assert_test( Gear_Engine_CPT::META_SPECS === '_gear_engine_specs', 'Gear_Engine_CPT defines META_SPECS constant' );
assert_test( Gear_Engine_CPT::META_LOCK_CATEGORIES === '_gear_engine_lock_categories', 'Gear_Engine_CPT defines META_LOCK_CATEGORIES constant' );
assert_test( Gear_Engine_CPT::META_DEPARTMENT === '_gear_engine_department', 'Gear_Engine_CPT defines META_DEPARTMENT constant' );

// Test 14.2: Manual category lock (_gear_engine_lock_categories) protects against feed overwrites
$locked_post_id = 501;
$mock_post_meta[ $locked_post_id ][ Gear_Engine_CPT::META_LOCK_CATEGORIES ] = 1;
$mock_terms[ $locked_post_id ]['gear_category'] = array( 777 ); // existing custom category

$test_upscaler->test_assign_category( $locked_post_id, 'Tredemøller', 'Sole F85 Tredemølle' );
assert_test( $mock_terms[ $locked_post_id ]['gear_category'] === array( 777 ), 'Manual lock (_gear_engine_lock_categories) preserves custom terms from feed overwrites' );

// Test 14.3: Keyword mapping (Rule A) maps exercise items to standardized categories
$unlocked_post_id = 502;
$test_upscaler->test_assign_category( $unlocked_post_id, 'Annet', 'Abilica Rubber Band Treningsstrikk 3-pk' );
$strikk_term_id = crc32( 'Treningsstrikker' );
assert_test( in_array( $strikk_term_id, $mock_terms[ $unlocked_post_id ]['gear_category'], true ), 'Keyword mapping assigns Treningsstrikker when strikk keyword is present' );

$foam_post_id = 503;
$test_upscaler->test_assign_category( $foam_post_id, 'Annet', 'TriggerPoint GRID Foam Roller 33cm' );
$foam_term_id = crc32( 'Foam Rollers' );
assert_test( in_array( $foam_term_id, $mock_terms[ $foam_post_id ]['gear_category'], true ), 'Keyword mapping assigns Foam Rollers when foam roller keyword is present' );

// Test 14.4: Non-destructive fallback for items without keywords
$generic_post_id = 504;
$test_upscaler->test_assign_category( $generic_post_id, 'Sport > Tilbehør > Drikkeflaske Pro', 'Vannflaske 1L' );
$bottle_term_id = crc32( 'Drikkeflaske Pro' );
assert_test( in_array( $bottle_term_id, $mock_terms[ $generic_post_id ]['gear_category'], true ), 'Non-destructive fallback assigns leaf category when no keywords match' );

// Test 14.5: Spec synthesis in CPT & feed
$cpt_class_content = file_get_contents( GEAR_ENGINE_PATH . 'includes/class-gear-engine-cpt.php' );
assert_test( strpos( $cpt_class_content, 'gae_lock_categories' ) !== false, 'CPT metabox renders gae_lock_categories field' );
assert_test( strpos( $cpt_class_content, 'gae_department' ) !== false, 'CPT metabox renders gae_department select' );

// Test 15: Cross-link integration & Shortcode Guide
$hub_template = file_get_contents( GEAR_ENGINE_PATH . 'modules/gear-picker/templates/picker-hub.php' );
assert_test( strpos( $hub_template, 'gear-engine-hub__price-banner' ) === false, 'Hub template has no boilerplate price banner (removed in 4eb3c36)' );
assert_test( strpos( $hub_template, '/priser/' ) === false, 'Hub template keeps no /priser/ price banner cross-link' );

$hub_css = file_get_contents( GEAR_ENGINE_PATH . 'modules/gear-picker/assets/css/gear-picker.css' );
assert_test( strpos( $hub_css, '.gear-engine-hub__price-banner' ) !== false, 'Gear picker CSS contains price banner styling' );

$guide_class = file_get_contents( GEAR_ENGINE_PATH . 'modules/admin/class-gear-engine-shortcode-guide.php' );
assert_test( strpos( $guide_class, 'gear_engine_price_comparison' ) !== false, 'Shortcode Guide references gear_engine_price_comparison tag' );
assert_test( strpos( $guide_class, "'priser'" ) !== false, 'Shortcode Guide registers /priser/ core page' );
assert_test( strpos( $guide_class, 'gear_engine_search' ) !== false, 'Shortcode Guide documents gear_engine_search shortcode' );

// Test 16: Global Omni-Search & Autosuggest Shortcode ([gear_engine_search])
assert_test( Gear_Engine_Price_Comparison::SEARCH_SHORTCODE_TAG === 'gear_engine_search', 'Defines SEARCH_SHORTCODE_TAG = gear_engine_search' );
assert_test( Gear_Engine_Price_Comparison::SEARCH_SHORTCODE_ALIAS === 'fysionett_sok', 'Defines SEARCH_SHORTCODE_ALIAS = fysionett_sok' );

$search_index = Gear_Engine_Price_Comparison::get_global_search_index();
assert_test( is_array( $search_index ) && isset( $search_index['tools'], $search_index['programs'] ), 'get_global_search_index() returns tools and programs arrays' );
assert_test( count( $search_index['tools'] ) >= 3, 'Global search index includes triage, chat, and buying guides' );
assert_test( count( $search_index['programs'] ) >= 1, 'Global search index includes training programs' );

$search_shortcode_html = $module->render_search_shortcode( array( 'placeholder' => 'Test søk...' ) );
assert_test( strpos( $search_shortcode_html, 'ge-m3-standalone-search' ) !== false, 'render_search_shortcode outputs .ge-m3-standalone-search container' );
assert_test( strpos( $search_shortcode_html, 'data-search-index=' ) !== false, 'render_search_shortcode embeds data-search-index' );
assert_test( strpos( $search_shortcode_html, 'Test søk...' ) !== false, 'render_search_shortcode respects custom placeholder attribute' );
assert_test( strpos( $html, 'data-search-index=' ) !== false, 'Main price comparison container also embeds data-search-index' );

assert_test( strpos( $js_content, 'attachOmniSearch' ) !== false && strpos( $js_content, 'initStandaloneSearchBars' ) !== false, 'JS defines attachOmniSearch and initStandaloneSearchBars' );
assert_test( strpos( $js_content, 'ge-m3-search-suggest' ) !== false && strpos( $css_content, '.ge-m3-search-suggest' ) !== false, 'JS and CSS support Material 3 autosuggest dropdown' );
assert_test( strpos( $js_content, "urlParams.get('open')" ) !== false, 'JS supports ?open={id} parameter to auto-expand product retailer prices' );

// Test 17: Alternativ A - Extended Product Detail Modal (#ge-product-modal)
assert_test( strpos( $html, 'id="ge-product-modal"' ) !== false, 'Container template contains #ge-product-modal dialog' );
assert_test( strpos( $js_content, 'renderProductDetailModal' ) !== false && strpos( $js_content, 'openProductModal' ) !== false, 'JS defines renderProductDetailModal and openProductModal' );
assert_test( strpos( $js_content, 'data-detail-id' ) !== false, 'Product cards and related items include data-detail-id triggers' );
assert_test( strpos( $css_content, '.ge-product-modal-card' ) !== false && strpos( $css_content, '.ge-prod-modal-hero' ) !== false, 'CSS contains Material 3 styling for extended product detail modal' );

// Test 18: Redesigned modal layout, 100% zoom scroll chain, scoring bridge & standalone omnisearch
assert_test( Gear_Engine_Price_Comparison::infer_department( 'Treningsutstyr', 'Tommelskinne | 729MN' ) === 'rehabilitering', 'infer_department maps orthotic skinne products to rehabilitering' );
assert_test( Gear_Engine_Price_Comparison::extract_product_specs( 'Tommelskinne | 729MN', '', 'Treningsutstyr', 729.0, array() ) === array(), 'extract_product_specs returns empty array without fabricated Testet og godkjent fallback' );
assert_test( isset( $search_index['hubUrl'] ) && '' !== $search_index['hubUrl'], 'get_global_search_index exposes hubUrl for gear picker footer links' );
assert_test( strpos( $css_content, '#ge-product-modal-content' ) !== false && strpos( $css_content, 'min-height: 0;' ) !== false, 'CSS fixes #ge-product-modal-content flex scroll chain for 100% zoom' );
assert_test( strpos( $css_content, '.ge-prod-modal-score-card' ) !== false && strpos( $css_content, '.ge-prod-modal-articles-card' ) !== false && strpos( $css_content, '.ge-prod-modal-picker-link' ) !== false, 'CSS defines styling for score breakdown, article links, and picker link' );
assert_test( strpos( $js_content, 'findFysioScoreRecord' ) !== false && strpos( $js_content, 'data-fps-enhanced' ) !== false && strpos( $js_content, 'matchGearPickerForProduct' ) !== false && strpos( $js_content, 'ge-standalone-modal-host' ) !== false, 'JS integrates FysioProductScores, picker matching, and standalone modal host' );
assert_test( strpos( $js_content, 'Alternativer i samme kategori' ) === false && strpos( $js_content, 'Ingen spesielle forbehold registrert for standard bruk.' ) === false, 'JS removes generic alternatives section and empty boilerplate caution message' );

// Test 19: Display-layer EAN deduplication in get_feed() (one card per EAN, cheapest in-stock wins, stores[] keeps all merchants)
global $mock_query_posts;
$p_expensive               = new WP_Post();
$p_expensive->ID           = 901;
$p_expensive->post_title   = 'Sole F85 Tredemølle';
$p_expensive->post_content = '';
$p_cheap                   = new WP_Post();
$p_cheap->ID               = 902;
$p_cheap->post_title       = 'Sole F85 Tredemølle';
$p_cheap->post_content     = '';

$mock_post_meta[901] = array(
	Gear_Engine_CPT::META_EAN           => '7099999000111',
	Gear_Engine_CPT::META_PRICE         => 11990,
	Gear_Engine_CPT::META_REGULAR_PRICE => 13990,
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://shop-a.example/f85',
	Gear_Engine_CPT::META_MERCHANT      => 'Sole (Shop A)',
);
$mock_post_meta[902] = array(
	Gear_Engine_CPT::META_EAN           => '7099999000111',
	Gear_Engine_CPT::META_PRICE         => 10990,
	Gear_Engine_CPT::META_REGULAR_PRICE => 13990,
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://shop-b.example/f85',
	Gear_Engine_CPT::META_MERCHANT      => 'Sole (Shop B)',
);
$mock_query_posts = array( $p_expensive, $p_cheap );
$deduped_feed     = Gear_Engine_Price_Comparison::get_feed();
$mock_query_posts = array();

assert_test( count( $deduped_feed ) === 1, 'get_feed collapses duplicate EAN posts into 1 card' );
assert_test( (float) ( $deduped_feed[0]['currentPrice'] ?? 0 ) === 10990.0 && ( $deduped_feed[0]['shop'] ?? '' ) === 'Shop B', 'get_feed picks cheapest in-stock offer as card headline' );
assert_test( (int) ( $deduped_feed[0]['otherShops'] ?? 0 ) === 1 && count( $deduped_feed[0]['stores'] ?? array() ) === 2, 'get_feed preserves all merchant offers in stores[] and otherShops' );
assert_test( ! empty( $deduped_feed[0]['stores'][0]['isBest'] ) && ( $deduped_feed[0]['stores'][0]['shop'] ?? '' ) === 'Shop B' && (float) ( $deduped_feed[0]['stores'][0]['price'] ?? 0 ) === 10990.0, 'get_feed sorts stores[] cheapest first with isBest=true on index 0' );

// Test 20: Omnisearch AP1 — REST search-feed endpoint, zero data-feed HTML bloat, altIds, lazy loader
assert_test( strpos( $search_shortcode_html, 'data-feed="' ) === false, 'render_search_shortcode omits inline data-feed attribute' );
assert_test( strpos( $search_shortcode_html, 'data-feed-url="' ) !== false && strpos( $search_shortcode_html, '/wp-json/gear-engine/v1/search-feed' ) !== false, 'render_search_shortcode emits data-feed-url pointing to REST search-feed endpoint' );
assert_test( strpos( $search_shortcode_html, 'data-search-index="' ) !== false, 'render_search_shortcode keeps compact data-search-index attribute' );

$rest_payload = Gear_Engine_Price_Comparison::rest_get_search_feed();
assert_test( is_array( $rest_payload ) && isset( $rest_payload['version'], $rest_payload['products'], $rest_payload['searchIndex'] ), 'rest_get_search_feed returns version, products, and searchIndex' );
assert_test( isset( $deduped_feed[0]['altIds'] ) && $deduped_feed[0]['altIds'] === array( 901 ), 'get_feed records merged post IDs in altIds when EAN duplicates collapse' );
assert_test( strpos( $js_content, 'fetchSharedSearchFeed' ) !== false && strpos( $js_content, 'registerSharedFeed' ) !== false && strpos( $js_content, 'altIds' ) !== false, 'JS implements fetchSharedSearchFeed, registerSharedFeed, and altIds lookup' );

// Test 21: Omnisearch AP2 — Norwegian normalization, relevance scoring, debounce, cachedCatCounts, footer & picker fixes
assert_test( strpos( $js_content, 'function normalizeSearchText(' ) !== false && strpos( $js_content, 'function scoreProductForQuery(' ) !== false, 'JS defines normalizeSearchText and scoreProductForQuery' );
assert_test( strpos( $js_content, 'cachedCatCounts' ) !== false && strpos( $js_content, '}, 120);' ) !== false, 'JS precomputes category counts and applies 120 ms debounce' );
assert_test( strpos( $js_content, 'ge-m3-suggest-footer' ) !== false && strpos( $css_content, '.ge-m3-suggest-footer' ) !== false, 'JS and CSS support "Vis alle X produkttreff" footer link' );
assert_test( strpos( $js_content, "slug: 'ankelstotte'" ) !== false, 'matchGearPickerForProduct routes ankle braces to ankelstotte' );

// Test 22: Omnisearch AP3 — WCAG combobox, modal maxPrice/isBest, mic guard, focus restoration & telemetry
assert_test(
	strpos( $search_shortcode_html, 'role="combobox"' ) !== false
	&& strpos( $search_shortcode_html, 'aria-autocomplete="list"' ) !== false
	&& strpos( $search_shortcode_html, 'aria-expanded="false"' ) !== false
	&& strpos( $search_shortcode_html, 'aria-controls="ge-standalone-suggest-' ) !== false
	&& strpos( $search_shortcode_html, 'id="ge-standalone-suggest-' ) !== false,
	'render_search_shortcode emits complete WCAG combobox attributes linked to listbox id'
);
assert_test(
	strpos( $js_content, 'resolveModalStoreMetrics' ) !== false
	&& strpos( $js_content, 'trackSearchEvent' ) !== false
	&& strpos( $js_content, 'gear_engine_search_event' ) !== false
	&& strpos( $js_content, 'aria-activedescendant' ) !== false
	&& strpos( $js_content, 'aria-selected' ) !== false
	&& strpos( $js_content, 'speechSupported' ) !== false
	&& strpos( $js_content, 'lastFocusedEl' ) !== false,
	'JS implements modal store metrics, telemetry, WCAG active option attrs, mic guard, and focus restoration'
);

// Test 23: Catalog-free Omnisearch support
assert_test( strpos( $search_shortcode_html, 'data-catalog-enabled="' ) !== false, 'render_search_shortcode emits data-catalog-enabled attribute' );
assert_test( strpos( $js_content, 'isCatalogActive' ) !== false && strpos( $js_content, 'Vis flere produkttreff' ) !== false, 'JS supports catalog-free Omnisearch with inline expand button' );

// Test 24: Omnisearch Article Search (Alternativ A)
$art_post               = new WP_Post();
$art_post->ID           = 950;
$art_post->post_type    = 'post';
$art_post->post_title   = 'Løpekne: årsaker og øvelser';
$art_post->post_content = 'Smerter foran i kneet ved løping.';
$gear_ignore_post               = new WP_Post();
$gear_ignore_post->ID           = 951;
$gear_ignore_post->post_type    = 'exercise_gear';
$gear_ignore_post->post_title   = 'Skal ikke med i artikkelindeks';
$gear_ignore_post->post_content = 'Produkttekst';
$mock_query_posts = array( $art_post, $gear_ignore_post );
$articles_index   = Gear_Engine_Price_Comparison::get_articles_index();
$mock_query_posts = array();

assert_test(
	count( $articles_index ) === 1
	&& ( $articles_index[0]['type'] ?? '' ) === 'article'
	&& ( $articles_index[0]['title'] ?? '' ) === 'Løpekne: årsaker og øvelser'
	&& strpos( (string) ( $articles_index[0]['subtitle'] ?? '' ), 'Smerter foran i kneet' ) !== false
	&& ! empty( $articles_index[0]['url'] ),
	'get_articles_index indexes only standard posts with title, subtitle, type=article, and url'
);
$rest_with_articles = Gear_Engine_Price_Comparison::rest_get_search_feed();
assert_test(
	is_array( $rest_with_articles ) && isset( $rest_with_articles['articles'] ) && is_array( $rest_with_articles['articles'] ),
	'rest_get_search_feed includes articles array'
);
$idx_with_site_search = Gear_Engine_Price_Comparison::get_global_search_index();
assert_test( ! empty( $idx_with_site_search['siteSearchUrl'] ), 'get_global_search_index exposes siteSearchUrl for /?s= fallback' );
assert_test(
	strpos( $js_content, 'scoreArticleForQuery' ) !== false
	&& strpos( $js_content, 'select_article' ) !== false
	&& strpos( $js_content, 'Søk i alle artikler' ) !== false,
	'JS implements article scoring, selection telemetry, and /?s= fallback'
);

// Test 25: No fabricated price-based specs in extract_product_specs() + massage-gun unit fix
assert_test(
	Gear_Engine_Price_Comparison::extract_product_specs( 'NordicTrack C 1750 Tredemølle', '', 'Tredemøller', 24990.0, array() ) === array(),
	'extract_product_specs does not fabricate 160 kg or other specs for treadmills without text evidence'
);
$nt_specs = Gear_Engine_Price_Comparison::extract_product_specs( 'NordicTrack C 1750 Tredemølle', 'Toppfart 20 km/t, maks brukervekt 182 kg, stigning 12 %, sammenleggbar.', 'Tredemøller', 24990.0, array() );
assert_test(
	( $nt_specs['Toppfart'] ?? '' ) === '20 km/t'
	&& ( $nt_specs['Brukervekt'] ?? '' ) === '182 kg'
	&& ( $nt_specs['Maks stigning'] ?? '' ) === '12 %'
	&& ( $nt_specs['Sammenleggbar'] ?? '' ) === 'Ja',
	'extract_product_specs extracts explicit treadmill specs accurately'
);
assert_test(
	Gear_Engine_Price_Comparison::extract_product_specs( 'Romaskin Pro', '', 'Romaskiner', 14990.0, array() ) === array(),
	'extract_product_specs does not fabricate 227 kg for rowers'
);
$mg_specs = Gear_Engine_Price_Comparison::extract_product_specs( 'Massasjepistol X', 'Batteritid: 3 timer, 48 dB.', 'Massasjepistoler', 3990.0, array() );
assert_test(
	( $mg_specs['Batteritid'] ?? '' ) === '3 timer' && ( $mg_specs['Lydnivå'] ?? '' ) === '48 dB',
	'extract_product_specs preserves timer unit and explicit dB for massage guns'
);
assert_test(
	Gear_Engine_Price_Comparison::extract_product_specs( 'Treningsbenk Basic', '', 'Styrke', 1990.0, array() ) === array(),
	'extract_product_specs does not fabricate 350 kg or Massivt stål for strength gear'
);

// Test 26: get_feed() enriched SSOT & precedence (manual meta > *_enriched.json > regex)
$p_nt1               = new WP_Post();
$p_nt1->ID           = 9001;
$p_nt1->post_title   = 'NordicTrack C 1750 Tredemølle';
$p_nt1->post_content = '';
$mock_post_meta[9001] = array(
	Gear_Engine_CPT::META_PRICE         => 24999,
	Gear_Engine_CPT::META_MERCHANT      => 'TestShop A',
	Gear_Engine_CPT::META_EAN           => '7099000000001',
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/nt1',
);
$mock_terms[9001][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => 'Tredemøller' ) );

$p_nt2               = new WP_Post();
$p_nt2->ID           = 9002;
$p_nt2->post_title   = 'NordicTrack C 1750 Tredemølle';
$p_nt2->post_content = '';
$mock_post_meta[9002] = array(
	Gear_Engine_CPT::META_PRICE                  => 25999,
	Gear_Engine_CPT::META_MERCHANT               => 'TestShop B',
	Gear_Engine_CPT::META_EAN                    => '7099000000002',
	Gear_Engine_CPT::META_IN_STOCK               => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL          => 'https://example.com/nt2',
	Gear_Engine_CPT::META_SPEC_PREFIX . 'weight' => '195',
);
$mock_terms[9002][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => 'Tredemøller' ) );

$p_ab               = new WP_Post();
$p_ab->ID           = 9003;
$p_ab->post_title   = 'Abilica Elite T 950 Tredemølle';
$p_ab->post_content = 'Stigning opptil 15 % og sammenleggbar design.';
$mock_post_meta[9003] = array(
	Gear_Engine_CPT::META_PRICE         => 34999,
	Gear_Engine_CPT::META_MERCHANT      => 'TestShop C',
	Gear_Engine_CPT::META_EAN           => '7099000000003',
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/ab',
);
$mock_terms[9003][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => 'Tredemøller' ) );

$p_comm               = new WP_Post();
$p_comm->ID           = 9004;
$p_comm->post_title   = 'NordicTrack Commercial 1750 (2025)';
$p_comm->post_content = '';
$mock_post_meta[9004] = array(
	Gear_Engine_CPT::META_PRICE         => 24999,
	Gear_Engine_CPT::META_MERCHANT      => 'TestShop D',
	Gear_Engine_CPT::META_EAN           => '7099000000004',
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/comm',
);
$mock_terms[9004][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => 'Tredemøller' ) );

$p_x24_bike               = new WP_Post();
$p_x24_bike->ID           = 9005;
$p_x24_bike->post_title   = 'NordicTrack X24';
$p_x24_bike->post_content = '';
$mock_post_meta[9005] = array(
	Gear_Engine_CPT::META_PRICE         => 29999,
	Gear_Engine_CPT::META_MERCHANT      => 'TestShop E',
	Gear_Engine_CPT::META_EAN           => '7099000000005',
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/x24bike',
);
$mock_terms[9005][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => 'Ergometersykler' ) );

$p_x24_tm               = new WP_Post();
$p_x24_tm->ID           = 9006;
$p_x24_tm->post_title   = 'NordicTrack X24';
$p_x24_tm->post_content = '';
$mock_post_meta[9006] = array(
	Gear_Engine_CPT::META_PRICE         => 44999,
	Gear_Engine_CPT::META_MERCHANT      => 'TestShop F',
	Gear_Engine_CPT::META_EAN           => '7099000000006',
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/x24tm',
);
$mock_terms[9006][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => 'Tredemøller' ) );

$prev_query_posts = $mock_query_posts;
$mock_query_posts = array( $p_nt1, $p_nt2, $p_ab, $p_comm, $p_x24_bike, $p_x24_tm );
$enriched_feed    = Gear_Engine_Price_Comparison::get_feed();
$by_post_id       = array();
foreach ( $enriched_feed as $row ) {
	$by_post_id[ $row['id'] ] = $row;
}
$nt1_s      = $by_post_id[9001]['specs'] ?? array();
$nt2_s      = $by_post_id[9002]['specs'] ?? array();
$ab_s       = $by_post_id[9003]['specs'] ?? array();
$comm_s     = $by_post_id[9004]['specs'] ?? array();
$x24_bike_s = $by_post_id[9005]['specs'] ?? array();
$x24_tm_s   = $by_post_id[9006]['specs'] ?? array();

assert_test(
	( $nt1_s['Brukervekt'] ?? '' ) === '182 kg'
	&& ( $nt1_s['Toppfart'] ?? '' ) === '20 km/t'
	&& ( $nt1_s['Maks stigning'] ?? '' ) === '12 %'
	&& ( $nt1_s['Sammenleggbar'] ?? '' ) === 'Ja',
	'get_feed() enriches NordicTrack C 1750 from treadmill_enriched.json even with empty description'
);
assert_test(
	( $nt2_s['Brukervekt'] ?? '' ) === '195 kg',
	'get_feed() manual _gear_engine_spec_weight overrides enriched 182 kg'
);
assert_test(
	( $ab_s['Brukervekt'] ?? '' ) === '180 kg'
	&& ! isset( $ab_s['Maks stigning'] )
	&& ( $ab_s['Sammenleggbar'] ?? '' ) === 'Nei',
	'get_feed() curated null blocks regex incline and curated false wins over regex foldable'
);
assert_test(
	( $comm_s['Brukervekt'] ?? '' ) === '182 kg'
	&& ( $comm_s['Toppfart'] ?? '' ) === '20 km/t',
	'get_feed() resolves NordicTrack Commercial 1750 (2025) to C 1750 curated specs'
);
assert_test(
	( $x24_bike_s['Spinningsykkel'] ?? '' ) === 'Ja'
	&& ! isset( $x24_bike_s['Toppfart'] )
	&& ( $x24_tm_s['Toppfart'] ?? '' ) === '19 km/t'
	&& ! isset( $x24_tm_s['Spinningsykkel'] ),
	'get_feed() scopes NordicTrack X24 by category to prevent treadmill/bike collision'
);

$mock_query_posts = $prev_query_posts;
unset( $mock_post_meta[9001], $mock_post_meta[9002], $mock_post_meta[9003], $mock_post_meta[9004], $mock_post_meta[9005], $mock_post_meta[9006] );
unset( $mock_terms[9001], $mock_terms[9002], $mock_terms[9003], $mock_terms[9004], $mock_terms[9005], $mock_terms[9006] );

// Test 27: EAN text/spec & enriched-title pooling across sibling merchant listings
$p_pool_cheap               = new WP_Post();
$p_pool_cheap->ID           = 9101;
$p_pool_cheap->post_title   = 'Titan Test Tredemølle';
$p_pool_cheap->post_content = '';
$mock_post_meta[9101]       = array(
	Gear_Engine_CPT::META_PRICE         => 9990,
	Gear_Engine_CPT::META_MERCHANT      => 'CheapShop',
	Gear_Engine_CPT::META_EAN           => '7099777',
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/pool-cheap',
);
$mock_terms[9101][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => 'Tredemøller' ) );

$p_pool_rich               = new WP_Post();
$p_pool_rich->ID           = 9102;
$p_pool_rich->post_title   = 'Titan Test Tredemølle';
$p_pool_rich->post_content = 'Toppfart 20 km/t, maks brukervekt 155 kg, sammenleggbar.';
$mock_post_meta[9102]      = array(
	Gear_Engine_CPT::META_PRICE         => 11990,
	Gear_Engine_CPT::META_MERCHANT      => 'RichShop',
	Gear_Engine_CPT::META_EAN           => '7099777',
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/pool-rich',
);
$mock_terms[9102][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => 'Tredemøller' ) );

$p_enr_cheap               = new WP_Post();
$p_enr_cheap->ID           = 9103;
$p_enr_cheap->post_title   = 'NT Pro 1750';
$p_enr_cheap->post_content = '';
$mock_post_meta[9103]      = array(
	Gear_Engine_CPT::META_PRICE         => 22990,
	Gear_Engine_CPT::META_MERCHANT      => 'CheapNT',
	Gear_Engine_CPT::META_EAN           => '7099778',
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/nt-cheap',
);
$mock_terms[9103][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => 'Tredemøller' ) );

$p_enr_sib               = new WP_Post();
$p_enr_sib->ID           = 9104;
$p_enr_sib->post_title   = 'NordicTrack C 1750 Tredemølle';
$p_enr_sib->post_content = '';
$mock_post_meta[9104]    = array(
	Gear_Engine_CPT::META_PRICE         => 24990,
	Gear_Engine_CPT::META_MERCHANT      => 'RichNT',
	Gear_Engine_CPT::META_EAN           => '7099778',
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/nt-rich',
);
$mock_terms[9104][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => 'Tredemøller' ) );

$prev_query_posts = $mock_query_posts;
$mock_query_posts = array( $p_pool_cheap, $p_pool_rich, $p_enr_cheap, $p_enr_sib );
$pooled_feed      = Gear_Engine_Price_Comparison::get_feed();
$pooled_by_id     = array();
foreach ( $pooled_feed as $row ) {
	$pooled_by_id[ $row['id'] ] = $row;
}
$pool_s = $pooled_by_id[9101]['specs'] ?? array();
$enr_s  = $pooled_by_id[9103]['specs'] ?? array();

assert_test(
	count( $pooled_feed ) === 2
	&& ( $pooled_by_id[9101]['currentPrice'] ?? 0 ) == 9990
	&& ( $pool_s['Toppfart'] ?? '' ) === '20 km/t'
	&& ( $pool_s['Brukervekt'] ?? '' ) === '155 kg'
	&& ( $pool_s['Sammenleggbar'] ?? '' ) === 'Ja',
	'get_feed() pools regex specs from richer EAN sibling onto cheapest winning card'
);
assert_test(
	( $enr_s['Brukervekt'] ?? '' ) === '182 kg',
	'get_feed() matches curated enriched specs via sibling title sharing same EAN'
);

$mock_query_posts = $prev_query_posts;
unset( $mock_post_meta[9101], $mock_post_meta[9102], $mock_post_meta[9103], $mock_post_meta[9104] );
unset( $mock_terms[9101], $mock_terms[9102], $mock_terms[9103], $mock_terms[9104] );

// Test 28: Fair isBest badge for equal prices and 3-store ties
$p_eq1               = new WP_Post();
$p_eq1->ID           = 9201;
$p_eq1->post_title   = 'Abilica - Bike 20 Ergometersykkel';
$p_eq1->post_content = '';
$mock_post_meta[9201] = array(
	Gear_Engine_CPT::META_EAN           => '7051943746596',
	Gear_Engine_CPT::META_PRICE         => 5499,
	Gear_Engine_CPT::META_MERCHANT      => 'Abilica (Gymgrossisten)',
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/bike20-gg',
);
$mock_terms[9201][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => 'Treningssykler' ) );

$p_eq2               = new WP_Post();
$p_eq2->ID           = 9202;
$p_eq2->post_title   = 'Abilica - Bike 20 Ergometersykkel';
$p_eq2->post_content = '';
$mock_post_meta[9202] = array(
	Gear_Engine_CPT::META_EAN           => '7051943746596',
	Gear_Engine_CPT::META_PRICE         => 5499,
	Gear_Engine_CPT::META_MERCHANT      => 'Abilica (Treningspartner)',
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/bike20-tp',
);
$mock_terms[9202][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => 'Treningssykler' ) );

$prev_query_posts = $mock_query_posts;
$mock_query_posts = array( $p_eq1, $p_eq2 );
$eq_feed          = Gear_Engine_Price_Comparison::get_feed();
assert_test(
	count( $eq_feed ) === 1
	&& count( $eq_feed[0]['stores'] ) === 2
	&& empty( $eq_feed[0]['stores'][0]['isBest'] )
	&& empty( $eq_feed[0]['stores'][1]['isBest'] ),
	'get_feed() sets isBest=false on all stores when all prices are identical'
);

$p_eq3               = new WP_Post();
$p_eq3->ID           = 9203;
$p_eq3->post_title   = 'Abilica - Bike 20 Ergometersykkel';
$p_eq3->post_content = '';
$mock_post_meta[9203] = array(
	Gear_Engine_CPT::META_EAN           => '7051943746596',
	Gear_Engine_CPT::META_PRICE         => 5999,
	Gear_Engine_CPT::META_MERCHANT      => 'Abilica (Sportgymbutikken)',
	Gear_Engine_CPT::META_IN_STOCK      => 1,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/bike20-sgb',
);
$mock_terms[9203][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => 'Treningssykler' ) );

$mock_query_posts = array( $p_eq1, $p_eq2, $p_eq3 );
$tie_feed         = Gear_Engine_Price_Comparison::get_feed();
assert_test(
	count( $tie_feed ) === 1
	&& count( $tie_feed[0]['stores'] ) === 3
	&& ! empty( $tie_feed[0]['stores'][0]['isBest'] )
	&& ! empty( $tie_feed[0]['stores'][1]['isBest'] )
	&& empty( $tie_feed[0]['stores'][2]['isBest'] ),
	'get_feed() marks both tied lowest in-stock stores isBest=true when a pricier store exists'
);

// Test 29: Safe cross-merchant SKU/EAN merge & collision guards
$mk_post = static function ( int $id, string $title, string $ean, float $price, string $merchant, string $cat ) use ( &$mock_post_meta, &$mock_terms ): WP_Post {
	$p               = new WP_Post();
	$p->ID           = $id;
	$p->post_title   = $title;
	$p->post_content = '';
	$mock_post_meta[ $id ] = array(
		Gear_Engine_CPT::META_EAN           => $ean,
		Gear_Engine_CPT::META_PRICE         => $price,
		Gear_Engine_CPT::META_MERCHANT      => $merchant,
		Gear_Engine_CPT::META_IN_STOCK      => 1,
		Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/' . $id,
	);
	$mock_terms[ $id ][ Gear_Engine_CPT::TAXONOMY ] = array( (object) array( 'name' => $cat ) );
	return $p;
};

$m_tp  = $mk_post( 9301, 'Abilica - Voyage BT Ergometersykkel', '373608', 6999, 'Treningspartner', 'Ergometersykler' );
$m_gg  = $mk_post( 9302, 'Abilica Voyage BT Mosjonssykkel', '07051943736085', 6790, 'Gymgrossisten', 'Treningssykler' );
$m_sgb = $mk_post( 9303, 'Trimsykkel Voyage BT', '7051943736085', 6990, 'Abilica (Sportgymbutikken)', 'Treningssykler' );
$mock_query_posts = array( $m_tp, $m_gg, $m_sgb );
$merged_feed      = Gear_Engine_Price_Comparison::get_feed();
assert_test(
	count( $merged_feed ) === 1
	&& count( $merged_feed[0]['stores'] ) === 3
	&& ( $merged_feed[0]['ean'] ?? '' ) === '07051943736085'
	&& (float) ( $merged_feed[0]['currentPrice'] ?? 0 ) === 6790.0,
	'get_feed() merges mosjonssykkel/ergometersykkel/trimsykkel across SKU + zero-padded GTIN-14/13'
);

$g_gtin_a  = $mk_post( 9311, 'Abilica Voyage BT', '7051943736085', 6999, 'Gymgrossisten', 'Treningssykler' );
$g_gtin_b  = $mk_post( 9312, 'Abilica Voyage BT', '7051943736099', 6999, 'Treningspartner', 'Treningssykler' );
$g_same_a  = $mk_post( 9313, 'Abilica Voyage X', '111111', 5999, 'Treningspartner', 'Treningssykler' );
$g_same_b  = $mk_post( 9314, 'Abilica Voyage X', '222222', 6499, 'Treningspartner', 'Treningssykler' );
$g_model_a = $mk_post( 9315, 'Abilica Premium Voyage EMS Ergometersykkel', '416170', 9999, 'Treningspartner', 'Treningssykler' );
$g_wt_a    = $mk_post( 9316, 'Casall Manual 5 kg', '5001', 299, 'Shop A', 'Manualer' );
$g_wt_b    = $mk_post( 9317, 'Casall Manual 10 kg', '5002', 499, 'Shop B', 'Manualer' );
$g_x24_b   = $mk_post( 9318, 'NordicTrack X24', '6001', 29999, 'Shop A', 'Ergometersykler' );
$g_x24_t   = $mk_post( 9319, 'NordicTrack X24', '6002', 44999, 'Shop B', 'Tredemøller' );
$mock_query_posts = array( $g_gtin_a, $g_gtin_b, $g_same_a, $g_same_b, $g_model_a, $g_wt_a, $g_wt_b, $g_x24_b, $g_x24_t );
$guard_feed       = Gear_Engine_Price_Comparison::get_feed();
assert_test(
	count( $guard_feed ) === 9,
	'get_feed() never merges distinct GTINs, same-shop SKUs, distinct models, distinct weights, or bike vs treadmill'
);

$mock_query_posts = $prev_query_posts;
foreach ( array( 9201, 9202, 9203, 9301, 9302, 9303, 9311, 9312, 9313, 9314, 9315, 9316, 9317, 9318, 9319 ) as $tmp_id ) {
	unset( $mock_post_meta[ $tmp_id ], $mock_terms[ $tmp_id ] );
}

// Test 30: 4-layer merge pyramid (MPN, Nordic SKU-in-GTIN, promo fluff stripping) & per-store originalPrice
$p_l2_tp = $mk_post( 9401, 'Abilica - TM 45 BT', '417530', 12999, 'Treningspartner', 'Tredemøller' );
$p_l2_sg = $mk_post( 9402, 'Løpemaskin Premium Pro', '7051949999991', 13999, 'Abilica (Sportgymbutikken)', 'Tredemøller' );
$mock_post_meta[9402][ Gear_Engine_CPT::META_MPN ] = 'SU-417530';

$p_l3_tp = $mk_post( 9403, 'Abilica - Mill 30 Tredemølle', '374661', 14999, 'Treningspartner', 'Tredemøller' );
$p_l3_sg = $mk_post( 9404, 'Tredemølle Mill 30 *Best i test 2024*', '7051943746619', 15499, 'Abilica (Sportgymbutikken)', 'Tredemøller' );

$p_l4_a = $mk_post( 9405, 'Abilica - TM 99 BT Tredemølle', 'sku_a', 19999, 'Treningspartner', 'Tredemøller' );
$p_l4_b = $mk_post( 9406, 'Tredemølle TM 99 BT – Black Edition', 'sku_b', 20999, 'Abilica (Sportgymbutikken)', 'Tredemøller' );

$p_sale_a = $mk_post( 9407, 'Abilica - WinRacer Spinningsykkel', '374082', 7499, 'Treningspartner', 'Treningssykler' );
$p_sale_b = $mk_post( 9408, 'Abilica WinRacer Spinningsykkel', '7051943740827', 9999, 'Gymgrossisten', 'Treningssykler' );
$mock_post_meta[9407][ Gear_Engine_CPT::META_REGULAR_PRICE ] = 9999;
$mock_post_meta[9408][ Gear_Engine_CPT::META_REGULAR_PRICE ] = 9999;

$prev_query_posts = $mock_query_posts;
$mock_query_posts = array( $p_l2_tp, $p_l2_sg, $p_l3_tp, $p_l3_sg, $p_l4_a, $p_l4_b, $p_sale_a, $p_sale_b );
$l4_feed          = Gear_Engine_Price_Comparison::get_feed();
$l4_by_id         = array();
foreach ( $l4_feed as $row ) {
	$l4_by_id[ $row['id'] ] = $row;
}
assert_test(
	count( $l4_feed ) === 4
	&& count( $l4_by_id[9401]['stores'] ?? array() ) === 2
	&& ( $l4_by_id[9401]['ean'] ?? '' ) === '7051949999991',
	'Layer 2 (Brand+Scope+MPN) merges differently titled products across SKU + GTIN'
);
assert_test(
	count( $l4_by_id[9403]['stores'] ?? array() ) === 2
	&& ( $l4_by_id[9403]['ean'] ?? '' ) === '7051943746619',
	'Layer 3 (SKU-in-EAN-13) merges Treningspartner SKU 374661 with 7051943746619 without MPN meta'
);
assert_test(
	count( $l4_by_id[9405]['stores'] ?? array() ) === 2,
	'Layer 4 (canonical title fallback) strips promo fluff like Black Edition'
);
$sale_stores = $l4_by_id[9407]['stores'] ?? array();
assert_test(
	count( $sale_stores ) === 2
	&& (float) ( $sale_stores[0]['originalPrice'] ?? 0 ) === 9999.0
	&& null === ( $sale_stores[1]['originalPrice'] ?? null ),
	'stores[] includes originalPrice only for discounted store rows'
);
assert_test(
	strpos( $js_content, 'ge-m3-ldrow-original' ) !== false
	&& strpos( $omni_css_content, '.ge-m3-ldrow-original' ) !== false,
	'JS and CSS render crossed-out per-store originalPrice in product modal'
);

$mock_query_posts = $prev_query_posts;
foreach ( array( 9401, 9402, 9403, 9404, 9405, 9406, 9407, 9408 ) as $tmp_id ) {
	unset( $mock_post_meta[ $tmp_id ], $mock_terms[ $tmp_id ] );
}

echo "========================================================\n";
if ( $failed === 0 ) {
	echo "ALL PRICE COMPARISON TESTS PASSED ($passed/$passed)\n";
} else {
	echo "TESTS FAILED ($failed failed, $passed passed)\n";
	exit( 1 );
}
echo "========================================================\n";
