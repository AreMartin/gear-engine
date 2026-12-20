/**
 * Price Comparison Catalog Add-on (Material 3).
 *
 * Depends on omnisearch-core.js (window.GearEnginePriceComparison._core).
 * Loaded only on pages containing [gear_engine_price_comparison].
 *
 * @package GearEngine
 */

(function () {
	'use strict';

	var API = window.GearEnginePriceComparison;
	var C = API && API._core;
	if (!C) {
		return;
	}

	var DEPARTMENTS = C.DEPARTMENTS;
	var ic = C.ic;
	var CHIP_CHECK = C.CHIP_CHECK;
	var parseSearchIndexAttr = C.parseSearchIndexAttr;
	var registerSharedFeed = C.registerSharedFeed;
	var attachOmniSearch = C.attachOmniSearch;
	var inferDepartment = C.inferDepartment;
	var ensureProductSpecs = C.ensureProductSpecs;
	var getAntiFitNotes = C.getAntiFitNotes;
	var formatPrice = C.formatPrice;
	var escapeHtml = C.escapeHtml;
	var safeUrl = C.safeUrl;
	var renderShopAvatarHtml = C.renderShopAvatarHtml;
	var renderMerchantLogoHtml = C.renderMerchantLogoHtml;
	var stockHtml = C.stockHtml;
	var normalizeFeedProducts = C.normalizeFeedProducts;
	var renderProductDetailModalView = C.renderProductDetailModalView;

	var QUICK_FILTER_DEFS = {
		universal: [
			{ id: 'in_stock', label: 'Kun på lager', test: function (p) { return p.inStock === true; } },
			{ id: 'on_sale', label: 'På tilbud', test: function (p) { return (p.discount && p.discount > 0) || (p.originalPrice && p.originalPrice > p.currentPrice); } }
		],
		kondisjon: [
			{ id: 'intervall', label: '20+ km/t (intervall)', test: function (p) { return (p.specs && p.specs['Toppfart'] && parseFloat(p.specs['Toppfart']) >= 20) || (p.name && /2[0-9]\s*km|f85/i.test(p.name)); } },
			{ id: 'kraftig_motor', label: '4.0+ HK motor', test: function (p) { return p.specs && p.specs['Motor'] && parseFloat(p.specs['Motor']) >= 4.0; } },
			{ id: 'hoy_vekt', label: 'Maksvekt 150+ kg', test: function (p) { return p.specs && p.specs['Brukervekt'] && parseFloat(p.specs['Brukervekt']) >= 150; } }
		],
		styrke: [
			{ id: 'justerbar', label: 'Justerbare', test: function (p) { return (p.specs && p.specs['Plassbesparende'] === 'Ja') || (p.specs && p.specs['Type'] && p.specs['Type'].indexOf('Justerbar') !== -1) || (p.name && p.name.indexOf('Justerbare') !== -1); } },
			{ id: 'tung_last', label: '300+ kg belastning', test: function (p) { return p.specs && p.specs['Maksbelastning'] && parseFloat(p.specs['Maksbelastning']) >= 300; } },
			{ id: 'under_2000', label: 'Under 2 000,-', test: function (p) { return p.currentPrice < 2000; } }
		],
		rehabilitering: [
			{ id: 'neoprenfri', label: 'Uten neopren', test: function (p) { return p.specs && p.specs['Neopren'] === 'Nei'; } },
			{ id: 'patella', label: 'Patella-avlastning', test: function (p) { return p.specs && p.specs['Støttenivå'] && p.specs['Støttenivå'].indexOf('Patella') !== -1; } },
			{ id: 'under_1000', label: 'Under 1 000,-', test: function (p) { return p.currentPrice < 1000; } }
		],
		restitusjon: [
			{ id: 'dypvev', label: 'Dypvev (14+ mm)', test: function (p) { return (p.specs && p.specs['Slaglengde'] && parseFloat(p.specs['Slaglengde']) >= 14) || (p.name && /g5|theragun/i.test(p.name)); } },
			{ id: 'lang_batteri', label: '150+ min batteri', test: function (p) { return p.specs && p.specs['Batteri'] && parseFloat(p.specs['Batteri']) >= 150; } }
		]
	};


	function renderPills(container, items, activeItems, onToggle, isShop) {
		container.innerHTML = '';
		items.forEach(function (item) {
			var isActive = item === 'Alle' ? activeItems.length === 0 : activeItems.indexOf(item) !== -1;
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'ge-m3-filter-pill ge-filter-pill-btn m3-sl' + (isShop && item !== 'Alle' ? ' ge-m3-filter-pill-shop' : '') + (isActive ? ' is-active' : '');
			btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');

			if (isShop && item !== 'Alle') {
				btn.innerHTML = CHIP_CHECK + renderShopAvatarHtml(item) + '<span>' + escapeHtml(item) + '</span>';
			} else {
				btn.innerHTML = CHIP_CHECK + '<span>' + escapeHtml(item) + '</span>';
			}

			btn.addEventListener('click', function () { onToggle(item); });
			container.appendChild(btn);
		});
	}


	function renderListDrawerHtml(p, isOverlay) {
		var stores = (p.stores && p.stores.length > 0) ? p.stores : [
			{ shop: p.shop || 'Nettbutikk', price: p.currentPrice, inStock: p.inStock, isBest: true, url: p.url || '#' }
		];
		var lowestPrice = p.currentPrice || stores[0].price;
		var maxPrice = stores[stores.length - 1].price;

		var h = '<div class="ge-m3-ldrawer' + (isOverlay ? ' ge-m3-stores-table ge-m3-stores-popover ge-m3-grid-stores' : '') + '">' +
			'<div class="ge-m3-ldrawer-head">' +
				'<div class="ge-m3-ldrawer-info">' +
					'<span class="ge-m3-brand">' + escapeHtml(p.brand || 'UTSTYR') + '</span>' +
					'<h4 class="ge-m3-ldrawer-title">' + escapeHtml(p.name) + '</h4>' +
					'<span class="ge-m3-ldrawer-meta">Prissammenligning (' + stores.length + ' butikker)</span>' +
					'<span class="ge-m3-ldrawer-range">Fra ' + formatPrice(lowestPrice) + ' til ' + formatPrice(maxPrice) + '</span>' +
				'</div>' +
				'<button type="button" class="ge-m3-icon-btn m3-sl" data-close-id="' + p.id + '" title="Lukk forhandlerliste" aria-label="Lukk">' + ic('close') + '</button>' +
			'</div>' +
			'<div class="ge-m3-ldrawer-rows">';

		stores.forEach(function (st) {
			var isBest = st.price === lowestPrice;
			var rowClass = 'ge-m3-ldrow ge-m3-ldrow-link' + (isBest ? ' is-best-deal' : '');
			var storeAction = isOverlay ? ic('shopping_cart') : 'Kjøp';
			h += '<a href="' + escapeHtml(safeUrl(st.url)) + '" target="_blank" rel="noopener sponsored" aria-label="Kjøp hos ' + escapeHtml(st.shop) + ' for ' + formatPrice(st.price) + (st.inStock ? ', på lager' : ', utsolgt') + '" class="' + rowClass + '">' +
				(isBest ? '<span class="ge-m3-store-tag">Best pris</span>' : '') +
				'<span class="ge-m3-ldrow-name">' +
					renderMerchantLogoHtml(st.shop) +
					escapeHtml(st.shop) +
					'<span class="ge-m3-ldrow-dot ' + (st.inStock ? 'is-in-stock' : 'is-out-of-stock') + '" title="' + (st.inStock ? 'På lager' : 'Utsolgt') + '"></span>' +
					'<span class="ge-m3-sr-only">' + (st.inStock ? 'På lager' : 'Utsolgt') + '</span>' +
				'</span>' +
				'<span class="ge-m3-ldrow-right">' +
					'<span class="ge-m3-ldrow-price">' + formatPrice(st.price) + '</span>' +
					'<span class="ge-m3-store-btn ge-m3-btn ge-m3-btn--filled m3-sl" aria-hidden="true">' + storeAction + '</span>' +
				'</span>' +
			'</a>';
		});

		return h + '</div></div>';
	}

	function renderStoresDrawer(p, isOverlay) {
		if (!p.stores || p.stores.length === 0) return '';
		return renderListDrawerHtml(p, isOverlay);
	}

	function compareToggleHtml(p, isChecked) {
		return '<label class="ge-m3-cmp-toggle ge-card-cmp-label">' +
			'<input type="checkbox" class="ge-m3-cmp-chk ge-comp-chk" data-id="' + p.id + '" ' + (isChecked ? 'checked' : '') + ' />' +
			'<span class="ge-m3-cmp-box ge-list-compare-box" aria-hidden="true"></span>' +
			'<span>Sammenlign</span>' +
		'</label>';
	}

	function priceRowHtml(p, showSavings, save) {
		return '<div class="ge-m3-price-row">' +
			'<span class="ge-m3-price-current">' + formatPrice(p.currentPrice) + '</span>' +
			(p.originalPrice ? '<span class="ge-m3-price-original">' + formatPrice(p.originalPrice) + '</span>' : '') +
			(showSavings ? '<span class="ge-m3-savings-chip ge-savings-chip">Spar ' + formatPrice(save) + '</span>' : '') +
		'</div>';
	}

	// Retailer disclosure row (several stores) or static row (one store)
	function shopRowHtml(p, storeCount, isOpen, titleText, isList) {
		var listCls = isList ? ' ge-m3-shop-row--list ge-list-shop-row' : '';
		var hasStores = storeCount > 1 && p.stores && p.stores.length > 1;
		var chevronDownSvg = '<svg class="ge-m3-chevron-down" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>';
		var chevronUpSvg = '<svg class="ge-m3-chevron-up" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="18 15 12 9 6 15"></polyline></svg>';
		if (hasStores) {
			return '<button type="button" class="ge-m3-shop-compare-trigger m3-sl' + listCls + (isOpen ? ' is-open' : '') + '" data-id="' + p.id + '" aria-expanded="' + (isOpen ? 'true' : 'false') + '" title="' + escapeHtml(titleText) + '">' +
				'<span class="ge-m3-shop-name">' +
					renderMerchantLogoHtml(p.shop) +
					(isList ? '<span class="ge-m3-shop-line"><span class="ge-m3-shop-prefix">Best pris:</span> <b>' + escapeHtml(p.shop || 'Nettbutikk') + '</b></span>' : '<b>' + escapeHtml(p.shop || 'Nettbutikk') + '</b>') +
				'</span>' +
				(isList
					? '<span class="ge-m3-compare-badge">' + storeCount + ' butikker ' + (isOpen ? chevronUpSvg : chevronDownSvg) + '</span>'
					: '<span class="ge-m3-compare-badge" title="' + storeCount + ' butikker" aria-label="' + storeCount + ' butikker">' + storeCount + ' ' + chevronDownSvg + '</span>') +
			'</button>';
		}
		return '<div class="ge-m3-single-shop-row' + listCls + '">' +
			'<div class="ge-m3-shop-name">' +
				renderMerchantLogoHtml(p.shop) +
				'<b>' + escapeHtml(p.shop || 'Nettbutikk') + '</b>' +
			'</div>' +
			stockHtml(p.inStock, 'ge-m3-stock-badge') +
		'</div>';
	}

	// RENDER 1: GRID CARD
	function renderGridCardHtml(p, state, cardIdx) {
		var imgLoading = (typeof cardIdx === 'number' && cardIdx < 6) ? 'eager' : 'lazy';
		var hasDisc = p.discount && p.discount > 0;
		var storeCount = (p.stores && p.stores.length > 0) ? p.stores.length : ((p.otherShops || 0) + 1);
		var isOpen = !!(state.openStores && state.openStores[p.id]);
		var isChecked = state.selectedForCompare.indexOf(p.id) !== -1;
		var origP = (p.originalPrice !== undefined && p.originalPrice !== null) ? Number(p.originalPrice) : ((p.old !== undefined && p.old !== null) ? Number(p.old) : ((p.oldPrice !== undefined && p.oldPrice !== null) ? Number(p.oldPrice) : 0));
		var currP = Number(p.currentPrice || p.price || 0);
		var save = (origP && origP > currP) ? (origP - currP) : 0;
		var showSavings = (state.sortBy === 'savings_desc' || state.sortBy === 'save') && save > 0;
		var cardUrl = safeUrl(p.url);
		var safeImg = p.image && p.image.length > 5 ? p.image : '';

		return '' +
		'<div class="ge-m3-card-grid ge-card-grid">' +
			compareToggleHtml(p, isChecked) +
			'<div class="ge-m3-img-wrap ge-card-grid-img-wrap" data-detail-id="' + p.id + '" title="Vis produktdetaljer og spesifikasjoner">' +
				(hasDisc ? '<span class="ge-m3-deal-chip ge-discount-badge">-' + p.discount + ' %</span>' : '') +
				(safeImg ? '<img src="' + escapeHtml(safeImg) + '" alt="' + escapeHtml(p.name) + '" class="ge-m3-product-img" loading="' + imgLoading + '" decoding="async" onerror="this.style.display=\'none\';" />' : '') +
			'</div>' +
			'<div class="ge-m3-card-content">' +
				'<span class="ge-m3-brand">' + escapeHtml(p.brand || 'UTSTYR') + '</span>' +
				'<h3 class="ge-m3-card-title" data-detail-id="' + p.id + '" tabindex="0">' + escapeHtml(p.name) + '</h3>' +
				'<div class="ge-m3-card-bottom">' +
					priceRowHtml(p, showSavings, save) +
					shopRowHtml(p, storeCount, isOpen, 'Klikk for å sammenligne priser fra alle ' + storeCount + ' butikker', false) +
					(isOpen && storeCount > 1 && p.stores && p.stores.length > 1 ? renderStoresDrawer(p, true) : '') +
					'<div class="ge-m3-card-action-row">' +
						'<button type="button" class="ge-m3-details-btn m3-sl" data-detail-id="' + p.id + '">' +
							'Detaljer ' + ic('chevron_right') +
						'</button>' +
						'<a href="' + escapeHtml(cardUrl) + '" target="_blank" rel="noopener sponsored" class="ge-m3-grid-cta" aria-label="Se tilbud hos ' + escapeHtml(p.shop || 'butikk') + '">' +
							'Til butikk ' + ic('ext') +
						'</a>' +
					'</div>' +
				'</div>' +
			'</div>' +
		'</div>';
	}

	// RENDER 2: LIST CARD (2-column responsive card layout)
	function renderListCardHtml(p, state, cardIdx) {
		var imgLoading = (typeof cardIdx === 'number' && cardIdx < 6) ? 'eager' : 'lazy';
		var hasDisc = p.discount && p.discount > 0;
		var storeCount = (p.stores && p.stores.length > 0) ? p.stores.length : ((p.otherShops || 0) + 1);
		var isOpen = !!(state.openStores && state.openStores[p.id]);
		var isChecked = state.selectedForCompare.indexOf(p.id) !== -1;
		var origP = (p.originalPrice !== undefined && p.originalPrice !== null) ? Number(p.originalPrice) : ((p.old !== undefined && p.old !== null) ? Number(p.old) : ((p.oldPrice !== undefined && p.oldPrice !== null) ? Number(p.oldPrice) : 0));
		var currP = Number(p.currentPrice || p.price || 0);
		var save = (origP && origP > currP) ? (origP - currP) : 0;
		var showSavings = (state.sortBy === 'savings_desc' || state.sortBy === 'save') && save > 0;
		var cardUrl = safeUrl(p.url);
		var safeImg = p.image && p.image.length > 5 ? p.image : '';

		return '' +
		'<div class="ge-m3-card-list ge-card-list">' +
			'<div class="ge-m3-list-main-row ge-list-main-row">' +
				'<div class="ge-m3-list-img-wrap" data-detail-id="' + p.id + '" title="Vis produktdetaljer og spesifikasjoner">' +
					(hasDisc ? '<span class="ge-m3-deal-chip ge-discount-badge">-' + p.discount + ' %</span>' : '') +
					(safeImg ? '<img src="' + escapeHtml(safeImg) + '" alt="' + escapeHtml(p.name) + '" class="ge-m3-product-img" loading="' + imgLoading + '" decoding="async" onerror="this.style.display=\'none\';" />' : '') +
				'</div>' +
				'<div class="ge-m3-list-content">' +
					'<div class="ge-m3-list-top">' +
						'<span class="ge-m3-brand">' + escapeHtml(p.brand || 'UTSTYR') + '</span>' +
						compareToggleHtml(p, isChecked) +
					'</div>' +
					'<h3 class="ge-m3-card-title" data-detail-id="' + p.id + '" tabindex="0">' + escapeHtml(p.name) + '</h3>' +
					'<div class="ge-m3-list-action-row">' +
						priceRowHtml(p, showSavings, save) +
						'<a href="' + escapeHtml(cardUrl) + '" target="_blank" rel="noopener sponsored" class="ge-m3-cta-btn ge-m3-btn ge-m3-btn--filled ge-m3-list-cta m3-sl">' +
							'Til butikk ' + ic('ext') +
						'</a>' +
					'</div>' +
				'</div>' +
			'</div>' +
			shopRowHtml(p, storeCount, isOpen, 'Klikk for å sammenligne forhandlere', true) +
			(isOpen && storeCount > 1 && p.stores && p.stores.length > 1 ? '<div class="ge-m3-list-drawer-wrap">' + renderStoresDrawer(p, false) + '</div>' : '') +
		'</div>';
	}


	function initPriceComparison() {
		var root = document.getElementById('fysionett-prissok-root');
		if (!root) return;

		root.classList.add('ge-m3-comp-wrapper');

		// 1. Parse feed data
		var rawData = root.getAttribute('data-feed');
		var products = [];
		if (rawData) {
			try {
				var parsed = JSON.parse(decodeURIComponent(rawData));
				if (Array.isArray(parsed) && parsed.length > 0) {
					products = parsed;
				}
			} catch (e) {
				console.error('[Gear Engine] Feil ved parsing av feed:', e);
			}
		}

		// Ensure every product has a normalized stores array and specs
		normalizeFeedProducts(products);

		// 2. Initial state & URL Parameters
		var urlParams = null;
		try {
			urlParams = new URLSearchParams(window.location.search);
		} catch (e) {}

		var initialDeptAttr = root.getAttribute('data-initial-department') || 'kondisjon';
		var initialCatAttr = root.getAttribute('data-initial-category') || 'Alle';

		var initialDept = (urlParams && urlParams.get('dept')) ? urlParams.get('dept') : initialDeptAttr;
		var initialCat = (urlParams && urlParams.get('cat')) ? urlParams.get('cat') : initialCatAttr;
		var initialQ = (urlParams && urlParams.get('q')) ? urlParams.get('q') : '';
		var initialOpenId = (urlParams && urlParams.get('open')) ? parseInt(urlParams.get('open'), 10) : 0;
		var initialSort = (urlParams && (urlParams.get('sort') || urlParams.get('sortBy'))) ? (urlParams.get('sort') || urlParams.get('sortBy')) : 'relevant';

		// If category set without department, infer department from category
		if (initialCat !== 'Alle' && (!urlParams || !urlParams.get('dept')) && !root.getAttribute('data-initial-department')) {
			DEPARTMENTS.forEach(function (d) {
				if (d.categories.indexOf(initialCat) !== -1) {
					initialDept = d.id;
				}
			});
		}

		// Verify initialDept is valid
		var deptExists = DEPARTMENTS.some(function (d) { return d.id === initialDept; });
		if (!deptExists) {
			initialDept = 'kondisjon';
		}

		var initialView = root.getAttribute('data-initial-view') || 'grid';
		var initialLimit = parseInt(root.getAttribute('data-initial-limit'), 10) || 12;

		var state = {
			products: products,
			viewMode: initialView === 'list' ? 'list' : 'grid',
			activeDepartment: initialDept,
			activeCategory: initialCat,
			searchQuery: initialQ,
			activeShops: [],
			activeBrands: [],
			activeQuickFilters: {},
			selectedForCompare: [],
			showOnlyDiffs: false,
			openStores: initialOpenId > 0 ? (function () { var o = {}; o[initialOpenId] = true; return o; })() : {},
			activeProductId: initialOpenId > 0 ? initialOpenId : null,
			minPrice: '',
			maxPrice: '',
			absMinPrice: 0,
			absMaxPrice: 100000,
			sortBy: initialSort,
			visibleCount: initialLimit,
			showFilters: false
		};

		function computeDepartmentPriceBounds() {
			var validPrices = state.products
				.filter(function (p) {
					var d = p.department || inferDepartment(p);
					return d === state.activeDepartment;
				})
				.map(function (p) { return p.currentPrice; })
				.filter(function (p) { return !isNaN(p) && p > 0; });

			if (validPrices.length === 0) {
				validPrices = state.products
					.map(function (p) { return p.currentPrice; })
					.filter(function (p) { return !isNaN(p) && p > 0; });
			}

			if (validPrices.length > 0) {
				state.absMinPrice = Math.floor(Math.min.apply(null, validPrices));
				state.absMaxPrice = Math.ceil(Math.max.apply(null, validPrices));
			}
		}

		computeDepartmentPriceBounds();

		// Render the initial static layout skeleton matching the Material 3 prototype
		renderSkeleton(root, state);

		var filterHost = root.closest('.ge-price-comp-wrapper') || root;
		var deptTrack = root.querySelector('#ge-dept-track');
		var catsBar = root.querySelector('#ge-comp-cats-bar');
		var deptAlert = root.querySelector('#ge-dept-alert');
		var searchBox = root.querySelector('#ge-search-box');
		var headerSearchSlot = root.querySelector('#ge-header-search-slot');
		var mobileSearchSlot = root.querySelector('#ge-mobile-search-slot');
		var controls = root.querySelector('.ge-m3-controls');
		var resultsCountWrap = root.querySelector('.ge-m3-results-count');
		var activeFiltersEl = document.createElement('div');
		activeFiltersEl.className = 'ge-comp-active-filters';
		activeFiltersEl.hidden = true;
		if (resultsCountWrap && resultsCountWrap.parentNode) {
			resultsCountWrap.parentNode.insertBefore(activeFiltersEl, resultsCountWrap.nextSibling);
		}
		var searchDebounceTimer = null;
		var sliderDebounceTimer = null;
		var searchInput = root.querySelector('#ge-search-input');
		var searchClear = root.querySelector('#ge-search-clear');
		var searchMic = root.querySelector('#ge-search-mic');
		var sortSelect = root.querySelector('#ge-sort-select');
		var filterToggleBtn = root.querySelector('#ge-filter-toggle');
		var filterBadge = root.querySelector('#ge-comp-filter-badge');
		var viewGridBtn = root.querySelector('#ge-view-grid-btn');
		var viewListBtn = root.querySelector('#ge-view-list-btn');
		var resultsCount = root.querySelector('#ge-comp-results-count');
		var cardsContainer = root.querySelector('#ge-comp-cards-container');
		var loadMoreWrap = root.querySelector('#ge-comp-load-more-wrap');
		var guideBanner = root.querySelector('#ge-guide-banner');
		var guideDismiss = root.querySelector('#ge-guide-dismiss');

		if (guideDismiss && guideBanner) {
			guideDismiss.addEventListener('click', function () {
				guideBanner.hidden = true;
			});
		}

		// Filter sheet elements (mounted on filterHost outside container-type for clean fixed positioning)
		var filterScrim = filterHost.querySelector('#ge-comp-filter-scrim');
		var filterPanel = filterHost.querySelector('#ge-comp-filter-panel');
		var filterCloseBtn = filterHost.querySelector('#ge-filter-close-btn');
		var quickFiltersPanelSlot = filterHost.querySelector('#ge-comp-quick-filters-panel-slot');
		var quickFiltersWrap = filterHost.querySelector('#ge-comp-quick-filters');
		var priceMinInput = filterHost.querySelector('#ge-price-min-input');
		var priceMaxInput = filterHost.querySelector('#ge-price-max-input');
		var sliderMin = filterHost.querySelector('#ge-slider-min');
		var sliderMax = filterHost.querySelector('#ge-slider-max');
		var sliderFillBar = filterHost.querySelector('#ge-slider-fill-bar');
		var brandsWrap = filterHost.querySelector('#ge-filter-brands-wrap');
		var shopsWrap = filterHost.querySelector('#ge-filter-shops-wrap');
		var filterResetBtn = filterHost.querySelector('#ge-filter-reset-btn');
		var filterApplyBtn = filterHost.querySelector('#ge-filter-apply-btn');

		if (searchInput && state.searchQuery) {
			searchInput.value = state.searchQuery;
		}

		// Placement: search is always positioned in header slot directly beneath title and subtitle
		function syncSearchPlacement() {
			if (!searchBox) return;
			var target = headerSearchSlot || root.querySelector('#ge-header-search-slot');
			if (target && searchBox.parentNode !== target) {
				target.appendChild(searchBox);
			}
		}

		function syncQuickFiltersPlacement() {
			syncSearchPlacement();
			var isMobileLayout = root.clientWidth <= 599;
			root.classList.toggle('is-mobile-layout', isMobileLayout);
			if (quickFiltersWrap && quickFiltersPanelSlot && quickFiltersWrap.parentNode !== quickFiltersPanelSlot) {
				quickFiltersPanelSlot.appendChild(quickFiltersWrap);
			}
		}

		// Render Level 1: Main Department Tabs with text indicator underline
		function renderDepartmentTabs() {
			if (!deptTrack) return;
			deptTrack.innerHTML = '';

			DEPARTMENTS.forEach(function (dept) {
				var isActive = state.activeDepartment === dept.id;
				var count = state.products.filter(function (p) {
					var d = p.department || inferDepartment(p);
					return d === dept.id;
				}).length;

				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'ge-m3-dept-btn ge-dept-btn m3-sl' + (isActive ? ' is-active' : '');
				btn.setAttribute('data-department', dept.id);
				btn.setAttribute('role', 'tab');
				btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
				if (count === 0 && !isActive) {
					btn.disabled = true;
					btn.setAttribute('aria-disabled', 'true');
				}
				btn.innerHTML = '<span>' + escapeHtml(dept.name) + '</span>' +
					(count > 0 ? '<span class="ge-m3-dept-count ge-dept-badge">' + count + '</span>' : '');

				btn.addEventListener('click', function () {
					if (state.activeDepartment === dept.id) return;
					state.searchQuery = '';
					if (searchInput) searchInput.value = '';
					switchDepartment(dept.id);
				});
				deptTrack.appendChild(btn);
			});
		}

		// Render Level 2: Sub-category Chips for Active Department with counts
		function renderCategoryChips() {
			if (!catsBar) return;
			catsBar.innerHTML = '';

			var currentDeptObj = DEPARTMENTS.filter(function (d) {
				return d.id === state.activeDepartment;
			})[0] || DEPARTMENTS[0];

			var cats = currentDeptObj.categories.slice();

			// Append any extra product categories for this department from feed
			state.products.forEach(function (p) {
				var d = p.department || inferDepartment(p);
				if (d === state.activeDepartment && p.category && p.category !== 'Annet' && cats.indexOf(p.category) === -1) {
					cats.push(p.category);
				}
			});

			function countFor(cat) {
				return state.products.filter(function (p) {
					var d = p.department || inferDepartment(p);
					return d === state.activeDepartment && (cat === 'Alle' || p.category === cat);
				}).length;
			}

			cats.forEach(function (cat) {
				var isActive = state.activeCategory === cat;
				var count = countFor(cat);
				if (count === 0 && cat !== 'Alle' && !isActive) {
					return;
				}

				var chip = document.createElement('button');
				chip.type = 'button';
				chip.className = 'ge-m3-chip ge-cat-pill ge-m3-cat-link m3-sl' + (isActive ? ' is-active' : '');
				chip.setAttribute('data-category', cat);
				chip.setAttribute('aria-pressed', isActive ? 'true' : 'false');
				chip.innerHTML = CHIP_CHECK + '<span>' + escapeHtml(cat) + '</span>' +
					(count > 0 || cat === 'Alle' ? '<span class="ge-m3-cat-count">' + count + '</span>' : '');

				chip.addEventListener('click', function () {
					switchCategory(cat);
				});
				catsBar.appendChild(chip);
			});
		}

		// Render Tier 1: Quick Filter Chips
		function renderQuickFilters() {
			if (!quickFiltersWrap) return;
			quickFiltersWrap.innerHTML = '';

			var allDefs = (QUICK_FILTER_DEFS.universal || []).concat(QUICK_FILTER_DEFS[state.activeDepartment] || []);

			allDefs.forEach(function (def) {
				var isActive = !!state.activeQuickFilters[def.id];
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'ge-m3-qchip ge-quick-chip m3-sl' + (isActive ? ' is-active' : '');
				btn.setAttribute('data-filter-id', def.id);
				btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
				btn.innerHTML = CHIP_CHECK + '<span>' + escapeHtml(def.label) + '</span>';

				btn.addEventListener('click', function () {
					if (state.activeQuickFilters[def.id]) {
						delete state.activeQuickFilters[def.id];
					} else {
						state.activeQuickFilters[def.id] = true;
					}
					renderQuickFilters();
					state.visibleCount = initialLimit;
					updateUI();
					var refocused = quickFiltersWrap.querySelector('[data-filter-id="' + def.id + '"]');
					if (refocused) refocused.focus();
				});
				quickFiltersWrap.appendChild(btn);
			});
		}

		// Navigation action: Switch Department
		function switchDepartment(deptId) {
			if (state.activeDepartment === deptId) return;
			state.activeDepartment = deptId;
			state.activeCategory = 'Alle';
			state.activeBrands = [];
			state.activeShops = [];
			state.activeQuickFilters = {};
			state.minPrice = '';
			state.maxPrice = '';
			state.visibleCount = initialLimit;

			computeDepartmentPriceBounds();
			if (sliderMin && sliderMax) {
				sliderMin.min = state.absMinPrice;
				sliderMin.max = state.absMaxPrice;
				sliderMax.min = state.absMinPrice;
				sliderMax.max = state.absMaxPrice;
			}

			if (deptAlert) {
				deptAlert.style.display = 'none';
				deptAlert.innerHTML = '';
			}

			renderDepartmentTabs();
			renderCategoryChips();
			renderQuickFilters();
			updateUrlState();
			updateUI();
		}

		// Navigation action: Switch Category
		function switchCategory(cat) {
			state.activeCategory = cat;
			state.searchQuery = '';
			if (searchInput) searchInput.value = '';
			state.activeBrands = [];
			state.activeShops = [];
			state.activeQuickFilters = {};
			state.visibleCount = initialLimit;

			if (deptAlert) deptAlert.style.display = 'none';

			renderCategoryChips();
			renderQuickFilters();
			updateUrlState();
			updateUI();
		}

		// Hybrid URL State Synchronization (history.pushState)
		function updateUrlState() {
			if (typeof window === 'undefined' || !window.history || !window.history.pushState) return;
			try {
				var url = new URL(window.location.href);
				if (state.activeDepartment && state.activeDepartment !== 'kondisjon') {
					url.searchParams.set('dept', state.activeDepartment);
				} else {
					url.searchParams.delete('dept');
				}

				if (state.activeCategory && state.activeCategory !== 'Alle') {
					url.searchParams.set('cat', state.activeCategory);
				} else {
					url.searchParams.delete('cat');
				}

				if (state.searchQuery && state.searchQuery.trim() !== '') {
					url.searchParams.set('q', state.searchQuery.trim());
				} else {
					url.searchParams.delete('q');
				}

				if (state.activeProductId) {
					url.searchParams.set('open', String(state.activeProductId));
				} else {
					url.searchParams.delete('open');
				}

				if (state.sortBy && state.sortBy !== 'relevant') {
					url.searchParams.set('sort', state.sortBy);
				} else {
					url.searchParams.delete('sort');
				}

				if (url.toString() !== window.location.href) {
					window.history.pushState({
						dept: state.activeDepartment,
						cat: state.activeCategory,
						q: state.searchQuery,
						open: state.activeProductId || null
					}, '', url.toString());
				}
			} catch (e) {}
		}

		renderDepartmentTabs();
		renderCategoryChips();
		renderQuickFilters();
		syncQuickFiltersPlacement();

		if (typeof ResizeObserver !== 'undefined') {
			new ResizeObserver(syncQuickFiltersPlacement).observe(root);
		} else {
			window.addEventListener('resize', syncQuickFiltersPlacement);
		}

		// Comparison Dock & Modal DOM nodes
		var floatingDock = document.getElementById('ge-floating-cmp-bar');
		var cmpModal = document.getElementById('ge-cmp-modal');
		var productModal = document.getElementById('ge-product-modal');

		if (!floatingDock) {
			var dockEl = document.createElement('aside');
			dockEl.id = 'ge-floating-cmp-bar';
			dockEl.className = 'ge-m3-cmp-bar ge-comp-dock';
			dockEl.style.display = 'none';
			dockEl.setAttribute('role', 'region');
			dockEl.setAttribute('aria-label', 'Sammenligning');
			dockEl.innerHTML = '<span class="ge-m3-cmp-bar-count">' +
				'<span class="material-symbols-outlined" aria-hidden="true">compare_arrows</span>' +
				'<span><b id="ge-cmp-selected-count">0</b> modeller valgt</span>' +
			'</span>' +
			'<span id="ge-dock-thumbs" class="ge-m3-cmp-bar-products" aria-label="Valgte produkter"></span>' +
			'<button type="button" id="ge-cmp-open-modal-btn" class="ge-m3-cmp-bar-btn ge-m3-btn ge-m3-btn--filled m3-sl" aria-label="Sammenlign spesifikasjoner">' +
				'<span class="ge-m3-cmp-action-full">Sammenlign spesifikasjoner</span>' +
				'<span class="ge-m3-cmp-action-compact">Sammenlign</span>' +
			'</button>' +
			'<button type="button" id="ge-cmp-clear-btn" class="ge-m3-btn ge-m3-btn--text m3-sl">Nullstill</button>';
			filterHost.appendChild(dockEl);
			floatingDock = dockEl;
		}

		if (!cmpModal) {
			var modalEl = document.createElement('div');
			modalEl.id = 'ge-cmp-modal';
			modalEl.className = 'ge-m3-modal-scrim ge-cmp-modal-scrim';
			modalEl.style.display = 'none';
			modalEl.setAttribute('role', 'dialog');
			modalEl.setAttribute('aria-modal', 'true');
			modalEl.setAttribute('aria-labelledby', 'ge-cmp-modal-title');
			modalEl.innerHTML = '<div class="ge-m3-modal-card ge-cmp-modal-card">' +
				'<div class="ge-m3-modal-head">' +
					'<div>' +
						'<h2 id="ge-cmp-modal-title" class="ge-m3-modal-title">Sammenlign modeller side-om-side</h2>' +
						'<p class="ge-m3-modal-supporting">Strukturerte nøkkeltall og prissammenligning for de valgte modellene</p>' +
					'</div>' +
					'<div class="ge-m3-modal-actions">' +
						'<label class="ge-m3-diff-toggle ge-cmp-diff-toggle m3-sl" title="Skjul spesifikasjoner der modellene har like verdier">' +
							'<input type="checkbox" id="ge-cmp-diff-only" class="ge-m3-diff-checkbox" />' +
							CHIP_CHECK +
							'<span>Vis kun ulikheter</span>' +
						'</label>' +
						'<button type="button" id="ge-modal-close-btn" class="ge-m3-modal-close ge-m3-icon-btn m3-sl" title="Lukk sammenligning" aria-label="Lukk sammenligning">' + ic('close') + '</button>' +
					'</div>' +
				'</div>' +
				'<div id="ge-cmp-modal-body" class="ge-m3-modal-body"></div>' +
			'</div>';
			filterHost.appendChild(modalEl);
			cmpModal = modalEl;
		}

		if (!productModal) {
			var prodModalEl = document.createElement('div');
			prodModalEl.id = 'ge-product-modal';
			prodModalEl.className = 'ge-m3-modal-scrim ge-product-modal-scrim';
			prodModalEl.style.display = 'none';
			prodModalEl.setAttribute('role', 'dialog');
			prodModalEl.setAttribute('aria-modal', 'true');
			prodModalEl.setAttribute('aria-labelledby', 'ge-product-modal-title');
			prodModalEl.innerHTML = '<div class="ge-m3-modal-card ge-product-modal-card">' +
				'<div id="ge-product-modal-content"></div>' +
			'</div>';
			filterHost.appendChild(prodModalEl);
			productModal = prodModalEl;
		}

		var productModalContent = document.getElementById('ge-product-modal-content');

		var dockSelectedCount = document.getElementById('ge-cmp-selected-count');
		var dockThumbs = document.getElementById('ge-dock-thumbs');
		var dockBtnCount = document.getElementById('ge-dock-btn-count');
		var dockOpenModalBtn = document.getElementById('ge-cmp-open-modal-btn');
		var dockClearBtn = document.getElementById('ge-cmp-clear-btn');
		var cmpModalBody = document.getElementById('ge-cmp-modal-body');
		var modalCloseBtn = document.getElementById('ge-modal-close-btn');
		var diffOnlyChk = document.getElementById('ge-cmp-diff-only');

		function updateDock() {
			if (!floatingDock) return;
			var count = state.selectedForCompare.length;
			if (count > 0) {
				floatingDock.style.display = 'flex';
				root.classList.add('has-compare-bar');
				if (dockSelectedCount) dockSelectedCount.textContent = count;
				if (dockBtnCount) dockBtnCount.textContent = count;
				if (dockThumbs) {
					dockThumbs.innerHTML = state.products
						.filter(function (prod) { return state.selectedForCompare.indexOf(prod.id) !== -1; })
						.map(function (prod) {
							return '<img class="ge-m3-cmp-bar-product" src="' + escapeHtml(prod.image) + '" alt="' + escapeHtml(prod.name) + '" title="' + escapeHtml(prod.name) + '" onerror="this.style.display=\'none\';" />';
						})
						.join('');
				}
			} else {
				floatingDock.style.display = 'none';
				root.classList.remove('has-compare-bar');
				if (dockThumbs) dockThumbs.innerHTML = '';
			}
		}

		function renderCompareMatrix() {
			if (!cmpModalBody) return;

			var selected = state.products.filter(function (p) {
				return state.selectedForCompare.indexOf(p.id) !== -1;
			});

			if (selected.length === 0) {
				if (cmpModal) {
					cmpModal.style.display = 'none';
					document.body.style.overflow = '';
				}
				return;
			}

			var prices = selected.map(function (p) { return p.currentPrice; });
			var minPrice = Math.min.apply(null, prices);
			var maxPrice = Math.max.apply(null, prices);
			var priceDiff = maxPrice - minPrice;
			var onlyDiff = !!state.showOnlyDiffs;

			if (diffOnlyChk) {
				diffOnlyChk.checked = onlyDiff;
				var toggleLabel = diffOnlyChk.closest('.ge-m3-diff-toggle, .ge-cmp-diff-toggle');
				if (toggleLabel) toggleLabel.classList.toggle('is-active', onlyDiff);
			}

			var specKeys = [];
			selected.forEach(function (p) {
				ensureProductSpecs(p);
				if (p.specs && typeof p.specs === 'object' && !Array.isArray(p.specs)) {
					for (var k in p.specs) {
						if (Object.prototype.hasOwnProperty.call(p.specs, k) && specKeys.indexOf(k) === -1) {
							specKeys.push(k);
						}
					}
				}
			});

			var priorityKeys = [
				'Toppfart', 'Motor', 'Løpeflate', 'Maks stigning', 'Stigning', 'Brukervekt', 'Motstand',
				'Svinghjul', 'Steglengde', 'Slaglengde', 'Batteri', 'Maksbelastning',
				'Skjerm', 'Sammenleggbar', 'Plassbesparende', 'Bluetooth / App', 'App-støtte',
				'Støttenivå', 'Materiale', 'Setehøyde', 'Lydnivå', 'Vekt', 'Kategori', 'Merke', 'Garanti'
			];
			specKeys.sort(function (a, b) {
				var idxA = priorityKeys.indexOf(a);
				var idxB = priorityKeys.indexOf(b);
				if (idxA === -1 && idxB === -1) return a.localeCompare(b);
				if (idxA === -1) return 1;
				if (idxB === -1) return -1;
				return idxA - idxB;
			});

			var colWidth = selected.length <= 2 ? 'calc(' + (100 / selected.length) + '% - ' + (150 / selected.length) + 'px)' : '260px';

			function isLowestOf(p) { return selected.length > 1 && p.currentPrice === minPrice; }
			function cell(p, inner) {
				return '<td class="matrix-prod-col' + (isLowestOf(p) ? ' is-best-col' : '') + '">' + inner + '</td>';
			}

			var h = '<div class="ge-m3-matrix-wrap ge-matrix-wrap"><table class="ge-m3-matrix-table ge-matrix-table">';
			h += '<colgroup>';
			h += '<col style="width:150px; min-width:150px;">';
			selected.forEach(function () {
				h += '<col style="width:' + colWidth + '; min-width:260px;">';
			});
			h += '</colgroup>';

			// 1. Header row with compact cards
			h += '<tr class="matrix-header-row"><th class="matrix-label-col"><span class="ge-m3-matrix-count">Modeller (' + selected.length + ')</span></th>';
			selected.forEach(function (p) {
				var isLowest = isLowestOf(p);
				h += '<td class="matrix-prod-col' + (isLowest ? ' is-best-col' : '') + '">' +
					'<div class="ge-m3-matrix-card-top ge-matrix-card-top' + (isLowest ? ' is-best-deal' : '') + '">' +
						(isLowest ? '<span class="ge-m3-matrix-best-tag ge-matrix-best-tag">Best pris</span>' : '') +
						'<button type="button" class="ge-m3-matrix-remove-btn ge-matrix-remove-btn ge-m3-icon-btn m3-sl" data-remove-id="' + p.id + '" title="Fjern fra sammenligning" aria-label="Fjern ' + escapeHtml(p.name) + ' fra sammenligning">' +
							ic('close') +
						'</button>' +
						'<div class="ge-m3-matrix-thumb">' +
							(p.image ? '<img src="' + escapeHtml(p.image) + '" alt="' + escapeHtml(p.name) + '" onerror="this.style.display=\'none\';" />' : '') +
						'</div>' +
						'<span class="ge-m3-matrix-brand">' + escapeHtml(p.brand || 'UTSTYR') + '</span>' +
						'<h4 class="ge-m3-matrix-prod-title" title="' + escapeHtml(p.name) + '">' + escapeHtml(p.name) + '</h4>' +
						'<div class="ge-m3-matrix-price-row">' +
							'<span class="ge-m3-matrix-price">' + formatPrice(p.currentPrice) + '</span>' +
							(p.discount ? '<span class="ge-m3-spec-pill deal">-' + p.discount + '%</span>' : '') +
						'</div>' +
						'<a href="' + escapeHtml(safeUrl(p.url)) + '" target="_blank" rel="noopener sponsored" class="ge-m3-matrix-cta ge-m3-btn ge-m3-btn--filled m3-sl">' +
							'<span>Gå til ' + escapeHtml(p.shop || 'butikk') + '</span> ' + ic('ext') +
						'</a>' +
					'</div>' +
				'</td>';
			});
			h += '</tr>';

			// 2. Beste dagspris
			var isPriceIdentical = selected.every(function (p) { return p.currentPrice === selected[0].currentPrice; });
			if (!onlyDiff || !isPriceIdentical) {
				h += '<tr><th class="matrix-label-col">Beste dagspris</th>';
				selected.forEach(function (p) {
					h += cell(p,
						'<b class="ge-m3-matrix-price-cell">' + formatPrice(p.currentPrice) + '</b>' +
						(isLowestOf(p) ? ' <span class="ge-m3-spec-pill tert">Best pris</span>' : '')
					);
				});
				h += '</tr>';
			}

			// 3. Forhandler
			var isShopIdentical = selected.every(function (p) {
				var cA = p.stores ? p.stores.length : ((p.otherShops || 0) + 1);
				var cB = selected[0].stores ? selected[0].stores.length : ((selected[0].otherShops || 0) + 1);
				return p.shop === selected[0].shop && cA === cB;
			});
			if (!onlyDiff || !isShopIdentical) {
				h += '<tr><th class="matrix-label-col">Forhandler</th>';
				selected.forEach(function (p) {
					var count = p.stores ? p.stores.length : ((p.otherShops || 0) + 1);
					h += cell(p,
						'<span>' + escapeHtml(p.shop || 'Ukjent') + '</span> ' +
						(count > 1 ? '<span class="ge-m3-matrix-muted">(' + count + ' butikker)</span>' : '<span class="ge-m3-matrix-muted ge-m3-matrix-ok">(Eneste forhandler)</span>')
					);
				});
				h += '</tr>';
			}

			// 4. Førpris / Tilbud
			var isOrigIdentical = selected.every(function (p) { return (p.originalPrice || 0) === (selected[0].originalPrice || 0); });
			if (!onlyDiff || !isOrigIdentical) {
				h += '<tr><th class="matrix-label-col">Førpris / Tilbud</th>';
				selected.forEach(function (p) {
					if (p.originalPrice && p.originalPrice > p.currentPrice) {
						var save = p.originalPrice - p.currentPrice;
						h += cell(p,
							'<span class="ge-m3-matrix-muted"><s>' + formatPrice(p.originalPrice) + '</s></span>' +
							'<span class="ge-m3-spec-pill deal">Spar ' + formatPrice(save) + '</span>'
						);
					} else {
						h += cell(p, '<span class="ge-m3-matrix-muted">Ordinær pris</span>');
					}
				});
				h += '</tr>';
			}

			// 5. Lagerstatus
			var isStockIdentical = selected.every(function (p) { return p.inStock === selected[0].inStock; });
			if (!onlyDiff || !isStockIdentical) {
				h += '<tr><th class="matrix-label-col">Lagerstatus</th>';
				selected.forEach(function (p) {
					h += cell(p,
						'<span class="ge-m3-matrix-stock ' + (p.inStock ? 'is-in-stock' : 'is-out-of-stock') + '">' +
							'<span class="ge-m3-stock-dot"></span>' + (p.inStock ? 'På lager' : 'Utsolgt') +
						'</span>'
					);
				});
				h += '</tr>';
			}

			// 6. Kategori
			var isCatIdentical = selected.every(function (p) { return p.category === selected[0].category; });
			if (!onlyDiff || !isCatIdentical) {
				h += '<tr><th class="matrix-label-col">Kategori</th>';
				selected.forEach(function (p) {
					h += cell(p, '<span class="ge-m3-spec-pill sec">' + escapeHtml(p.category || 'Annet') + '</span>');
				});
				h += '</tr>';
			}

			// 7. Vær obs på (Anti-Fit)
			var allAntiFitNotes = selected.map(function (p) { return getAntiFitNotes(p).join(' | '); });
			var hasAnyRealNotes = selected.some(function (p) { return getAntiFitNotes(p).length > 0; });
			var isAntiFitIdentical = allAntiFitNotes.every(function (n) { return n === allAntiFitNotes[0]; });
			if (hasAnyRealNotes && (!onlyDiff || !isAntiFitIdentical)) {
				h += '<tr><th class="matrix-label-col">' +
					'<div class="ge-m3-matrix-label-with-icon">' + ic('info') + '<span>Vær obs på</span></div>' +
				'</th>';
				selected.forEach(function (p) {
					var notes = getAntiFitNotes(p);
					var hasRealNotes = notes.length > 0;
					var displayNotes = hasRealNotes ? notes : ['Ingen spesielle forbehold.'];

					var boxClass = 'ge-m3-antifit-box ge-antifit-box' + (hasRealNotes ? '' : ' is-clean');
					var headerHtml = hasRealNotes
						? '<div class="ge-m3-antifit-header">' + ic('info') + ' <span>Obs</span></div>'
						: '<div class="ge-m3-antifit-header">' + ic('check') + ' <span>Allround-modell</span></div>';

					var noteHtml = displayNotes.map(function (n) {
						var bullet = hasRealNotes ? '•' : '✓';
						return '<div class="ge-m3-antifit-note">' +
							'<span class="ge-m3-antifit-bullet">' + bullet + '</span>' +
							'<span>' + escapeHtml(n) + '</span>' +
						'</div>';
					}).join('');

					h += cell(p, '<div class="' + boxClass + '">' + headerHtml + noteHtml + '</div>');
				});
				h += '</tr>';
			}

			// 8. Dynamic Specs
			var higherBetterKeys = ['Toppfart', 'Motor', 'Brukervekt', 'Slaglengde', 'Maksbelastning', 'Batteri', 'Maks stigning', 'Svinghjul', 'Steglengde'];
			specKeys.forEach(function (key) {
				var isHigherBetter = higherBetterKeys.indexOf(key) !== -1;
				var val0 = (selected[0].specs && selected[0].specs[key]) ? selected[0].specs[key] : '—';
				var isSpecIdentical = selected.every(function (p) {
					var v = (p.specs && p.specs[key]) ? p.specs[key] : '—';
					return v === val0;
				});

				if (onlyDiff && isSpecIdentical) return;

				var maxNum = -1;
				if (isHigherBetter && selected.length > 1) {
					selected.forEach(function (p) {
						var v = (p.specs && p.specs[key]) ? p.specs[key] : null;
						if (v) {
							var num = parseFloat(v);
							if (!isNaN(num) && num > maxNum) maxNum = num;
						}
					});
					var hasDiff = selected.some(function (p) {
						var v = (p.specs && p.specs[key]) ? p.specs[key] : null;
						return v && parseFloat(v) !== maxNum;
					});
					if (!hasDiff) maxNum = -1;
				}

				h += '<tr><th class="matrix-label-col">' + escapeHtml(key) + '</th>';
				selected.forEach(function (p) {
					var rawVal = (p.specs && p.specs[key]) ? escapeHtml(p.specs[key]) : '<span class="ge-m3-matrix-muted">—</span>';
					var isWin = false;
					if (maxNum > -1 && p.specs && p.specs[key]) {
						var parsed = parseFloat(p.specs[key]);
						if (!isNaN(parsed) && parsed === maxNum) isWin = true;
					}

					h += cell(p, rawVal + (isWin ? ' <span class="ge-m3-spec-win ge-spec-win">Høyest</span>' : ''));
				});
				h += '</tr>';
			});

			// 9. Bunnrad med handlingsknapp
			h += '<tr class="matrix-action-row"><th class="matrix-label-col">Handling</th>';
			selected.forEach(function (p) {
				h += cell(p,
					'<a href="' + escapeHtml(safeUrl(p.url)) + '" target="_blank" rel="noopener sponsored" class="ge-m3-matrix-cta ge-m3-btn ge-m3-btn--tonal m3-sl">' +
						'<span>Se tilbud</span> ' + ic('ext') +
					'</a>'
				);
			});
			h += '</tr>';

			h += '</table></div>';

			if (selected.length > 1 && priceDiff > 0) {
				h += '<div class="ge-m3-matrix-summary">' +
					'<span>Prisspenn i sammenligningen: <b>' + formatPrice(minPrice) + '</b> – <b>' + formatPrice(maxPrice) + '</b></span>' +
					'<span class="ge-m3-matrix-summary-diff">Prisforskjell: ' + formatPrice(priceDiff) + '</span>' +
				'</div>';
			}

			cmpModalBody.innerHTML = h;

			var compareTable = cmpModalBody.querySelector('.ge-m3-matrix-table');
			if (compareTable) {
				var tableRows = compareTable.querySelectorAll('tr');
				var mobileList = document.createElement('div');
				mobileList.className = 'ge-m3-mobile-compare-list';
				mobileList.setAttribute('aria-label', 'Sammenligning per modell');
				mobileList.innerHTML = selected.map(function (p, productIndex) {
					var productCell = tableRows[0].cells[productIndex + 1];
					var specRows = [];
					for (var rowIndex = 1; rowIndex < tableRows.length; rowIndex++) {
						var row = tableRows[rowIndex];
						if (row.classList.contains('matrix-action-row')) continue;
						var labelCell = row.cells[0];
						var valueCell = row.cells[productIndex + 1];
						if (!labelCell || !valueCell) continue;
						specRows.push(
							'<div class="ge-m3-mobile-spec-row"><dt>' + labelCell.innerHTML + '</dt><dd>' + valueCell.innerHTML + '</dd></div>'
						);
					}

					return '<section class="ge-m3-mobile-product-card" aria-label="Sammenligning: ' + escapeHtml(p.name) + '">' +
						'<div class="ge-m3-mobile-product-head">' + (productCell ? productCell.innerHTML : '') + '</div>' +
						(specRows.length
							? '<dl class="ge-m3-mobile-product-specs">' + specRows.join('') + '</dl>'
							: '<p class="ge-m3-mobile-empty-specs">Ingen forskjeller å vise for denne modellen med valgt filter.</p>') +
					'</section>';
				}).join('');
				var matrixWrap = compareTable.parentNode;
				matrixWrap.parentNode.insertBefore(mobileList, matrixWrap.nextSibling);
			}

			// Attach remove button listeners
			cmpModalBody.querySelectorAll('.ge-m3-matrix-remove-btn').forEach(function (btn) {
				btn.addEventListener('click', function (e) {
					e.stopPropagation();
					var id = parseInt(btn.getAttribute('data-remove-id'), 10);
					var idx = state.selectedForCompare.indexOf(id);
					if (idx !== -1) {
						state.selectedForCompare.splice(idx, 1);
					}
					updateUI();
					renderCompareMatrix();
				});
			});
		}

		function renderProductDetailModal(productId) {
			return renderProductDetailModalView(productId, {
				modal: productModal,
				modalContent: productModalContent,
				products: state.products,
				searchIndex: searchIndex,
				hasCompare: true,
				selectedForCompare: state.selectedForCompare,
				onToggleCompare: function (id, modalCmpChk) {
					if (modalCmpChk.checked) {
						if (state.selectedForCompare.length >= 3) {
							alert('Du kan sammenligne maksimalt 3 produkter samtidig.');
							modalCmpChk.checked = false;
							return;
						}
						if (state.selectedForCompare.indexOf(id) === -1) {
							state.selectedForCompare.push(id);
						}
					} else {
						var idx = state.selectedForCompare.indexOf(id);
						if (idx !== -1) state.selectedForCompare.splice(idx, 1);
					}
					var toggleLbl = modalCmpChk.closest('.ge-prod-modal-cmp-toggle');
					if (toggleLbl) toggleLbl.classList.toggle('is-active', modalCmpChk.checked);
					updateUI();
				},
				onClose: closeProductModal
			});
		}

		function openProductModal(productId) {
			if (!renderProductDetailModal(productId)) return;
			state.activeProductId = Number(productId);
			productModal.style.display = 'flex';
			document.body.style.overflow = 'hidden';
			updateUrlState();
			var closeBtn = productModalContent.querySelector('#ge-product-modal-close');
			if (closeBtn) closeBtn.focus();
		}

		function closeProductModal() {
			state.activeProductId = null;
			if (productModal) {
				productModal.style.display = 'none';
				document.body.style.overflow = '';
			}
			updateUrlState();
		}

		// Main update function
		function updateUI(options) {
			options = options || {};

			if (searchClear) {
				searchClear.hidden = state.searchQuery === '';
			}

			// Omnisearch: when a search query is active, search globally across all departments & categories
			var trimmedSearch = state.searchQuery.trim().toLowerCase();
			var hasSearch = trimmedSearch !== '';
			var searchWords = hasSearch ? trimmedSearch.split(/\s+/).filter(Boolean) : [];

			if (deptAlert) {
				deptAlert.style.display = 'none';
				deptAlert.innerHTML = '';
			}

			// A. Base filter (Department, Category, Search) for dynamic brand/shop options
			var baseFiltered = state.products.filter(function (product) {
				var prodDept = product.department || inferDepartment(product);
				var matchesDept = hasSearch || prodDept === state.activeDepartment;
				var searchTarget = (product.name + ' ' + (product.brand || '') + ' ' + (product.category || '')).toLowerCase();
				var matchesSearch = !hasSearch || searchWords.every(function (w) { return searchTarget.indexOf(w) !== -1; });
				var matchesCategory = hasSearch || state.activeCategory === 'Alle' || product.category === state.activeCategory;
				return matchesDept && matchesSearch && matchesCategory;
			});

			var brandSet = {};
			var shopSet = {};
			baseFiltered.forEach(function (p) {
				if (p.brand && p.brand !== 'Ukjent') brandSet[p.brand.trim()] = true;
				if (p.stores && p.stores.length > 0) {
					p.stores.forEach(function (st) {
						if (st.shop) shopSet[st.shop.trim()] = true;
					});
				} else if (p.shop) {
					shopSet[p.shop.trim()] = true;
				}
			});
			var dynamicBrands = ['Alle'].concat(Object.keys(brandSet).sort());
			var dynamicShops = ['Alle'].concat(Object.keys(shopSet).sort());

			// Full filtered products
			var allQuickDefs = (QUICK_FILTER_DEFS.universal || []).concat(QUICK_FILTER_DEFS[state.activeDepartment] || []);
			var filtered = state.products.filter(function (product) {
				var prodDept = product.department || inferDepartment(product);
				var matchesDept = hasSearch || prodDept === state.activeDepartment;
				var searchTarget = (product.name + ' ' + (product.brand || '') + ' ' + (product.category || '')).toLowerCase();
				var matchesSearch = !hasSearch || searchWords.every(function (w) { return searchTarget.indexOf(w) !== -1; });
				var matchesCategory = hasSearch || state.activeCategory === 'Alle' || product.category === state.activeCategory;

				var matchesShop = state.activeShops.length === 0;
				if (!matchesShop && product.stores && product.stores.length > 0) {
					matchesShop = product.stores.some(function (st) { return state.activeShops.indexOf(st.shop) !== -1; });
				} else if (!matchesShop && product.shop) {
					matchesShop = state.activeShops.indexOf(product.shop) !== -1;
				}

				var matchesBrand = state.activeBrands.length === 0 || state.activeBrands.indexOf(product.brand) !== -1;

				var price = product.currentPrice;
				var minP = state.minPrice === '' ? 0 : Number(state.minPrice);
				var maxP = state.maxPrice === '' ? Infinity : Number(state.maxPrice);
				var matchesPrice = price >= minP && price <= maxP;

				var matchesQuick = Object.keys(state.activeQuickFilters).every(function (qId) {
					if (!state.activeQuickFilters[qId]) return true;
					var def = allQuickDefs.filter(function (d) { return d.id === qId; })[0];
					return def ? def.test(product) : true;
				});

				return matchesDept && matchesSearch && matchesCategory && matchesShop && matchesBrand && matchesPrice && matchesQuick;
			});

			// B. Sort logic
			var sorted = filtered.slice().sort(function (a, b) {
				if (state.sortBy === 'price_asc') return a.currentPrice - b.currentPrice;
				if (state.sortBy === 'price_desc') return b.currentPrice - a.currentPrice;
				if (state.sortBy === 'discount_desc') return ((b.discount || 0) - (a.discount || 0)) || (a.currentPrice - b.currentPrice);
				if (state.sortBy === 'savings_desc' || state.sortBy === 'save') {
					var origA = (a.originalPrice !== undefined && a.originalPrice !== null) ? Number(a.originalPrice) : ((a.old !== undefined) ? Number(a.old) : 0);
					var currA = Number(a.currentPrice || a.price || 0);
					var savA = (origA && origA > currA) ? (origA - currA) : 0;

					var origB = (b.originalPrice !== undefined && b.originalPrice !== null) ? Number(b.originalPrice) : ((b.old !== undefined) ? Number(b.old) : 0);
					var currB = Number(b.currentPrice || b.price || 0);
					var savB = (origB && origB > currB) ? (origB - currB) : 0;

					return (savB - savA) || (currA - currB);
				}
				return 0;
			});

			var visibleProducts = sorted.slice(0, state.visibleCount);

			// C. Filter badge count
			var isPriceChanged = (state.minPrice !== '' && Number(state.minPrice) > state.absMinPrice) ||
				(state.maxPrice !== '' && Number(state.maxPrice) < state.absMaxPrice);
			var quickCount = Object.keys(state.activeQuickFilters).length;
			var activeFilterCount = state.activeShops.length + state.activeBrands.length + (isPriceChanged ? 1 : 0) + quickCount;

			if (activeFilterCount > 0) {
				filterBadge.style.display = 'inline-flex';
				filterBadge.textContent = activeFilterCount;
				filterToggleBtn.classList.add('is-active');
			} else {
				filterBadge.style.display = 'none';
				if (!state.showFilters) {
					filterToggleBtn.classList.remove('is-active');
				}
			}

			if (state.showFilters) {
				filterToggleBtn.classList.add('is-active');
			}

			// D. Update Filter Panel Visibility & Sliders
			filterPanel.classList.toggle('is-open', state.showFilters);
			filterScrim.classList.toggle('is-visible', state.showFilters);
			filterPanel.inert = !state.showFilters;
			filterPanel.setAttribute('aria-hidden', state.showFilters ? 'false' : 'true');
			filterToggleBtn.setAttribute('aria-expanded', state.showFilters ? 'true' : 'false');
			document.body.classList.toggle('ge-m3-sheet-open', state.showFilters);
			filterHost.classList.toggle('ge-price-comp-filter-host-open', state.showFilters);

			var curMin = state.minPrice === '' ? state.absMinPrice : Number(state.minPrice);
			var curMax = state.maxPrice === '' ? state.absMaxPrice : Number(state.maxPrice);
			var minPct = state.absMaxPrice > state.absMinPrice ? ((curMin - state.absMinPrice) / (state.absMaxPrice - state.absMinPrice)) * 100 : 0;
			var maxPct = state.absMaxPrice > state.absMinPrice ? ((curMax - state.absMinPrice) / (state.absMaxPrice - state.absMinPrice)) * 100 : 100;

			sliderFillBar.style.left = minPct + '%';
			sliderFillBar.style.right = (100 - maxPct) + '%';
			sliderMin.value = curMin;
			sliderMax.value = curMax;

			if (!options.fromPriceInput) {
				priceMinInput.value = curMin;
				priceMaxInput.value = curMax;
			}

			// E. Update Brand & Shop Pills
			renderPills(brandsWrap, dynamicBrands, state.activeBrands, function (brand) {
				if (brand === 'Alle') {
					state.activeBrands = [];
				} else {
					var idx = state.activeBrands.indexOf(brand);
					if (idx !== -1) state.activeBrands.splice(idx, 1);
					else state.activeBrands.push(brand);
				}
				state.visibleCount = initialLimit;
				updateUI();
			}, false);

			renderPills(shopsWrap, dynamicShops, state.activeShops, function (shop) {
				if (shop === 'Alle') {
					state.activeShops = [];
				} else {
					var idx = state.activeShops.indexOf(shop);
					if (idx !== -1) state.activeShops.splice(idx, 1);
					else state.activeShops.push(shop);
				}
				state.visibleCount = initialLimit;
				updateUI();
			}, true);

			if (catsBar) {
				catsBar.classList.toggle('is-omnisearch-active', hasSearch);
			}

			filterApplyBtn.innerHTML = 'Vis ' + sorted.length + ' treff';
			resultsCount.textContent = hasSearch
				? 'Søker i alle kategorier · Viser ' + visibleProducts.length + ' av ' + sorted.length + ' treff'
				: 'Viser ' + visibleProducts.length + ' av ' + sorted.length + ' produkter';

			// E2. Render Active Filter Chips (only when drawer filters or search are active)
			if (activeFiltersEl) {
				var chips = [];
				if (hasSearch) {
					chips.push({
						label: 'Søk: «' + state.searchQuery.trim() + '»',
						onRemove: function () {
							clearTimeout(searchDebounceTimer);
							state.searchQuery = '';
							if (searchInput) searchInput.value = '';
							state.visibleCount = initialLimit;
							updateUrlState();
							updateUI();
						}
					});
				}
				state.activeBrands.forEach(function (b) {
					chips.push({
						label: 'Merke: ' + b,
						onRemove: function () {
							var idx = state.activeBrands.indexOf(b);
							if (idx !== -1) state.activeBrands.splice(idx, 1);
							state.visibleCount = initialLimit;
							updateUI();
						}
					});
				});
				state.activeShops.forEach(function (s) {
					chips.push({
						label: 'Butikk: ' + s,
						onRemove: function () {
							var idx = state.activeShops.indexOf(s);
							if (idx !== -1) state.activeShops.splice(idx, 1);
							state.visibleCount = initialLimit;
							updateUI();
						}
					});
				});
				if (isPriceChanged) {
					chips.push({
						label: 'Pris: ' + formatPrice(curMin) + '–' + formatPrice(curMax),
						onRemove: function () {
							state.minPrice = '';
							state.maxPrice = '';
							state.visibleCount = initialLimit;
							updateUI();
						}
					});
				}
				Object.keys(state.activeQuickFilters).forEach(function (qId) {
					if (!state.activeQuickFilters[qId]) return;
					var def = allQuickDefs.filter(function (d) { return d.id === qId; })[0];
					chips.push({
						label: def ? def.label : qId,
						onRemove: function () {
							delete state.activeQuickFilters[qId];
							state.visibleCount = initialLimit;
							renderQuickFilters();
							updateUI();
						}
					});
				});

				if (chips.length === 0) {
					activeFiltersEl.hidden = true;
					activeFiltersEl.innerHTML = '';
				} else {
					activeFiltersEl.hidden = false;
					activeFiltersEl.innerHTML = '';
					chips.forEach(function (c) {
						var btn = document.createElement('button');
						btn.type = 'button';
						btn.className = 'ge-comp-active-chip';
						btn.setAttribute('aria-label', 'Fjern filter ' + c.label);
						btn.innerHTML = '<span>' + escapeHtml(c.label) + '</span><span class="ge-comp-active-chip-x" aria-hidden="true">✕</span>';
						btn.addEventListener('click', c.onRemove);
						activeFiltersEl.appendChild(btn);
					});
					if (chips.length > 1) {
						var clearBtn = document.createElement('button');
						clearBtn.type = 'button';
						clearBtn.className = 'ge-comp-active-clear';
						clearBtn.textContent = 'Nullstill alle';
						clearBtn.addEventListener('click', function () {
							clearTimeout(searchDebounceTimer);
							resetAllFilters();
						});
						activeFiltersEl.appendChild(clearBtn);
					}
				}
			}

			// F. Render Cards
			if (visibleProducts.length > 0) {
				if (state.viewMode === 'grid') {
					cardsContainer.className = 'ge-m3-grid ge-comp-grid';
					cardsContainer.innerHTML = visibleProducts.map(function (prod, idx) { return renderGridCardHtml(prod, state, idx); }).join('');
				} else {
					cardsContainer.className = 'ge-m3-list ge-comp-list';
					var columnSplit = Math.ceil(visibleProducts.length / 2);
					cardsContainer.innerHTML =
						'<div class="ge-m3-list-column ge-comp-list-column">' + visibleProducts.slice(0, columnSplit).map(function (prod, idx) { return renderListCardHtml(prod, state, idx); }).join('') + '</div>' +
						'<div class="ge-m3-list-column ge-comp-list-column">' + visibleProducts.slice(columnSplit).map(function (prod, idx) { return renderListCardHtml(prod, state, idx + columnSplit); }).join('') + '</div>';
				}

				// Attach product detail modal triggers (image & title)
				cardsContainer.querySelectorAll('[data-detail-id]').forEach(function (el) {
					el.addEventListener('click', function (e) {
						e.preventDefault();
						e.stopPropagation();
						var id = parseInt(el.getAttribute('data-detail-id'), 10);
						openProductModal(id);
					});
					if (el.tagName !== 'BUTTON') {
						el.addEventListener('keydown', function (e) {
							if (e.key === 'Enter' || e.key === ' ') {
								e.preventDefault();
								var id = parseInt(el.getAttribute('data-detail-id'), 10);
								openProductModal(id);
							}
						});
					}
				});

				// Attach store compare trigger listeners
				cardsContainer.querySelectorAll('.ge-m3-shop-compare-trigger').forEach(function (el) {
					el.addEventListener('click', function (e) {
						e.preventDefault();
						e.stopPropagation();
						var id = parseInt(el.getAttribute('data-id'), 10);
						state.openStores[id] = !state.openStores[id];
						updateUI();
					});
				});

				// Attach popover close clicks
				cardsContainer.querySelectorAll('[data-close-id]').forEach(function (btn) {
					btn.addEventListener('click', function (e) {
						e.preventDefault();
						e.stopPropagation();
						var id = parseInt(btn.getAttribute('data-close-id'), 10);
						state.openStores[id] = false;
						updateUI();
					});
				});

				// Attach compare checkbox listeners
				cardsContainer.querySelectorAll('.ge-m3-cmp-chk').forEach(function (chk) {
					chk.addEventListener('change', function (e) {
						e.stopPropagation();
						var id = parseInt(chk.getAttribute('data-id'), 10);
						if (chk.checked) {
							if (state.selectedForCompare.length >= 3) {
								alert('Du kan sammenligne maksimalt 3 produkter samtidig.');
								chk.checked = false;
								return;
							}
							if (state.selectedForCompare.indexOf(id) === -1) {
								state.selectedForCompare.push(id);
							}
						} else {
							var idx = state.selectedForCompare.indexOf(id);
							if (idx !== -1) {
								state.selectedForCompare.splice(idx, 1);
							}
						}
						updateDock();
						if (cmpModal && cmpModal.style.display === 'flex') {
							renderCompareMatrix();
						}
					});
				});
			} else {
				cardsContainer.className = 'ge-m3-empty-wrap';
				var activeQuery = state.searchQuery.trim();
				var hasOtherFilters = state.activeCategory !== 'Alle' || activeFilterCount > 0;
				if (activeQuery !== '') {
					cardsContainer.innerHTML =
						'<div class="ge-m3-empty ge-comp-empty">' +
							'<p>Ingen treff for «<strong>' + escapeHtml(activeQuery) + '</strong>».</p>' +
							'<div class="ge-comp-empty-actions" style="display:flex;flex-wrap:wrap;gap:8px;justify-content:center;">' +
								'<button type="button" class="ge-m3-btn ge-m3-btn--tonal m3-sl" id="ge-empty-clear-search-btn">Nullstill søk</button>' +
								(hasOtherFilters ? '<button type="button" class="ge-m3-btn ge-m3-btn--text m3-sl" id="ge-empty-reset-btn">Fjern alle filtre</button>' : '') +
							'</div>' +
						'</div>';

					var emptyClearSearchBtn = cardsContainer.querySelector('#ge-empty-clear-search-btn');
					if (emptyClearSearchBtn) {
						emptyClearSearchBtn.addEventListener('click', function () {
							state.searchQuery = '';
							if (searchInput) searchInput.value = '';
							state.visibleCount = initialLimit;
							updateUrlState();
							updateUI();
						});
					}
				} else {
					cardsContainer.innerHTML =
						'<div class="ge-m3-empty ge-comp-empty">' +
							'<p>Fant ingen produkter som matcher filteret.</p>' +
							'<button type="button" class="ge-m3-btn ge-m3-btn--tonal m3-sl" id="ge-empty-reset-btn">Fjern alle filtre</button>' +
						'</div>';
				}

				var emptyResetBtn = cardsContainer.querySelector('#ge-empty-reset-btn');
				if (emptyResetBtn) {
					emptyResetBtn.addEventListener('click', function () {
						resetAllFilters();
					});
				}
			}

			// G. Load More Button
			if (state.visibleCount < sorted.length) {
				var remaining = sorted.length - state.visibleCount;
				loadMoreWrap.style.display = 'flex';
				loadMoreWrap.innerHTML = '<button type="button" class="ge-m3-btn ge-m3-btn--tonal m3-sl" id="ge-load-more-btn">Vis flere produkter (' + remaining + ' igjen)</button>';
				var loadMoreBtn = loadMoreWrap.querySelector('#ge-load-more-btn');
				if (loadMoreBtn) {
					loadMoreBtn.addEventListener('click', function () {
						state.visibleCount += initialLimit;
						updateUI();
					});
				}
			} else {
				loadMoreWrap.style.display = 'none';
				loadMoreWrap.innerHTML = '';
			}

			updateDock();
		}

		function resetAllFilters() {
			state.activeShops = [];
			state.activeBrands = [];
			state.activeQuickFilters = {};
			state.openStores = {};
			state.minPrice = '';
			state.maxPrice = '';
			state.searchQuery = '';
			state.activeCategory = 'Alle';
			state.visibleCount = initialLimit;
			if (searchInput) searchInput.value = '';

			if (deptAlert) {
				deptAlert.style.display = 'none';
				deptAlert.innerHTML = '';
			}

			renderCategoryChips();
			renderQuickFilters();
			updateUrlState();
			updateUI();
		}

		function setFiltersOpen(open) {
			state.showFilters = open;
			updateUI();
			if (open) filterCloseBtn.focus();
			else filterToggleBtn.focus();
		}

		// 3. Attach Event Listeners & Omni-Search Autosuggest
		var searchSuggest = root.querySelector('#ge-search-suggest');
		var searchIndex = parseSearchIndexAttr(root);
		registerSharedFeed(products, searchIndex);
		var omniCtrl = attachOmniSearch({
			searchBox: searchBox,
			searchInput: searchInput,
			searchClear: searchClear,
			searchMic: searchMic,
			suggestEl: searchSuggest,
			products: state.products,
			searchIndex: searchIndex,
			onInputChange: function (val) {
				clearTimeout(searchDebounceTimer);
				searchDebounceTimer = setTimeout(function () {
					state.searchQuery = val;
					state.visibleCount = initialLimit;
					updateUrlState();
					updateUI();
				}, 150);
			},
			onSelectCategory: function (deptId, catName) {
				clearTimeout(searchDebounceTimer);
				if (state.activeDepartment !== deptId) {
					switchDepartment(deptId);
				}
				state.searchQuery = '';
				if (searchInput) searchInput.value = '';
				switchCategory(catName);
				if (cardsContainer && cardsContainer.scrollIntoView) {
					cardsContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
				}
			},
			onSelectProduct: function (prod) {
				clearTimeout(searchDebounceTimer);
				var targetDept = prod.department || inferDepartment(prod);
				if (state.activeDepartment !== targetDept) {
					switchDepartment(targetDept);
				}
				state.searchQuery = '';
				if (searchInput) searchInput.value = '';
				state.activeCategory = 'Alle';
				state.openStores = {};
				state.openStores[prod.id] = true;
				renderCategoryChips();
				updateUrlState();
				updateUI();
				openProductModal(prod.id);
			}
		});

		if (searchClear) {
			searchClear.addEventListener('click', function () {
				clearTimeout(searchDebounceTimer);
				state.searchQuery = '';
				if (searchInput) {
					searchInput.value = '';
					searchInput.focus();
				}
				if (omniCtrl) omniCtrl.close();
				state.visibleCount = initialLimit;
				updateUrlState();
				updateUI();
			});
		}

		if (sortSelect) {
			sortSelect.value = state.sortBy;
			sortSelect.addEventListener('change', function (e) {
				state.sortBy = e.target.value;
				updateUrlState();
				updateUI();
			});
		}

		filterToggleBtn.addEventListener('click', function () {
			setFiltersOpen(!state.showFilters);
		});

		filterCloseBtn.addEventListener('click', function () {
			setFiltersOpen(false);
		});

		filterScrim.addEventListener('click', function () {
			setFiltersOpen(false);
		});

		function setViewMode(mode) {
			state.viewMode = mode;
			viewGridBtn.classList.toggle('is-active', mode === 'grid');
			viewListBtn.classList.toggle('is-active', mode === 'list');
			viewGridBtn.setAttribute('aria-pressed', mode === 'grid' ? 'true' : 'false');
			viewListBtn.setAttribute('aria-pressed', mode === 'list' ? 'true' : 'false');
			updateUI();
		}

		viewGridBtn.addEventListener('click', function () { setViewMode('grid'); });
		viewListBtn.addEventListener('click', function () { setViewMode('list'); });

		sliderMin.addEventListener('input', function (e) {
			var val = Math.min(Number(e.target.value), (state.maxPrice !== '' ? Number(state.maxPrice) : state.absMaxPrice) - 1);
			state.minPrice = val;
			if (priceMinInput) priceMinInput.value = val;
			clearTimeout(sliderDebounceTimer);
			sliderDebounceTimer = setTimeout(function () {
				state.visibleCount = initialLimit;
				updateUI();
			}, 150);
		});

		sliderMax.addEventListener('input', function (e) {
			var val = Math.max(Number(e.target.value), (state.minPrice !== '' ? Number(state.minPrice) : state.absMinPrice) + 1);
			state.maxPrice = val;
			if (priceMaxInput) priceMaxInput.value = val;
			clearTimeout(sliderDebounceTimer);
			sliderDebounceTimer = setTimeout(function () {
				state.visibleCount = initialLimit;
				updateUI();
			}, 150);
		});

		priceMinInput.addEventListener('change', function (e) {
			state.minPrice = e.target.value;
			state.visibleCount = initialLimit;
			updateUI({ fromPriceInput: true });
		});

		priceMaxInput.addEventListener('change', function (e) {
			state.maxPrice = e.target.value;
			state.visibleCount = initialLimit;
			updateUI({ fromPriceInput: true });
		});

		filterResetBtn.addEventListener('click', function () {
			state.activeShops = [];
			state.activeBrands = [];
			state.activeQuickFilters = {};
			state.minPrice = '';
			state.maxPrice = '';
			state.visibleCount = initialLimit;
			renderQuickFilters();
			updateUI();
		});

		filterApplyBtn.addEventListener('click', function () {
			setFiltersOpen(false);
		});

		function openCompareModal() {
			renderCompareMatrix();
			if (state.selectedForCompare.length > 0 && cmpModal) {
				cmpModal.style.display = 'flex';
				document.body.style.overflow = 'hidden';
				if (modalCloseBtn) modalCloseBtn.focus();
			}
		}

		function closeCompareModal() {
			if (cmpModal) {
				cmpModal.style.display = 'none';
				document.body.style.overflow = '';
			}
			if (dockOpenModalBtn) dockOpenModalBtn.focus();
		}

		if (dockOpenModalBtn) {
			dockOpenModalBtn.addEventListener('click', openCompareModal);
		}

		if (modalCloseBtn) {
			modalCloseBtn.addEventListener('click', closeCompareModal);
		}

		if (cmpModal) {
			cmpModal.addEventListener('click', function (e) {
				if (e.target === cmpModal) closeCompareModal();
			});
		}

		if (productModal) {
			productModal.addEventListener('click', function (e) {
				if (e.target === productModal) closeProductModal();
			});
		}

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				if (productModal && productModal.style.display !== 'none') {
					closeProductModal();
				} else if (cmpModal && cmpModal.style.display !== 'none') {
					closeCompareModal();
				} else if (state.showFilters) {
					setFiltersOpen(false);
				}
			}
		});

		if (dockClearBtn) {
			dockClearBtn.addEventListener('click', function () {
				state.selectedForCompare = [];
				updateUI();
				if (cmpModal && cmpModal.style.display !== 'none') {
					closeCompareModal();
				}
			});
		}

		if (diffOnlyChk) {
			diffOnlyChk.addEventListener('change', function (e) {
				state.showOnlyDiffs = e.target.checked;
				renderCompareMatrix();
			});
		}

		// Popstate listener for browser Back/Forward navigation
		window.addEventListener('popstate', function (e) {
			var stateObj = e.state;
			var urlP = null;
			try {
				urlP = new URLSearchParams(window.location.search);
			} catch (err) {}

			var newDept = (stateObj && stateObj.dept) || (urlP && urlP.get('dept')) || initialDeptAttr;
			var newCat = (stateObj && stateObj.cat) || (urlP && urlP.get('cat')) || initialCatAttr;
			var newQ = (stateObj && typeof stateObj.q === 'string') ? stateObj.q : ((urlP && urlP.get('q')) || '');
			var newOpen = (stateObj && stateObj.open) || (urlP && urlP.get('open') ? parseInt(urlP.get('open'), 10) : null);

			var deptValid = DEPARTMENTS.some(function (d) { return d.id === newDept; });
			if (!deptValid) newDept = 'kondisjon';

			var deptChanged = state.activeDepartment !== newDept;
			state.activeDepartment = newDept;
			state.activeCategory = newCat;
			state.searchQuery = newQ;
			if (searchInput) searchInput.value = newQ;

			if (deptChanged) {
				computeDepartmentPriceBounds();
				if (sliderMin && sliderMax) {
					sliderMin.min = state.absMinPrice;
					sliderMin.max = state.absMaxPrice;
					sliderMax.min = state.absMinPrice;
					sliderMax.max = state.absMaxPrice;
				}
			}

			renderDepartmentTabs();
			renderCategoryChips();
			renderQuickFilters();
			updateUI();

			if (newOpen) {
				openProductModal(newOpen);
			} else if (productModal && productModal.style.display !== 'none') {
				closeProductModal();
			}
		});

		// Initial render
		updateUI();
		if (state.activeProductId) {
			openProductModal(state.activeProductId);
		}

		window.GearEnginePriceComp = {
			openModal: openProductModal,
			closeModal: closeProductModal,
			switchDept: switchDepartment,
			switchCat: switchCategory,
			setSearchQuery: function (q) {
				state.searchQuery = q || '';
				state.visibleCount = initialLimit;
				if (searchInput) searchInput.value = q || '';
				updateUrlState();
				updateUI();
			}
		};
	}

	// Initial DOM skeleton constructor matching scratch/price-comparison-material3-prototype.html
	function renderSkeleton(root, state) {
		var showGuide = root.getAttribute('data-show-guide') !== 'false';
		var guideUrl = root.getAttribute('data-guide-url') || '/utstyrsvelgere/';
		var showSearchAttr = (root.getAttribute('data-show-search') || 'auto').toLowerCase();
		var hasStandaloneSearch = !!document.querySelector('.ge-m3-standalone-search');
		var showSearch = true;

		if (showSearchAttr === 'false') {
			showSearch = false;
		} else if (showSearchAttr === 'force' || showSearchAttr === 'always') {
			showSearch = true;
		} else if (hasStandaloneSearch) {
			// Standalone search shortcode (e.g. in the site header) is active on the page:
			// hide the redundant in-content search bar inside the price comparison catalog.
			showSearch = false;
		}
		var filterHost = root.closest('.ge-price-comp-wrapper') || root;

		root.innerHTML = '' +
		'<p class="ge-m3-affiliate-disclosure">' +
			'<span class="material-symbols-outlined" aria-hidden="true">info</span>' +
			'<span>Noen av butikkene er samarbeidspartnere, og vi kan motta provisjon hvis du handler via lenkene. Dette påvirker ikke prisen.</span>' +
		'</p>' +

		(showGuide ? (
			'<aside class="ge-m3-guide-banner ge-price-comp-guide-banner" id="ge-guide-banner" aria-label="Veiledning">' +
				'<button class="ge-m3-guide-dismiss" id="ge-guide-dismiss" type="button" aria-label="Lukk utstyrsvelger" title="Lukk utstyrsvelger">' +
					'<span class="material-symbols-outlined" aria-hidden="true">close</span>' +
				'</button>' +
				'<div class="ge-m3-guide-content">' +
					'<div class="ge-m3-guide-text">' +
						'<strong>Usikker på hvilket utstyr som passer best for deg?</strong>' +
						'<span>Finn optimal modell for leddbelastning, plass og budsjett i vår interaktive utstyrsvelger.</span>' +
					'</div>' +
				'</div>' +
				'<a href="' + escapeHtml(guideUrl) + '" class="ge-m3-guide-btn ge-m3-btn ge-m3-btn--filled m3-sl">' +
					'Gå til Utstyrsvelger' +
					'<span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>' +
				'</a>' +
			'</aside>'
		) : '') +

		'<header class="ge-m3-header">' +
			'<div class="ge-m3-header-text">' +
				'<h1 class="ge-m3-title">Prissammenligning</h1>' +
				'<p class="ge-m3-subtitle">Sammenlign priser og tilbud fra flere butikker.</p>' +
			'</div>' +
			(showSearch ? (
				'<div class="ge-m3-header-search-slot" id="ge-header-search-slot">' +
					'<div class="ge-m3-search-box" id="ge-search-box" role="search">' +
						'<span class="ge-m3-search-icon"><span class="material-symbols-outlined" aria-hidden="true">search</span></span>' +
						'<input type="text" id="ge-search-input" class="ge-m3-search-input" role="combobox" placeholder="Søk etter symptomer, program eller utstyr..." aria-label="Søk etter symptomer, program eller utstyr" aria-autocomplete="list" aria-controls="ge-search-suggest" aria-expanded="false" autocomplete="off" enterkeyhint="search" />' +
						'<button type="button" id="ge-search-mic" class="ge-m3-icon-btn ge-m3-search-mic m3-sl" aria-label="Søk med stemmen" title="Søk med stemmen">' +
							'<svg class="ge-m3-mic-svg" viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 14c1.66 0 3-1.34 3-3V5c0-1.66-1.34-3-3-3S9 3.34 9 5v6c0 1.66 1.34 3 3 3zm-1-9c0-.55.45-1 1-1s1 .45 1 1v6c0 .55-.45 1-1 1s-1-.45-1-1V5zm6 6c0 2.76-2.24 5-5 5s-5-2.24-5-5H5c0 3.53 2.61 6.43 6 6.92V21h2v-3.08c3.39-.49 6-3.39 6-6.92h-2z"/></svg>' +
						'</button>' +
						'<button type="button" id="ge-search-clear" class="ge-m3-icon-btn ge-m3-search-clear m3-sl" aria-label="Tøm søk" title="Tøm søk" hidden>' +
							'<span class="material-symbols-outlined" aria-hidden="true">close</span>' +
						'</button>' +
						'<div id="ge-search-suggest" class="ge-m3-search-suggest" role="listbox" aria-label="Søkeforslag" hidden></div>' +
					'</div>' +
				'</div>'
			) : '') +
		'</header>' +

		(showSearch ? '<div class="ge-m3-mobile-search-slot" id="ge-mobile-search-slot"></div>' : '') +

		'<div class="ge-m3-nav-section ge-dept-section">' +
			'<div class="ge-m3-dept-track ge-dept-track" id="ge-dept-track" role="tablist" aria-label="Velg avdeling"></div>' +
			'<div class="ge-m3-cats-bar" id="ge-comp-cats-bar" role="group" aria-label="Velg kategori"></div>' +
		'</div>' +

		'<div id="ge-dept-alert" role="status" style="display: none;"></div>' +

		'<div class="ge-m3-controls ge-m3-toolbar">' +
			'<div class="ge-m3-toolbar-left">' +
				'<button type="button" id="ge-filter-toggle" class="ge-m3-filter-btn ge-m3-btn ge-m3-btn--outlined ge-m3-btn--m m3-sl" aria-haspopup="dialog" aria-controls="ge-comp-filter-panel" aria-expanded="false">' +
					'<span class="material-symbols-outlined" aria-hidden="true">tune</span>' +
					'<span>Filter</span>' +
					'<span id="ge-comp-filter-badge" class="ge-m3-filter-badge" style="display: none;">0</span>' +
				'</button>' +
				'<div class="ge-m3-results-count" aria-live="polite">' +
					'<span id="ge-comp-results-count">Viser produkter</span>' +
				'</div>' +
			'</div>' +

			'<div class="ge-m3-toolbar-right">' +
				'<div class="ge-m3-sort-wrap">' +
					'<span class="ge-m3-sort-icon"><span class="material-symbols-outlined" aria-hidden="true">sort</span></span>' +
					'<select id="ge-sort-select" class="ge-m3-select ge-m3-sort-select" aria-label="Sorter etter">' +
						'<option value="relevant">Mest relevant</option>' +
						'<option value="price_asc">Laveste pris</option>' +
						'<option value="price_desc">Høyeste pris</option>' +
						'<option value="discount_desc">Størst rabatt (%)</option>' +
						'<option value="savings_desc">Størst kroneavslag</option>' +
					'</select>' +
					'<span class="ge-m3-sort-arrow"><span class="material-symbols-outlined" aria-hidden="true">expand_more</span></span>' +
				'</div>' +

				'<div class="ge-m3-view-toggle-wrap ge-comp-view-toggle-wrap">' +
					'<div class="ge-m3-view-toggle" role="group" aria-label="Velg visning">' +
						'<button type="button" id="ge-view-grid-btn" class="ge-m3-view-btn m3-sl' + (state.viewMode === 'grid' ? ' is-active' : '') + '" title="Vis som rutenett" aria-label="Vis som rutenett" aria-pressed="' + (state.viewMode === 'grid' ? 'true' : 'false') + '">' +
							'<span class="material-symbols-outlined ge-m3-seg-icon" aria-hidden="true">grid_view</span>' +
							'<span class="ge-m3-sr-only">Rutenett</span>' +
						'</button>' +
						'<button type="button" id="ge-view-list-btn" class="ge-m3-view-btn m3-sl' + (state.viewMode === 'list' ? ' is-active' : '') + '" title="Vis som liste" aria-label="Vis som liste" aria-pressed="' + (state.viewMode === 'list' ? 'true' : 'false') + '">' +
							'<span class="material-symbols-outlined ge-m3-seg-icon" aria-hidden="true">view_list</span>' +
							'<span class="ge-m3-sr-only">Liste</span>' +
						'</button>' +
					'</div>' +
				'</div>' +
			'</div>' +
		'</div>' +

		'<div id="ge-comp-cards-container" class="' + (state.viewMode === 'grid' ? 'ge-m3-grid ge-comp-grid' : 'ge-m3-list ge-comp-list') + '"></div>' +

		'<div id="ge-comp-load-more-wrap" class="ge-m3-load-more-wrap" style="display: none;"></div>';

		// Remove any existing filter sheet before mounting fresh one on filterHost (outside container-type)
		var oldScrim = filterHost.querySelector('#ge-comp-filter-scrim');
		if (oldScrim) oldScrim.remove();
		var oldPanel = filterHost.querySelector('#ge-comp-filter-panel');
		if (oldPanel) oldPanel.remove();

		var sheetWrapper = document.createElement('div');
		sheetWrapper.innerHTML = '' +
		'<div id="ge-comp-filter-scrim" class="ge-m3-scrim ge-comp-filter-scrim" aria-hidden="true"></div>' +
		'<aside id="ge-comp-filter-panel" class="ge-m3-filter-panel ge-comp-filter-panel" role="dialog" aria-modal="true" aria-labelledby="ge-filter-title" aria-hidden="true" inert>' +
			'<div class="ge-m3-sheet-handle" aria-hidden="true"></div>' +
			'<div class="ge-m3-sheet-head">' +
				'<h2 id="ge-filter-title" class="ge-m3-sheet-title">Filtre</h2>' +
				'<button type="button" id="ge-filter-close-btn" class="ge-m3-icon-btn ge-filter-close-btn m3-sl" aria-label="Lukk filtre" title="Lukk filtre">' +
					'<span class="material-symbols-outlined" aria-hidden="true">close</span>' +
				'</button>' +
			'</div>' +
			'<div class="ge-m3-filter-grid">' +
				'<div class="ge-m3-filter-quick-filters">' +
					'<h3 class="ge-m3-section-title">Hurtigfiltre</h3>' +
					'<div class="ge-m3-quick-filters-panel-slot" id="ge-comp-quick-filters-panel-slot">' +
						'<div class="ge-m3-quick-filters ge-comp-quick-filters" id="ge-comp-quick-filters" role="group" aria-label="Hurtigfiltre"></div>' +
					'</div>' +
				'</div>' +
				'<div>' +
					'<h3 class="ge-m3-section-title">Pris (NOK)</h3>' +
					'<div class="ge-m3-price-inputs">' +
						'<div class="ge-m3-field">' +
							'<input type="number" id="ge-price-min-input" class="ge-m3-input" placeholder=" " inputmode="numeric" />' +
							'<label class="ge-m3-field-label" for="ge-price-min-input">Fra</label>' +
							'<span class="ge-m3-field-suffix">kr</span>' +
						'</div>' +
						'<div class="ge-m3-field">' +
							'<input type="number" id="ge-price-max-input" class="ge-m3-input" placeholder=" " inputmode="numeric" />' +
							'<label class="ge-m3-field-label" for="ge-price-max-input">Til</label>' +
							'<span class="ge-m3-field-suffix">kr</span>' +
						'</div>' +
					'</div>' +
					'<div class="ge-m3-slider-wrap">' +
						'<div class="ge-m3-slider-base"></div>' +
						'<div id="ge-slider-fill-bar" class="ge-m3-slider-fill"></div>' +
						'<input type="range" id="ge-slider-min" min="' + state.absMinPrice + '" max="' + state.absMaxPrice + '" class="m3-thumb" style="z-index: 3;" aria-label="Minimumspris" />' +
						'<input type="range" id="ge-slider-max" min="' + state.absMinPrice + '" max="' + state.absMaxPrice + '" class="m3-thumb" style="z-index: 4;" aria-label="Maksimumspris" />' +
					'</div>' +
				'</div>' +
				'<div>' +
					'<h3 class="ge-m3-section-title">Merke</h3>' +
					'<div id="ge-filter-brands-wrap" class="ge-m3-pills-scroll"></div>' +
				'</div>' +
				'<div>' +
					'<h3 class="ge-m3-section-title">Butikk</h3>' +
					'<div id="ge-filter-shops-wrap" class="ge-m3-pills-scroll"></div>' +
				'</div>' +
			'</div>' +
			'<div class="ge-m3-filter-footer">' +
				'<button type="button" id="ge-filter-reset-btn" class="ge-m3-reset-btn ge-m3-btn ge-m3-btn--text m3-sl">Tøm filtre</button>' +
				'<button type="button" id="ge-filter-apply-btn" class="ge-m3-apply-btn ge-m3-btn ge-m3-btn--filled m3-sl">Vis treff</button>' +
			'</div>' +
		'</aside>';

		while (sheetWrapper.firstChild) {
			filterHost.appendChild(sheetWrapper.firstChild);
		}
	}


	function bootCatalog() {
		initPriceComparison();
		if (C.initStandaloneSearchBars) {
			C.initStandaloneSearchBars();
		}
	}

	API.QUICK_FILTER_DEFS = QUICK_FILTER_DEFS;
	API.init = bootCatalog;

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', bootCatalog);
	} else {
		bootCatalog();
	}
})();
