/**
 * Gear Engine - Omnisearch & Shared Product Detail Modal Core (Material 3).
 *
 * Lightweight runtime shared by [gear_engine_search] and [gear_engine_gear_picker]
 * without loading the full catalog grid/list/filter/comparison matrix bundle.
 *
 * @package GearEngine
 */

(function () {
	'use strict';

	// 4 Faglige Hovedavdelinger med underkategorier
	var DEPARTMENTS = [
		{
			id: "kondisjon",
			name: "Kondisjon",
			categories: ["Alle", "Tredemøller", "Romaskiner", "Treningssykler", "Ellipsemaskiner"]
		},
		{
			id: "styrke",
			name: "Styrke",
			categories: ["Alle", "Manualer", "Vektstenger", "Kettlebells", "Racks og stativer", "Treningsbenk", "Multigym"]
		},
		{
			id: "rehabilitering",
			name: "Rehabilitering",
			categories: ["Alle", "Knestøtter", "Ankelstøtter", "Ryggbelter", "Treningsstrikker", "Balanseutstyr", "Pedaltrener", "Støtte & Bandasje"]
		},
		{
			id: "restitusjon",
			name: "Restitusjon",
			categories: ["Alle", "Massasjepistoler", "Foam Rollers", "TENS-apparater", "Kulde & Varme"]
		}
	];

	// Material Symbols Outlined helper
	var ICONS = {
		close: 'close',
		ext: 'open_in_new',
		check: 'check',
		arrowUp: 'expand_less',
		arrowDown: 'expand_more',
		info: 'info',
		search: 'search',
		shopping_cart: 'shopping_cart'
	};

	function ic(name) {
		return '<span class="material-symbols-outlined" aria-hidden="true">' + (ICONS[name] || name) + '</span>';
	}

	var CHIP_CHECK = '<span class="ge-m3-chip-check material-symbols-outlined" aria-hidden="true">check</span>';

	var DEFAULT_SEARCH_INDEX = {
		priserUrl: '/priser/',
		hubUrl: '/utstyrsvelgere/',
		programsUrl: '/treningsprogram/',
		tools: [
			{ type: 'tool', title: 'Digital fysio (AI-chat)', subtitle: 'Spør fysio-assistenten om plager, øvelser og utstyr', keywords: 'chat ai fysioterapeut spørsmål råd veiledning smerter', icon: 'forum', url: '/digital-fysio/' },
			{ type: 'tool', title: 'Symptomsjekker – Velg kroppsdel', subtitle: 'Interaktiv kartlegging av ledd- og muskelsmerter', keywords: 'symptomsjekk triage vondt smerte skade sjekk', icon: 'medical_services', url: '/symptomsjekk/' },
			{ type: 'triage', title: 'Symptomsjekk: Kne', subtitle: 'Smerter foran, på siden eller inne i kneet', keywords: 'symptomsjekk triage smerter vondt kne knesmerter menisk korsbånd løpekne', icon: 'clinical_notes', url: '/symptomsjekk/kne/' },
			{ type: 'triage', title: 'Symptomsjekk: Korsrygg og rygg', subtitle: 'Kink, stivhet eller utstrålende smerter i ryggen', keywords: 'symptomsjekk triage smerter vondt rygg korsrygg kink isjias prolaps', icon: 'clinical_notes', url: '/symptomsjekk/rygg/' },
			{ type: 'triage', title: 'Symptomsjekk: Skulder', subtitle: 'Smerter ved løft, rotasjonsplager eller stiv skulder', keywords: 'symptomsjekk triage smerter vondt skulder rotatorcuff senebetennelse', icon: 'clinical_notes', url: '/symptomsjekk/skulder/' },
			{ type: 'triage', title: 'Symptomsjekk: Nakke', subtitle: 'Stiv nakke, spenningshodepine eller utstråling i arm', keywords: 'symptomsjekk triage smerter vondt nakke hodepine stiv', icon: 'clinical_notes', url: '/symptomsjekk/nakke/' },
			{ type: 'triage', title: 'Symptomsjekk: Hofte og lyske', subtitle: 'Smerter på utsiden av hoften, i lysken eller setet', keywords: 'symptomsjekk triage smerter vondt hofte lyske sete', icon: 'clinical_notes', url: '/symptomsjekk/hofte/' },
			{ type: 'triage', title: 'Symptomsjekk: Fot og ankel', subtitle: 'Overtråkk, akillesplager eller smerter under foten', keywords: 'symptomsjekk triage smerter vondt fot ankel overtråkk akilles plantar', icon: 'clinical_notes', url: '/symptomsjekk/fot-ankel/' },
			{ type: 'tool', title: 'Utstyrsvelgere (Oversikt)', subtitle: 'Interaktive velgere tilpasset leddbelastning, plass og budsjett', keywords: 'utstyrsvelger kjøpsveileder guide anbefaling velger utstyr', icon: 'explore', url: '/utstyrsvelgere/' },
			{ type: 'tool', title: 'Utstyrsvelger: Tredemølle', subtitle: 'Finn riktig demping, motorstyrke og løpeflate', keywords: 'tredemølle utstyrsvelger kjøpsveileder løpebånd kondisjon', icon: 'directions_run', url: '/utstyrsvelgere/?type=treadmill' },
			{ type: 'tool', title: 'Utstyrsvelger: Romaskin', subtitle: 'Sammenlign luft-, vann- og magnetmotstand', keywords: 'romaskin utstyrsvelger kjøpsveileder roing kondisjon', icon: 'rowing', url: '/utstyrsvelgere/?type=romaskin' },
			{ type: 'tool', title: 'Utstyrsvelger: Ergometersykkel', subtitle: 'Skånsom trening for kne og hofte med lavt innsteg', keywords: 'ergometersykkel treningssykkel sykkel utstyrsvelger kjøpsveileder kne', icon: 'pedal_bike', url: '/utstyrsvelgere/?type=ergometersykkel' },
			{ type: 'tool', title: 'Utstyrsvelger: Rehab & Hjelpemidler', subtitle: 'Støtter, strikker og hjelpemidler ved skade og opptrening', keywords: 'rehab rehabilitering hjelpemidler støtte utstyrsvelger kjøpsveileder', icon: 'healing', url: '/utstyrsvelgere/?type=rehab-guide' }
		],
		programs: [
			{ type: 'program', title: 'Fremre knesmerter (Patellofemoralt smertesyndrom)', subtitle: 'Styrke- og kontrolløvelser for kne og hofte i 3 faser', keywords: 'treningsprogram øvelser opptrening kne knesmerter løpekne hopperkne trapp', icon: 'fitness_center', url: '/treningsprogram/?program=fremre-knesmerter' },
			{ type: 'program', title: 'Korsryggsmerter – Bevegelse og ryggstyrke', subtitle: 'Trygg opptrening ved akutt kink eller langvarig stivhet i rygg', keywords: 'treningsprogram øvelser opptrening rygg korsrygg kink hekseskudd ryggsmerter', icon: 'fitness_center', url: '/treningsprogram/?program=uspesifikke-korsryggsmerter' },
			{ type: 'program', title: 'Skuldersmerter (Rotatorcuff og skulderblad)', subtitle: 'Opptrening for senebetennelse og inneklemming i skulderen', keywords: 'treningsprogram øvelser opptrening skulder rotatorcuff senebetennelse løft', icon: 'fitness_center', url: '/treningsprogram/?program=subakromielle-skuldersmerter' },
			{ type: 'program', title: 'Ankelovertråkk og ustabil ankel', subtitle: 'Balanse-, styrke- og mobilitetsprogram for fot og ankel', keywords: 'treningsprogram øvelser opptrening ankel fot overtråkk forstuing balanse', icon: 'fitness_center', url: '/treningsprogram/?program=ankelovertrakk' },
			{ type: 'program', title: 'Nakkesmerter og kontorstivhet', subtitle: 'Avspenning, bevegelighet og dyp nakkestyrke', keywords: 'treningsprogram øvelser opptrening nakke stiv nakke hodepine skuldre kontor', icon: 'fitness_center', url: '/treningsprogram/?program=nakkesmerter' },
			{ type: 'program', title: 'Hoftesmerter og senesmerter på utsiden av hoften', subtitle: 'Belastningsstyring og styrke for hofte og sete', keywords: 'treningsprogram øvelser opptrening hofte lyske sete slimpose senebetennelse', icon: 'fitness_center', url: '/treningsprogram/?program=hoftesmerter-gluteal-tendinopati' }
		]
	};

	function normalizeSearchText(str) {
		return String(str || '')
			.toLowerCase()
			.replace(/æ/g, 'ae')
			.replace(/[øö]/g, 'o')
			.replace(/[åä]/g, 'a')
			.replace(/[éèê]/g, 'e')
			.replace(/ü/g, 'u')
			.replace(/[-_/–—]+/g, ' ')
			.replace(/\s+/g, ' ')
			.trim();
	}

	function trackSearchEvent(action, payload) {
		var cleanPayload = {};
		if (payload && typeof payload === 'object') {
			Object.keys(payload).forEach(function (k) {
				var val = payload[k];
				if (k === 'query' && typeof val === 'string') {
					cleanPayload[k] = val.trim().slice(0, 100);
				} else if (val !== undefined && val !== null) {
					cleanPayload[k] = val;
				}
			});
		}
		try {
			if (Array.isArray(window.dataLayer)) {
				window.dataLayer.push(Object.assign({ event: 'gear_engine_search_event', search_action: action }, cleanPayload));
			}
		} catch (e) {}
		try {
			if (typeof window.dispatchEvent === 'function' && typeof window.CustomEvent === 'function') {
				window.dispatchEvent(new window.CustomEvent('gear_engine_search_event', {
					detail: Object.assign({ action: action }, cleanPayload)
				}));
			}
		} catch (e) {}
		return cleanPayload;
	}

	var omniInstanceCounter = 0;

	function matchesNormalizedQuery(haystack, words) {
		if (!Array.isArray(words) || words.length === 0) return false;
		var h = normalizeSearchText(haystack);
		if (!h) return false;
		var allHit = words.every(function (w) { return h.indexOf(w) !== -1; });
		if (allHit) return true;
		if (words.length === 1 && words[0].length >= 4) {
			return h.replace(/\s+/g, '').indexOf(words[0]) !== -1;
		}
		return false;
	}

	function formatSuggestProductTitle(p) {
		var name = String((p && p.name) || '').trim();
		var brand = String((p && p.brand) || '').trim();
		if (!brand) return name;
		var normName = normalizeSearchText(name);
		var normBrand = normalizeSearchText(brand);
		if (normBrand && (normName === normBrand || normName.indexOf(normBrand + ' ') === 0)) {
			return name;
		}
		return brand + ' ' + name;
	}

	function scoreProductForQuery(p, normQuery, words) {
		if (!p) return 0;
		var score = 0;
		var q = (typeof normQuery === 'string' && normQuery) ? normalizeSearchText(normQuery) : '';
		var w = Array.isArray(words) ? words : (q ? q.split(/\s+/).filter(Boolean) : []);
		var normName = normalizeSearchText(p.name);
		var normBrand = normalizeSearchText(p.brand);
		var normCat = normalizeSearchText(p.category);

		if (q) {
			if (normName === q) {
				score += 200;
			} else if (normName.indexOf(q) === 0) {
				score += 120;
			} else if (w.length > 0 && w.every(function (word) { return normName.indexOf(word) !== -1; })) {
				score += 70;
			}

			if (normBrand && (normBrand.indexOf(q) !== -1 || (w.length > 0 && normBrand.indexOf(w[0]) !== -1))) {
				score += 45;
			}
			if (normCat && normCat.indexOf(q) !== -1) {
				score += 30;
			}
		}

		score += (p.inStock !== false) ? 40 : -30;

		var storeCount = (p.stores && p.stores.length > 0) ? p.stores.length : ((p.otherShops || 0) + 1);
		if (storeCount >= 2) {
			score += 12;
		}
		if (storeCount >= 3) {
			score += 4;
		}

		if (Number(p.discount) >= 10) {
			score += 8;
		}

		var scoreRec = findFysioScoreRecord(p);
		if (scoreRec && (scoreRec.hasScore || Number(scoreRec.totalMachine || scoreRec.score || scoreRec.totalScore || 0) > 0)) {
			score += 15;
		}

		return score;
	}

	function scoreIndexItemForQuery(item, normQuery, words) {
		if (!item) return 0;
		var normTitle = normalizeSearchText(item.title);
		var normSub = normalizeSearchText(item.subtitle);
		if (normQuery && normTitle.indexOf(normQuery) === 0) return 80;
		if (words.length > 0 && words.every(function (w) { return normTitle.indexOf(w) !== -1; })) return 50;
		if (words.length > 0 && words.every(function (w) { return normSub.indexOf(w) !== -1; })) return 20;
		return 10;
	}

	function scoreArticleForQuery(article, normQuery, words) {
		if (!article) return 0;
		var score = 0;
		var q = (typeof normQuery === 'string' && normQuery) ? normalizeSearchText(normQuery) : '';
		var w = Array.isArray(words) ? words : (q ? q.split(/\s+/).filter(Boolean) : []);
		var normTitle = normalizeSearchText(article.title);
		var normCat = normalizeSearchText(article.category);
		var normKw = normalizeSearchText(article.keywords);
		var normSub = normalizeSearchText(article.subtitle);

		if (q) {
			if (normTitle === q) {
				score += 160;
			} else if (normTitle.indexOf(q) === 0) {
				score += 100;
			} else if (w.length > 0 && w.every(function (word) { return normTitle.indexOf(word) !== -1; })) {
				score += 65;
			}

			if (normCat && (normCat.indexOf(q) !== -1 || (w.length > 0 && w.every(function (word) { return normCat.indexOf(word) !== -1; })))) {
				score += 35;
			}
			if (normKw && w.length > 0 && w.every(function (word) { return normKw.indexOf(word) !== -1; })) {
				score += 25;
			}
			if (normSub && w.length > 0 && w.every(function (word) { return normSub.indexOf(word) !== -1; })) {
				score += 15;
			}
		}

		return score;
	}

	function parseSearchIndexAttr(el) {
		var raw = el ? (typeof el === 'string' ? el : (typeof el.getAttribute === 'function' ? el.getAttribute('data-search-index') : '')) : '';
		if (raw) {
			try {
				var parsed = JSON.parse(decodeURIComponent(raw));
				if (parsed && typeof parsed === 'object') {
					return parsed;
				}
			} catch (e) {}
		}
		return DEFAULT_SEARCH_INDEX;
	}

	function parseFeedAttr(el) {
		var raw = el ? (typeof el === 'string' ? el : (typeof el.getAttribute === 'function' ? el.getAttribute('data-feed') : '')) : '';
		if (raw) {
			try {
				var parsed = JSON.parse(decodeURIComponent(raw));
				if (Array.isArray(parsed) && parsed.length > 0) {
					return parsed;
				}
			} catch (e) {
				console.error('[Gear Engine] Feil ved parsing av feed:', e);
			}
		}
		return [];
	}

	var sharedSearchFeed = {
		products: null,
		articles: null,
		searchIndex: null,
		loaded: false,
		loading: false,
		promise: null
	};

	function registerSharedFeed(products, searchIndex, articles) {
		if (Array.isArray(products)) {
			if (products.length > 0 || !Array.isArray(sharedSearchFeed.products) || sharedSearchFeed.products.length === 0) {
				sharedSearchFeed.products = products;
			}
			sharedSearchFeed.loaded = true;
		}
		if (Array.isArray(articles)) {
			sharedSearchFeed.articles = articles;
		}
		if (searchIndex && typeof searchIndex === 'object') {
			sharedSearchFeed.searchIndex = searchIndex;
		}
		if (standaloneModalCtrl) {
			if (sharedSearchFeed.products) {
				standaloneModalCtrl.products = sharedSearchFeed.products;
			}
			if (sharedSearchFeed.searchIndex) {
				standaloneModalCtrl.searchIndex = sharedSearchFeed.searchIndex;
			}
		}
	}

	function fetchSharedSearchFeed(feedUrl) {
		if (sharedSearchFeed.loaded && Array.isArray(sharedSearchFeed.products)) {
			return Promise.resolve({
				products: sharedSearchFeed.products,
				articles: Array.isArray(sharedSearchFeed.articles) ? sharedSearchFeed.articles : [],
				searchIndex: sharedSearchFeed.searchIndex
			});
		}
		if (sharedSearchFeed.promise) {
			return sharedSearchFeed.promise;
		}
		if (!feedUrl || typeof window.fetch !== 'function') {
			return Promise.resolve({
				products: Array.isArray(sharedSearchFeed.products) ? sharedSearchFeed.products : [],
				articles: Array.isArray(sharedSearchFeed.articles) ? sharedSearchFeed.articles : [],
				searchIndex: sharedSearchFeed.searchIndex
			});
		}
		sharedSearchFeed.loading = true;
		sharedSearchFeed.promise = window.fetch(feedUrl, {
			method: 'GET',
			credentials: 'same-origin',
			headers: { 'Accept': 'application/json' }
		}).then(function (res) {
			if (!res.ok) {
				throw new Error('HTTP ' + res.status);
			}
			return res.json();
		}).then(function (payload) {
			var list = (payload && Array.isArray(payload.products)) ? normalizeFeedProducts(payload.products) : [];
			var arts = (payload && Array.isArray(payload.articles)) ? payload.articles : (Array.isArray(sharedSearchFeed.articles) ? sharedSearchFeed.articles : []);
			var idx = (payload && payload.searchIndex && typeof payload.searchIndex === 'object') ? payload.searchIndex : sharedSearchFeed.searchIndex;
			registerSharedFeed(list, idx, arts);
			if (!Array.isArray(sharedSearchFeed.products)) {
				sharedSearchFeed.products = list;
			}
			sharedSearchFeed.loaded = true;
			sharedSearchFeed.loading = false;
			return {
				products: sharedSearchFeed.products,
				articles: arts,
				searchIndex: sharedSearchFeed.searchIndex
			};
		}).catch(function (err) {
			console.error('[Gear Engine] Feil ved henting av søkefeed:', err);
			sharedSearchFeed.loading = false;
			sharedSearchFeed.promise = null;
			return {
				products: Array.isArray(sharedSearchFeed.products) ? sharedSearchFeed.products : [],
				articles: Array.isArray(sharedSearchFeed.articles) ? sharedSearchFeed.articles : [],
				searchIndex: sharedSearchFeed.searchIndex
			};
		});
		return sharedSearchFeed.promise;
	}

	function attachOmniSearch(opts) {
		opts = opts || {};
		var searchBox = opts.searchBox;
		var searchInput = opts.searchInput || opts.inputEl;
		var searchClear = opts.searchClear || opts.clearBtnEl;
		var searchMic = opts.searchMic || opts.micBtnEl;
		var suggestEl = opts.suggestEl;
		var staticProducts = opts.products || [];
		var staticArticles = Array.isArray(opts.articles) ? opts.articles : [];
		var staticSearchIndex = opts.searchIndex || DEFAULT_SEARCH_INDEX;

		function getProducts() {
			if (typeof opts.getProducts === 'function') {
				var dynamicList = opts.getProducts();
				if (Array.isArray(dynamicList)) return dynamicList;
			}
			return Array.isArray(staticProducts) ? staticProducts : [];
		}

		function getArticles() {
			if (typeof opts.getArticles === 'function') {
				var dynamicArts = opts.getArticles();
				if (Array.isArray(dynamicArts)) return dynamicArts;
			}
			if (Array.isArray(sharedSearchFeed.articles)) {
				return sharedSearchFeed.articles;
			}
			return staticArticles;
		}

		function getSearchIndex() {
			if (typeof opts.getSearchIndex === 'function') {
				var dynamicIdx = opts.getSearchIndex();
				if (dynamicIdx && typeof dynamicIdx === 'object') return dynamicIdx;
			}
			return staticSearchIndex || DEFAULT_SEARCH_INDEX;
		}

		if (!searchBox && searchInput) {
			searchBox = searchInput.closest('.ge-m3-search-box') || searchInput.parentElement;
		}

		if (!searchClear && searchBox) {
			searchClear = searchBox.querySelector('.ge-m3-search-clear');
		}

		if (!searchMic && searchBox) {
			searchMic = searchBox.querySelector('.ge-m3-search-mic');
		}

		if (!searchBox || !searchInput || !suggestEl) return;

		if (!suggestEl.id) {
			omniInstanceCounter += 1;
			suggestEl.id = 'ge-search-suggest-' + omniInstanceCounter;
		}
		searchInput.setAttribute('role', 'combobox');
		searchInput.setAttribute('aria-autocomplete', 'list');
		searchInput.setAttribute('aria-controls', suggestEl.id);
		if (!searchInput.hasAttribute('aria-expanded')) {
			searchInput.setAttribute('aria-expanded', 'false');
		}

		var activeIdx = -1;
		var currentActions = [];
		var suggestTimer = null;
		var cachedCatProducts = null;
		var cachedCatCounts = {};
		var lastZeroQuery = '';
		var expandedProducts = false;
		var lastExpandedQuery = '';

		function isCatalogActive(idxObj) {
			var idx = idxObj || getSearchIndex();
			if (typeof opts.isCatalogEnabled === 'function') {
				return !!opts.isCatalogEnabled();
			}
			if (typeof opts.catalogEnabled === 'boolean') {
				return opts.catalogEnabled && !!(idx && idx.priserUrl);
			}
			return !!(idx && idx.catalogEnabled !== false && idx.priserUrl);
		}

		var SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
		var recognition = null;
		var isListening = false;
		var speechSupported = false;

		function updateTrailingIcons() {
			var hasText = (searchInput.value || '').trim().length > 0;
			if (searchClear) {
				searchClear.hidden = !hasText || isListening;
			}
			if (searchMic) {
				searchMic.hidden = !speechSupported || (hasText && !isListening);
			}
		}

		function stopListening() {
			isListening = false;
			if (searchMic) {
				searchMic.classList.remove('is-listening');
				searchMic.setAttribute('aria-pressed', 'false');
				searchMic.setAttribute('aria-label', 'Søk med stemmen');
			}
			var orig = searchInput.getAttribute('data-orig-placeholder');
			if (orig) {
				searchInput.placeholder = orig;
			}
			updateTrailingIcons();
		}

		if (SpeechRec && searchMic) {
			try {
				recognition = new SpeechRec();
				recognition.lang = 'nb-NO';
				recognition.interimResults = false;
				recognition.maxAlternatives = 1;

				recognition.onstart = function () {
					isListening = true;
					searchMic.classList.add('is-listening');
					searchMic.setAttribute('aria-pressed', 'true');
					searchMic.setAttribute('aria-label', 'Lytter... Klikk for å stoppe');
					searchMic.hidden = false;
					if (searchClear) searchClear.hidden = true;
					searchInput.setAttribute('data-orig-placeholder', searchInput.placeholder || '');
					searchInput.placeholder = 'Lytter... Snakk nå';
				};

				recognition.onresult = function (event) {
					var transcript = '';
					if (event.results && event.results.length > 0 && event.results[0][0]) {
						transcript = event.results[0][0].transcript || '';
					}
					if (transcript) {
						searchInput.value = transcript;
						trackSearchEvent('voice_result', { query: transcript });
						var inputEvt = new Event('input', { bubbles: true });
						searchInput.dispatchEvent(inputEvt);
						if (typeof searchInput.focus === 'function') {
							searchInput.focus();
						}
					}
				};

				recognition.onerror = function (event) {
					stopListening();
					if (event && event.error === 'not-allowed') {
						var origP = searchInput.getAttribute('data-orig-placeholder') || searchInput.placeholder;
						searchInput.placeholder = 'Mikrofontilgang ble avvist';
						setTimeout(function () {
							searchInput.placeholder = origP;
						}, 3500);
					}
				};

				recognition.onend = function () {
					stopListening();
				};
			} catch (e) {
				recognition = null;
			}
		}

		speechSupported = !!recognition;

		if (searchMic) {
			if (!speechSupported) {
				searchMic.hidden = true;
				searchMic.setAttribute('aria-hidden', 'true');
			} else {
				searchMic.addEventListener('click', function (e) {
					e.preventDefault();
					if (isListening) {
						try { recognition.stop(); } catch (err) {}
					} else {
						try {
							recognition.start();
						} catch (err) {
							stopListening();
						}
					}
				});
			}
		}

		updateTrailingIcons();

		if (searchClear) {
			searchClear.addEventListener('click', function () {
				searchInput.value = '';
				updateTrailingIcons();
				closeSuggest();
				if (opts.onInputChange) {
					opts.onInputChange('');
				}
				if (typeof searchInput.focus === 'function') {
					searchInput.focus();
				}
			});
		}

		function closeSuggest() {
			if (suggestTimer) {
				clearTimeout(suggestTimer);
				suggestTimer = null;
			}
			suggestEl.hidden = true;
			suggestEl.innerHTML = '';
			searchInput.setAttribute('aria-expanded', 'false');
			searchInput.removeAttribute('aria-activedescendant');
			activeIdx = -1;
			currentActions = [];
			expandedProducts = false;
		}

		function scheduleSuggestions(immediate) {
			if (suggestTimer) {
				clearTimeout(suggestTimer);
				suggestTimer = null;
			}
			if (immediate) {
				renderSuggestions();
				return;
			}
			suggestTimer = setTimeout(function () {
				suggestTimer = null;
				renderSuggestions();
			}, 120);
		}

		function getCategoryCounts(products) {
			if (products === cachedCatProducts) {
				return cachedCatCounts;
			}
			var counts = {};
			if (Array.isArray(products)) {
				for (var i = 0; i < products.length; i++) {
					var prod = products[i];
					if (!prod || !prod.category) continue;
					var dId = prod.department || inferDepartment(prod);
					var key = dId + '::' + prod.category;
					counts[key] = (counts[key] || 0) + 1;
				}
			}
			cachedCatProducts = products;
			cachedCatCounts = counts;
			return counts;
		}

		function buildProductUrl(prod) {
			var idx = getSearchIndex();
			if (opts.isStandalone || !isCatalogActive(idx)) {
				try {
					var curUrl = new URL(window.location.href);
					curUrl.searchParams.set('open', String(prod.id));
					return curUrl.toString();
				} catch (e) {
					return '?open=' + encodeURIComponent(prod.id);
				}
			}
			var priserUrl = idx.priserUrl || '/priser/';
			var dept = prod.department || inferDepartment(prod);
			var sep = priserUrl.indexOf('?') !== -1 ? '&' : '?';
			return priserUrl + sep + 'dept=' + encodeURIComponent(dept) + '&q=' + encodeURIComponent(prod.name) + '&open=' + encodeURIComponent(prod.id);
		}

		function buildCategoryUrl(deptId, catName) {
			var priserUrl = getSearchIndex().priserUrl || '/priser/';
			var sep = priserUrl.indexOf('?') !== -1 ? '&' : '?';
			return priserUrl + sep + 'dept=' + encodeURIComponent(deptId) + '&cat=' + encodeURIComponent(catName);
		}

		function renderSuggestions() {
			var products = getProducts();
			var searchIndex = getSearchIndex();
			var rawQuery = (searchInput.value || '').trim();
			var normQuery = normalizeSearchText(rawQuery);
			var words = normQuery ? normQuery.split(/\s+/).filter(Boolean) : [];
			if (words.length === 0) {
				closeSuggest();
				return;
			}

			var priserUrl = searchIndex.priserUrl || '/priser/';
			var catalogEnabled = isCatalogActive(searchIndex);
			if (normQuery !== lastExpandedQuery) {
				expandedProducts = false;
				lastExpandedQuery = normQuery;
			}
			var catCounts = getCategoryCounts(products);

			// 1. Tools & Triage (ranked)
			var matchedTools = (searchIndex.tools || []).filter(function (t) {
				return matchesNormalizedQuery((t.title || '') + ' ' + (t.subtitle || '') + ' ' + (t.keywords || ''), words);
			}).sort(function (a, b) {
				return scoreIndexItemForQuery(b, normQuery, words) - scoreIndexItemForQuery(a, normQuery, words);
			}).slice(0, 3);

			// 2. Training Programs (ranked)
			var matchedPrograms = (searchIndex.programs || []).filter(function (p) {
				return matchesNormalizedQuery((p.title || '') + ' ' + (p.subtitle || '') + ' ' + (p.keywords || ''), words);
			}).sort(function (a, b) {
				return scoreIndexItemForQuery(b, normQuery, words) - scoreIndexItemForQuery(a, normQuery, words);
			}).slice(0, 3);

			// 3. Product Categories (only when catalog page is active)
			var matchedCategories = [];
			if (catalogEnabled) {
				DEPARTMENTS.forEach(function (dept) {
					dept.categories.forEach(function (cat) {
						if (cat === 'Alle') return;
						if (matchesNormalizedQuery(cat + ' ' + dept.name, words)) {
							matchedCategories.push({
								deptId: dept.id,
								deptName: dept.name,
								category: cat,
								count: catCounts[dept.id + '::' + cat] || 0
							});
						}
					});
				});
				matchedCategories.sort(function (a, b) {
					if ((b.count > 0) !== (a.count > 0)) return b.count > 0 ? 1 : -1;
					return b.count - a.count;
				});
				matchedCategories = matchedCategories.slice(0, 3);
			}

			// 4. Products (relevance ranked)
			var matchedProductsAll = products.filter(function (p) {
				return matchesNormalizedQuery((p.name || '') + ' ' + (p.brand || '') + ' ' + (p.category || ''), words);
			}).map(function (p) {
				return { item: p, score: scoreProductForQuery(p, normQuery, words) };
			});
			matchedProductsAll.sort(function (a, b) {
				if (b.score !== a.score) return b.score - a.score;
				var priceA = Number(a.item.currentPrice || 0);
				var priceB = Number(b.item.currentPrice || 0);
				if ((priceA > 0) !== (priceB > 0)) return priceA > 0 ? -1 : 1;
				if (priceA !== priceB) return priceA - priceB;
				return String(a.item.name || '').localeCompare(String(b.item.name || ''), 'nb');
			});
			var totalMatchedProducts = matchedProductsAll.length;
			var productCap = catalogEnabled ? 4 : (expandedProducts ? 20 : 6);
			var matchedProducts = matchedProductsAll.slice(0, productCap).map(function (entry) { return entry.item; });

			currentActions = [];
			var html = '';

			function addSection(title, itemsHtml) {
				if (!itemsHtml) return;
				html += '<div class="ge-m3-suggest-group">' +
					'<div class="ge-m3-suggest-group-title">' + escapeHtml(title) + '</div>' +
					itemsHtml +
				'</div>';
			}

			// 1.5 Articles (WordPress posts)
			var matchedArticlesAll = getArticles().filter(function (a) {
				return matchesNormalizedQuery((a.title || '') + ' ' + (a.category || '') + ' ' + (a.keywords || '') + ' ' + (a.subtitle || ''), words);
			}).map(function (a) {
				return { item: a, score: scoreArticleForQuery(a, normQuery, words) };
			});
			matchedArticlesAll.sort(function (a, b) {
				return b.score - a.score;
			});
			var totalMatchedArticles = matchedArticlesAll.length;
			var matchedArticles = matchedArticlesAll.slice(0, 4).map(function (entry) { return entry.item; });
			var siteBase = (searchIndex && searchIndex.siteSearchUrl) ? String(searchIndex.siteSearchUrl) : '/';
			var siteSearchHref = siteBase.replace(/\/?$/, '/') + '?s=' + encodeURIComponent(rawQuery);

			if (matchedTools.length > 0) {
				var toolsHtml = matchedTools.map(function (t) {
					var idx = currentActions.length;
					var toolUrl = safeUrl(t.url);
					currentActions.push(function () {
						trackSearchEvent('select_tool', { query: rawQuery, title: t.title || '' });
						closeSuggest();
						if (toolUrl && toolUrl !== '#') {
							window.location.href = toolUrl;
						}
					});
					var badgeLabel = t.type === 'triage' ? 'Symptomsjekk' : 'Veileder';
					return '<a href="' + escapeHtml(toolUrl) + '" class="ge-m3-suggest-item m3-sl" role="option" data-suggest-idx="' + idx + '">' +
						'<span class="ge-m3-suggest-icon"><span class="material-symbols-outlined" aria-hidden="true">' + escapeHtml(t.icon || 'explore') + '</span></span>' +
						'<span class="ge-m3-suggest-body">' +
							'<span class="ge-m3-suggest-title">' + escapeHtml(t.title) + '</span>' +
							'<span class="ge-m3-suggest-sub">' + escapeHtml(t.subtitle || '') + '</span>' +
						'</span>' +
						'<span class="ge-m3-suggest-badge">' + badgeLabel + '</span>' +
					'</a>';
				}).join('');
				addSection('Symptomsjekk og veiledning', toolsHtml);
			}

			if (matchedArticles.length > 0) {
				var artHtml = matchedArticles.map(function (a) {
					var idx = currentActions.length;
					var artUrl = safeUrl(a.url);
					currentActions.push(function () {
						trackSearchEvent('select_article', { query: rawQuery, id: a.id || 0, title: a.title || '' });
						closeSuggest();
						if (artUrl && artUrl !== '#') {
							window.location.href = artUrl;
						}
					});
					return '<a href="' + escapeHtml(artUrl) + '" class="ge-m3-suggest-item m3-sl" role="option" data-suggest-idx="' + idx + '">' +
						'<span class="ge-m3-suggest-icon is-article"><span class="material-symbols-outlined" aria-hidden="true">article</span></span>' +
						'<span class="ge-m3-suggest-body">' +
							'<span class="ge-m3-suggest-title">' + escapeHtml(a.title) + '</span>' +
							'<span class="ge-m3-suggest-sub">' + escapeHtml(a.subtitle || a.category || '') + '</span>' +
						'</span>' +
						'<span class="ge-m3-suggest-badge is-article">' + escapeHtml(a.category || 'Artikkel') + '</span>' +
					'</a>';
				}).join('');
				if (totalMatchedArticles > 4) {
					var moreArtIdx = currentActions.length;
					currentActions.push(function () {
						trackSearchEvent('select_all_articles', { query: rawQuery, total: totalMatchedArticles });
						closeSuggest();
						window.location.href = siteSearchHref;
					});
					artHtml += '<a href="' + escapeHtml(siteSearchHref) + '" class="ge-m3-suggest-item ge-m3-suggest-more-articles m3-sl" role="option" data-suggest-idx="' + moreArtIdx + '">' +
						'<span class="ge-m3-suggest-body">' +
							'<span class="ge-m3-suggest-title">Se alle ' + totalMatchedArticles + ' artikler for «' + escapeHtml(rawQuery) + '»</span>' +
						'</span>' +
						'<span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>' +
					'</a>';
				}
				addSection('Artikler', artHtml);
			}

			if (matchedPrograms.length > 0) {
				var progHtml = matchedPrograms.map(function (p) {
					var idx = currentActions.length;
					var progUrl = safeUrl(p.url);
					currentActions.push(function () {
						trackSearchEvent('select_program', { query: rawQuery, title: p.title || '' });
						closeSuggest();
						if (progUrl && progUrl !== '#') {
							window.location.href = progUrl;
						}
					});
					return '<a href="' + escapeHtml(progUrl) + '" class="ge-m3-suggest-item m3-sl" role="option" data-suggest-idx="' + idx + '">' +
						'<span class="ge-m3-suggest-icon is-program"><span class="material-symbols-outlined" aria-hidden="true">' + escapeHtml(p.icon || 'fitness_center') + '</span></span>' +
						'<span class="ge-m3-suggest-body">' +
							'<span class="ge-m3-suggest-title">' + escapeHtml(p.title) + '</span>' +
							'<span class="ge-m3-suggest-sub">' + escapeHtml(p.subtitle || '') + '</span>' +
						'</span>' +
						'<span class="ge-m3-suggest-badge is-program">Program</span>' +
					'</a>';
				}).join('');
				addSection('Treningsprogrammer', progHtml);
			}

			if (matchedCategories.length > 0) {
				var catHtml = matchedCategories.map(function (c) {
					var idx = currentActions.length;
					var catUrl = safeUrl(buildCategoryUrl(c.deptId, c.category));
					currentActions.push(function () {
						trackSearchEvent('select_category', { query: rawQuery, title: c.category || '', slug: c.deptId || '' });
						closeSuggest();
						if (opts.onSelectCategory) {
							opts.onSelectCategory(c.deptId, c.category);
						} else if (catUrl && catUrl !== '#') {
							window.location.href = catUrl;
						}
					});
					return '<a href="' + escapeHtml(catUrl) + '" class="ge-m3-suggest-item m3-sl" role="option" data-suggest-idx="' + idx + '">' +
						'<span class="ge-m3-suggest-icon is-category"><span class="material-symbols-outlined" aria-hidden="true">category</span></span>' +
						'<span class="ge-m3-suggest-body">' +
							'<span class="ge-m3-suggest-title">' + escapeHtml(c.category) + '</span>' +
							'<span class="ge-m3-suggest-sub">Kategori i ' + escapeHtml(c.deptName) + (c.count ? ' · ' + c.count + ' modeller' : '') + '</span>' +
						'</span>' +
						'<span class="ge-m3-suggest-badge is-category">Kategori</span>' +
					'</a>';
				}).join('');
				addSection('Produktkategorier', catHtml);
			}

			if (matchedProducts.length > 0) {
				var prodHtml = matchedProducts.map(function (p) {
					var idx = currentActions.length;
					var prodUrl = safeUrl(buildProductUrl(p));
					var storeCount = (p.stores && p.stores.length > 0) ? p.stores.length : ((p.otherShops || 0) + 1);
					currentActions.push(function () {
						trackSearchEvent('select_product', { query: rawQuery, id: p.id || 0, title: p.name || '' });
						closeSuggest();
						if (opts.onSelectProduct) {
							opts.onSelectProduct(p);
						} else if (prodUrl && prodUrl !== '#') {
							window.location.href = prodUrl;
						}
					});
					return '<a href="' + escapeHtml(prodUrl) + '" class="ge-m3-suggest-item ge-m3-suggest-item--product m3-sl" role="option" data-suggest-idx="' + idx + '">' +
						'<span class="ge-m3-suggest-thumb">' +
							(p.image ? '<img src="' + escapeHtml(p.image) + '" alt="" loading="lazy" onerror="this.style.display=\'none\';" />' : '<span class="material-symbols-outlined" aria-hidden="true">shopping_bag</span>') +
						'</span>' +
						'<span class="ge-m3-suggest-body">' +
							'<span class="ge-m3-suggest-title">' + escapeHtml(formatSuggestProductTitle(p)) + '</span>' +
							'<span class="ge-m3-suggest-sub">' + escapeHtml(p.category || '') + ' · ' + storeCount + (storeCount === 1 ? ' butikk' : ' butikker') + '</span>' +
						'</span>' +
						'<span class="ge-m3-suggest-price">' +
							'<strong>' + (formatPrice(p.currentPrice) || 'Sjekk pris') + '</strong>' +
							'<span>Se detaljer</span>' +
						'</span>' +
					'</a>';
				}).join('');
				addSection('Produkter', prodHtml);
			}

			if (catalogEnabled && totalMatchedProducts > 0) {
				var allSep = priserUrl.indexOf('?') !== -1 ? '&' : '?';
				var allUrl = priserUrl + allSep + 'q=' + encodeURIComponent(rawQuery);
				var allIdx = currentActions.length;
				currentActions.push(function () {
					trackSearchEvent('select_all_results', { query: rawQuery, total: totalMatchedProducts });
					closeSuggest();
					if (opts.onSearchSubmit) {
						opts.onSearchSubmit(rawQuery);
					} else {
						window.location.href = allUrl;
					}
				});
				html += '<a href="' + escapeHtml(allUrl) + '" class="ge-m3-suggest-item ge-m3-suggest-footer m3-sl" role="option" data-suggest-idx="' + allIdx + '">' +
					'<span class="ge-m3-suggest-body">' +
						'<span class="ge-m3-suggest-title">Vis alle ' + totalMatchedProducts + ' produkttreff for «' + escapeHtml(rawQuery) + '»</span>' +
					'</span>' +
					'<span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>' +
				'</a>';
			} else if (!catalogEnabled && !expandedProducts && totalMatchedProducts > productCap) {
				var expandIdx = currentActions.length;
				currentActions.push(function () {
					expandedProducts = true;
					renderSuggestions();
				});
				html += '<button type="button" class="ge-m3-suggest-item ge-m3-suggest-footer m3-sl" role="option" data-suggest-idx="' + expandIdx + '">' +
					'<span class="ge-m3-suggest-body">' +
						'<span class="ge-m3-suggest-title">Vis flere produkttreff (' + totalMatchedProducts + ' totalt)</span>' +
					'</span>' +
					'<span class="material-symbols-outlined" aria-hidden="true">expand_more</span>' +
				'</button>';
			}

			if (!html) {
				if (sharedSearchFeed.loading) {
					suggestEl.innerHTML = '<div class="ge-m3-suggest-empty" role="status">Søker i produktkatalogen…</div>';
					suggestEl.hidden = false;
					searchInput.setAttribute('aria-expanded', 'true');
					activeIdx = -1;
					return;
				}
				if (rawQuery.length >= 2) {
					var emptyActionsHtml = '';
					if (catalogEnabled) {
						var searchAllSep = priserUrl.indexOf('?') !== -1 ? '&' : '?';
						var searchAllUrl = priserUrl + searchAllSep + 'q=' + encodeURIComponent(rawQuery);
						var emptyIdx0 = currentActions.length;
						currentActions.push(function () {
							closeSuggest();
							if (opts.onSearchSubmit) {
								opts.onSearchSubmit(rawQuery);
							} else {
								window.location.href = searchAllUrl;
							}
						});
						emptyActionsHtml +=
							'<a href="' + escapeHtml(searchAllUrl) + '" class="ge-m3-suggest-item m3-sl" role="option" data-suggest-idx="' + emptyIdx0 + '">' +
								'<span class="ge-m3-suggest-icon"><span class="material-symbols-outlined" aria-hidden="true">search</span></span>' +
								'<span class="ge-m3-suggest-body"><span class="ge-m3-suggest-title">Prissammenligning</span><span class="ge-m3-suggest-sub">Søk i hele katalogen etter «' + escapeHtml(rawQuery) + '»</span></span>' +
							'</a>';
					}
					var chatTool = (searchIndex.tools || []).filter(function (t) {
						var u = String((t && t.url) || '').toLowerCase();
						return u.indexOf('fysio') !== -1 || u.indexOf('chat') !== -1;
					})[0];
					if (chatTool && chatTool.url) {
						var emptyIdx1 = currentActions.length;
						currentActions.push(function () {
							closeSuggest();
							window.location.href = chatTool.url;
						});
						emptyActionsHtml +=
							'<a href="' + escapeHtml(chatTool.url) + '" class="ge-m3-suggest-item m3-sl" role="option" data-suggest-idx="' + emptyIdx1 + '">' +
								'<span class="ge-m3-suggest-icon"><span class="material-symbols-outlined" aria-hidden="true">forum</span></span>' +
								'<span class="ge-m3-suggest-body"><span class="ge-m3-suggest-title">Digital fysio (AI-chat)</span><span class="ge-m3-suggest-sub">Spør om råd, plager og anbefalt utstyr</span></span>' +
							'</a>';
					}
					var emptyArtIdx = currentActions.length;
					currentActions.push(function () {
						trackSearchEvent('select_all_articles', { query: rawQuery, total: 0 });
						closeSuggest();
						window.location.href = siteSearchHref;
					});
					emptyActionsHtml +=
						'<a href="' + escapeHtml(siteSearchHref) + '" class="ge-m3-suggest-item m3-sl" role="option" data-suggest-idx="' + emptyArtIdx + '">' +
							'<span class="ge-m3-suggest-icon is-article"><span class="material-symbols-outlined" aria-hidden="true">article</span></span>' +
							'<span class="ge-m3-suggest-body"><span class="ge-m3-suggest-title">Søk i alle artikler</span><span class="ge-m3-suggest-sub">Søk i hele brødteksten etter «' + escapeHtml(rawQuery) + '»</span></span>' +
						'</a>';

					var hubUrl = searchIndex.hubUrl || '/utstyrsvelgere/';
					var emptyIdx2 = currentActions.length;
					currentActions.push(function () {
						closeSuggest();
						window.location.href = hubUrl;
					});
					emptyActionsHtml +=
						'<a href="' + escapeHtml(hubUrl) + '" class="ge-m3-suggest-item m3-sl" role="option" data-suggest-idx="' + emptyIdx2 + '">' +
							'<span class="ge-m3-suggest-icon"><span class="material-symbols-outlined" aria-hidden="true">explore</span></span>' +
							'<span class="ge-m3-suggest-body"><span class="ge-m3-suggest-title">Utstyrsvelgere</span><span class="ge-m3-suggest-sub">Få personlige anbefalinger steg for steg</span></span>' +
						'</a>';

					suggestEl.innerHTML =
						'<div class="ge-m3-suggest-empty">' +
							'<div class="ge-m3-suggest-empty-title">Ingen direkte treff for «' + escapeHtml(rawQuery) + '»</div>' +
							'<div class="ge-m3-suggest-empty-actions">' +
								emptyActionsHtml +
							'</div>' +
						'</div>';
					assignOptionAttrs();
					suggestEl.hidden = false;
					searchInput.setAttribute('aria-expanded', 'true');
					activeIdx = -1;
					searchInput.removeAttribute('aria-activedescendant');
					if (lastZeroQuery !== normQuery) {
						lastZeroQuery = normQuery;
						trackSearchEvent('zero_results', { query: rawQuery });
					}
					return;
				}
				closeSuggest();
				return;
			}

			lastZeroQuery = '';
			suggestEl.innerHTML = html;
			assignOptionAttrs();
			suggestEl.hidden = false;
			searchInput.setAttribute('aria-expanded', 'true');
			activeIdx = -1;
			searchInput.removeAttribute('aria-activedescendant');
		}

		function assignOptionAttrs() {
			var optsEls = suggestEl.querySelectorAll('[data-suggest-idx]');
			optsEls.forEach(function (el) {
				var idx = el.getAttribute('data-suggest-idx');
				el.id = suggestEl.id + '-opt-' + idx;
				el.setAttribute('aria-selected', 'false');
			});
		}

		// Prevent mousedown inside suggestions from blurring the input / causing premature teardown
		suggestEl.addEventListener('mousedown', function (e) {
			e.preventDefault();
		});

		// Delegate click handling for all suggestion items
		suggestEl.addEventListener('click', function (e) {
			var itemEl = e.target.closest('[data-suggest-idx]');
			if (!itemEl) return;

			var idx = parseInt(itemEl.getAttribute('data-suggest-idx'), 10);
			var href = itemEl.getAttribute('href');

			// If modified click (Ctrl/Cmd/middle click), allow native new tab handling
			if (e.metaKey || e.ctrlKey || e.shiftKey || e.which === 2 || e.button === 1) {
				return;
			}

			e.preventDefault();

			if (!isNaN(idx) && currentActions[idx]) {
				currentActions[idx]();
			} else if (href) {
				var cleanHref = safeUrl(href);
				closeSuggest();
				if (cleanHref && cleanHref !== '#') {
					window.location.href = cleanHref;
				}
			}
		});

		function updateActiveOption() {
			var items = suggestEl.querySelectorAll('[data-suggest-idx]');
			var activeId = '';
			items.forEach(function (el, i) {
				var isFocused = i === activeIdx;
				el.classList.toggle('is-focused', isFocused);
				el.setAttribute('aria-selected', isFocused ? 'true' : 'false');
				if (isFocused) {
					activeId = el.id || '';
					if (el.scrollIntoView) {
						el.scrollIntoView({ block: 'nearest' });
					}
				}
			});
			if (activeId) {
				searchInput.setAttribute('aria-activedescendant', activeId);
			} else {
				searchInput.removeAttribute('aria-activedescendant');
			}
		}

		searchInput.addEventListener('input', function () {
			updateTrailingIcons();
			if (opts.onInputChange) {
				opts.onInputChange(searchInput.value);
			}
			var hasValue = (searchInput.value || '').trim().length > 0;
			if (!hasValue) {
				lastZeroQuery = '';
			}
			scheduleSuggestions(!hasValue);
		});

		searchInput.addEventListener('focus', function () {
			if ((searchInput.value || '').trim().length >= 1) {
				scheduleSuggestions(true);
			}
		});

		searchInput.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') {
				if (!suggestEl.hidden && activeIdx >= 0 && currentActions[activeIdx]) {
					e.preventDefault();
					currentActions[activeIdx]();
				} else if (!isCatalogActive()) {
					e.preventDefault();
					if (!suggestEl.hidden && currentActions.length > 0) {
						currentActions[0]();
					} else if ((searchInput.value || '').trim().length >= 1) {
						scheduleSuggestions(true);
					}
				} else if (opts.onSearchSubmit) {
					e.preventDefault();
					trackSearchEvent('submit', { query: searchInput.value || '' });
					opts.onSearchSubmit(searchInput.value);
				}
				return;
			}
			if (suggestEl.hidden || currentActions.length === 0) return;
			if (e.key === 'ArrowDown') {
				e.preventDefault();
				activeIdx = (activeIdx + 1) % currentActions.length;
				updateActiveOption();
			} else if (e.key === 'ArrowUp') {
				e.preventDefault();
				activeIdx = activeIdx <= 0 ? currentActions.length - 1 : activeIdx - 1;
				updateActiveOption();
			} else if (e.key === 'Escape') {
				closeSuggest();
			}
		});

		document.addEventListener('click', function (e) {
			if (!searchBox.contains(e.target)) {
				closeSuggest();
			}
		});

		return {
			close: closeSuggest,
			refresh: renderSuggestions
		};
	}

	// Deterministisk mapping til avdeling for alle produkter
	function inferDepartment(product) {
		if (product && product.department) {
			return String(product.department).toLowerCase();
		}
		var text = (((product && product.category) || '') + ' ' + ((product && product.name) || '')).toLowerCase();
		if (/tredem[øo]lle|romaskin|sykkel|spinningsykkel|ellipse|\bski(?:erg|maskin|trainer)?\b/i.test(text)) {
			return 'kondisjon';
		}
		if (/\bmanual(?:er|sett)?\b|dumbbell|vektstang|barbell|kettlebell|rack|stativ|vektplate|benk|multigym|kabelstasjon|smith/i.test(text)) {
			return 'styrke';
		}
		if (/knest[øo]tte|ankelst[øo]tte|ryggbelte|st[øo]tte|skinne|ortose|bandasje|tommel|h[åa]ndledd|albue|stokk|krykke|balanse|pedaltrener|strikk|powerband|rehab/i.test(text)) {
			return 'rehabilitering';
		}
		if (/massasje|theragun|foam|\btens\b|restitusjon|kulde|varme|ispose/i.test(text)) {
			return 'restitusjon';
		}
		return 'kondisjon';
	}

	// Normaliserer p.specs til et objekt uten å fabrikkere estimerte verdier fra pris.
	function ensureProductSpecs(p) {
		if (!p) return {};
		if (!p.specs || typeof p.specs !== 'object' || Array.isArray(p.specs)) {
			p.specs = {};
		}
		return p.specs;
	}

	// Anti-Fit Rule Engine (Deterministic expert advice)
	function getAntiFitNotes(p) {
		var notes = [];
		var cat = (p.category || '').toLowerCase();
		var specs = p.specs || {};

		// 1. Tredemøller
		if (cat.indexOf('tredemølle') !== -1 || cat.indexOf('tredemolle') !== -1) {
			if (specs['Løpeflate']) {
				var m = specs['Løpeflate'].match(/(\d+)\s*[xX*]\s*(\d+)/);
				if (m) {
					var w = parseInt(m[1], 10);
					var l = parseInt(m[2], 10);
					if (l < 140 || w < 48) {
						notes.push('Vurder lengre løpeflate (>140 cm) hvis du er over 185 cm og skal løpe i høyt tempo.');
					}
				}
			}
			if (specs['Toppfart']) {
				var speed = parseFloat(specs['Toppfart']);
				if (speed > 0 && speed < 18) {
					notes.push('Maksfart under 18 km/t egner seg best for gange og rolig jogg, ikke raske intervaller.');
				}
			}
			if (specs['Vekt']) {
				var weight = parseFloat(specs['Vekt']);
				if (weight >= 90) {
					notes.push('Veier over 90 kg – krever ofte 2 personer ved innbæring og montering.');
				}
			} else if (p.name && p.name.indexOf('F85') !== -1) {
				notes.push('Veier over 100 kg – krever bærehjelp ved mottak og montering.');
			}
		}

		// 2. Romaskiner
		if (cat.indexOf('romaskin') !== -1) {
			if (specs['Motstand'] && specs['Motstand'].toLowerCase().indexOf('luft') !== -1) {
				notes.push('Luftmotstand gir mest dynamisk rotak, men lager mer susing enn magnetbrems.');
			}
			if (specs['Brukervekt']) {
				var maxW = parseFloat(specs['Brukervekt']);
				if (maxW > 0 && maxW < 130) {
					notes.push('Maks brukervekt kan være i snaueste laget for tyngre utøvere.');
				}
			}
		}

		// 3. Vektutstyr / Stativer
		if (cat.indexOf('kettlebell') !== -1 || cat.indexOf('vektstang') !== -1 || cat.indexOf('manual') !== -1 || cat.indexOf('rack') !== -1) {
			if (specs['Type'] && specs['Type'].toLowerCase().indexOf('konkurranse') !== -1) {
				notes.push('Konkurranseformat har faste dimensjoner uansett vekt – ideelt for teknikk, men tar mer plass.');
			} else if (specs['Maksbelastning']) {
				var load = parseFloat(specs['Maksbelastning']);
				if (load >= 300) {
					notes.push('Kraftig stålkonstruksjon – sjekk underlag og gulvbeskyttelse ved tyngre løft.');
				}
			}
		}

		// 4. Skadestøtter: Knestøtter
		if (cat.indexOf('knestøtte') !== -1 || cat.indexOf('knestotte') !== -1) {
			if (specs['Neopren'] === 'Ja') {
				notes.push('Inneholder neopren – vurder pustende strikk ved overfølsomhet eller eksem.');
			}
			if (specs['Støttenivå'] && specs['Støttenivå'].indexOf('Patella') !== -1) {
				notes.push('Spesialutviklet for patellofemorale smerter og hopperkne, ikke egnet for leddbåndskader.');
			}
		}

		// 5. Skadestøtter: Ankelstøtter
		if (cat.indexOf('ankelstøtte') !== -1 || cat.indexOf('ankelstotte') !== -1) {
			notes.push('Snøring og sidestropper bygger litt i bredden – sjekk at skoen har god plass.');
		}

		// 6. Skadestøtter: Ryggbelter
		if (cat.indexOf('ryggbelte') !== -1) {
			if (specs['Neopren'] === 'Ja') {
				notes.push('Inneholder neopren for varmeeffekt – anbefales for kortere økter, ikke kontinuerlig hverdagsbruk.');
			}
			notes.push('Bør kombineres med aktive kjerneøvelser fremfor passiv heldagsbruk.');
		}

		// 7. Massasjepistoler
		if (cat.indexOf('massasje') !== -1) {
			if (specs['Slaglengde']) {
				var stroke = parseFloat(specs['Slaglengde']);
				if (stroke >= 16) {
					notes.push('16 mm slaglengde gir svært dyp behandling – unngå direkte over beinfremspring.');
				} else if (stroke > 0 && stroke < 12) {
					notes.push('Mindre slaglengde gir lett vibrasjonsmassasje, men når ikke like dypt som 16 mm.');
				}
			}
		}

		// 8. Foam Rollers
		if (cat.indexOf('foam') !== -1) {
			notes.push('Fast multi-densitet EVA gir intens trykkbelastning – kan oppleves hard for nybegynnere.');
		}

		// 9. TENS
		if (cat.indexOf('tens') !== -1) {
			notes.push('Må ikke brukes ved pacemaker, metallimplantater i behandlingsområdet eller graviditet.');
		}

		return notes;
	}

	// Quick Filter Definitions per Department (Tier 1 Exposed Filters)

	function formatPrice(price) {
		if (price === null || price === undefined || isNaN(price) || !price) {
			return '';
		}
		return Number(price).toLocaleString('no-NO') + ',-';
	}

	function escapeHtml(str) {
		if (!str) return '';
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function safeUrl(rawUrl) {
		var u = String(rawUrl || '').trim();
		if (!u || u === '#') return '#';
		if (u.charAt(0) === '/' && u.charAt(1) !== '/') return u;
		if (/^https?:\/\//i.test(u)) return u;
		return '#';
	}

	// Merchant domain resolution & avatars (Parity with Prototype & Gear Picker)
	var KNOWN_MERCHANT_DOMAINS = {
		'treningspartner':  'treningspartner.no',
		'gymgrossisten':    'gymgrossisten.no',
		'sportgymbutikken': 'sportgymbutikken.no',
		'maxa':             'maxa.no',
		'bandasjeshop':     'bandasjeshop.no',
		'loepeshop':        'loepeshop.no',
		'fjellsport':       'fjellsport.no',
		'sportmann':        'sportmann.no',
		'sportsmaster':     'sportsmaster.no',
		'abilica':          'abilica.no',
		'fysiopartner':     'fysiopartner.no',
		'mylna':           'mylnasport.no',
		'e-wheels':        'e-wheels.no',
		'xxl':             'xxl.no',
		'antonsport':      'antonsport.no',
		'tights':          'tights.no',
		'milrab':          'milrab.no',
		'proteinfabrikken':'proteinfabrikken.no',
		'farmasiet':       'farmasiet.no',
		'x-life':          'x-life.no',
		'xlife':           'x-life.no'
	};

	function cleanShopName(raw) {
		var s = String(raw || '').trim();
		var m = s.match(/\(([^)]+)\)$/);
		return m ? m[1].trim() : s;
	}

	function getShopInitials(n) {
		var clean = cleanShopName(n).replace(/[()[\]{}_-]/g, ' ').trim();
		var parts = clean.split(/\s+/).filter(Boolean);
		if (!parts.length) { return 'GE'; }
		return (parts.length > 1 ? parts[0][0] + parts[1][0] : parts[0].slice(0, 2)).toUpperCase();
	}

	function getMerchantFavicon(shopName) {
		var cleaned = cleanShopName(shopName);
		var lower = cleaned.toLowerCase().replace(/[^a-z0-9]/g, '');
		var domain = null;

		for (var key in KNOWN_MERCHANT_DOMAINS) {
			if (lower.indexOf(key) !== -1 || key.indexOf(lower) !== -1) {
				domain = KNOWN_MERCHANT_DOMAINS[key];
				break;
			}
		}

		if (!domain && shopName && shopName.indexOf('.') !== -1) {
			domain = shopName.toLowerCase().trim();
		}

		if (!domain && lower.length > 0) {
			domain = lower + '.no';
		}

		return domain ? 'https://www.google.com/s2/favicons?domain=' + encodeURIComponent(domain) + '&sz=128' : null;
	}

	function renderShopAvatarHtml(shopName) {
		var inits = getShopInitials(shopName);
		var logoUrl = getMerchantFavicon(shopName);

		if (logoUrl) {
			return '<span class="ge-m3-shop-pill-avatar">' +
				'<img src="' + escapeHtml(logoUrl) + '" alt="' + escapeHtml(shopName) + '" loading="lazy" referrerpolicy="no-referrer" onerror="this.style.display=\'none\';if(this.nextElementSibling){this.nextElementSibling.style.display=\'inline-flex\';}" />' +
				'<span class="ge-m3-shop-pill-inits" style="display:none;">' + escapeHtml(inits) + '</span>' +
			'</span>';
		}
		return '<span class="ge-m3-shop-pill-avatar"><span class="ge-m3-shop-pill-inits">' + escapeHtml(inits) + '</span></span>';
	}

	function renderMerchantLogoHtml(shopName) {
		var logoUrl = getMerchantFavicon(shopName);
		var logo = logoUrl
			? '<img src="' + escapeHtml(logoUrl) + '" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'inline-flex\';" />'
			: '';
		return '<span class="ge-m3-merchant-logo" aria-hidden="true">' +
			logo +
			'<span class="ge-m3-merchant-logo-fallback material-symbols-outlined">storefront</span>' +
		'</span>';
	}

	// Filter chips for brands and shops (selected state retains shop logos)

	function stockHtml(inStock, cls) {
		return '<span class="' + cls + ' ' + (inStock ? 'is-in-stock' : 'is-out-of-stock') + '" title="' + (inStock ? 'På lager' : 'Utsolgt') + '">' +
			'<span class="ge-m3-stock-dot"></span><span class="ge-m3-stock-label">' + (inStock ? 'På lager' : 'Utsolgt') + '</span>' +
		'</span>';
	}

	// Drawer inside list cards & overlay inside grid cards

	function normalizeFeedProducts(products) {
		if (!Array.isArray(products)) return [];
		products.forEach(function (p) {
			if (!p.department) {
				p.department = inferDepartment(p);
			}
			if (p.currentPrice === undefined && p.price !== undefined) {
				p.currentPrice = Number(p.price);
			}
			if (p.originalPrice === undefined || p.originalPrice === null) {
				if (p.old !== undefined && p.old !== null) p.originalPrice = Number(p.old);
				else if (p.oldPrice !== undefined && p.oldPrice !== null) p.originalPrice = Number(p.oldPrice);
			}
			if (!p.discount && p.originalPrice && p.currentPrice && p.originalPrice > p.currentPrice) {
				p.discount = Math.round(((p.originalPrice - p.currentPrice) / p.originalPrice) * 100);
			}
			ensureProductSpecs(p);
			if (!Array.isArray(p.stores) || p.stores.length === 0) {
				p.stores = [
					{
						shop: p.shop || 'Nettbutikk',
						price: p.currentPrice || 0,
						inStock: p.inStock !== false,
						isBest: true,
						url: p.url || '#'
					}
				];
			}
		});
		return products;
	}

	function findFysioScoreRecord(p) {
		if (!p || !window.FysioProductScores) return null;
		var api = window.FysioProductScores;
		var recs = Array.isArray(api.records) ? api.records : [];
		var candidateIds = [];
		var i, r, cid;

		if (p.id && Number(p.id) > 0) {
			candidateIds.push(Number(p.id));
		}
		if (Array.isArray(p.altIds)) {
			for (i = 0; i < p.altIds.length; i++) {
				cid = Number(p.altIds[i]);
				if (cid > 0 && candidateIds.indexOf(cid) === -1) {
					candidateIds.push(cid);
				}
			}
		}

		if (candidateIds.length > 0) {
			for (i = 0; i < recs.length; i++) {
				r = recs[i];
				if (r && Number(r.gearPostId) > 0 && candidateIds.indexOf(Number(r.gearPostId)) !== -1) {
					return r;
				}
			}
		}

		if (p.ean && String(p.ean).trim() !== '') {
			var normEan = function (val) {
				var t = String(val || '').trim();
				if (!t) return '';
				return t.replace(/^0+/, '') || t;
			};
			var targetEan = normEan(p.ean);
			for (i = 0; i < recs.length; i++) {
				r = recs[i];
				if (r && r.ean && normEan(r.ean) === targetEan) {
					return r;
				}
			}
		}

		if (typeof api.get === 'function') {
			if (candidateIds.length > 0) {
				for (i = 0; i < candidateIds.length; i++) {
					var byApi = api.get(candidateIds[i], p.name);
					if (byApi) return byApi;
				}
				return null;
			}
			return api.get(p.id, p.name);
		}
		return null;
	}

	function extractScoreArticles(scoreRec) {
		if (!scoreRec) return [];
		var list = [];
		var seen = {};
		if (Array.isArray(scoreRec.articles) && scoreRec.articles.length > 0) {
			scoreRec.articles.forEach(function (art) {
				if (!art || !art.url || seen[art.url]) return;
				seen[art.url] = true;
				list.push({
					title: art.title || 'Les omtalen på Fysionett',
					url: art.url,
					hasScore: !!art.hasScore,
					badge: art.badge || ''
				});
			});
			return list;
		}
		if (scoreRec.reviewUrl) {
			list.push({
				title: scoreRec.reviewTitle || 'Les omtalen på Fysionett',
				url: scoreRec.reviewUrl,
				hasScore: !!scoreRec.hasScore,
				badge: scoreRec.badge || ''
			});
		}
		return list;
	}

	function matchGearPickerForProduct(p, hubUrl) {
		if (!p) return null;
		var text = ((p.category || '') + ' ' + (p.name || '')).toLowerCase();
		var rules = [
			{ slug: 'treadmill', label: 'Utstyrsvelger for tredemølle', re: /tredem[øo]lle|treadmill|g[åa]m[øo]lle/i },
			{ slug: 'romaskin', label: 'Utstyrsvelger for romaskin', re: /romaskin|rowerg|rowing/i },
			{ slug: 'ergometersykkel', label: 'Utstyrsvelger for ergometersykkel', re: /ergometersykkel|treningssykkel|spinningsykkel|trimsykkel/i },
			{ slug: 'ellipsetrener', label: 'Utstyrsvelger for ellipsetrener', re: /ellipse|crosstrainer/i },
			{ slug: 'pedaltrener', label: 'Utstyrsvelger for pedaltrener', re: /pedaltrener/i },
			{ slug: 'knestotte', label: 'Utstyrsvelger for knestøtte', re: /knest[øo]tte|kneortose|knebind|genutrain|patella/i },
			{ slug: 'ankelstotte', label: 'Utstyrsvelger for ankelstøtte', re: /ankelst[øo]tte|ankelbandasje|ankelskinne|ankelortose|ankle\s*brace/i },
			{ slug: 'balanse', label: 'Utstyrsvelger for balanseutstyr', re: /balansepute|balansebrett|bosu|balanse/i },
			{ slug: 'manualer', label: 'Utstyrsvelger for manualer', re: /\bmanual(?:er|sett)?\b|h[åa]ndvekt|dumbbell/i },
			{ slug: 'multigym', label: 'Utstyrsvelger for multigym', re: /multigym|kabelmaskin|trekkapparat/i },
			{ slug: 'kneboystativ', label: 'Utstyrsvelger for knebøystativ', re: /kneb[øo]ystativ|squat\s*rack|power\s*rack|half\s*rack/i },
			{ slug: 'treningsbenk', label: 'Utstyrsvelger for treningsbenk', re: /treningsbenk|vektbenk|skr[åa]benk|benkpress/i },
			{ slug: 'rehab-guide', label: 'Utstyrsvelger for rehab og støtte', re: /tommelskinne|h[åa]ndledd|ryggbelte|ortose|treningsstrikk|powerband|massasjeball|foam\s*roller|\btens\b/i }
		];
		var base = hubUrl || '/utstyrsvelgere/';
		var sep = base.indexOf('?') !== -1 ? '&' : '?';
		for (var i = 0; i < rules.length; i++) {
			if (rules[i].re.test(text)) {
				return {
					slug: rules[i].slug,
					label: rules[i].label,
					url: base + sep + 'type=' + encodeURIComponent(rules[i].slug)
				};
			}
		}
		return null;
	}

	function resolveCleanModalBrand(p, shopName) {
		var b = String((p && p.brand) || '').trim();
		if (!b) return '';
		var lower = b.toLowerCase();
		if (lower === 'merke' || lower === 'ukjent' || lower === 'utstyr' || lower === 'kvalitetsutstyr' || lower === 'nettbutikk') {
			return '';
		}
		var cleanShop = cleanShopName(shopName || (p && p.shop) || '').toLowerCase();
		if (cleanShop && lower === cleanShop) {
			return '';
		}
		return b;
	}

	function ensureProductModalElements() {
		var modal = document.getElementById('ge-product-modal');
		var content = document.getElementById('ge-product-modal-content');
		if (modal && content) {
			return { modal: modal, content: content, isStandaloneHost: !!modal.closest('.ge-standalone-modal-host') };
		}

		var host = document.createElement('div');
		host.className = 'ge-price-comp-wrapper ge-standalone-modal-host';
		host.innerHTML =
			'<div id="ge-product-modal" class="ge-m3-modal-scrim ge-product-modal-scrim" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="ge-product-modal-title">' +
				'<div class="ge-m3-modal-card ge-product-modal-card">' +
					'<div id="ge-product-modal-content"></div>' +
				'</div>' +
			'</div>';
		document.body.appendChild(host);
		return {
			modal: document.getElementById('ge-product-modal'),
			content: document.getElementById('ge-product-modal-content'),
			isStandaloneHost: true
		};
	}

	function resolveModalStoreMetrics(normalizedStores, lowestPrice) {
		var list = Array.isArray(normalizedStores) ? normalizedStores : [];
		var baseLowest = Number(lowestPrice || 0);
		var minPositive = Infinity;
		var minInStock = Infinity;
		var maxPrice = 0;
		var positiveCount = 0;
		var hasInStockPositive = false;
		var i, st, pVal;

		for (i = 0; i < list.length; i++) {
			st = list[i];
			if (!st) continue;
			pVal = Number(st.price || 0);
			if (pVal > 0) {
				positiveCount++;
				if (pVal < minPositive) {
					minPositive = pVal;
				}
				if (pVal > maxPrice) {
					maxPrice = pVal;
				}
				if (st.inStock !== false) {
					hasInStockPositive = true;
					if (pVal < minInStock) {
						minInStock = pVal;
					}
				}
			}
		}

		var targetBestPrice = hasInStockPositive
			? minInStock
			: (minPositive < Infinity ? minPositive : baseLowest);
		var hasPriceSpread = targetBestPrice > 0 && maxPrice > targetBestPrice;
		var samePrice = list.length > 1 && positiveCount === list.length && minPositive < Infinity && maxPrice === minPositive;

		var markedStores = list.map(function (st) {
			var p = Number(st.price || 0);
			var eligible = hasInStockPositive ? (st.inStock !== false) : true;
			var isBest = hasPriceSpread && eligible && p > 0 && p === targetBestPrice;
			return Object.assign({}, st, { isBest: isBest });
		});

		return {
			lowestPrice: targetBestPrice > 0 ? targetBestPrice : baseLowest,
			maxPrice: maxPrice > 0 ? maxPrice : baseLowest,
			samePrice: samePrice,
			hasPriceSpread: hasPriceSpread,
			stores: markedStores
		};
	}

	function renderProductDetailModalView(productId, ctx) {
		ctx = ctx || {};
		var modal = ctx.modal || document.getElementById('ge-product-modal');
		var modalContent = ctx.modalContent || document.getElementById('ge-product-modal-content');
		var products = ctx.products || [];
		if (!modal || !modalContent) return false;

		var p = products.filter(function (item) {
			if (Number(item.id) === Number(productId)) return true;
			if (Array.isArray(item.altIds) && item.altIds.indexOf(Number(productId)) !== -1) return true;
			return false;
		})[0];
		if (!p) return false;

		var stores = (p.stores && p.stores.length > 0) ? p.stores : [
			{ shop: cleanShopName(p.shop) || 'Nettbutikk', price: p.currentPrice, originalPrice: p.originalPrice || null, inStock: p.inStock !== false, isBest: true, url: p.url || '#' }
		];
		var normalizedStores = stores.map(function (st) {
			var stPrice = Number(st.price || p.currentPrice || 0);
			var stOrig = Number(st.originalPrice || 0);
			return {
				shop: cleanShopName(st.shop) || 'Nettbutikk',
				price: stPrice,
				originalPrice: (stOrig > stPrice && stPrice > 0) ? stOrig : null,
				inStock: st.inStock !== false,
				isBest: !!st.isBest,
				url: st.url || p.url || '#'
			};
		});
		var bestStore = normalizedStores[0];
		var lowestPrice = Number(p.currentPrice || bestStore.price || 0);
		var storeMetrics = resolveModalStoreMetrics(normalizedStores, lowestPrice);
		var maxPrice = storeMetrics.maxPrice;
		normalizedStores = storeMetrics.stores;
		var hasDisc = p.discount && p.discount > 0;
		var save = (p.originalPrice && p.originalPrice > lowestPrice) ? (p.originalPrice - lowestPrice) : 0;
		var safeImg = p.image && p.image.length > 5 ? p.image : '';
		var hasCompare = !!ctx.hasCompare;
		var isChecked = hasCompare && Array.isArray(ctx.selectedForCompare) && ctx.selectedForCompare.indexOf(p.id) !== -1;

		var scoreRec = findFysioScoreRecord(p);
		var articles = extractScoreArticles(scoreRec);
		var hubUrl = (ctx.searchIndex && ctx.searchIndex.hubUrl) ? ctx.searchIndex.hubUrl : '/utstyrsvelgere/';
		var pickerMatch = matchGearPickerForProduct(p, hubUrl);

		var cleanBrand = resolveCleanModalBrand(p, bestStore.shop);
		var cleanCat = (p.category && String(p.category).trim() !== '' && String(p.category).toLowerCase() !== 'annet')
			? String(p.category).trim()
			: '';

		// Build authentic technical specification rows (prefer curated specs from fysio-product-score).
		var specEntries = [];
		if (scoreRec && Array.isArray(scoreRec.specs) && scoreRec.specs.length > 0) {
			scoreRec.specs.forEach(function (s) {
				if (s && s.label && s.value) {
					specEntries.push({ key: String(s.label), val: String(s.value) });
				}
			});
		} else if (p.specs && typeof p.specs === 'object') {
			var hasResistanceSpec = !!p.specs.Motstand;
			Object.keys(p.specs).forEach(function (k) {
				var v = String(p.specs[k] || '').trim();
				if (!v) return;
				if (k === 'Kvalitet' && v === 'Testet og godkjent') return;
				if (k === 'Garanti' && v === 'Norsk forbrukergaranti') return;
				if (v === 'Nei' && k !== 'Sammenleggbar' && k !== 'Plassbesparende') return;
				if (hasResistanceSpec && (k === 'Luftmotstand' || k === 'Vannmotstand' || k === 'Magnetisk motstand')) return;
				specEntries.push({ key: k, val: v });
			});
			var onlyMeta = specEntries.length > 0 && specEntries.every(function (e) {
				return e.key === 'Kategori' || e.key === 'Merke';
			});
			if (onlyMeta) specEntries = [];
		}

		// Mark as enhanced so the legacy inline MutationObserver in fysio-product-score never overwrites this modal.
		modalContent.setAttribute('data-product-id', String(p.id));
		modalContent.setAttribute('data-product-ean', String(p.ean || ''));
		modalContent.setAttribute('data-fps-enhanced', '1');

		var metaParts = [];
		if (cleanCat) {
			metaParts.push('<span class="ge-m3-spec-pill sec">' + escapeHtml(cleanCat) + '</span>');
		}
		if (cleanBrand) {
			metaParts.push('<span class="ge-m3-brand">' + escapeHtml(cleanBrand) + '</span>');
		}
		var metaHtml = metaParts.length > 0
			? '<div class="ge-prod-modal-meta">' + metaParts.join('') + '</div>'
			: '';

		var priceMetaHtml = lowestPrice > 0
			? '<div class="ge-m3-price-row">' +
				'<span class="ge-m3-price-current">' + formatPrice(lowestPrice) + '</span>' +
				(p.originalPrice && p.originalPrice > lowestPrice ? '<span class="ge-m3-price-original">' + formatPrice(p.originalPrice) + '</span>' : '') +
				(save > 0 ? '<span class="ge-m3-savings-chip ge-savings-chip">Spar ' + formatPrice(save) + '</span>' : '') +
			'</div>'
			: '<div class="ge-m3-price-row"><span class="ge-m3-price-current ge-m3-price-check">Sjekk pris</span></div>';

		var offerPanelHtml = '';
		if (normalizedStores.length <= 1) {
			offerPanelHtml =
				'<div class="ge-prod-modal-single-offer">' +
					'<div class="ge-prod-modal-offer-top">' +
						'<div class="ge-prod-modal-offer-shop">' +
							renderMerchantLogoHtml(bestStore.shop) +
							'<span>Selges hos <strong>' + escapeHtml(bestStore.shop) + '</strong></span>' +
						'</div>' +
						stockHtml(bestStore.inStock, 'ge-m3-stock-badge') +
					'</div>' +
					priceMetaHtml +
					'<a href="' + escapeHtml(safeUrl(bestStore.url)) + '" target="_blank" rel="noopener sponsored" class="ge-prod-modal-primary-cta ge-m3-btn ge-m3-btn--filled m3-sl">' +
						'<span>Gå til ' + escapeHtml(bestStore.shop) + '</span>' +
						ic('ext') +
					'</a>' +
				'</div>';
		} else {
			var storesRowsHtml = normalizedStores.map(function (st) {
				var isBest = !!st.isBest;
				var rowClass = 'ge-m3-ldrow ge-m3-ldrow-link' + (isBest ? ' is-best-deal' : '');
				var hasStOrig = !!(st.originalPrice && st.originalPrice > st.price);
				var hasStPrice = st.price > 0;
				var stAria = hasStPrice
					? 'Kjøp hos ' + escapeHtml(st.shop) + ' for ' + formatPrice(st.price) + (hasStOrig ? ', før ' + formatPrice(st.originalPrice) : '') + (st.inStock ? ', på lager' : ', utsolgt')
					: 'Sjekk pris hos ' + escapeHtml(st.shop) + (st.inStock ? ', på lager' : ', utsolgt');
				return '<a href="' + escapeHtml(safeUrl(st.url)) + '" target="_blank" rel="noopener sponsored" aria-label="' + stAria + '" class="' + rowClass + '">' +
					(isBest ? '<span class="ge-m3-store-tag">Best pris</span>' : '') +
					'<span class="ge-m3-ldrow-name">' +
						renderMerchantLogoHtml(st.shop) +
						escapeHtml(st.shop) +
						'<span class="ge-m3-ldrow-dot ' + (st.inStock ? 'is-in-stock' : 'is-out-of-stock') + '" title="' + (st.inStock ? 'På lager' : 'Utsolgt') + '"></span>' +
						'<span class="ge-m3-sr-only">' + (st.inStock ? 'På lager' : 'Utsolgt') + '</span>' +
					'</span>' +
					'<span class="ge-m3-ldrow-right">' +
						'<span class="ge-m3-ldrow-price-wrap">' +
							(hasStPrice && hasStOrig ? '<span class="ge-m3-ldrow-original">' + formatPrice(st.originalPrice) + '</span>' : '') +
							(hasStPrice
								? '<span class="ge-m3-ldrow-price">' + formatPrice(st.price) + '</span>'
								: '<span class="ge-m3-ldrow-price is-check-price">Sjekk pris</span>') +
						'</span>' +
						'<span class="ge-m3-store-btn ge-m3-btn ge-m3-btn--filled m3-sl" aria-hidden="true">Til butikk ' + ic('ext') + '</span>' +
					'</span>' +
				'</a>';
			}).join('');

			offerPanelHtml =
				'<div class="ge-prod-modal-multi-offers">' +
					'<div class="ge-prod-modal-stores-head">' +
						'<div>' +
							'<div class="ge-prod-modal-multi-price">' +
								(lowestPrice > 0
									? '<span class="ge-prod-modal-multi-from">' + (storeMetrics.samePrice ? formatPrice(lowestPrice) : ('Fra ' + formatPrice(lowestPrice))) + '</span>'
									: '<span class="ge-prod-modal-multi-from ge-m3-price-check">Sjekk pris</span>') +
								(save > 0 ? '<span class="ge-m3-savings-chip ge-savings-chip">Spar ' + formatPrice(save) + '</span>' : '') +
							'</div>' +
							'<p class="ge-prod-modal-stores-sub">Tilgjengelig hos ' + normalizedStores.length + ' butikker' +
								(storeMetrics.samePrice ? ' – samme pris' : (maxPrice > lowestPrice ? ' (' + formatPrice(lowestPrice) + ' – ' + formatPrice(maxPrice) + ')' : '')) +
							'</p>' +
						'</div>' +
					'</div>' +
					'<div class="ge-m3-ldrawer-rows ge-prod-modal-store-rows">' +
						storesRowsHtml +
					'</div>' +
				'</div>';
		}

		var articleLinksHtml = articles.length > 0
			? articles.map(function (art) {
				return '<a href="' + escapeHtml(safeUrl(art.url)) + '" class="ge-prod-modal-article-link">' +
					'<span class="ge-prod-modal-article-main">' +
						'<span class="ge-prod-modal-article-tag">' + (art.hasScore ? 'Test' : 'Omtale') + '</span>' +
						(art.badge ? '<span class="ge-prod-modal-article-badge">' + escapeHtml(art.badge) + '</span>' : '') +
						'<span class="ge-prod-modal-article-title">' + escapeHtml(art.title) + '</span>' +
					'</span>' +
					'<span class="ge-prod-modal-article-cta">Les omtalen →</span>' +
				'</a>';
			}).join('')
			: '';

		// Editorial score card (only if evaluated with hasScore in fysio-product-score)
		var scoreHtml = '';
		if (scoreRec && scoreRec.hasScore) {
			var criteriaRowsHtml = (Array.isArray(scoreRec.criteria) ? scoreRec.criteria : []).map(function (c) {
				var pct = Math.max(0, Math.min(100, Number(c.widthPercent || 0)));
				return '<div class="ge-prod-modal-criterion">' +
					'<dt class="ge-prod-modal-criterion-term">' +
						'<span>' + escapeHtml(c.label) + '</span>' +
						'<span class="ge-prod-modal-criterion-weight">(' + Number(c.weightPercent || 0) + ' %)</span>' +
					'</dt>' +
					'<dd class="ge-prod-modal-criterion-score">' + escapeHtml(c.scoreFormatted) + ' <span>/ 10</span></dd>' +
					'<dd class="ge-prod-modal-criterion-meter">' +
						'<div class="ge-prod-modal-meter" role="meter" aria-valuemin="1" aria-valuemax="10" aria-valuenow="' + escapeHtml(String(c.scoreMachine || c.scoreFormatted || '')) + '">' +
							'<span class="ge-prod-modal-meter-fill" style="width:' + pct + '%;"></span>' +
						'</div>' +
					'</dd>' +
				'</div>';
			}).join('');

			var prosList = Array.isArray(scoreRec.pros) ? scoreRec.pros.filter(Boolean) : [];
			var consList = Array.isArray(scoreRec.cons) ? scoreRec.cons.filter(Boolean) : [];
			var prosConsHtml = '';
			if (prosList.length > 0 || consList.length > 0) {
				prosConsHtml = '<div class="ge-prod-modal-proscons">' +
					(prosList.length > 0
						? '<div class="ge-prod-modal-pc-col is-pros"><h4>Styrker</h4><ul>' +
							prosList.map(function (item) { return '<li>' + escapeHtml(item) + '</li>'; }).join('') +
						'</ul></div>'
						: '') +
					(consList.length > 0
						? '<div class="ge-prod-modal-pc-col is-cons"><h4>Vær obs på</h4><ul>' +
							consList.map(function (item) { return '<li>' + escapeHtml(item) + '</li>'; }).join('') +
						'</ul></div>'
						: '') +
				'</div>';
			}

			var embeddedArticlesHtml = articleLinksHtml
				? '<div class="ge-prod-modal-score-articles">' + articleLinksHtml + '</div>'
				: '';

			scoreHtml =
				'<section class="ge-prod-modal-card ge-prod-modal-score-card" aria-label="Faglig vurdering">' +
					'<div class="ge-prod-modal-score-head">' +
						'<h3 class="ge-prod-modal-section-title">' +
							'<span class="material-symbols-outlined" aria-hidden="true">verified</span>' +
							'<span>Faglig vurdering</span>' +
						'</h3>' +
						(scoreRec.badge ? '<span class="ge-prod-modal-score-award">' + escapeHtml(scoreRec.badge) + '</span>' : '') +
					'</div>' +
					'<div class="ge-prod-modal-score-layout">' +
						'<div class="ge-prod-modal-score-badge">' +
							'<div class="ge-prod-modal-score-num">' + escapeHtml(scoreRec.totalFormatted) + '</div>' +
							'<div class="ge-prod-modal-score-label">' + escapeHtml(scoreRec.totalLabel || 'TOTALSCORE') + '</div>' +
						'</div>' +
						(criteriaRowsHtml
							? '<dl class="ge-prod-modal-criteria-list">' + criteriaRowsHtml + '</dl>'
							: '') +
					'</div>' +
					(scoreRec.verdict ? '<p class="ge-prod-modal-verdict">' + escapeHtml(scoreRec.verdict) + '</p>' : '') +
					prosConsHtml +
					embeddedArticlesHtml +
				'</section>';
		}

		// Standalone articles card only when product is featured in articles without a score card
		var articlesHtml = '';
		if (articleLinksHtml && !(scoreRec && scoreRec.hasScore)) {
			articlesHtml =
				'<section class="ge-prod-modal-card ge-prod-modal-articles-card" aria-label="Omtalt på Fysionett">' +
					'<h3 class="ge-prod-modal-section-title">' +
						'<span class="material-symbols-outlined" aria-hidden="true">article</span>' +
						'<span>' + (articles.length > 1 ? 'Omtalt i artikler på Fysionett' : 'Omtalt på Fysionett') + '</span>' +
					'</h3>' +
					'<div class="ge-prod-modal-article-list">' +
						articleLinksHtml +
					'</div>' +
				'</section>';
		}

		// Technical specifications card (only if genuine specs exist)
		var specsHtml = '';
		if (specEntries.length > 0) {
			specsHtml =
				'<section class="ge-prod-modal-card ge-prod-modal-specs-card" aria-label="Tekniske spesifikasjoner">' +
					'<h3 class="ge-prod-modal-section-title">' +
						'<span class="material-symbols-outlined" aria-hidden="true">fact_check</span>' +
						'<span>Tekniske spesifikasjoner</span>' +
					'</h3>' +
					'<dl class="ge-prod-modal-spec-list">' +
						specEntries.map(function (entry) {
							return '<div class="ge-prod-modal-spec-item">' +
								'<dt>' + escapeHtml(entry.key) + '</dt>' +
								'<dd>' + escapeHtml(entry.val) + '</dd>' +
							'</div>';
						}).join('') +
					'</dl>' +
				'</section>';
		}

		// Genuine clinical caution callout (only when not scored and real product-specific caution notes exist)
		var cautionHtml = '';
		if (!(scoreRec && scoreRec.hasScore)) {
			var realNotes = getAntiFitNotes(p);
			if (realNotes.length > 0) {
				cautionHtml =
					'<section class="ge-prod-modal-card ge-prod-modal-caution" aria-label="Vær obs på">' +
						'<h3 class="ge-prod-modal-section-title">' +
							'<span class="material-symbols-outlined" aria-hidden="true">health_and_safety</span>' +
							'<span>Vær obs på</span>' +
						'</h3>' +
						'<div class="ge-m3-antifit-box ge-antifit-box">' +
							'<ul>' + realNotes.map(function (note) { return '<li>' + escapeHtml(note) + '</li>'; }).join('') + '</ul>' +
						'</div>' +
					'</section>';
			}
		}

		// Subtle single-line link to matching Gear Picker
		var pickerHtml = '';
		if (pickerMatch && !ctx.hidePickerLink) {
			pickerHtml =
				'<div class="ge-prod-modal-picker-link">' +
					'<span class="ge-prod-modal-picker-text">Usikker på om denne passer deg?</span>' +
					'<a href="' + escapeHtml(pickerMatch.url) + '" class="ge-prod-modal-picker-cta">' +
						'Åpne ' + escapeHtml(pickerMatch.label) + ' →' +
					'</a>' +
				'</div>';
		}

		var compareBtnHtml = hasCompare
			? '<label class="ge-m3-diff-toggle ge-prod-modal-cmp-toggle m3-sl' + (isChecked ? ' is-active' : '') + '" title="Legg til i side-om-side sammenligning">' +
				'<input type="checkbox" id="ge-prod-modal-cmp-chk" class="ge-m3-diff-checkbox" data-id="' + p.id + '" ' + (isChecked ? 'checked' : '') + ' />' +
				CHIP_CHECK +
				'<span>Sammenlign</span>' +
			'</label>'
			: '';

		modalContent.innerHTML =
			'<div class="ge-m3-modal-head ge-prod-modal-head">' +
				'<div class="ge-prod-modal-head-text">' +
					metaHtml +
					'<h2 id="ge-product-modal-title" class="ge-m3-modal-title">' + escapeHtml(p.name) + '</h2>' +
				'</div>' +
				'<div class="ge-m3-modal-actions">' +
					compareBtnHtml +
					'<button type="button" id="ge-product-modal-close" class="ge-m3-modal-close ge-m3-icon-btn m3-sl" title="Lukk produktvisning" aria-label="Lukk produktvisning">' + ic('close') + '</button>' +
				'</div>' +
			'</div>' +
			'<div class="ge-m3-modal-body ge-prod-modal-body">' +
				'<div class="ge-prod-modal-hero">' +
					'<div class="ge-prod-modal-visual">' +
						'<div class="ge-prod-modal-img-card">' +
							(hasDisc ? '<span class="ge-m3-deal-chip ge-discount-badge">-' + p.discount + ' %</span>' : '') +
							(safeImg ? '<img src="' + escapeHtml(safeImg) + '" alt="' + escapeHtml(p.name) + '" class="ge-prod-modal-img" onerror="this.style.display=\'none\';" />' : '<span class="ge-prod-modal-img-empty material-symbols-outlined" aria-hidden="true">inventory_2</span>') +
						'</div>' +
					'</div>' +
					'<div class="ge-prod-modal-offer-panel">' +
						offerPanelHtml +
						'<p class="ge-prod-modal-affiliate-note">Lenkene kan være annonselenker – prisen er den samme for deg.</p>' +
					'</div>' +
				'</div>' +
				scoreHtml +
				articlesHtml +
				specsHtml +
				cautionHtml +
				pickerHtml +
			'</div>';

		var closeBtn = modalContent.querySelector('#ge-product-modal-close');
		if (closeBtn && typeof ctx.onClose === 'function') {
			closeBtn.addEventListener('click', ctx.onClose);
		}

		var modalCmpChk = modalContent.querySelector('#ge-prod-modal-cmp-chk');
		if (modalCmpChk && typeof ctx.onToggleCompare === 'function') {
			modalCmpChk.addEventListener('change', function () {
				ctx.onToggleCompare(p.id, modalCmpChk);
			});
		}

		return true;
	}


	var standaloneModalCtrl = null;

	function getStandaloneModalController(products, searchIndex) {
		if (!standaloneModalCtrl) {
			var els = ensureProductModalElements();
			var lastFocusedEl = null;
			var syncOpenUrl = function (openId) {
				if (!window.history || !window.history.pushState) return;
				try {
					var url = new URL(window.location.href);
					if (openId) {
						url.searchParams.set('open', String(openId));
					} else {
						url.searchParams.delete('open');
					}
					window.history.pushState({ geStandaloneOpen: openId || null }, '', url.toString());
				} catch (e) {}
			};

			var closeFn = function (skipHistory) {
				if (els.modal) {
					els.modal.style.display = 'none';
					document.body.style.overflow = '';
				}
				if (!skipHistory) {
					syncOpenUrl(null);
				}
				if (lastFocusedEl && typeof lastFocusedEl.focus === 'function' && (!document.contains || document.contains(lastFocusedEl))) {
					try { lastFocusedEl.focus(); } catch (e) {}
				}
				lastFocusedEl = null;
			};

			var openFn = function (productId, prodList, idxObj, skipHistory, extraOpts) {
				var list = prodList || (standaloneModalCtrl && standaloneModalCtrl.products) || [];
				var sIdx = idxObj || (standaloneModalCtrl && standaloneModalCtrl.searchIndex) || DEFAULT_SEARCH_INDEX;
				var active = document.activeElement;
				if (active && active !== document.body && (!els.modal || !els.modal.contains(active))) {
					lastFocusedEl = active;
				}
				var ok = renderProductDetailModalView(productId, {
					modal: els.modal,
					modalContent: els.content,
					products: list,
					searchIndex: sIdx,
					hasCompare: false,
					hidePickerLink: !!(extraOpts && extraOpts.hidePickerLink),
					onClose: function () { closeFn(false); }
				});
				if (!ok) return false;
				els.modal.style.display = 'flex';
				document.body.style.overflow = 'hidden';
				if (!skipHistory) {
					syncOpenUrl(Number(productId));
				}
				var closeBtn = els.content.querySelector('#ge-product-modal-close');
				if (closeBtn) closeBtn.focus();
				return true;
			};

			if (els.modal && els.modal.dataset.geStandaloneBound !== '1') {
				els.modal.dataset.geStandaloneBound = '1';
				els.modal.addEventListener('click', function (e) {
					if (e.target === els.modal) closeFn(false);
				});
				document.addEventListener('keydown', function (e) {
					if (e.key === 'Escape' && els.modal && els.modal.style.display !== 'none' && !window.GearEnginePriceComp) {
						closeFn(false);
					}
				});
				window.addEventListener('popstate', function (e) {
					if (window.GearEnginePriceComp) return;
					var urlP = null;
					try {
						urlP = new URLSearchParams(window.location.search);
					} catch (err) {}
					var openParam = (e.state && e.state.geStandaloneOpen) || (urlP && urlP.get('open') ? parseInt(urlP.get('open'), 10) : 0);
					if (openParam) {
						openFn(openParam, null, null, true);
					} else if (els.modal && els.modal.style.display !== 'none') {
						closeFn(true);
					}
				});
			}

			standaloneModalCtrl = {
				products: products,
				searchIndex: searchIndex,
				open: openFn,
				close: closeFn
			};
		} else {
			if (Array.isArray(products) && products.length > 0 && (!standaloneModalCtrl.products || standaloneModalCtrl.products.length === 0)) {
				standaloneModalCtrl.products = products;
			}
			if (searchIndex && !standaloneModalCtrl.searchIndex) {
				standaloneModalCtrl.searchIndex = searchIndex;
			}
		}
		return standaloneModalCtrl;
	}

	function initStandaloneSearchBars() {
		var nodes = document.querySelectorAll('.ge-m3-standalone-search');
		var hasCatalogRoot = !!document.getElementById('fysionett-prissok-root');
		var initialStandaloneOpened = false;

		Array.prototype.forEach.call(nodes, function (node) {
			if (node.dataset.geInitialized === '1') return;
			node.dataset.geInitialized = '1';

			var placeholder = node.getAttribute('data-placeholder') || 'Søk produkter og veileder...';
			var feedUrl = node.getAttribute('data-feed-url') || '';
			var catalogAttr = node.getAttribute('data-catalog-enabled');
			var hasInlineFeed = node.hasAttribute('data-feed') && !!node.getAttribute('data-feed');
			var localProducts = hasInlineFeed
				? normalizeFeedProducts(parseFeedAttr(node))
				: (Array.isArray(sharedSearchFeed.products) ? sharedSearchFeed.products : []);
			var localArticles = Array.isArray(sharedSearchFeed.articles) ? sharedSearchFeed.articles : [];
			var localSearchIndex = parseSearchIndexAttr(node);
			if (catalogAttr === 'false') {
				localSearchIndex = Object.assign({}, localSearchIndex, { catalogEnabled: false, priserUrl: '' });
			}
			if (hasInlineFeed && localProducts.length > 0) {
				registerSharedFeed(localProducts, localSearchIndex);
			}
			var isCatalogActiveForBar = function () {
				if (hasCatalogRoot) return true;
				if (catalogAttr === 'false') return false;
				return !!(localSearchIndex && localSearchIndex.catalogEnabled !== false && localSearchIndex.priserUrl);
			};
			var priserUrl = (localSearchIndex && localSearchIndex.priserUrl) ? localSearchIndex.priserUrl : '/priser/';
			var hubUrl = (localSearchIndex && localSearchIndex.hubUrl) ? localSearchIndex.hubUrl : '/utstyrsvelgere/';
			var isStandalonePage = !hasCatalogRoot && !(window.GearEnginePriceComp && typeof window.GearEnginePriceComp.openModal === 'function');
			var modalCtrl = isStandalonePage ? getStandaloneModalController(localProducts, localSearchIndex) : null;

			var searchBox = node.querySelector('.ge-m3-search-box');
			if (!searchBox) {
				var fallbackListboxId = 'ge-standalone-suggest-' + (++omniInstanceCounter);
				node.innerHTML =
					'<form class="ge-m3-search-box" role="search" method="get" action="' + escapeHtml(isCatalogActiveForBar() ? priserUrl : hubUrl) + '">' +
						'<span class="ge-m3-search-icon"><span class="material-symbols-outlined" aria-hidden="true">search</span></span>' +
						'<input type="search" name="q" class="ge-m3-search-input" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="' + escapeHtml(fallbackListboxId) + '" enterkeyhint="search" autocomplete="off" placeholder="' + escapeHtml(placeholder) + '" aria-label="Søk på hele nettstedet">' +
						'<button type="button" class="ge-m3-search-mic ge-m3-icon-btn m3-sl" aria-label="Søk med stemmen" title="Søk med stemmen">' +
							'<svg class="ge-m3-mic-svg" viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 14c1.66 0 3-1.34 3-3V5c0-1.66-1.34-3-3-3S9 3.34 9 5v6c0 1.66 1.34 3 3 3zm-1-9c0-.55.45-1 1-1s1 .45 1 1v6c0 .55-.45 1-1 1s-1-.45-1-1V5zm6 6c0 2.76-2.24 5-5 5s-5-2.24-5-5H5c0 3.53 2.61 6.43 6 6.92V21h2v-3.08c3.39-.49 6-3.39 6-6.92h-2z"/></svg>' +
						'</button>' +
						'<button type="button" class="ge-m3-search-clear ge-m3-icon-btn m3-sl" aria-label="Tøm søk" hidden>' +
							'<span class="material-symbols-outlined" aria-hidden="true">close</span>' +
						'</button>' +
						'<div id="' + escapeHtml(fallbackListboxId) + '" class="ge-m3-search-suggest" role="listbox" aria-label="Søkeforslag" hidden></div>' +
					'</form>';
				searchBox = node.querySelector('.ge-m3-search-box');
			}

			var searchInput = node.querySelector('.ge-m3-search-input');
			var searchClear = node.querySelector('.ge-m3-search-clear');
			var searchMic = node.querySelector('.ge-m3-search-mic');
			var suggestEl = node.querySelector('.ge-m3-search-suggest');
			var omniCtrl = null;

			function ensureFeedLoaded() {
				if (hasInlineFeed || !feedUrl) {
					return Promise.resolve({ products: localProducts, searchIndex: localSearchIndex });
				}
				return fetchSharedSearchFeed(feedUrl).then(function (data) {
					if (data && Array.isArray(data.products) && data.products.length > 0) {
						localProducts = data.products;
					}
					if (data && Array.isArray(data.articles)) {
						localArticles = data.articles;
					}
					if (data && data.searchIndex && typeof data.searchIndex === 'object') {
						localSearchIndex = data.searchIndex;
						priserUrl = localSearchIndex.priserUrl || priserUrl;
					}
					if (modalCtrl) {
						modalCtrl.products = localProducts;
						modalCtrl.searchIndex = localSearchIndex;
					}
					if (omniCtrl && searchInput && (searchInput.value || '').trim().length >= 1) {
						omniCtrl.refresh();
					}
					return { products: localProducts, articles: localArticles, searchIndex: localSearchIndex };
				});
			}

			if (searchBox && searchBox.tagName === 'FORM') {
				searchBox.addEventListener('submit', function (e) {
					var q = searchInput ? (searchInput.value || '').trim() : '';
					if (!q || !isCatalogActiveForBar()) {
						e.preventDefault();
						if (q && omniCtrl) {
							omniCtrl.refresh();
						}
					}
				});
			}

			if (searchInput && !hasInlineFeed && feedUrl) {
				searchInput.addEventListener('focus', ensureFeedLoaded);
				searchInput.addEventListener('pointerenter', ensureFeedLoaded, { once: true });
				searchInput.addEventListener('input', function () {
					if (localProducts.length === 0) {
						ensureFeedLoaded();
					}
				});
			}

			omniCtrl = attachOmniSearch({
				searchBox: searchBox,
				searchInput: searchInput,
				searchClear: searchClear,
				searchMic: searchMic,
				suggestEl: suggestEl,
				getProducts: function () { return localProducts; },
				getArticles: function () { return localArticles; },
				getSearchIndex: function () { return localSearchIndex; },
				isCatalogEnabled: isCatalogActiveForBar,
				isStandalone: isStandalonePage,
				onInputChange: function (val) {
					if (window.GearEnginePriceComp && typeof window.GearEnginePriceComp.setSearchQuery === 'function') {
						window.GearEnginePriceComp.setSearchQuery(val);
					}
				},
				onSelectCategory: function (deptId, catName) {
					if (window.GearEnginePriceComp && typeof window.GearEnginePriceComp.switchCat === 'function') {
						window.GearEnginePriceComp.switchDept(deptId);
						window.GearEnginePriceComp.switchCat(catName);
						var catalogRoot = document.getElementById('fysionett-prissok-root');
						if (catalogRoot && catalogRoot.scrollIntoView) {
							catalogRoot.scrollIntoView({ behavior: 'smooth', block: 'start' });
						}
					} else {
						var sep = priserUrl.indexOf('?') !== -1 ? '&' : '?';
						window.location.href = priserUrl + sep + 'dept=' + encodeURIComponent(deptId) + '&cat=' + encodeURIComponent(catName);
					}
				},
				onSelectProduct: function (prod) {
					if (window.GearEnginePriceComp && typeof window.GearEnginePriceComp.openModal === 'function') {
						if (typeof window.GearEnginePriceComp.setSearchQuery === 'function') {
							window.GearEnginePriceComp.setSearchQuery('');
						}
						if (searchInput) searchInput.value = '';
						if (searchClear) searchClear.hidden = true;
						window.GearEnginePriceComp.openModal(prod.id);
					} else if (modalCtrl) {
						if (searchInput) searchInput.value = '';
						if (searchClear) searchClear.hidden = true;
						modalCtrl.open(prod.id, localProducts, localSearchIndex, false);
					}
				},
				onSearchSubmit: function (q) {
					if (window.GearEnginePriceComp && typeof window.GearEnginePriceComp.setSearchQuery === 'function') {
						window.GearEnginePriceComp.setSearchQuery(q);
						var catalogRoot = document.getElementById('fysionett-prissok-root');
						if (catalogRoot && catalogRoot.scrollIntoView) {
							catalogRoot.scrollIntoView({ behavior: 'smooth', block: 'start' });
						}
					} else {
						var sep = priserUrl.indexOf('?') !== -1 ? '&' : '?';
						window.location.href = priserUrl + sep + 'q=' + encodeURIComponent((q || '').trim());
					}
				}
			});

			// Open shared ?open=<id> modal URL automatically on standalone pages
			if (isStandalonePage && !initialStandaloneOpened && modalCtrl) {
				try {
					var openParam = new URLSearchParams(window.location.search).get('open');
					var openId = openParam ? parseInt(openParam, 10) : 0;
					if (openId > 0) {
						if (modalCtrl.open(openId, localProducts, localSearchIndex, true)) {
							initialStandaloneOpened = true;
						} else if (!hasInlineFeed && feedUrl) {
							initialStandaloneOpened = true;
							ensureFeedLoaded().then(function (data) {
								modalCtrl.open(openId, data.products, data.searchIndex, true);
							});
						}
					}
				} catch (e) {}
			}
		});
	}


	function openPublicProductModal(productOrId, options) {
		options = options || {};
		var hidePickerLink = !!options.hidePickerLink;
		var isObj = productOrId && typeof productOrId === 'object';
		var targetId = isObj ? Number(productOrId.id || 0) : Number(productOrId || 0);
		var targetEan = (isObj && productOrId.ean) ? String(productOrId.ean).trim() : '';

		if (!hidePickerLink && targetId > 0 && window.GearEnginePriceComp && typeof window.GearEnginePriceComp.openModal === 'function') {
			window.GearEnginePriceComp.openModal(targetId);
			var existingModal = document.getElementById('ge-product-modal');
			if (existingModal && existingModal.style.display !== 'none') {
				return true;
			}
		}

		if (standaloneModalCtrl && Array.isArray(standaloneModalCtrl.products) && standaloneModalCtrl.products.length > 0) {
			var found = standaloneModalCtrl.products.filter(function (item) {
				if (targetId > 0 && Number(item.id) === targetId) return true;
				if (targetId > 0 && Array.isArray(item.altIds) && item.altIds.indexOf(targetId) !== -1) return true;
				if (targetEan && item.ean && String(item.ean).trim() === targetEan) return true;
				return false;
			})[0];
			if (found) {
				if (isObj && productOrId.modalSpecs && typeof productOrId.modalSpecs === 'object' && Object.keys(productOrId.modalSpecs).length > 0) {
					var merged = Object.assign({}, found, { specs: productOrId.modalSpecs });
					return standaloneModalCtrl.open(merged.id, [merged], standaloneModalCtrl.searchIndex, true, { hidePickerLink: hidePickerLink });
				}
				return standaloneModalCtrl.open(found.id, standaloneModalCtrl.products, standaloneModalCtrl.searchIndex, true, { hidePickerLink: hidePickerLink });
			}
		}

		if (isObj) {
			var curPrice = Number(productOrId.currentPrice != null ? productOrId.currentPrice : (productOrId.price || 0));
			var origPrice = Number(productOrId.originalPrice != null ? productOrId.originalPrice : (productOrId.old || 0));
			var discVal = Number(productOrId.discount || 0);
			if (!discVal && origPrice > curPrice && curPrice > 0) {
				discVal = Math.round(((origPrice - curPrice) / origPrice) * 100);
			}
			var rawSpecs = (productOrId.modalSpecs && typeof productOrId.modalSpecs === 'object')
				? productOrId.modalSpecs
				: ((productOrId.specs && typeof productOrId.specs === 'object') ? productOrId.specs : {});

			var mapped = {
				id: targetId,
				name: String(productOrId.name || ''),
				brand: String(productOrId.brand || ''),
				shop: String(productOrId.shop || ''),
				category: String(productOrId.category || ''),
				ean: targetEan,
				currentPrice: curPrice,
				originalPrice: origPrice,
				discount: discVal,
				image: String(productOrId.image || productOrId.img || ''),
				url: String(productOrId.url || '#'),
				inStock: productOrId.inStock !== false,
				specs: rawSpecs
			};
			if (Array.isArray(productOrId.stores) && productOrId.stores.length > 0) {
				mapped.stores = productOrId.stores;
			}
			if (Array.isArray(productOrId.altIds) && productOrId.altIds.length > 0) {
				mapped.altIds = productOrId.altIds;
			}
			normalizeFeedProducts([mapped]);
			var ctrl = getStandaloneModalController([mapped], DEFAULT_SEARCH_INDEX);
			return ctrl.open(mapped.id, [mapped], null, true, { hidePickerLink: hidePickerLink });
		}

		return false;
	}


	function bootCore() {
		initStandaloneSearchBars();
	}

	// Expose public API and internal core hooks for the optional catalog add-on.
	window.GearEnginePriceComparison = {
		DEPARTMENTS: DEPARTMENTS,
		inferDepartment: inferDepartment,
		normalizeSearchText: normalizeSearchText,
		scoreProductForQuery: scoreProductForQuery,
		formatSuggestProductTitle: formatSuggestProductTitle,
		scoreArticleForQuery: scoreArticleForQuery,
		matchGearPickerForProduct: matchGearPickerForProduct,
		findFysioScoreRecord: findFysioScoreRecord,
		resolveModalStoreMetrics: resolveModalStoreMetrics,
		trackSearchEvent: trackSearchEvent,
		getAntiFitNotes: getAntiFitNotes,
		ensureProductSpecs: ensureProductSpecs,
		safeUrl: safeUrl,
		getMerchantFavicon: getMerchantFavicon,
		QUICK_FILTER_DEFS: {},
		init: bootCore,
		initStandaloneSearchBars: initStandaloneSearchBars,
		openProductModal: openPublicProductModal,
		_core: {
			DEPARTMENTS: DEPARTMENTS,
			ICONS: ICONS,
			ic: ic,
			CHIP_CHECK: CHIP_CHECK,
			DEFAULT_SEARCH_INDEX: DEFAULT_SEARCH_INDEX,
			normalizeSearchText: normalizeSearchText,
			trackSearchEvent: trackSearchEvent,
			parseSearchIndexAttr: parseSearchIndexAttr,
			parseFeedAttr: parseFeedAttr,
			registerSharedFeed: registerSharedFeed,
			fetchSharedSearchFeed: fetchSharedSearchFeed,
			attachOmniSearch: attachOmniSearch,
			inferDepartment: inferDepartment,
			ensureProductSpecs: ensureProductSpecs,
			getAntiFitNotes: getAntiFitNotes,
			formatPrice: formatPrice,
			escapeHtml: escapeHtml,
			safeUrl: safeUrl,
			renderShopAvatarHtml: renderShopAvatarHtml,
			renderMerchantLogoHtml: renderMerchantLogoHtml,
			stockHtml: stockHtml,
			normalizeFeedProducts: normalizeFeedProducts,
			ensureProductModalElements: ensureProductModalElements,
			resolveModalStoreMetrics: resolveModalStoreMetrics,
			renderProductDetailModalView: renderProductDetailModalView,
			getStandaloneModalController: getStandaloneModalController,
			initStandaloneSearchBars: initStandaloneSearchBars,
			openPublicProductModal: openPublicProductModal
		}
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', bootCore);
	} else {
		bootCore();
	}
})();
