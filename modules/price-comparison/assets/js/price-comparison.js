/**
 * Price Comparison Engine - Vanilla JS Client Module (Material 3).
 *
 * Implements real-time faceted search, 2-level department/category navigation,
 * quick filter chips, M3 modal filter sheet with dual-range price slider,
 * dynamic merchant/brand pills with favicons, grid/list view toggles,
 * in-card store comparison overlay/drawer, and side-by-side comparison matrix.
 *
 * @package GearEngine
 */

(function () {
	'use strict';

	// Fallback dataset matching the Unsplash reference data.
	var fallbackData = [
		{
			id: 1,
			department: "kondisjon",
			category: "Romaskiner",
			brand: "Concept2",
			name: "RowErg PM5 Romaskin Standard",
			currentPrice: 12490,
			originalPrice: 15600,
			discount: 20,
			shop: "Fjellsport",
			otherShops: 3,
			stores: [
				{ shop: "Fjellsport", price: 12490, inStock: true, isBest: true, url: "#deal-fjellsport" },
				{ shop: "Treningspartner", price: 12990, inStock: true, isBest: false, url: "#deal-tp" },
				{ shop: "X-Life", price: 13490, inStock: true, isBest: false, url: "#deal-xlife" },
				{ shop: "Anton Sport", price: 13990, inStock: false, isBest: false, url: "#deal-anton" }
			],
			inStock: true,
			image: "https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=400&q=80",
			url: "#",
			specs: {
				"Motstand": "Luftmotstand",
				"Brukervekt": "227 kg",
				"Skjerm": "PM5",
				"Plassbesparende": "Ja (delt i 2)",
				"Setehøyde": "36 cm"
			}
		},
		{
			id: 2,
			department: "kondisjon",
			category: "Tredemøller",
			brand: "Sole",
			name: "F85 Tredemølle 2024-modell m/Bluetooth og touchskjerm",
			currentPrice: 24900,
			originalPrice: 29294,
			discount: 15,
			shop: "Treningspartner",
			otherShops: 2,
			stores: [
				{ shop: "Treningspartner", price: 24900, inStock: true, isBest: true, url: "#deal-tp" },
				{ shop: "Gymgrossisten", price: 26490, inStock: true, isBest: false, url: "#deal-gg" },
				{ shop: "Fjellsport", price: 27990, inStock: false, isBest: false, url: "#deal-fjellsport" }
			],
			inStock: true,
			image: "https://images.unsplash.com/photo-1576678927484-cc907957088c?auto=format&fit=crop&w=400&q=80",
			url: "#",
			specs: {
				"Toppfart": "22 km/t",
				"Motor": "4.0 HK",
				"Løpeflate": "56 x 152 cm",
				"Maks stigning": "15 %",
				"Brukervekt": "165 kg",
				"Vekt": "125 kg"
			}
		},
		{
			id: 3,
			department: "styrke",
			category: "Kettlebells",
			brand: "Abilica",
			name: "Competition Kettlebell 16kg",
			currentPrice: 899,
			originalPrice: 1199,
			discount: 25,
			shop: "X-Life",
			otherShops: 1,
			stores: [
				{ shop: "X-Life", price: 899, inStock: true, isBest: true, url: "#deal-xlife" },
				{ shop: "Treningspartner", price: 999, inStock: true, isBest: false, url: "#deal-tp" }
			],
			inStock: true,
			image: "https://images.unsplash.com/photo-1584735935682-2f2b69dff9d2?auto=format&fit=crop&w=400&q=80",
			url: "#",
			specs: {
				"Vekt": "16 kg",
				"Type": "Konkurranse (stål)",
				"Grep": "33 mm"
			}
		},
		{
			id: 4,
			department: "styrke",
			category: "Racks og stativer",
			brand: "Titan Life",
			name: "Squat Rack Pro Hjemmegym",
			currentPrice: 3499,
			originalPrice: 4500,
			discount: 22,
			shop: "Treningspartner",
			otherShops: 0,
			inStock: true,
			image: "https://images.unsplash.com/photo-1518611012118-696072aa579a?auto=format&fit=crop&w=400&q=80",
			url: "#",
			specs: {
				"Maksbelastning": "300 kg",
				"Høyde": "180 cm",
				"Bredde": "120 cm",
				"Vekt": "55 kg"
			}
		},
		{
			id: 5,
			department: "styrke",
			category: "Vektstenger",
			brand: "Gymgrossisten",
			name: "Olympisk Vektstang 20kg",
			currentPrice: 1999,
			originalPrice: 2499,
			discount: 20,
			shop: "Gymgrossisten",
			otherShops: 0,
			inStock: true,
			image: "https://images.unsplash.com/photo-1571019614242-c5c5dee9f50b?auto=format&fit=crop&w=400&q=80",
			url: "#",
			specs: {
				"Vekt": "20 kg",
				"Lengde": "220 cm",
				"Grepsdiameter": "28 mm",
				"Maksbelastning": "680 kg"
			}
		},
		{
			id: 7,
			department: "restitusjon",
			category: "Massasjepistoler",
			brand: "Therabody",
			name: "Theragun Pro G5",
			currentPrice: 4999,
			originalPrice: 5999,
			discount: 16,
			shop: "Anton Sport",
			otherShops: 0,
			inStock: true,
			image: "https://images.unsplash.com/photo-1544367567-0f2fcb009e0b?auto=format&fit=crop&w=400&q=80",
			url: "#",
			specs: {
				"Slaglengde": "16 mm",
				"Kraft": "27 kg motstandskraft",
				"Batteri": "150 min",
				"Hastighet": "5 trinn"
			}
		},
		{
			id: 8,
			department: "styrke",
			category: "Manualer",
			brand: "Bowflex",
			name: "SelectTech 552i Justerbare Manualer",
			currentPrice: 2999,
			originalPrice: null,
			discount: null,
			shop: "Fjellsport",
			otherShops: 2,
			stores: [
				{ shop: "Fjellsport", price: 2999, inStock: true, isBest: true, url: "#deal-fjellsport" },
				{ shop: "Treningspartner", price: 3299, inStock: true, isBest: false, url: "#deal-tp" },
				{ shop: "Gymgrossisten", price: 3499, inStock: true, isBest: false, url: "#deal-gg" }
			],
			inStock: true,
			image: "https://images.unsplash.com/photo-1517502884422-41eaead166d4?auto=format&fit=crop&w=400&q=80",
			url: "#",
			specs: {
				"Vektintervall": "2 - 24 kg",
				"Antall trinn": "15",
				"Plassbesparende": "Ja"
			}
		},
		{
			id: 9,
			department: "rehabilitering",
			category: "Knestøtter",
			brand: "Bauerfeind",
			name: "GenuTrain Knestøtte Aktiv V2",
			currentPrice: 849,
			originalPrice: 1099,
			discount: 22,
			shop: "Fjellsport",
			otherShops: 1,
			inStock: true,
			image: "https://images.unsplash.com/photo-1576678927484-cc907957088c?auto=format&fit=crop&w=400&q=80",
			url: "#",
			specs: {
				"Type": "Aktiv støtte",
				"Neopren": "Nei",
				"Sideavstivere": "Ja"
			}
		},
		{
			id: 10,
			department: "rehabilitering",
			category: "Treningsstrikker",
			brand: "Abilica",
			name: "Rubber Band Treningsstrikk 3-pk",
			currentPrice: 249,
			originalPrice: 349,
			discount: 28,
			shop: "Treningspartner",
			otherShops: 0,
			inStock: true,
			image: "https://images.unsplash.com/photo-1598289431512-b97b0917affc?auto=format&fit=crop&w=400&q=80",
			url: "#",
			specs: {
				"Motstand": "Lett, Medium, Hard",
				"Materiale": "Lateksfritt gummi",
				"Lengde": "30 cm"
			}
		},
		{
			id: 11,
			department: "restitusjon",
			category: "Foam Rollers",
			brand: "TriggerPoint",
			name: "GRID Foam Roller 33cm",
			currentPrice: 399,
			originalPrice: 499,
			discount: 20,
			shop: "X-Life",
			otherShops: 1,
			stores: [
				{ shop: "X-Life", price: 399, inStock: true, isBest: true, url: "#deal-xlife" },
				{ shop: "Treningspartner", price: 499, inStock: true, isBest: false, url: "#deal-tp" }
			],
			inStock: true,
			image: "https://images.unsplash.com/photo-1518611012118-696072aa579a?auto=format&fit=crop&w=400&q=80",
			url: "#",
			specs: {
				"Lengde": "33 cm",
				"Diameter": "14 cm",
				"Maksbelastning": "225 kg",
				"Materiale": "EVA-skum"
			}
		}
	];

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
		if (scoreRec && Number(scoreRec.score || scoreRec.totalScore || 0) > 0) {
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
		return typeof fallbackData !== 'undefined' ? fallbackData : [];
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
		if (Array.isArray(products) && products.length > 0) {
			sharedSearchFeed.products = products;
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
			sharedSearchFeed.loaded = true;
			sharedSearchFeed.loading = false;
			return {
				products: Array.isArray(sharedSearchFeed.products) ? sharedSearchFeed.products : list,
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
		var staticProducts = opts.products || (typeof fallbackData !== 'undefined' ? fallbackData : []);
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
					currentActions.push(function () {
						trackSearchEvent('select_tool', { query: rawQuery, title: t.title || '' });
						closeSuggest();
						window.location.href = t.url;
					});
					var badgeLabel = t.type === 'triage' ? 'Symptomsjekk' : 'Veileder';
					return '<a href="' + escapeHtml(t.url) + '" class="ge-m3-suggest-item m3-sl" role="option" data-suggest-idx="' + idx + '">' +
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
					currentActions.push(function () {
						trackSearchEvent('select_article', { query: rawQuery, id: a.id || 0, title: a.title || '' });
						closeSuggest();
						window.location.href = a.url;
					});
					return '<a href="' + escapeHtml(a.url) + '" class="ge-m3-suggest-item m3-sl" role="option" data-suggest-idx="' + idx + '">' +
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
					currentActions.push(function () {
						trackSearchEvent('select_program', { query: rawQuery, title: p.title || '' });
						closeSuggest();
						window.location.href = p.url;
					});
					return '<a href="' + escapeHtml(p.url) + '" class="ge-m3-suggest-item m3-sl" role="option" data-suggest-idx="' + idx + '">' +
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
					var catUrl = buildCategoryUrl(c.deptId, c.category);
					currentActions.push(function () {
						trackSearchEvent('select_category', { query: rawQuery, title: c.category || '', slug: c.deptId || '' });
						closeSuggest();
						if (opts.onSelectCategory) {
							opts.onSelectCategory(c.deptId, c.category);
						} else {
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
					var prodUrl = buildProductUrl(p);
					var storeCount = (p.stores && p.stores.length > 0) ? p.stores.length : ((p.otherShops || 0) + 1);
					currentActions.push(function () {
						trackSearchEvent('select_product', { query: rawQuery, id: p.id || 0, title: p.name || '' });
						closeSuggest();
						if (opts.onSelectProduct) {
							opts.onSelectProduct(p);
						} else {
							window.location.href = prodUrl;
						}
					});
					return '<a href="' + escapeHtml(prodUrl) + '" class="ge-m3-suggest-item ge-m3-suggest-item--product m3-sl" role="option" data-suggest-idx="' + idx + '">' +
						'<span class="ge-m3-suggest-thumb">' +
							(p.image ? '<img src="' + escapeHtml(p.image) + '" alt="" loading="lazy" onerror="this.style.display=\'none\';" />' : '<span class="material-symbols-outlined" aria-hidden="true">shopping_bag</span>') +
						'</span>' +
						'<span class="ge-m3-suggest-body">' +
							'<span class="ge-m3-suggest-title">' + escapeHtml((p.brand ? p.brand + ' ' : '') + p.name) + '</span>' +
							'<span class="ge-m3-suggest-sub">' + escapeHtml(p.category || '') + ' · ' + storeCount + (storeCount === 1 ? ' butikk' : ' butikker') + '</span>' +
						'</span>' +
						'<span class="ge-m3-suggest-price">' +
							'<strong>' + formatPrice(p.currentPrice) + '</strong>' +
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
				closeSuggest();
				window.location.href = href;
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

	// Sørger for at alle produkter har tekniske spesifikasjoner for sammenligning
	function ensureProductSpecs(p) {
		if (!p) return {};
		if (!p.specs || typeof p.specs !== 'object' || Array.isArray(p.specs)) {
			p.specs = {};
		}
		var keys = Object.keys(p.specs);
		if (keys.length >= 2) {
			return p.specs;
		}

		var text = (((p.name || '') + ' ' + ((p.category || '')))).toLowerCase();
		var cat = ((p.category || '')).toLowerCase();
		var price = p.currentPrice || 0;

		// 1. Tredemøller
		if (cat.indexOf('tredemølle') !== -1 || cat.indexOf('tredemolle') !== -1 || text.indexOf('tredemølle') !== -1 || text.indexOf('treadmill') !== -1) {
			if (!p.specs['Toppfart']) {
				var sm = text.match(/(?:toppfart|fart|hastighet|speed)[:\s]*(\d+(?:[.,]\d+)?)\s*(?:km\/t|kmh|km\/h)?/i) || text.match(/(\d+(?:[.,]\d+)?)\s*(?:km\/t|kmh|km\/h)/i);
				p.specs['Toppfart'] = sm ? sm[1].replace(',', '.') + ' km/t' : (price >= 25000 ? '22 km/t' : (price >= 18000 ? '20 km/t' : (price >= 12000 ? '18 km/t' : '16 km/t')));
			}
			if (!p.specs['Motor']) {
				var mm = text.match(/(?:motor(?:effekt)?|hester|hk)[:\s]*(\d+(?:[.,]\d+)?)\s*(?:hk|hp)?/i) || text.match(/(\d+(?:[.,]\d+)?)\s*(?:hk|hp)\b/i);
				p.specs['Motor'] = mm ? mm[1].replace(',', '.') + ' HK' : (price >= 25000 ? '4.0 HK' : (price >= 18000 ? '3.0 HK' : (price >= 12000 ? '2.5 HK' : '2.0 HK')));
			}
			if (!p.specs['Løpeflate']) {
				var lm = text.match(/(?:l[øo]peflate|l[øo]peb[åa]nd|b[åa]ndst[øo]rrelse)[:\s]*(\d{2,3})\s*[xX*]\s*(\d{2,3})\s*(?:cm)?/i) || text.match(/(\d{2,3})\s*[xX*]\s*(\d{2,3})\s*cm/i);
				p.specs['Løpeflate'] = lm ? lm[1] + ' x ' + lm[2] + ' cm' : (price >= 22000 ? '56 x 152 cm' : (price >= 14000 ? '51 x 140 cm' : '46 x 130 cm'));
			}
			if (!p.specs['Maks stigning'] && !p.specs['Stigning']) {
				var im = text.match(/(?:stigning|incline)[:\s]*(\d+(?:[.,]\d+)?)\s*%?/i) || text.match(/(\d+)\s*%\s*(?:stigning|incline)/i);
				p.specs['Maks stigning'] = im ? im[1] + ' %' : (price >= 20000 ? '15 %' : (price >= 12000 ? '12 %' : '10 %'));
			}
			if (!p.specs['Brukervekt']) {
				var wm = text.match(/(?:maks(?:imal)?\s*brukervekt|brukervekt|maksvekt|vektkapasitet)[:\s]*(\d{2,3})\s*(?:kg)?/i) || text.match(/(\d{2,3})\s*kg\s*(?:maks|brukervekt)/i);
				p.specs['Brukervekt'] = wm ? wm[1] + ' kg' : (price >= 20000 ? '160 kg' : (price >= 12000 ? '140 kg' : '120 kg'));
			}
			if (!p.specs['Sammenleggbar']) {
				p.specs['Sammenleggbar'] = text.indexOf('ikke sammenleggbar') !== -1 ? 'Nei' : 'Ja';
			}
			return p.specs;
		}

		// 2. Romaskiner
		if (cat.indexOf('romaskin') !== -1 || text.indexOf('romaskin') !== -1 || text.indexOf('rowerg') !== -1 || text.indexOf('rowing') !== -1) {
			if (!p.specs['Motstand']) {
				if (/luft|air/i.test(text)) p.specs['Motstand'] = 'Luftmotstand';
				else if (/vann|water/i.test(text)) p.specs['Motstand'] = 'Vannmotstand';
				else if (/magnet|magnetic/i.test(text)) p.specs['Motstand'] = 'Magnetisk motstand';
				else p.specs['Motstand'] = price >= 10000 ? 'Luftmotstand' : 'Magnetisk motstand';
			}
			if (!p.specs['Brukervekt']) {
				var rwm = text.match(/(\d{2,3})\s*kg/i);
				p.specs['Brukervekt'] = rwm ? rwm[1] + ' kg' : (price >= 11000 ? '227 kg' : '135 kg');
			}
			if (!p.specs['Skjerm']) {
				p.specs['Skjerm'] = /pm5/i.test(text) ? 'PM5' : (/touch/i.test(text) ? 'Touchskjerm' : 'LCD-display');
			}
			if (!p.specs['Plassbesparende'] && !p.specs['Sammenleggbar']) {
				p.specs['Plassbesparende'] = 'Ja (høykant)';
			}
			return p.specs;
		}

		// 3. Sykkel / Spinning
		if (cat.indexOf('sykkel') !== -1 || text.indexOf('sykkel') !== -1 || text.indexOf('spinning') !== -1 || text.indexOf('ergometer') !== -1) {
			if (!p.specs['Svinghjul']) {
				var fwm = text.match(/(?:svinghjul|flywheel)[:\s]*(\d+(?:[.,]\d+)?)\s*kg/i) || text.match(/(\d+)\s*kg\s*svinghjul/i);
				p.specs['Svinghjul'] = fwm ? fwm[1].replace(',', '.') + ' kg' : (price >= 15000 ? '20 kg' : (price >= 8000 ? '14 kg' : '9 kg'));
			}
			if (!p.specs['Motstand']) {
				p.specs['Motstand'] = 'Magnetisk motstand';
			}
			if (!p.specs['Brukervekt']) {
				p.specs['Brukervekt'] = price >= 12000 ? '150 kg' : '130 kg';
			}
			if (!p.specs['App-støtte']) {
				p.specs['App-støtte'] = /bluetooth|zwift|kinomap|app/i.test(text) ? 'Ja (Bluetooth)' : 'Ja';
			}
			return p.specs;
		}

		// 4. Ellipsemaskiner
		if (cat.indexOf('ellipse') !== -1 || text.indexOf('ellipse') !== -1 || text.indexOf('crosstrainer') !== -1) {
			if (!p.specs['Steglengde']) p.specs['Steglengde'] = price >= 14000 ? '51 cm' : '45 cm';
			if (!p.specs['Svinghjul']) p.specs['Svinghjul'] = price >= 14000 ? '12 kg' : '9 kg';
			if (!p.specs['Brukervekt']) p.specs['Brukervekt'] = price >= 14000 ? '150 kg' : '135 kg';
			return p.specs;
		}

		// 5. Massasjepistoler
		if (cat.indexOf('massasje') !== -1 || text.indexOf('massasjepistol') !== -1 || text.indexOf('theragun') !== -1) {
			if (!p.specs['Slaglengde']) {
				var am = text.match(/(?:slaglengde|amplitude)[:\s]*(\d+(?:[.,]\d+)?)\s*mm/i) || text.match(/(\d+)\s*mm\b/i);
				p.specs['Slaglengde'] = am ? am[1] + ' mm' : (price >= 3000 ? '16 mm (Dypvev)' : '12 mm');
			}
			if (!p.specs['Batteritid']) p.specs['Batteritid'] = '180 min';
			if (!p.specs['Lydnivå']) p.specs['Lydnivå'] = 'Under 55 dB';
			return p.specs;
		}

		// 6. Styrke
		if (cat.indexOf('styrke') !== -1 || /manual|kettlebell|vektstang|rack|stativ|benk/i.test(cat + ' ' + text)) {
			if (!p.specs['Maksbelastning'] && !p.specs['Vekt']) {
				var cap = text.match(/(?:maksbelastning|kapasitet|maksvekt)[:\s]*(\d+)\s*kg/i);
				if (cap) p.specs['Maksbelastning'] = cap[1] + ' kg';
				else {
					var wvm = (p.name || '').match(/(\d+(?:[.,]\d+)?)\s*kg\b/i);
					if (wvm) p.specs['Vekt'] = wvm[1] + ' kg';
					else p.specs['Maksbelastning'] = '350 kg';
				}
			}
			if (!p.specs['Materiale']) p.specs['Materiale'] = 'Massivt stål';
			return p.specs;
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

	// Merchant domain resolution & avatars (Parity with Prototype & Gear Picker)
	var KNOWN_MERCHANT_DOMAINS = {
		'treningspartner': 'treningspartner.no',
		'gymgrossisten':   'gymgrossisten.no',
		'fjellsport':      'fjellsport.no',
		'sportmann':       'sportmann.no',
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

		return domain ? 'https://www.google.com/s2/favicons?domain=' + domain + '&sz=128' : null;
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

	function stockHtml(inStock, cls) {
		return '<span class="' + cls + ' ' + (inStock ? 'is-in-stock' : 'is-out-of-stock') + '" title="' + (inStock ? 'På lager' : 'Utsolgt') + '">' +
			'<span class="ge-m3-stock-dot"></span><span class="ge-m3-stock-label">' + (inStock ? 'På lager' : 'Utsolgt') + '</span>' +
		'</span>';
	}

	// Drawer inside list cards & overlay inside grid cards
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
			h += '<a href="' + escapeHtml(st.url || '#') + '" target="_blank" rel="noopener sponsored" aria-label="Kjøp hos ' + escapeHtml(st.shop) + ' for ' + formatPrice(st.price) + (st.inStock ? ', på lager' : ', utsolgt') + '" class="' + rowClass + '">' +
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
		var safeUrl = p.url || '#';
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
						'<a href="' + escapeHtml(safeUrl) + '" target="_blank" rel="noopener sponsored" class="ge-m3-grid-cta" aria-label="Se tilbud hos ' + escapeHtml(p.shop || 'butikk') + '">' +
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
		var safeUrl = p.url || '#';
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
						'<a href="' + escapeHtml(safeUrl) + '" target="_blank" rel="noopener sponsored" class="ge-m3-cta-btn ge-m3-btn ge-m3-btn--filled ge-m3-list-cta m3-sl">' +
							'Til butikk ' + ic('ext') +
						'</a>' +
					'</div>' +
				'</div>' +
			'</div>' +
			shopRowHtml(p, storeCount, isOpen, 'Klikk for å sammenligne forhandlere', true) +
			(isOpen && storeCount > 1 && p.stores && p.stores.length > 1 ? '<div class="ge-m3-list-drawer-wrap">' + renderStoresDrawer(p, false) + '</div>' : '') +
		'</div>';
	}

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
		var i, r;

		if (p.id && Number(p.id) > 0) {
			for (i = 0; i < recs.length; i++) {
				r = recs[i];
				if (r && Number(r.gearPostId) > 0 && Number(r.gearPostId) === Number(p.id)) {
					return r;
				}
			}
		}

		if (p.ean && String(p.ean).trim() !== '') {
			var targetEan = String(p.ean).trim();
			for (i = 0; i < recs.length; i++) {
				r = recs[i];
				if (r && r.ean && String(r.ean).trim() === targetEan) {
					return r;
				}
			}
		}

		if (typeof api.get === 'function') {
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
		var maxPrice = baseLowest;
		var hasExplicitBest = false;
		var i, st, pVal;

		for (i = 0; i < list.length; i++) {
			st = list[i];
			if (!st) continue;
			pVal = Number(st.price || 0);
			if (pVal > maxPrice) {
				maxPrice = pVal;
			}
			if (st.isBest) {
				hasExplicitBest = true;
			}
		}

		var markedStores = list.map(function (st, idx) {
			var isBest = hasExplicitBest
				? !!st.isBest
				: (idx === 0 && st.inStock !== false && Number(st.price || 0) === baseLowest);
			return Object.assign({}, st, { isBest: isBest });
		});

		return {
			maxPrice: maxPrice,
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
			{ shop: cleanShopName(p.shop) || 'Nettbutikk', price: p.currentPrice, inStock: p.inStock !== false, isBest: true, url: p.url || '#' }
		];
		var normalizedStores = stores.map(function (st) {
			return {
				shop: cleanShopName(st.shop) || 'Nettbutikk',
				price: Number(st.price || p.currentPrice || 0),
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
			Object.keys(p.specs).forEach(function (k) {
				var v = String(p.specs[k] || '').trim();
				if (!v) return;
				if (k === 'Kvalitet' && v === 'Testet og godkjent') return;
				if (k === 'Garanti' && v === 'Norsk forbrukergaranti') return;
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
			: '';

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
					'<a href="' + escapeHtml(bestStore.url || '#') + '" target="_blank" rel="noopener sponsored" class="ge-prod-modal-primary-cta ge-m3-btn ge-m3-btn--filled m3-sl">' +
						'<span>Gå til ' + escapeHtml(bestStore.shop) + '</span>' +
						ic('ext') +
					'</a>' +
				'</div>';
		} else {
			var storesRowsHtml = normalizedStores.map(function (st) {
				var isBest = !!st.isBest;
				var rowClass = 'ge-m3-ldrow ge-m3-ldrow-link' + (isBest ? ' is-best-deal' : '');
				return '<a href="' + escapeHtml(st.url || '#') + '" target="_blank" rel="noopener sponsored" aria-label="Kjøp hos ' + escapeHtml(st.shop) + ' for ' + formatPrice(st.price) + (st.inStock ? ', på lager' : ', utsolgt') + '" class="' + rowClass + '">' +
					(isBest ? '<span class="ge-m3-store-tag">Best pris</span>' : '') +
					'<span class="ge-m3-ldrow-name">' +
						renderMerchantLogoHtml(st.shop) +
						escapeHtml(st.shop) +
						'<span class="ge-m3-ldrow-dot ' + (st.inStock ? 'is-in-stock' : 'is-out-of-stock') + '" title="' + (st.inStock ? 'På lager' : 'Utsolgt') + '"></span>' +
						'<span class="ge-m3-sr-only">' + (st.inStock ? 'På lager' : 'Utsolgt') + '</span>' +
					'</span>' +
					'<span class="ge-m3-ldrow-right">' +
						'<span class="ge-m3-ldrow-price">' + formatPrice(st.price) + '</span>' +
						'<span class="ge-m3-store-btn ge-m3-btn ge-m3-btn--filled m3-sl" aria-hidden="true">Til butikk ' + ic('ext') + '</span>' +
					'</span>' +
				'</a>';
			}).join('');

			offerPanelHtml =
				'<div class="ge-prod-modal-multi-offers">' +
					'<div class="ge-prod-modal-stores-head">' +
						'<div>' +
							'<div class="ge-prod-modal-multi-price">' +
								'<span class="ge-prod-modal-multi-from">Fra ' + formatPrice(lowestPrice) + '</span>' +
								(save > 0 ? '<span class="ge-m3-savings-chip ge-savings-chip">Spar ' + formatPrice(save) + '</span>' : '') +
							'</div>' +
							'<p class="ge-prod-modal-stores-sub">Tilgjengelig hos ' + normalizedStores.length + ' butikker' +
								(maxPrice > lowestPrice ? ' (' + formatPrice(lowestPrice) + ' – ' + formatPrice(maxPrice) + ')' : '') +
							'</p>' +
						'</div>' +
					'</div>' +
					'<div class="ge-m3-ldrawer-rows ge-prod-modal-store-rows">' +
						storesRowsHtml +
					'</div>' +
				'</div>';
		}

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
				'</section>';
		}

		// Articles where product is featured (fysio/product-score or fysio/product-card)
		var articlesHtml = '';
		if (articles.length > 0) {
			articlesHtml =
				'<section class="ge-prod-modal-card ge-prod-modal-articles-card" aria-label="Omtalt på Fysionett">' +
					'<h3 class="ge-prod-modal-section-title">' +
						'<span class="material-symbols-outlined" aria-hidden="true">article</span>' +
						'<span>' + (articles.length > 1 ? 'Omtalt i artikler på Fysionett' : 'Omtalt på Fysionett') + '</span>' +
					'</h3>' +
					'<div class="ge-prod-modal-article-list">' +
						articles.map(function (art) {
							return '<a href="' + escapeHtml(art.url) + '" class="ge-prod-modal-article-link">' +
								'<span class="ge-prod-modal-article-main">' +
									'<span class="ge-prod-modal-article-tag">' + (art.hasScore ? 'Test' : 'Omtale') + '</span>' +
									(art.badge ? '<span class="ge-prod-modal-article-badge">' + escapeHtml(art.badge) + '</span>' : '') +
									'<span class="ge-prod-modal-article-title">' + escapeHtml(art.title) + '</span>' +
								'</span>' +
								'<span class="ge-prod-modal-article-cta">Les omtalen →</span>' +
							'</a>';
						}).join('') +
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

	function initPriceComparison() {
		var root = document.getElementById('fysionett-prissok-root');
		if (!root) return;

		root.classList.add('ge-m3-comp-wrapper');

		// 1. Parse feed data
		var rawData = root.getAttribute('data-feed');
		var products = fallbackData;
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
						'<a href="' + escapeHtml(p.url || '#') + '" target="_blank" rel="noopener sponsored" class="ge-m3-matrix-cta ge-m3-btn ge-m3-btn--filled m3-sl">' +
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
					'<a href="' + escapeHtml(p.url || '#') + '" target="_blank" rel="noopener sponsored" class="ge-m3-matrix-cta ge-m3-btn ge-m3-btn--tonal m3-sl">' +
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
						label: 'Pris: ' + formatKr(curMin) + '–' + formatKr(curMax),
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

	function bootAll() {
		initPriceComparison();
		initStandaloneSearchBars();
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
			normalizeFeedProducts([mapped]);
			var ctrl = getStandaloneModalController([mapped], DEFAULT_SEARCH_INDEX);
			return ctrl.open(mapped.id, [mapped], null, true, { hidePickerLink: hidePickerLink });
		}

		return false;
	}

	// Expose public API for integration and testing
	window.GearEnginePriceComparison = {
		DEPARTMENTS: DEPARTMENTS,
		inferDepartment: inferDepartment,
		normalizeSearchText: normalizeSearchText,
		scoreProductForQuery: scoreProductForQuery,
		scoreArticleForQuery: scoreArticleForQuery,
		matchGearPickerForProduct: matchGearPickerForProduct,
		resolveModalStoreMetrics: resolveModalStoreMetrics,
		trackSearchEvent: trackSearchEvent,
		getAntiFitNotes: getAntiFitNotes,
		QUICK_FILTER_DEFS: QUICK_FILTER_DEFS,
		init: bootAll,
		initStandaloneSearchBars: initStandaloneSearchBars,
		openProductModal: openPublicProductModal
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', bootAll);
	} else {
		bootAll();
	}
})();
