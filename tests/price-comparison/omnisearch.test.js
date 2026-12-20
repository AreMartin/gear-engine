/**
 * Omnisearch AP2 unit tests (Norwegian normalization, relevance scoring,
 * picker matching, and canonical DEPARTMENTS coverage).
 *
 * Run with: node tests/price-comparison/omnisearch.test.js
 */
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const jsPath = path.resolve(__dirname, '../../modules/price-comparison/assets/js/omnisearch-core.js');
const catalogJsPath = path.resolve(__dirname, '../../modules/price-comparison/assets/js/price-comparison.js');
const jsSource = fs.readFileSync(jsPath, 'utf8');

const dispatchedEvents = [];
const sandbox = {
	console,
	Math,
	Number,
	String,
	Array,
	Object,
	RegExp,
	JSON,
	Promise,
	Date,
	URL,
	URLSearchParams,
	encodeURIComponent,
	decodeURIComponent,
	parseInt,
	parseFloat,
	isNaN,
	setTimeout,
	clearTimeout,
	dataLayer: [],
	CustomEvent: function CustomEvent(type, opts) {
		this.type = type;
		this.detail = opts ? opts.detail : undefined;
	},
	dispatchEvent: function (evt) {
		dispatchedEvents.push(evt);
		return true;
	},
	document: {
		readyState: 'loading',
		addEventListener: function () {},
		getElementById: function () { return null; },
		querySelectorAll: function () { return []; },
		body: { appendChild: function () {} }
	}
};
sandbox.window = sandbox;
sandbox.globalThis = sandbox;

vm.runInNewContext(jsSource, sandbox, { filename: 'price-comparison.js' });

const api = sandbox.window.GearEnginePriceComparison;
assert(api, 'window.GearEnginePriceComparison must be exposed');

let passed = 0;
function check(label, fn) {
	fn();
	passed++;
	console.log(' [PASS] ' + label);
}

// 1. Norwegian normalization
check('normalizeSearchText folds ø, å, æ, and hyphens', function () {
	assert.strictEqual(api.normalizeSearchText('Tredemølle'), 'tredemolle');
	assert.strictEqual(api.normalizeSearchText('Løpebånd'), 'lopeband');
	assert.strictEqual(api.normalizeSearchText('Kne-støtte'), 'kne stotte');
	assert.strictEqual(api.normalizeSearchText('ÆØÅ'), 'aeoa');
	assert.strictEqual(api.normalizeSearchText('  TENS_apparat—Pro  '), 'tens apparat pro');
});

// 2. Relevance scoring
check('scoreProductForQuery ranks exact title > brand > category', function () {
	const exact = { name: 'Sole F85', brand: 'Sole', category: 'Tredemøller', inStock: true, stores: [{ shop: 'A' }], discount: 0 };
	const brandHit = { name: 'F63 Trening', brand: 'Sole F85 Series', category: 'Tredemøller', inStock: true, stores: [{ shop: 'A' }], discount: 0 };
	const catHit = { name: 'Abilica 2000', brand: 'Abilica', category: 'Sole F85', inStock: true, stores: [{ shop: 'A' }], discount: 0 };

	const sExact = api.scoreProductForQuery(exact, 'sole f85', ['sole', 'f85']);
	const sBrand = api.scoreProductForQuery(brandHit, 'sole f85', ['sole', 'f85']);
	const sCat = api.scoreProductForQuery(catHit, 'sole f85', ['sole', 'f85']);

	assert(sExact > sBrand, 'Exact title (' + sExact + ') must beat brand (' + sBrand + ')');
	assert(sBrand > sCat, 'Brand (' + sBrand + ') must beat category (' + sCat + ')');
});

check('scoreProductForQuery favors in-stock products over out-of-stock', function () {
	const inStock = { name: 'Concept2 RowErg', brand: 'Concept2', category: 'Romaskiner', inStock: true, stores: [{ shop: 'A' }], discount: 0 };
	const outStock = { name: 'Concept2 RowErg', brand: 'Concept2', category: 'Romaskiner', inStock: false, stores: [{ shop: 'A' }], discount: 0 };

	assert(
		api.scoreProductForQuery(inStock, 'concept2', ['concept2']) >
		api.scoreProductForQuery(outStock, 'concept2', ['concept2']),
		'In-stock must score higher than out-of-stock'
	);
});

check('scoreProductForQuery boosts multi-store and discounted items', function () {
	const plain = { name: 'Abilica Tredemølle', brand: 'Abilica', category: 'Tredemøller', inStock: true, stores: [{ shop: 'A' }], discount: 0 };
	const boosted = { name: 'Abilica Tredemølle', brand: 'Abilica', category: 'Tredemøller', inStock: true, stores: [{ shop: 'A' }, { shop: 'B' }, { shop: 'C' }], discount: 20 };

	const delta = api.scoreProductForQuery(boosted, 'tredemolle', ['tredemolle']) - api.scoreProductForQuery(plain, 'tredemolle', ['tredemolle']);
	assert.strictEqual(delta, 24, 'Expected +12 (2+ stores) + +4 (3+ stores) + +8 (>=10% discount) = +24');
});

// 3. matchGearPickerForProduct fixes
check('matchGearPickerForProduct routes Ankelstøtte Aircast to ankelstotte', function () {
	const match = api.matchGearPickerForProduct({ name: 'Ankelstøtte Aircast', category: 'Ankelstøtter' });
	assert(match && match.slug === 'ankelstotte', 'Expected ankelstotte, got ' + (match ? match.slug : 'null'));
});

check('matchGearPickerForProduct does not match "manuell" as manualer', function () {
	const match = api.matchGearPickerForProduct({ name: 'Manuell ergometersykkel', category: 'Treningssykler' });
	assert(match && match.slug === 'ergometersykkel', 'Expected ergometersykkel, got ' + (match ? match.slug : 'null'));
});

check('matchGearPickerForProduct does not match "intensitet" as tens/rehab-guide', function () {
	const match = api.matchGearPickerForProduct({ name: 'Trening med høy intensitet', category: 'Annet' });
	assert.strictEqual(match, null, 'Expected null, got ' + (match ? match.slug : 'null'));
});

check('matchGearPickerForProduct matches Justerbare manualer and TENS-apparat correctly', function () {
	const dMatch = api.matchGearPickerForProduct({ name: 'Justerbare manualer 20 kg', category: 'Manualer' });
	assert(dMatch && dMatch.slug === 'manualer', 'Expected manualer');
	const tMatch = api.matchGearPickerForProduct({ name: 'TENS-apparat', category: 'TENS-apparater' });
	assert(tMatch && tMatch.slug === 'rehab-guide', 'Expected rehab-guide');
});

// 4. DEPARTMENTS coverage
check('DEPARTMENTS includes all canonical upscaler categories', function () {
	const allCats = new Set();
	api.DEPARTMENTS.forEach(function (d) {
		d.categories.forEach(function (c) { allCats.add(c); });
	});
	['Balanseutstyr', 'Pedaltrener', 'Treningsbenk', 'Multigym', 'Støtte & Bandasje', 'Kulde & Varme'].forEach(function (cat) {
		assert(allCats.has(cat), 'Missing canonical category: ' + cat);
	});
});

// 5. inferDepartment word boundaries
check('inferDepartment handles multigym, kulde/varme, and word boundaries', function () {
	assert.strictEqual(api.inferDepartment({ name: 'NordicTrack Multigym', category: 'Annet' }), 'styrke');
	assert.strictEqual(api.inferDepartment({ name: 'Kulde- og varmepakning', category: 'Annet' }), 'restitusjon');
	assert.strictEqual(api.inferDepartment({ name: 'Trening med høy intensitet', category: 'Annet' }), 'kondisjon');
});

// 6. AP3: resolveModalStoreMetrics (maxPrice & isBest when out-of-stock store is last)
check('resolveModalStoreMetrics computes real maxPrice and respects spread', function () {
	const stores = [
		{ shop: 'Shop A', price: 10990, inStock: true, isBest: true },
		{ shop: 'Shop B', price: 13990, inStock: true, isBest: false },
		{ shop: 'Shop C', price: 9990, inStock: false, isBest: false }
	];
	const metrics = api.resolveModalStoreMetrics(stores, 10990);
	assert.strictEqual(metrics.maxPrice, 13990, 'maxPrice must ignore ordering and use highest store price');
	assert.strictEqual(metrics.samePrice, false);
	assert.strictEqual(metrics.hasPriceSpread, true);
	assert.strictEqual(metrics.stores[0].isBest, true, 'Shop A (lowest in-stock) stays best');
	assert.strictEqual(metrics.stores[1].isBest, false);
	assert.strictEqual(metrics.stores[2].isBest, false, 'Out-of-stock Shop C must not be marked best');
});

check('resolveModalStoreMetrics clears isBest and sets samePrice when all stores match', function () {
	const stores = [
		{ shop: 'Gymgrossisten', price: 5499, inStock: true, isBest: true },
		{ shop: 'Treningspartner', price: 5499, inStock: true, isBest: false }
	];
	const metrics = api.resolveModalStoreMetrics(stores, 5499);
	assert.strictEqual(metrics.maxPrice, 5499);
	assert.strictEqual(metrics.samePrice, true);
	assert.strictEqual(metrics.hasPriceSpread, false);
	assert.strictEqual(metrics.stores[0].isBest, false, 'No single store gets BEST PRIS on identical prices');
	assert.strictEqual(metrics.stores[1].isBest, false);
});

check('resolveModalStoreMetrics marks all tied lowest in-stock stores when a pricier store exists', function () {
	const stores = [
		{ shop: 'Gymgrossisten', price: 5499, inStock: true },
		{ shop: 'Treningspartner', price: 5499, inStock: true },
		{ shop: 'Sportgymbutikken', price: 5999, inStock: true }
	];
	const metrics = api.resolveModalStoreMetrics(stores, 5499);
	assert.strictEqual(metrics.samePrice, false);
	assert.strictEqual(metrics.hasPriceSpread, true);
	assert.strictEqual(metrics.stores[0].isBest, true);
	assert.strictEqual(metrics.stores[1].isBest, true);
	assert.strictEqual(metrics.stores[2].isBest, false);
});

check('resolveModalStoreMetrics clears isBest for tied in-stock stores when only cheaper store is out of stock', function () {
	const stores = [
		{ shop: 'Shop A', price: 5000, inStock: true },
		{ shop: 'Shop B', price: 5000, inStock: true },
		{ shop: 'Shop C', price: 4500, inStock: false }
	];
	const metrics = api.resolveModalStoreMetrics(stores, 5000);
	assert.strictEqual(metrics.maxPrice, 5000);
	assert.strictEqual(metrics.hasPriceSpread, false);
	assert.strictEqual(metrics.stores[0].isBest, false);
	assert.strictEqual(metrics.stores[1].isBest, false);
	assert.strictEqual(metrics.stores[2].isBest, false);
});

check('resolveModalStoreMetrics handles manual zero-price store without false samePrice or BEST PRIS', function () {
	const mixed = api.resolveModalStoreMetrics([
		{ shop: 'Gymgrossisten', price: 14990, inStock: true },
		{ shop: 'Maxa', price: 0, inStock: true }
	], 14990);
	assert.strictEqual(mixed.samePrice, false);
	assert.strictEqual(mixed.hasPriceSpread, false);
	assert.strictEqual(mixed.lowestPrice, 14990);
	assert.strictEqual(mixed.maxPrice, 14990);
	assert.strictEqual(mixed.stores[0].isBest, false);
	assert.strictEqual(mixed.stores[1].isBest, false);

	const solo = api.resolveModalStoreMetrics([
		{ shop: 'Maxa', price: 0, inStock: true }
	], 0);
	assert.strictEqual(solo.lowestPrice, 0);
	assert.strictEqual(solo.samePrice, false);
	assert.strictEqual(solo.stores[0].isBest, false);

	assert(api.getMerchantFavicon('Maxa').includes('domain=maxa.no&sz=128'));
});

// 7. AP3: trackSearchEvent pushes to dataLayer and dispatches CustomEvent with query truncation
check('trackSearchEvent pushes to dataLayer, dispatches CustomEvent, and caps query length', function () {
	sandbox.dataLayer.length = 0;
	dispatchedEvents.length = 0;
	const longQuery = '  ' + 'a'.repeat(140) + '  ';
	api.trackSearchEvent('select_product', { query: longQuery, id: 42 });

	assert.strictEqual(sandbox.dataLayer.length, 1);
	assert.strictEqual(sandbox.dataLayer[0].event, 'gear_engine_search_event');
	assert.strictEqual(sandbox.dataLayer[0].search_action, 'select_product');
	assert.strictEqual(sandbox.dataLayer[0].id, 42);
	assert.strictEqual(sandbox.dataLayer[0].query.length, 100);

	assert.strictEqual(dispatchedEvents.length, 1);
	assert.strictEqual(dispatchedEvents[0].type, 'gear_engine_search_event');
	assert.strictEqual(dispatchedEvents[0].detail.action, 'select_product');
	assert.strictEqual(dispatchedEvents[0].detail.query.length, 100);
});

// 8. Article search relevance ranking
check('scoreArticleForQuery ranks exact title > starts with > title words > category > excerpt with Norwegian folding', function () {
	const exact = { title: 'Løpekne', category: 'Kne', keywords: '', subtitle: '' };
	const startsWith = { title: 'Løpekne – øvelser og behandling', category: 'Kne', keywords: '', subtitle: '' };
	const wordsInTitle = { title: 'Slik blir du kvitt løpekne hjemme', category: 'Rehab', keywords: '', subtitle: '' };
	const catHit = { title: 'Styrketrening for bein', category: 'Løpekne', keywords: '', subtitle: '' };
	const excerptHit = { title: 'Skadeforebygging', category: 'Trening', keywords: '', subtitle: 'Vanlig plage som løpekne' };

	const sExact = api.scoreArticleForQuery(exact, 'lopekne', ['lopekne']);
	const sStart = api.scoreArticleForQuery(startsWith, 'lopekne', ['lopekne']);
	const sTitle = api.scoreArticleForQuery(wordsInTitle, 'lopekne', ['lopekne']);
	const sCat = api.scoreArticleForQuery(catHit, 'lopekne', ['lopekne']);
	const sExcerpt = api.scoreArticleForQuery(excerptHit, 'lopekne', ['lopekne']);

	assert(sExact > sStart, 'Exact (' + sExact + ') must beat startsWith (' + sStart + ')');
	assert(sStart > sTitle, 'startsWith (' + sStart + ') must beat wordsInTitle (' + sTitle + ')');
	assert(sTitle > sCat, 'wordsInTitle (' + sTitle + ') must beat category (' + sCat + ')');
	assert(sCat > sExcerpt, 'category (' + sCat + ') must beat excerpt (' + sExcerpt + ')');
});

// 9. Arbeidspakke 1 regressions: no fabricated specs, safeUrl allowlist, encoded favicon domain
check('ensureProductSpecs never fabricates specs from price', function () {
	const empty = { name: 'Ukjent Tredemølle Pro', category: 'Tredemølle', currentPrice: 29990, specs: {} };
	const one = { name: 'Concept2 RowErg', category: 'Romaskin', currentPrice: 12990, specs: { Motstand: 'Luftmotstand' } };
	assert.deepStrictEqual(api.ensureProductSpecs(empty), {});
	assert.deepStrictEqual(api.ensureProductSpecs(one), { Motstand: 'Luftmotstand' });
});

check('safeUrl blocks javascript:/data: and allows https:/relative paths', function () {
	assert.strictEqual(api.safeUrl('javascript:alert(1)'), '#');
	assert.strictEqual(api.safeUrl('data:text/html,<script>alert(1)</script>'), '#');
	assert.strictEqual(api.safeUrl('//evil.example/x'), '#');
	assert.strictEqual(api.safeUrl('https://fysionett.no/test'), 'https://fysionett.no/test');
	assert.strictEqual(api.safeUrl('/utstyrsvelgere/?type=treadmill'), '/utstyrsvelgere/?type=treadmill');
});

check('getMerchantFavicon encodes domain safely', function () {
	const fav = api.getMerchantFavicon('butikk&evil=1.no');
	assert(fav.includes('domain=butikk%26evil%3D1.no&sz=128'), 'Expected encoded domain, got: ' + fav);
});

check('formatSuggestProductTitle avoids duplicating brand prefix already in product name', function () {
	assert.strictEqual(api.formatSuggestProductTitle({ brand: 'Abilica', name: 'Abilica Voyage BT Mosjonssykkel' }), 'Abilica Voyage BT Mosjonssykkel');
	assert.strictEqual(api.formatSuggestProductTitle({ brand: 'Abilica', name: 'Abilica - Voyage BT Ergometersykkel' }), 'Abilica - Voyage BT Ergometersykkel');
	assert.strictEqual(api.formatSuggestProductTitle({ brand: 'Abilica', name: 'Trimsykkel Voyage BT' }), 'Abilica Trimsykkel Voyage BT');
});

check('findFysioScoreRecord matches altIds and zero-padded GTINs, and scoreProductForQuery boosts hasScore', function () {
	const prev = sandbox.FysioProductScores;
	sandbox.FysioProductScores = {
		records: [
			{ gearPostId: 502, ean: '7051943736085', hasScore: true, totalFormatted: '8,8', articles: [{ title: 'Test av Voyage BT', url: 'https://fysionett.no/test-voyage/' }] }
		]
	};
	try {
		const byAlt = api.findFysioScoreRecord({ id: 501, altIds: [502], ean: '373608', name: 'Abilica Voyage BT' });
		assert(byAlt && byAlt.gearPostId === 502, 'Expected match via merged altIds');

		const byEan = api.findFysioScoreRecord({ id: 999, ean: '07051943736085', name: 'Abilica Voyage BT' });
		assert(byEan && byEan.gearPostId === 502, 'Expected match via stripped leading-zero GTIN-14');

		const unscored = { id: 777, name: 'Abilica Voyage BT', brand: 'Abilica', category: 'Treningssykler', inStock: true, stores: [{ shop: 'A' }], discount: 0 };
		const scored = { id: 501, altIds: [502], name: 'Abilica Voyage BT', brand: 'Abilica', category: 'Treningssykler', inStock: true, stores: [{ shop: 'A' }], discount: 0 };
		assert.strictEqual(
			api.scoreProductForQuery(scored, 'voyage', ['voyage']) - api.scoreProductForQuery(unscored, 'voyage', ['voyage']),
			15,
			'Expected +15 relevance boost for hasScore: true record'
		);
	} finally {
		sandbox.FysioProductScores = prev;
	}
});

// 10. Catalog add-on attaches cleanly on top of omnisearch-core.js
check('price-comparison.js catalog add-on attaches QUICK_FILTER_DEFS and init on top of omnisearch-core.js', function () {
	const catalogSource = fs.readFileSync(catalogJsPath, 'utf8');
	vm.runInNewContext(catalogSource, sandbox, { filename: 'price-comparison.js' });
	assert(api.QUICK_FILTER_DEFS && Array.isArray(api.QUICK_FILTER_DEFS.universal), 'QUICK_FILTER_DEFS.universal must exist after loading catalog add-on');
	assert.strictEqual(typeof api.init, 'function');
});

console.log('ALL OMNISEARCH AP2+AP3+ARTICLES TESTS PASSED (' + passed + '/' + passed + ')');
