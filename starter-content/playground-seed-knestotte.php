<?php
/**
 * WP Playground seed: real knee-support products from the Addrevenue/Bandasjeshop
 * feed snapshot, so the knestotte picker can be tested without a live feed sync.
 *
 * Generated from the data-pipeline output; affiliate click URLs are replaced with
 * the shop's original product links (no affiliate keys in the repository).
 * Loaded automatically by blueprint.json via a runPHP step; idempotent.
 *
 * @package GearEngine
 */

defined( 'ABSPATH' ) || exit;

if ( get_option( 'gear_engine_playground_seeded_knestotte' ) ) {
	return;
}

$gear_engine_seed_products = array(
	array(
		'slug' => 'hengslet-knestotte-zk-x-s',
		'title' => 'Hengslet knestøtte | ZK-X - S',
		'price' => 1749.0,
		'regular_price' => 1999.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-med-hengsler-zk-x/?attribute_pa_storrelse=s',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/ZK-X_main-1-1.jpg',
		'description' => 'ZAMST® ZK-X hengslet knestøtte for korsbåndskader og generell stabilisering\nStabiliserer og forebygger moderate eller alvorlige fremre korsbåndskader, inkludert fremre korsbånd (ACL), MCL (leddbåndet på innsiden av kneet) og LCL (leddbåndet på utsiden av kneet). ACL-skader oppstår når leddbånd som støtter kneet strekkes eller rives på grunn av eksterne eller interne faktorer. ZK-X kan brukes for å forebygge en …',
	),
	array(
		'slug' => 'hengslet-knestotte-zk-x-m',
		'title' => 'Hengslet knestøtte | ZK-X - M',
		'price' => 1749.0,
		'regular_price' => 1999.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-med-hengsler-zk-x/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/ZK-X_main-1-1.jpg',
		'description' => 'ZAMST® ZK-X hengslet knestøtte for korsbåndskader og generell stabilisering\nStabiliserer og forebygger moderate eller alvorlige fremre korsbåndskader, inkludert fremre korsbånd (ACL), MCL (leddbåndet på innsiden av kneet) og LCL (leddbåndet på utsiden av kneet). ACL-skader oppstår når leddbånd som støtter kneet strekkes eller rives på grunn av eksterne eller interne faktorer. ZK-X kan brukes for å forebygge en …',
	),
	array(
		'slug' => 'hengslet-knestotte-zk-x-xxxxl',
		'title' => 'Hengslet knestøtte | ZK-X - XXXXL',
		'price' => 1749.0,
		'regular_price' => 1999.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-med-hengsler-zk-x/?attribute_pa_storrelse=xxxxl',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/ZK-X_main-1-1.jpg',
		'description' => 'ZAMST® ZK-X hengslet knestøtte for korsbåndskader og generell stabilisering\nStabiliserer og forebygger moderate eller alvorlige fremre korsbåndskader, inkludert fremre korsbånd (ACL), MCL (leddbåndet på innsiden av kneet) og LCL (leddbåndet på utsiden av kneet). ACL-skader oppstår når leddbånd som støtter kneet strekkes eller rives på grunn av eksterne eller interne faktorer. ZK-X kan brukes for å forebygge en …',
	),
	array(
		'slug' => 'knebandasje-jk-band-m',
		'title' => 'Knebandasje | JK Band - M',
		'price' => 369.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/knestropp-jk-band/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/jk-band_02_1.jpg',
		'description' => 'ZAMST® JK Band knebandasje for hopperkne og Osgood Schlatter\nReduserer belastningen under kneskålen.\nLindrer smerter fra betennelse ved Osgood Schlatter sykdom. Osgood Schlatter kjennetegnes av betennelse i området rett under kneet der senen fra kneskålen (patella-senen) fester seg til skinnebenet.\nDenne knebandasjen for hopperkne og Osgood Schlatter-kne kan brukes til mange forskjellige idretter, ettersom …',
	),
	array(
		'slug' => 'kneskalstotte-8360-m',
		'title' => 'Kneskålstøtte | 8360 - M',
		'price' => 1849.0,
		'regular_price' => 2099.0,
		'url' => 'https://bandasjeshop.no/shop/kneskalstotte-8360/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/Ottobock-Genu-Carezza-Patella-Stabilizer-8360-knaeskalsstoette.jpg',
		'description' => 'Ottobock Genu Carezza Patella Stabilizer 8360 kneskålstøtte\nStabiliserer kneskålen.\nReduserer feiljustering av kneskålen (patellar lateralisering ved trochlear dysplasi)\nLindrer trykket på kneskålen (petella).\nKan lindre smerter.\nEgnet for fremre knesmerter (patellofemoralt smertesyndrom/chondromalacia patellae), bruskskader på baksiden av kneskålen (kondropati patellae), slitasjegikt i kneskålen (retropatellar …',
	),
	array(
		'slug' => 'knestotte-8353-m',
		'title' => 'Knestøtte | 8353 - M',
		'price' => 3029.0,
		'regular_price' => 3799.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-8353/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/genu-direxa-wrap-around-ottobock-knaeskinne.jpg',
		'description' => 'Ottobock Genu Direxa 8353 knestøtte\nForbedrer nerve- og muskelfunksjonen (nevromuskulær) med målrettet kompresjon.\nFlater ut og stabiliserer kneleddet.\nStyrker balansen i kneleddet (propriosepsjon).\nStøtter forbindelsen mellom kroppens sanseinntrykk og dens motoriske funksjon (sensomotorikk).\nFremmer reduksjon av hevelser (ødem) og blodansamlinger (hematom).\nKan lindre smerter.\nEgnet for knesmerter fra svake …',
	),
	array(
		'slug' => 'knestotte-8353-l',
		'title' => 'Knestøtte | 8353 - L',
		'price' => 3029.0,
		'regular_price' => 3799.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-8353/?attribute_pa_storrelse=l',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/genu-direxa-wrap-around-ottobock-knaeskinne.jpg',
		'description' => 'Ottobock Genu Direxa 8353 knestøtte\nForbedrer nerve- og muskelfunksjonen (nevromuskulær) med målrettet kompresjon.\nFlater ut og stabiliserer kneleddet.\nStyrker balansen i kneleddet (propriosepsjon).\nStøtter forbindelsen mellom kroppens sanseinntrykk og dens motoriske funksjon (sensomotorikk).\nFremmer reduksjon av hevelser (ødem) og blodansamlinger (hematom).\nKan lindre smerter.\nEgnet for knesmerter fra svake …',
	),
	array(
		'slug' => 'knestotte-ek-1-m',
		'title' => 'Knestøtte | EK-1 - M',
		'price' => 529.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-ek-1/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/ek-1_01.jpg',
		'description' => 'ZAMST® EK-1 neopren knestøtte\nStabiliserer den mediale (indre) og laterale (ytre) delen av kneet lett mot vridning og skade.\nKan brukes som en superlett knestøtte (kneortose) til daglig bruk. Hvis du vil ha en sterkere knebandasje, ta en titt på EK-3 og EK-5 . For korsbånd- og meniskskader anbefaler vi for eksempel ZK-7 eller ZK-X .\nLindrer generelle knesmerter gjennom kompresjon.\nProduktinformasjon\nBalansert …',
	),
	array(
		'slug' => 'knestotte-ek-3-m',
		'title' => 'Knestøtte | EK-3 - M',
		'price' => 479.0,
		'regular_price' => 929.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-ek-3/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/ek-3_01.jpg',
		'description' => 'ZAMST® EK-3 knestøtte – Perfekt støtte for aktive hverdager\nForestill deg å kunne bevege deg fritt og trygt, enten du er på jobb, går tur eller trener lett – uten at knesmertene stopper deg. Med ZAMST® EK-3 knestøtte fra Japan får du nettopp dette: en lett-moderat støtte som beskytter kneet mot skader samtidig som den gir komfort hele dagen.\nInnovativ støtte med innsydde skinner\nEK-3 kombinerer komfort og avansert …',
	),
	array(
		'slug' => 'knestotte-ek-5-m',
		'title' => 'Knestøtte | EK-5 - M',
		'price' => 899.0,
		'regular_price' => 1099.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-ek-5/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/ek-5_01.jpg',
		'description' => 'ZAMST® EK-5 neopren knebandasje for meniskskader med skinner\nVelegnet for meniskskader\nGod stabilisering av den mediale (indre) og laterale (ytre) delen av kneet, mot vridning og skader.\nKan brukes som moderat knestøtte i dagliglivet ved generelle knesmerter eller f.eks. ligamentskader. Modellen støtter sideledbåndene på utsiden og innsiden av kneet. Ved korsbånd- og meniskskader anbefaler vi f.eks. ZK-7 eller ZK-X …',
	),
	array(
		'slug' => 'knestotte-jk-1-m',
		'title' => 'Knestøtte | JK-1 - M',
		'price' => 649.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-jk-1/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/jk-1_01.jpg',
		'description' => 'ZAMST® JK-1 knebandasje for hopperkne og generelle knesmerter\nReduserer belastningen under kneskålen og er spesielt bra for hopperkne.\nLindrer smerte og stabiliserer patellofemoralt syndrom (fremre knesmerter).\nDenne knebandasjen for hopperkne er også bra for generelle knesmerter, da utformingen gir stabilisering og kompresjon rundt kneet.\nProduktinformasjon\nPresist innsydd PT-pute som absorberer og reduserer …',
	),
	array(
		'slug' => 'knestotte-jk-2-m',
		'title' => 'Knestøtte | JK-2 - M',
		'price' => 1079.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-jk-2/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/jk-2_01.jpg',
		'description' => 'ZAMST® JK-2 Knestøtte for Osgood Schlatter og hopperkne\nPresis kompresjon under kneskålen, noe som reduserer belastningen og er spesielt bra for hopperkne.\nLindrer smerte og stabiliserer patellofemoralt syndrom (fremre knesmerter).\nProduktinformasjon\nHalvsirkelformet kneskålpute, som sammen med borrelåsen på låret støtter kneskålen skånsomt og presist og reduserer belastningen.\nUnik dobbel borrelåsstopp som gir …',
	),
	array(
		'slug' => 'knestotte-med-hengsler-40702-m',
		'title' => 'Knestøtte med hengsler | 40702 - M',
		'price' => 1849.0,
		'regular_price' => 2299.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-med-hengsler-40702/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/Knaebind-med-haengsler-40702-5.jpg',
		'description' => 'Hengslet kneortose | 40702\nDenne moderne sportsortosen gir aktive mennesker en sikker stabilisering av kneleddet. Selv om denne knebandasjen kan kalles knebandasje, knestøtte eller kneortose, har bandasjen den samme stabiliserende og støttende effekten. Bandasjen styrer kneskålen pålitelig med en silikonring, og reduserer dermed trykket på kneskålen. De tre ekstra stroppene forsterker ortosens stabiliserende effekt …',
	),
	array(
		'slug' => 'knestotte-med-hengsler-50k90-hoyre-m',
		'title' => 'Knestøtte med hengsler | 50K90 - Høyre, M',
		'price' => 3279.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-med-hengsler-50k90/?attribute_pa_kne=hoyre&attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/Ottobock-Agilium-Softfit-50K90-knaestoette.jpg',
		'description' => 'Ottobock Agilium Softfit 50K90 knestøtte\nReduserer risikoen for vridning og skader på kneet.\nDen flater ut kneleddet (medialt og lateralt).\nReduserer ustabilitet i ekstreme stillinger (varus og valgus).\nForbedrer bevegeligheten.\nKan lindre smerter.\nEgnet for slitasjegikt i kneet (medial eller lateral).\nProduktinformasjon\nGod passform uten å skli ut  takket være den innovative materialkombinasjonen.\nDesignet basert …',
	),
	array(
		'slug' => 'knestotte-med-hengsler-50k90-venstre-l',
		'title' => 'Knestøtte med hengsler | 50K90 - Venstre, L',
		'price' => 3279.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-med-hengsler-50k90/?attribute_pa_kne=venstre&attribute_pa_storrelse=l',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/Ottobock-Agilium-Softfit-50K90-knaestoette.jpg',
		'description' => 'Ottobock Agilium Softfit 50K90 knestøtte\nReduserer risikoen for vridning og skader på kneet.\nDen flater ut kneleddet (medialt og lateralt).\nReduserer ustabilitet i ekstreme stillinger (varus og valgus).\nForbedrer bevegeligheten.\nKan lindre smerter.\nEgnet for slitasjegikt i kneet (medial eller lateral).\nProduktinformasjon\nGod passform uten å skli ut  takket være den innovative materialkombinasjonen.\nDesignet basert …',
	),
	array(
		'slug' => 'knestotte-med-stalfjaerer-170xt-m',
		'title' => 'Knestøtte med stålfjærer | 170XT - M',
		'price' => 899.0,
		'regular_price' => 1299.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-med-stalfjaerer-170xt/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/knaebandage_med_staalfjedre_ny-1.png',
		'description' => 'Knestøtten brukes til\nStøtte av kneet ved mindre eller moderate forstuinger og vridninger.\nRedusere smerter i kneet under idrett.\nProblemer med menisken.\nRedusere hevelse.\nStøtte kneet når det er en følelse av ustabilitet i leddet.\nProduktet kjennetegnes spesielt ved\nÅ være laget av 3-lags vevd materiale som ganske enkelt gir utmerket komfort.\nGi kompresjon slik at musklene rundt kneet styrkes så mye som …',
	),
	array(
		'slug' => 'knestotte-rk-1-hoyre-m',
		'title' => 'Knestøtte | RK-1 - Høyre, M',
		'price' => 1049.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-rk-1/?attribute_pa_kne=hoyre&attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/rk-1_01.jpg',
		'description' => 'ZAMST® RK-1 knestøtte for løperkne\nBegrens innadrotasjon av underbenet, som mange løpere lider av. Vanligvis kjent som løperkne, oppstår en alvorlig brennende smerte på utsiden av kneet under løping. Smerten oppstår når kneet er bøyd i 30 grader.\nReduserer belastningen på den laterale delen av kneet for løpere. Det laterale aspektet av kneet er utsiden av kneet, som ofte påvirkes av overbelastningsskaden …',
	),
	array(
		'slug' => 'knestotte-rk-1-venstre-s',
		'title' => 'Knestøtte | RK-1 - Venstre, S',
		'price' => 1049.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-rk-1/?attribute_pa_kne=venstre&attribute_pa_storrelse=s',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/rk-1_01.jpg',
		'description' => 'ZAMST® RK-1 knestøtte for løperkne\nBegrens innadrotasjon av underbenet, som mange løpere lider av. Vanligvis kjent som løperkne, oppstår en alvorlig brennende smerte på utsiden av kneet under løping. Smerten oppstår når kneet er bøyd i 30 grader.\nReduserer belastningen på den laterale delen av kneet for løpere. Det laterale aspektet av kneet er utsiden av kneet, som ofte påvirkes av overbelastningsskaden …',
	),
	array(
		'slug' => 'knestotte-rk-1-plus',
		'title' => 'Knestøtte | RK-1 Plus',
		'price' => 1179.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-rk-1-plus/?attribute_pa_kne=hoyre&attribute_pa_storrelse=xl&attribute_pa_countryorigin=cn',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/ZAMST®-RK-1-Plus-knaebind-til-loeberknae-3.jpg',
		'description' => 'ZAMST® RK-1 Plus knestøtte for løperkne (Runner\'s Knee)\nBegrenser bevegelsen som øker belastningen på utsiden av kneet og gir støtte til kneet under løping. Dette er ofte kjent som løperkne, der en kraftig brennende smerte på utsiden av kneet oppstår under løping.\nI tillegg til løperkne kan modellen også brukes til å avlaste belastningen på innsiden av kneet. Hvis du vil bruke knebindet til dette, må du kjøpe …',
	),
	array(
		'slug' => 'knestotte-standard-40701-m',
		'title' => 'Knestøtte – standard | 40701 - M',
		'price' => 899.0,
		'regular_price' => 1199.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-standard-40701/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/Knaebind-Standard-40701-5.jpg',
		'description' => 'Knestøtte – standard | 40701\nKnestøtte – standard fra Orthoteh er laget av et lett, pustende og elastisk materiale som sikrer god stabilisering av kneet. Den anatomisk formede utskjæringen for kneskålen gir god støtte slik at knebandasjen ikke glir ned og gir stabilitet og komfort.\nKnebandasjen har fire flate elastiske elementer – to på hver side av kneet – for å støtte leddbåndene. Det hele holdes på plass av to …',
	),
	array(
		'slug' => 'knestotte-sterk-40703-m',
		'title' => 'Knestøtte – sterk | 40703 - M',
		'price' => 1099.0,
		'regular_price' => 1499.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-sterk-40703/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/Knaebind-Staerk-40703.jpg',
		'description' => 'Knebandasje – sterk | 40703\nDenne bandasjen er bra for:\nStøtte av kneet ved mindre eller moderate forstuinger og vridninger.\nRedusere smerter i kneet under idrett.\nProblemer med menisken.\nRedusere hevelse.\nStøtte kneet når det er en følelse av ustabilitet i leddet.\nProduktinformasjon\nStabilisering av leddbåndene\nKan åpnes helt opp for å tilpasse seg benet\nLett, pustende og fleksibelt materiale\nPolstret ring rundt …',
	),
	array(
		'slug' => 'knestotte-zk-motion-m',
		'title' => 'Knestøtte | ZK Motion - M',
		'price' => 1499.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-zk-motion/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/11/s_main_ZK_Motion-1024x1024-1.jpg',
		'description' => 'Vi introduserer ZAMST ZK-MOTION Knee Brace, en revolusjonerende knebrace som på en mesterlig måte balanserer støtte og mobilitet. Dette produktet er nøye laget av en blanding av nylon, polyester, elastan og andre fibre, kombinert med syntetisk gummi, polyuretan, kloropren, nylon og silikon, noe som sikrer både styrke og fleksibilitet.\nKjernen i designet er Zamst Hybrid Knit Technology, som inneholder et slitesterkt …',
	),
	array(
		'slug' => 'knestotte-zk-protect-m',
		'title' => 'Knestøtte | ZK Protect - M',
		'price' => 1499.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/knestotte-zk-beskytt/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/11/s_main_ZK_Protect.jpg',
		'description' => 'Vi introduserer ZAMST ZK-PROTECT - Din ultimate knestøtte\nTrenger du robust og pålitelig knestøtte som tåler kravene til en aktiv livsstil? Da trenger du ikke lete lenger, fordi ZAMST ZK-PROTECT er her for å gi deg den sterkeste støtten for å forhindre side- og frontbevegelser og sikre at du holder deg på toppen av spillet.\nUovertruffen materialer: ZAMST ZK-PROTECT er konstruert med presisjon og bruker en …',
	),
	array(
		'slug' => 'knestrompe-29k193-s',
		'title' => 'Knestrømpe | 29K193 - XS/S',
		'price' => 449.0,
		'regular_price' => 549.0,
		'url' => 'https://bandasjeshop.no/shop/knestrompe-29k193/?attribute_pa_storrelse=xs-s',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/Ottobock-Suspension-Sleeve-29K193-knaestroempe-4.jpg',
		'description' => 'Ottobock Suspension Sleeve 29K193 knestrømpe\nBrukes under knestøtten eller knebandasjen, øker komforten og beskytter huden.\nReduserer slitasje og forhindrer utslett på huden.\nProduktinformasjon\nUnikt mykt materiale som holder seg på plass.\nTåler maskinvask.\nKnesokken kan brukes med alle våre knebandasjer og kneskinner. Følgende modeller vil knesokken være ekstra egnet til:   8353 , ZK-X og ZK-7 Om Ottobock\nI mer enn …',
	),
	array(
		'slug' => 'knestropp-for-hoppers-kne-40202',
		'title' => 'Knestropp for hoppers kne | 40202',
		'price' => 399.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/knestropp-for-hoppers-kne-40202/',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/05/Knaestrop-til-Springerknae-40202.jpg',
		'description' => 'Oppdag hvordan knestroppen for hopperkne kan revolusjonere din hverdag\nForestill deg at du endelig kan bevege deg uten den konstante smerten fra hopperkne eller Osgood-Schlatter. Med Orthoteh sin knestropp får du en presis støtte som avlaster trykket på senen under kneskålen, samtidig som den følger med i alle dine bevegelser – enten du løper, hopper eller trener styrke.\nHvordan fungerer knestroppen?\nDen anatomisk …',
	),
	array(
		'slug' => 'komfort-knestotte-40201-m',
		'title' => 'Komfort knestøtte | 40201 - M',
		'price' => 349.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/komfort-knestotte-40201/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2024/01/ortopedichna-nakolenka-komfort-orthoteh-40201.webp',
		'description' => 'Egenskaper:\nPatellastabiliserende ring for optimal stabilitet\nElastisk og pustende materiale for komfort\nIndividuell justering for skreddersydd passform\nIdeell for tilstander som patellofemoral artritt, gonartrose og bløtvevsskader\nFordeler:\nReduserer smerte og ubehag\nForbedrer bevegelighet og velvære\nKomfortabel for daglig bruk og sport\nLett og pustende design for bedre ventilasjon\nOm Merket: Orthoteh er kjent for …',
	),
	array(
		'slug' => 'patella-stotte-8320n-hoyre-m',
		'title' => 'Patella-støtte | 8320N - Høyre, M',
		'price' => 3079.0,
		'regular_price' => 3599.0,
		'url' => 'https://bandasjeshop.no/shop/patella-stotte-8320n/?attribute_pa_kne=hoyre&attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2023/10/Ottobock-Patelle-Pro-8320N-knaeskalsstoette-1.webp',
		'description' => 'Ottobock Patelle Pro 8320N kneskålstøtte\nJusterer kneskålen (patella) dynamisk i den aktuelle fleksjonsvinkelen.\nReduserer skjev trekkraft av patella (patellar lateralisering).\nAvlaster trykket på kneskålen.\nAvlaster kneleddet og aktiverer musklene.\nStyrker balansen i kneleddet (propriosepsjon).\nStøtter sammenhengen mellom kroppens sanseinntrykk og dens motoriske ferdigheter (sansemotorisk).\nFremmer reduksjon av …',
	),
	array(
		'slug' => 'slank-knebandasje-filmista-m',
		'title' => 'Slank knebandasje | FILMISTA - M',
		'price' => 619.0,
		'regular_price' => 0.0,
		'url' => 'https://bandasjeshop.no/shop/slank-knebandasje-filmista/?attribute_pa_storrelse=m',
		'image' => 'https://bandasjeshop.no/wp-content/uploads/2024/03/FILMISTA-KNEE-Hero-Shot-reversed-.jpg',
		'description' => 'Konstruert med en blanding av elastan, nylon, polyester og polyuretan, sikrer denne knebeskyttelsen en presis passform som er skreddersydd for kneets konturer. Den innovative F.S.-teknologien bruker ultratynne polyuretanfilmer, noe som gir en støttende men knapt merkbar følelse.\nSi farvel til ubehag med det sømløse designet på baksiden av kneet, som gir en tettsittende og behagelig passform gjennom hele bruket. …',
	),
);

foreach ( $gear_engine_seed_products as $gear_engine_seed ) {
	$gear_engine_post_id = wp_insert_post(
		array(
			'post_type'    => 'exercise_gear',
			'post_status'  => 'publish',
			'post_title'   => $gear_engine_seed['title'],
			'post_name'    => $gear_engine_seed['slug'],
			'post_excerpt' => $gear_engine_seed['description'],
			'post_content' => $gear_engine_seed['description'],
		),
		true
	);
	if ( ! $gear_engine_post_id || is_wp_error( $gear_engine_post_id ) ) {
		continue;
	}
	update_post_meta( $gear_engine_post_id, '_product_ean', 'playground-' . $gear_engine_seed['slug'] );
	update_post_meta( $gear_engine_post_id, '_affiliate_price', (float) $gear_engine_seed['price'] );
	update_post_meta( $gear_engine_post_id, '_regular_price', (float) $gear_engine_seed['regular_price'] );
	update_post_meta( $gear_engine_post_id, '_in_stock', '1' );
	update_post_meta( $gear_engine_post_id, '_affiliate_url', esc_url_raw( $gear_engine_seed['url'] ) );
	update_post_meta( $gear_engine_post_id, '_merchant_name', 'Bandasjeshop' );
	update_post_meta( $gear_engine_post_id, '_product_image_url', esc_url_raw( $gear_engine_seed['image'] ) );
	update_post_meta( $gear_engine_post_id, '_currency', 'kr' );
	update_post_meta( $gear_engine_post_id, '_last_synced', time() );
}

$gear_engine_seed_pages = array(
	array(
		'post_title'   => 'Knestøtte-velger (test)',
		'post_name'    => 'knestotte-velger-test',
		'post_content' => '[gear_engine_gear_picker type="knestotte"]',
	),
	array(
		'post_title'   => 'Utstyrsvelgere (test)',
		'post_name'    => 'utstyrsvelgere-test',
		'post_content' => '[gear_engine_gear_picker_hub]',
	),
);
foreach ( $gear_engine_seed_pages as $gear_engine_page ) {
	if ( get_page_by_path( $gear_engine_page['post_name'] ) ) {
		continue;
	}
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $gear_engine_page['post_title'],
			'post_name'    => $gear_engine_page['post_name'],
			'post_content' => $gear_engine_page['post_content'],
		),
		true
	);
}

if ( class_exists( 'Gear_Engine_Gear_Picker' ) ) {
	Gear_Engine_Gear_Picker::flush_cache();
}

update_option( 'gear_engine_playground_seeded_knestotte', 1, false );
