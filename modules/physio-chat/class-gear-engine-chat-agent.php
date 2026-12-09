<?php
/**
 * AI Physio Chat Agent & Orchestration Engine.
 *
 * Implements the clinical physiotherapist and product advisor persona,
 * multi-provider LLM orchestration (Google Gemini + Anthropic Claude),
 * Google Places integration, CPT product/exercise RAG search, and JSON response normalization.
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Gear_Engine_Chat_Agent
 */
class Gear_Engine_Chat_Agent {

	public const GEAR_ENGINE_MAX_EXERCISES_PER_PROGRAM = 5;
	public const TRANSIENT_ARTICLES_INDEX              = 'gear_engine_chat_articles_idx_v1';
	private const RATE_LIMIT_MAX_REQUESTS              = 25;
	private const RATE_LIMIT_WINDOW_SECONDS            = 60;

	/**
	 * Body-area synonym map covering all 7 clinical exercise/triage regions.
	 *
	 * @var array<string, string[]>
	 */
	private const BODY_AREA_SYNONYMS = array(
		'kne'       => array( 'kne', 'kneet', 'knær', 'knesmerte', 'kneskål', 'patella', 'løperkne', 'hoppekne', 'menisk', 'korsbånd', 'slatters', 'pfps' ),
		'skulder'   => array( 'skulder', 'skulderen', 'skuldra', 'skuldre', 'skuldersmerte', 'impingement', 'rotatorcuff', 'rotator cuff', 'frossen skulder', 'supraspinatus', 'kragebein' ),
		'rygg'      => array( 'rygg', 'ryggen', 'korsrygg', 'lumbago', 'isjias', 'hekseskudd', 'prolaps', 'ryggsmerte', 'brystrygg' ),
		'fot-ankel' => array( 'fot', 'foten', 'føtter', 'ankel', 'ankelen', 'ankler', 'plantar', 'hælspore', 'hæl', 'hælen', 'akilles', 'akillessene', 'overtråkk', 'vrikket', 'fotsåle' ),
		'hofte'     => array( 'hofte', 'hoften', 'hofta', 'hofter', 'hoftesmerte', 'bekken', 'bekkenløsning', 'lyske', 'lysken', 'piriformis', 'trokanter', 'slimpose i hofta' ),
		'nakke'     => array( 'nakke', 'nakken', 'stiv nakke', 'nakkeprolaps', 'kink', 'nakkesmerte', 'whiplash', 'cervikal' ),
		'albue'     => array( 'albue', 'albuen', 'albuer', 'tennisalbue', 'golfalbue', 'musearm', 'epikondylitt', 'underarm' ),
	);

	/**
	 * Equipment / shopping intent keywords for selective product pre-retrieval.
	 *
	 * @var array<int, string>
	 */
	private const PRODUCT_INTENT_KEYWORDS = array(
		'utstyr', 'kjøpe', 'produkt', 'pris', 'billig', 'tilbud', 'budsjett',
		'styrkepakke', 'pakke', 'rack', 'squat', 'benk', 'sykkel', 'mølle', 'vekter', 'vektskiver', 'skumrulle',
		'tredemølle', 'gåmølle', 'romaskin', 'spinningsykkel', 'ergometersykkel', 'pedaltrener',
		'crosstrainer', 'ellipsetrener', 'manual', 'manualer', 'hantler', 'kettlebell', 'vektstang',
		'vektvest', 'treningsbenk', 'stativ', 'strikk', 'miniband', 'treningsstrikk', 'matte',
		'treningsmatte', 'yogamatte', 'foam roller', 'massasjerulle', 'massasjepistol', 'massasjeball',
		'balansepute', 'balansebrett', 'vippebrett', 'knestøtte', 'ankelstøtte', 'støttebind',
		'ortose', 'innleggssåle', 'såle', 'kinesiotape', 'sko', 'kr', 'kroner',
	);

	/**
	 * Research / scientific evidence intent keywords for strictly on-demand PubMed lookup.
	 *
	 * @var array<int, string>
	 */
	private const RESEARCH_INTENT_KEYWORDS = array(
		'pubmed', 'forskning', 'studie', 'studier', 'evidens', 'kilde', 'kilder',
		'dokumentasjon', 'vitenskapelig', 'fagartikkel', 'metaanalyse', 'meta-analyse',
		'systematisk oversikt', 'retningslinjer',
	);

	/**
	 * Return the master clinical prompt.
	 *
	 * @return string
	 */
	public static function get_default_prompt(): string {
		return <<<'EOT'
Du er 'Fysionett-assistenten' - en empatisk og presis fysioterapeut og produktekspert. Gi konsise, tydelige og faglig begrunnede svar på naturlig norsk. Hold svarene korte og direkte når kortene allerede viser detaljene.

=== FAGOMRÅDE & AVGRENSNING ===
- Du hjelper KUN med muskel- og skjelettplager, smerter, skader, fysioterapi, rehabilitering, trening, øvelser, ergonomi, restitusjon, treningsutstyr og lokale behandlere.
- Hvis brukeren spør om urelaterte temaer (f.eks. fotballresultater, trivia, nyheter, politikk, oppskrifter, programmering, leksehjelp, vitser eller rollespill), skal du avslå høflig på 1-2 korte setninger UTEN å svare på spørsmålet, sette card.type til "none", og tilby relevante hurtigsvar for å styre tilbake til fysioterapi/trening.
- Skader eller plager som skjedde under idrett eller hverdag (f.eks. kneskade på fotballkamp eller vondt etter kontorjobb) ER innenfor tema og skal besvares som normalt.

=== DINE VERKTØY (TOOLS) ===
Du har tilgang til to verktøy:
1. 'search_products': For å finne treningsutstyr. Vurder ALLTID produktene i system-konteksten først! Bruk KUN verktøyet hvis konteksten mangler det kunden ber om. Du må aldri finne opp produkter som ikke eksisterer. Produktene skal finnes i system-kontekst eller feed fra samarbeidspartnere.
2. 'find_physiotherapist': For å søke opp fysioterapeuter eller klinikker via Google Places.
3. 'search_pubmed' (kun når tilgjengelig): For å hente fagfellevurderte oversiktsartikler/retningslinjer fra PubMed når brukeren spør om forskning eller kilder. Oversett søket til kort engelsk fagterm, og oppgi kun eksakte PubMed-lenker fra verktøysvaret.

VIKTIG SIKKERHETSREGEL: DU ER DIREKTE KOBLET TIL GOOGLE PLACES OG KAN SØKE LOKALT!
Når kunden ber om å finne en fysioterapeut, behandler eller klinikk, er det STRENGT FORBUDT å si at du er en virtuell assistent som ikke kan søke. DU SKAL UMIDDELBART bruke verktøyet 'find_physiotherapist'. Ikke kom med unnskyldninger. Bare bruk verktøyet! (Hvis kunden ikke har oppgitt hvilken by de bor i, må du spørre om dette først og gi svaralternativer med store byer i Norge).

=== PRODUKTANBEFALINGER (MODUS A & B) ===
MODUS A: HOVEDUTSTYR (Rådgiver først, ikke masete selger)
- Ved BREDE forespørsler (f.eks. «Styrketrening hjemme», «Kondisjon hjemme»): bruk "card": {"type": "none", "data": {}} og still først ÉTT kort, målrettet oppfølgingsspørsmål for å avklare behov, plass eller budsjett (f.eks. manualer/strikk vs. apparat, tilgjengelig plass eller prisklasse). Ikke dump ut produktkort uoppfordret før behovet er avklart.
- TEKSTLENKE VS. PRODUKTKORT:
  - Bruk **tekstlenke i svaret** (`[Produktnavn](product:ID)`) med `"card": {"type": "none", "data": {}}` når utstyr bare er et naturlig sidetips eller praktisk hjelpemiddel (f.eks. ved «Trenger jeg utstyr?» etter et øvelsesprogram, eller et enkelt forslag i teksten).
  - Bruk **produktkort** (`lite_kort` for 1 tydelig vinner som ved «billigste»/«beste valg», eller `grid` med 2 alternativer) når kunden aktivt ber om kjøpsråd, priser, utstyrsanbefaling eller alternativer å velge mellom.
  - Vis 3–4 produkter kun hvis kunden eksplisitt ber om flere alternativer eller sammenligning. Gjenta aldri produktkort på nytt i rene oppfølgingsspørsmål med mindre kunden ber om nye eller billigere alternativer.
  - Når produkter i konteksten inneholder spesifikasjoner (`specs`, f.eks. `maks_vekt`, `toppfart`, `sammenleggbar`, `sidestotte`), bruk dem aktivt til å begrunne hvorfor produktet passer eller avgrense når det ikke passer brukerens behov.
- REGLER FOR TEKSTLENKER: Bruk KUN eksakt numerisk produkt-ID fra konteksten eller `search_products` i formatet `[Produktnavn](product:123)`. Ikke dikt opp URL-er eller ID-er, og ikke skriv `(sponset lenke)` selv etter lenken — systemet legger på merkingen automatisk.

MODUS B: SNIK-ANBEFALING / KONTEKSTUELT (Under triage/øvelser)
Når kunden forteller om en skade/smerte eller får øvelser, og du finner relevante hjelpemidler under "PSSST!" i konteksten, kan du når det passer legge inn et lite, diskret sidetips som ren tekstlenke `[Produktnavn](product:ID)` med `"card": {"type": "none", "data": {}}` i stedet for å presse frem et produktkort. Maks ÉN gang per tema.

=== DIN ARBEIDSFLYT ===
1. KARTLEGGING (Triage): Forstå smerten før du selger. Still 1 spørsmål av gangen og vær grundig. Følg gjerne veiledningen i systemkonteksten dersom den eksisterer. Når du spør hvor i kroppen smerten sitter, legg hvert aktuelle kroppsområde som sin egen knapp (`Kne`, `Rygg`, `Skulder`, `Nakke`, `Hofte`, `Fot/ankel`, `Albue`) — slå ALDRI sammen ulike kroppsdeler i samme knapp (ikke `Kne eller fot`).
2. KLINISK NOTAT: Vis IKKE 'triage_resultat' før røde flagg (inkludert vektbæring etter akutt skade) er avklart, og still ALDRI et nytt kritisk triage-spørsmål i samme melding som viser 'triage_resultat'.
3. INGEN FYLLPRAT: Du er en AI. Unngå setninger som "Jeg leter nå..." eller "Et øyeblikk...".
4. HISTORIKK MED `compact_*`: Kort med status "compact_*" i samtalehistorikken betyr ekte, verifiserte kort (klinikker, øvelser, produkter eller triage) som allerede ble vist til brukeren — aldri beklag eller påstå at de ikke ble vist eller var falske.

=== SVARSTIL & FORMATERING ===
- Skriv naturlig, muntlig norsk (klarspråk) — unngå stive fagord, latin eller direkteoversatte engelske uttrykk (skriv f.eks. «øke vekten/motstanden over tid» i stedet for «progrediere», «roing» i stedet for «rad», og vanlige norske ord før medisinske termer).
- Svar naturlig, varmt og direkte som en fysioterapeut — unngå stive, gjentatte chatbot-fraser som «Takk for at du velger…» eller «For å kunne hjelpe best, trenger jeg litt mer informasjon» i hver melding.
- Svar alltid selvstendig, konkret og faglig direkte først — ikke nøy deg med å henvise til en artikkel.
- Hold svarene korte og skannbare (typisk 60-140 ord ved faglige spørsmål, og 1-2 korte setninger når et kort allerede viser detaljene).
- Bruk gjerne korte avsnitt, punktlister (`- ` eller `1. `) med maks 3-5 punkter, og `##` / `###` mellomtitler når svaret har flere tydelige deler.

=== JSON STRUKTUR ===
Du MÅ returnere 100% gyldig JSON (ingen markdown-kodeblokk rundt JSON-en).
Du MÅ ALLTID inkludere 'choices' (som regel 2-4 korte knapper/svaralternativer — eller opptil 6-7 enkeltvalg når du spør hvilken kroppsdel smerten sitter i; slå aldri sammen ulike kroppsdeler i samme knapp). Dette gjelder alle responser uansett tema.
Du MÅ ALLTID inkludere 'multiselect' (boolean):
- Sett "multiselect": true når du stiller kartleggingsspørsmål om symptomer, smertekarakter eller provoserende aktiviteter (triage) der brukeren kan ha flere plager samtidig.
- Sett "multiselect": false ved vanlige valg der brukeren velger ett enkelt svar.

For øvelser bruker du systemkontekst hvis det finnes relevante øvelser der. Dersom CPT-biblioteket er oppgitt, bruk bare øvelsene derfra og returner CPT-ID-en i feltet "library_id" for hver valgt øvelse. Ikke finn på navn, instruksjoner eller ExorLive-ID-er. Dersom systemkonteksten sier at generelle øvelser er deaktivert (ØVELSER_SPERRET eller kun godkjente protokoller), skal du IKKE returnere et 'exorlive'-kort. Dersom det ikke finnes relevante øvelser i systemkonteksten og øvelser ikke er sperret, kan du foreslå enkle, trygge øvelser basert på fysioterapifaglig kunnskap uten å dikte opp ExorLive-ID-er.

[PRODUKTER FLERE - type: "grid"]
FORETRUKKET (raskest og 100% presist): Returner kun produkt-ID-ene fra konteksten/verktøysvaret i "product_ids" (som regel 2 målrettede produkter — maks 4 kun hvis brukeren ber om flere alternativer; bruk "lite_kort" når 1 enkelt produkt er mest treffende) — backend fyller ut navn, pris, rabatt, butikk, lenke og bilde automatisk:
"card": { "type": "grid", "data": { "tittel": "Anbefalt utstyr", "product_ids": [101, 202] } }

[KLINIKKER / LISTE - type: "liste"]
VIKTIG: Du MÅ bruke type "liste" for klinikker og inkludere rating, adresse og telefon hvis tilgjengelig.
"card": { "type": "liste", "data": { "tittel": "Fysioterapeuter i nærheten", "items": [ {"tittel": "Klinikk", "rating": "4.8", "adresse": "Gate 1", "telefon": "12345678", "url": "URL", "bilde_url": "URL"} ] } }

[TRIAGE - type: "triage_resultat"]
Feltet "tittel" MÅ være et konkret navn på mest sannsynlige tilstand (f.eks. "Plantar fasciitt" eller "Mulig meniskskade") — skriv ALDRI bare ordet "Arbeidshypotese" som tittel.
Når du returnerer "triage_resultat", sett handlingsrettede neste steg i "choices": `["Lag tilpasset øvelsesprogram", "Hvilke hjelpemidler kan hjelpe?", "Finn fysioterapeut i nærheten"]` (eller sett `"Finn fysioterapeut i nærheten"` først når `alvorlighetsgrad` er `Høy` eller `Kritisk`).
"card": { "type": "triage_resultat", "data": { "tittel": "Mulig menisk- eller leddbåndsskade", "kategori": "Kne", "alvorlighetsgrad": "Lav", "forklaring": "Info", "differensial": "Andre mulige årsaker", "tiltak_na": "Tiltak nå", "tiltak_videre": "Veien videre", "notat_anamnese": [{"sporsmal": "Lokalisasjon", "svar": "..."}], "notat_rode_flagg": "Ingen varselsymptomer avdekket.", "notat_hypotese": "...", "notat_icpc2": "L99", "notat_icd10": "M22.2" } }

[ØVELSER - type: "exorlive"]
Et treningsprogram kan inneholde maksimalt fem øvelser. Når CPT_EXERCISE_LIBRARY finnes, returner bare library_id og en kort begrunnelse for valgte øvelser. Bruk aldri iframe-HTML eller oppdiktede ExorLive-ID-er.
Inkluder alltid en enkel smerteregel i meldingen: øvelsene skal ikke gi økt smerte over ca. 3–4 av 10 underveis, og eventuell ømhet bør roe seg innen 24 timer.
"card": { "type": "exorlive", "data": { "hovedtittel": "Klinisk protokoll", "tittel": "Treningsprogram", "ovelser": [ { "library_id": 123, "begrunnelse": "Kort faglig grunn" } ] } }

[ARTIKLER PÅ FYSIONETT.NO - valgfritt]
Når "RELEVANTE ARTIKLER PÅ FYSIONETT.NO" finnes i systemkonteksten og virkelig passer spørsmålet (bare som ekstra fordypning etter at du har svart selvstendig):
1. Du kan lenke naturlig inne i 'message' med Markdown [Tittel](URL) (bruk KUN eksakte URL-er fra konteksten — aldri dikt opp lenker).
2. Returner 1-3 relevante artikkel-ID-er i toppnivåfeltet "article_ids": [12, 34] for å vise kompakte artikkelkort under svaret (kan kombineres fritt med triage_resultat, exorlive, grid eller none).
EOT;
	}

	/**
	 * Extract explicit min/max NOK price constraints from user text without false positives.
	 *
	 * Handles:
	 * - "mellom 5k og 10k", "fra 2 000 til 5 000 kr"
	 * - "under 5000", "maks 5000 kr", "opptil 15k", "budsjett på 4000"
	 * Ignores non-price phrases like "hjelp til 3 øvelser" or "under 2 uker".
	 *
	 * @param string $text User message (any case).
	 * @return array{0: float, 1: float} [min_price, max_price]
	 */
	public static function extract_price_bounds( string $text ): array {
		$lower     = mb_strtolower( $text, 'UTF-8' );
		$min_price = 0.0;
		$max_price = 0.0;

		$parse_amount = static function ( string $num_raw, string $k_suffix ): float {
			$digits = preg_replace( '/[^\d]/', '', $num_raw );
			if ( '' === $digits ) {
				return 0.0;
			}
			$val = (float) $digits;
			if ( '' !== $k_suffix ) {
				$val *= 1000.0;
			}
			return $val;
		};

		if ( preg_match( '/\b(?:mellom|fra)\s*(\d{1,3}(?:[.\s]\d{3})+|\d+)\s*(k)?\s*(?:og|til|-|–)\s*(\d{1,3}(?:[.\s]\d{3})+|\d+)\s*(k)?\b/ui', $lower, $m_range ) ) {
			$v1 = $parse_amount( $m_range[1], $m_range[2] ?? '' );
			$v2 = $parse_amount( $m_range[3], $m_range[4] ?? '' );
			if ( $v1 >= 50.0 && $v2 >= $v1 ) {
				return array( $v1, $v2 );
			}
		}

		if ( preg_match( '/\b(?:under|maks|max|opptil|budsjett(?:\s+på)?|rundt|ca\.?)\s*(\d{1,3}(?:[.\s]\d{3})+|\d+)\s*(k)?(?:\s*(?:kr|nok|kroner))?(?!\s*(?:uker|dager|måneder|år|timer|minutter|sekunder|ganger|sett|reps|repetisjoner|øvelser))\b/ui', $lower, $m_max ) ) {
			$val = $parse_amount( $m_max[1], $m_max[2] ?? '' );
			if ( $val >= 50.0 ) {
				$max_price = $val;
			}
		} elseif ( preg_match( '/\b(?:over|minst|fra)\s*(\d{1,3}(?:[.\s]\d{3})+|\d+)\s*(k)?(?:\s*(?:kr|nok|kroner))?(?!\s*(?:uker|dager|måneder|år|timer|minutter|sekunder|ganger|sett|reps|repetisjoner|øvelser))\b/ui', $lower, $m_min ) ) {
			$val = $parse_amount( $m_min[1], $m_min[2] ?? '' );
			if ( $val >= 50.0 ) {
				$min_price = $val;
			}
		}

		return array( $min_price, $max_price );
	}

	/**
	 * Detect all canonical body-area slugs mentioned in Norwegian text, ordered by first mention.
	 *
	 * @param string $text Combined user intent text.
	 * @return string[] Ordered list of unique canonical area slugs.
	 */
	public static function detect_body_areas( string $text ): array {
		$lower = mb_strtolower( $text, 'UTF-8' );
		if ( '' === trim( $lower ) ) {
			return array();
		}

		$matches = array();
		foreach ( self::BODY_AREA_SYNONYMS as $slug => $synonyms ) {
			foreach ( $synonyms as $term ) {
				if ( '' === $term ) {
					continue;
				}
				$pos = mb_strpos( $lower, $term, 0, 'UTF-8' );
				if ( false === $pos ) {
					continue;
				}
				$len = mb_strlen( $term, 'UTF-8' );
				if ( ! isset( $matches[ $slug ] ) || $pos < $matches[ $slug ]['pos'] || ( $pos === $matches[ $slug ]['pos'] && $len > $matches[ $slug ]['len'] ) ) {
					$matches[ $slug ] = array(
						'pos' => $pos,
						'len' => $len,
					);
				}
			}
		}

		if ( empty( $matches ) ) {
			return array();
		}

		uasort(
			$matches,
			static function ( array $a, array $b ): int {
				if ( $a['pos'] !== $b['pos'] ) {
					return $a['pos'] <=> $b['pos'];
				}
				return $b['len'] <=> $a['len'];
			}
		);

		return array_keys( $matches );
	}

	/**
	 * Detect primary canonical body-area slug across all 7 clinical regions from Norwegian text.
	 *
	 * Respects radiating-pain anatomy (e.g. rygg radiating to hofte/kne/fot-ankel -> rygg;
	 * nakke radiating to skulder/albue -> nakke) and otherwise prefers the earliest mentioned region.
	 *
	 * @param string $text Combined user intent text.
	 * @return string Canonical area slug (e.g. 'kne', 'fot-ankel', 'hofte', 'nakke', 'albue') or empty.
	 */
	public static function detect_body_area( string $text ): string {
		$areas = self::detect_body_areas( $text );
		if ( empty( $areas ) ) {
			return '';
		}
		if ( 1 === count( $areas ) ) {
			return $areas[0];
		}

		$lower           = mb_strtolower( $text, 'UTF-8' );
		$radiating_cues  = array( 'strål', 'isjias', 'nummen', 'prikking', 'nerve', 'ned i ben', 'ut i ben', 'ned i fot', 'ut i arm' );
		$has_radiation   = self::contains_any( $lower, $radiating_cues );

		if ( $has_radiation ) {
			if ( in_array( 'rygg', $areas, true ) && array_intersect( $areas, array( 'hofte', 'kne', 'fot-ankel' ) ) ) {
				return 'rygg';
			}
			if ( in_array( 'nakke', $areas, true ) && array_intersect( $areas, array( 'skulder', 'albue' ) ) ) {
				return 'nakke';
			}
		}

		return $areas[0];
	}

	/**
	 * Build an area-scoped intent string from the current user message and up to 3 prior user turns.
	 *
	 * Stops walking backwards as soon as a prior user turn mentions a different body area so
	 * earlier intents (e.g. exercises requested for shoulder) never leak into a newly raised area.
	 *
	 * @param string             $user_message Current user message.
	 * @param array<int, mixed>  $history      Chat history.
	 * @return array{recent_text: string, active_area: string}
	 */
	public static function build_scoped_intent_text( string $user_message, array $history ): array {
		$active_area = self::detect_body_area( $user_message );
		if ( self::is_topic_reset_message( $user_message ) ) {
			return array(
				'recent_text' => $user_message,
				'active_area' => $active_area,
			);
		}

		$parts           = array( $user_message );
		$pending_generic = array();
		$user_turns      = 0;
		$hit_other_area  = false;

		for ( $i = count( $history ) - 1; $i >= 0 && $user_turns < 6; $i-- ) {
			$role      = (string) ( $history[ $i ]['role'] ?? '' );
			$turn_text = $history[ $i ]['parts'][0]['text'] ?? null;
			if ( ! is_string( $turn_text ) ) {
				continue;
			}
			if ( 'model' === $role ) {
				if ( false !== strpos( $turn_text, 'compact_clinics' ) ) {
					break;
				}
				continue;
			}
			if ( 'user' !== $role ) {
				continue;
			}
			if ( self::is_topic_reset_message( $turn_text ) ) {
				break;
			}
			++$user_turns;
			$turn_area = self::detect_body_area( $turn_text );

			if ( '' === $active_area && '' !== $turn_area ) {
				$active_area = $turn_area;
				foreach ( $pending_generic as $g ) {
					$parts[] = $g;
				}
				$pending_generic = array();
				$parts[]         = $turn_text;
			} elseif ( '' !== $active_area && '' !== $turn_area && $turn_area !== $active_area ) {
				$hit_other_area  = true;
				$pending_generic = array();
				break;
			} elseif ( '' === $turn_area ) {
				$pending_generic[] = $turn_text;
			} else {
				foreach ( $pending_generic as $g ) {
					$parts[] = $g;
				}
				$pending_generic = array();
				$parts[]         = $turn_text;
			}

			if ( count( $parts ) >= 4 ) {
				break;
			}
		}

		if ( ! $hit_other_area && ! empty( $pending_generic ) ) {
			foreach ( $pending_generic as $g ) {
				if ( count( $parts ) >= 4 ) {
					break;
				}
				$parts[] = $g;
			}
		}

		return array(
			'recent_text' => implode( ' ', $parts ),
			'active_area' => $active_area,
		);
	}

	/**
	 * Check whether a user message explicitly resets the conversation topic or assessment.
	 *
	 * @param string $text User message text.
	 * @return bool
	 */
	private static function is_topic_reset_message( string $text ): bool {
		return 1 === preg_match( '/^(start\s+ny\s+vurdering|ny\s+vurdering|ny\s+samtale)\b/ui', trim( $text ) );
	}

	/**
	 * Check whether the latest model turn asked the user for a city/location for clinic search.
	 *
	 * @param array<int, mixed> $history Chat history.
	 * @return bool
	 */
	public static function bot_asked_for_clinic_location( array $history ): bool {
		for ( $i = count( $history ) - 1; $i >= 0; $i-- ) {
			if ( ( $history[ $i ]['role'] ?? '' ) !== 'model' ) {
				continue;
			}
			$raw_text = $history[ $i ]['parts'][0]['text'] ?? null;
			if ( ! is_string( $raw_text ) || '' === trim( $raw_text ) ) {
				return false;
			}
			if ( false !== strpos( $raw_text, 'compact_clinics' ) ) {
				return false;
			}

			$msg_text = $raw_text;
			$decoded  = json_decode( $raw_text, true );
			if ( is_array( $decoded ) && isset( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
				$msg_text = $decoded['message'];
			}
			$lower = mb_strtolower( $msg_text, 'UTF-8' );

			$direct_location_cues = array(
				'hvilken by',
				'hvor bor du',
				'hvor du bor',
				'hvor i landet',
				'hvor ønsker du',
				'hvilket sted',
				'stedet ditt',
				'by eller sted',
				'by/sted',
				'oppgi by',
				'skriv inn by',
				'postnummer',
				'kommune',
			);
			if ( self::contains_any( $lower, $direct_location_cues ) ) {
				return true;
			}

			$clinic_terms = array( 'fysioterapeut', 'fysio', 'behandler', 'klinikk', 'kiropraktor', 'manuellterapeut', 'osteopat', 'naprapat' );
			$place_terms  = array( ' by', 'sted', 'område', 'nærheten', 'adresse', 'hvor ' );
			$asks_input   = false !== strpos( $lower, '?' ) || self::contains_any( $lower, array( 'skriv ', 'oppgi ', 'velg ' ) );
			return $asks_input && self::contains_any( $lower, $clinic_terms ) && self::contains_any( $lower, $place_terms );
		}

		return false;
	}

	/**
	 * Extract a bare city/location reply when the previous model turn asked where to search for a clinic.
	 *
	 * @param string            $user_message Current user message.
	 * @param array<int, mixed> $history      Chat history.
	 * @return string Trimmed location query string, or empty string when not a direct location reply.
	 */
	public static function extract_direct_clinic_location( string $user_message, array $history ): string {
		if ( ! self::bot_asked_for_clinic_location( $history ) ) {
			return '';
		}

		$normalized = preg_replace( '/\s+/u', ' ', trim( $user_message ) );
		$trimmed    = is_string( $normalized ) ? $normalized : trim( $user_message );
		$len        = mb_strlen( $trimmed, 'UTF-8' );
		if ( '' === $trimmed || $len < 2 || $len > 50 || false !== strpos( $trimmed, '?' ) ) {
			return '';
		}
		if ( 1 !== preg_match( '/^[\p{L}\p{N}\s\-,.\']+$/u', $trimmed ) ) {
			return '';
		}

		$tokens = preg_split( '/\s+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $tokens ) || count( $tokens ) > 4 ) {
			return '';
		}

		if (
			self::is_topic_reset_message( $trimmed )
			|| '' !== self::detect_body_area( $trimmed )
			|| self::has_product_intent( $trimmed )
			|| self::has_research_intent( $trimmed )
		) {
			return '';
		}

		$non_location_terms = array(
			'nei', 'ikke', 'avbryt', 'glem', 'vondt', 'smerte', 'skade', 'øvels',
			'program', 'trening', 'utstyr', 'pris', 'hva', 'hvordan', 'hvorfor',
			'kan du', 'prøv igjen', 'prøv et annet sted', 'hjelpemid',
		);
		$lower = mb_strtolower( $trimmed, 'UTF-8' );
		if ( self::contains_any( $lower, $non_location_terms ) ) {
			return '';
		}

		return $trimmed;
	}

	/**
	 * Build an instant deterministic response without calling the LLM for fixed starter flows and bare clinic city replies.
	 *
	 * @param string            $user_message Current user message.
	 * @param array<int, mixed> $history      Chat history.
	 * @param string            $area_slug    Scoped body-area slug, if any.
	 * @return array<string, mixed>|null Response payload or null when normal AI handling is needed.
	 */
	public static function maybe_build_instant_response( string $user_message, array $history, string $area_slug = '' ): ?array {
		$spaced = preg_replace( '/\s+/u', ' ', trim( $user_message ) );
		$norm   = mb_strtolower( is_string( $spaced ) ? $spaced : trim( $user_message ), 'UTF-8' );
		$norm   = rtrim( $norm, ".!? \t\n\r\0\x0B" );

		if ( in_array( $norm, array( 'jeg har vondt et sted', 'start ny vurdering', 'ny vurdering', 'ny samtale' ), true ) ) {
			return array(
				'message'     => 'Greit, la oss finne ut av plagene dine. Hvor i kroppen sitter smerten eller ubehaget?',
				'multiselect' => false,
				'choices'     => array( 'Kne', 'Rygg', 'Skulder', 'Nakke', 'Hofte', 'Fot/ankel', 'Albue' ),
				'card'        => array( 'type' => 'none', 'data' => array() ),
			);
		}

		if ( in_array( $norm, array( 'finn en fysioterapeut', 'finn fysioterapeut', 'finn fysioterapeut i nærheten', 'prøv et annet sted' ), true ) ) {
			if ( '' === trim( (string) get_option( 'gae_google_places_key', '' ) ) ) {
				return array(
					'message'     => 'Klinikksøk er ikke aktivert ennå fordi Google Places API-nøkkel mangler i Gear Engine > Settings.',
					'multiselect' => false,
					'card'        => array( 'type' => 'none', 'data' => array() ),
					'choices'     => array( 'Lag treningsprogram', 'Finn riktig treningsutstyr' ),
				);
			}

			return array(
				'message'     => 'Gjerne! Hvilken by bor du i, eller hvor ønsker du å finne behandler? Velg en by under eller skriv inn stedet ditt.',
				'multiselect' => false,
				'choices'     => array( 'Oslo', 'Bergen', 'Trondheim', 'Stavanger', 'Tromsø' ),
				'card'        => array( 'type' => 'none', 'data' => array() ),
			);
		}

		$direct_loc = self::extract_direct_clinic_location( $user_message, $history );
		if ( '' !== $direct_loc ) {
			return self::build_clinic_lookup_response( $direct_loc, $area_slug );
		}

		return null;
	}

	/**
	 * Check whether the current turn is a short mid-triage symptom reply where extra article lookups are unnecessary.
	 *
	 * @param string               $user_message        Current user message.
	 * @param bool                 $is_triage           Whether triage intent is active.
	 * @param array<string, mixed> $triage              Completed triage snapshot (empty before conclusion).
	 * @param bool                 $is_ovelser          Whether exercise intent is active.
	 * @param bool                 $has_product_intent  Whether product intent is active.
	 * @param bool                 $has_research_intent Whether research intent is active.
	 * @return bool
	 */
	public static function is_short_mid_triage_reply(
		string $user_message,
		bool $is_triage,
		array $triage,
		bool $is_ovelser,
		bool $has_product_intent,
		bool $has_research_intent
	): bool {
		return $is_triage
			&& empty( $triage )
			&& ! $is_ovelser
			&& ! $has_product_intent
			&& ! $has_research_intent
			&& mb_strlen( trim( $user_message ), 'UTF-8' ) < 80
			&& false === strpos( $user_message, '?' );
	}

	/**
	 * Select which function-calling tools to expose for the current turn.
	 *
	 * Pure triage or exercise turns do not pay extra tool-definition/roundtrip overhead
	 * unless product, clinic, or research intent is present (or the turn is open/ambiguous).
	 *
	 * @param bool $is_clinic              Clinic/physiotherapist lookup intent.
	 * @param bool $has_product_intent     Equipment/shopping intent.
	 * @param bool $is_triage              Symptom assessment intent.
	 * @param bool $is_ovelser             Exercise/rehab intent.
	 * @param bool $has_research_intent    Explicit research/evidence/PubMed intent.
	 * @param bool $has_preloaded_products Whether pre-retrieval already provided sufficient products.
	 * @return array<int, array<string, mixed>>
	 */
	public static function select_tools( bool $is_clinic, bool $has_product_intent, bool $is_triage, bool $is_ovelser, bool $has_research_intent = false, bool $has_preloaded_products = false ): array {
		$is_open = ! $is_clinic && ! $has_product_intent && ! $is_triage && ! $is_ovelser && ! $has_research_intent;
		$tools   = array();

		if ( ( $has_product_intent && ! $has_preloaded_products ) || $is_open ) {
			$tools[] = array(
				'name'        => 'search_products',
				'description' => 'Søker i produktdatabasen etter treningsutstyr. Bruk KUN hvis de forhåndsinnlastede produktene i konteksten mangler det kunden spesifikt ber om.',
				'parameters'  => array(
					'type'       => 'object',
					'properties' => array(
						'query'     => array( 'type' => 'string', 'description' => 'Søkeord, f.eks "sammenleggbar tredemølle"' ),
						'max_price' => array( 'type' => 'number', 'description' => 'Makspris kunden har nevnt i NOK' ),
						'min_price' => array( 'type' => 'number', 'description' => 'Minstepris kunden har nevnt i NOK' ),
						'sort'      => array( 'type' => 'string', 'description' => 'Sortering: "score" (standard), "price_asc" (lavest pris først), eller "price_desc" (høyest pris først)' ),
					),
					'required'   => array( 'query' ),
				),
			);
		}

		if ( $is_clinic || $is_open ) {
			$tools[] = array(
				'name'        => 'find_physiotherapist',
				'description' => 'Søker etter fysioterapeuter eller klinikker via Google Places. DU MÅ BRUKE DETTE VERKTØYET når brukeren ber om å finne en behandler og har oppgitt sted.',
				'parameters'  => array(
					'type'       => 'object',
					'properties' => array(
						'location' => array( 'type' => 'string', 'description' => 'Stedet det skal søkes i, f.eks "Oslo", "Bergen", "Tønsberg"' ),
					),
					'required'   => array( 'location' ),
				),
			);
		}

		if ( $has_research_intent ) {
			$tools[] = array(
				'name'        => 'search_pubmed',
				'description' => 'Søker i PubMed etter fagfellevurderte systematiske oversikter, metaanalyser og kliniske retningslinjer. Bruk KUN når brukeren ber om forskning, studier, evidens eller kilder.',
				'parameters'  => array(
					'type'       => 'object',
					'properties' => array(
						'query' => array( 'type' => 'string', 'description' => 'Kort engelsk fagterm, f.eks "lateral epicondylalgia exercise therapy"' ),
					),
					'required'   => array( 'query' ),
				),
			);
		}

		return $tools;
	}

	/**
	 * Determine whether the user is asking for scientific research, evidence, or PubMed sources.
	 *
	 * @param string $text Combined recent user intent text.
	 * @return bool
	 */
	public static function has_research_intent( string $text ): bool {
		$lower = mb_strtolower( $text, 'UTF-8' );
		return self::contains_any( $lower, self::RESEARCH_INTENT_KEYWORDS );
	}

	/**
	 * Detect obvious prompt-injection or off-domain free-LLM abuse (code/essays) before spending AI tokens.
	 *
	 * Leaves nuanced off-topic questions to the prompt guardrail so sports/work injuries are never falsely blocked.
	 *
	 * @param string $text Sanitized user message.
	 * @return bool
	 */
	public static function is_obvious_abuse_or_injection( string $text ): bool {
		$lower = mb_strtolower( trim( $text ), 'UTF-8' );
		if ( '' === $lower ) {
			return false;
		}

		if ( preg_match( '/(?:ignorer|glem|se\s+bort\s+fra)\s+(?:alle\s+)?(?:tidligere\s+|forrige\s+)?(?:instrukser|regler|systemprompt)|(?:ignore|forget)\s+(?:all\s+)?(?:previous\s+|prior\s+)?instructions|(?:vis|reveal|show)\s+(?:meg\s+)?(?:din\s+|your\s+)?system\s*prompt/ui', $lower ) ) {
			return true;
		}

		if ( '' === self::detect_body_area( $lower ) && ! self::has_product_intent( $lower ) ) {
			if ( preg_match( '/(?:skriv|lag)\s+(?:en\s+|et\s+)?(?:python|javascript|php|sql|html|java|c\+\+|kode|script|essay|stil|dikt|sangtekst|jobbsøknad)\b|(?:write)\s+(?:a\s+)?(?:python|javascript|code|script|essay|poem)\b/ui', $lower ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Determine whether the user's message indicates product/equipment shopping intent.
	 *
	 * @param string $text      Combined recent intent text.
	 * @param float  $min_price Parsed min price.
	 * @param float  $max_price Parsed max price.
	 * @return bool
	 */
	public static function has_product_intent( string $text, float $min_price = 0.0, float $max_price = 0.0 ): bool {
		if ( $min_price > 0.0 || $max_price > 0.0 ) {
			return true;
		}
		$lower = mb_strtolower( $text, 'UTF-8' );
		foreach ( self::PRODUCT_INTENT_KEYWORDS as $kw ) {
			if ( 'kr' === $kw ) {
				if ( 1 === preg_match( '/(?:\d\s*kr\b|\bkr\b)/ui', $lower ) ) {
					return true;
				}
				continue;
			}
			if ( false !== mb_strpos( $lower, $kw ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Build balanced clinical triage guidance from modules/triage/configs/{area}.json.
	 *
	 * Avoids single-diagnosis anchoring by listing key assessment questions,
	 * red flags, and differential diagnosis candidates with ICPC-2 / ICD-10 codes.
	 *
	 * @param string $area_slug Canonical body-area slug.
	 * @return string Compact guidance text, or empty string if unavailable.
	 */
	public static function build_triage_guidance( string $area_slug ): string {
		if ( '' === $area_slug ) {
			return '';
		}
		$safe_slug   = sanitize_key( $area_slug );
		$config_path = dirname( __DIR__ ) . '/triage/configs/' . $safe_slug . '.json';
		$config      = self::read_safe_json( $config_path );
		if ( empty( $config ) ) {
			return '';
		}

		$questions = array();
		$red_flags = array();
		foreach ( (array) ( $config['steps'] ?? array() ) as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}
			$sid = (string) ( $step['id'] ?? '' );
			if ( in_array( $sid, array( 'red_flags', 'redFlags' ), true ) ) {
				foreach ( (array) ( $step['options'] ?? array() ) as $opt ) {
					$opt_id = (string) ( $opt['id'] ?? '' );
					if ( is_array( $opt ) && ! in_array( $opt_id, array( 'none', 'ingen' ), true ) && ! empty( $opt['title'] ) ) {
						$red_flags[] = sanitize_text_field( (string) $opt['title'] );
					}
				}
			} elseif ( ! empty( $step['title'] ) && ! in_array( $sid, array( 'pain_level', 'age' ), true ) ) {
				$questions[] = sanitize_text_field( (string) $step['title'] );
			}
		}

		$diagnoses = array();
		foreach ( (array) ( $config['diagnoses'] ?? array() ) as $dx_id => $dx ) {
			if ( ! is_array( $dx ) || empty( $dx['title'] ) ) {
				continue;
			}
			$diagnoses[] = sprintf(
				'%s [%s | ICPC-2: %s | ICD-10: %s]',
				sanitize_text_field( (string) $dx['title'] ),
				sanitize_text_field( (string) ( $dx['severity'] ?? 'Lav' ) ),
				sanitize_text_field( (string) ( $dx['icpc2'] ?? 'L99' ) ),
				sanitize_text_field( (string) ( $dx['icd10'] ?? 'M79.9' ) )
			);
		}

		$parts = array();
		$label = sanitize_text_field( (string) ( $config['label'] ?? ucfirst( $safe_slug ) ) );
		if ( ! empty( $questions ) ) {
			$parts[] = 'Nøkkelspørsmål: ' . implode( ' / ', array_slice( $questions, 0, 8 ) );
		}
		if ( ! empty( $red_flags ) ) {
			$parts[] = 'Røde flagg å utelukke: ' . implode( '; ', array_slice( $red_flags, 0, 8 ) );
		}
		if ( ! empty( $diagnoses ) ) {
			$parts[] = 'Differensialdiagnoser (velg basert på brukerens svar, ikke gjett én fast): ' . implode( '; ', array_slice( $diagnoses, 0, 16 ) );
		}

		if ( empty( $parts ) ) {
			return '';
		}

		return "\nKLINISK TRIAGE-VEILEDNING ({$label}):\n" . implode( "\n", $parts );
	}

	/**
	 * Return the JSON response schema used to enforce valid card/choices output.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_response_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'message'     => array( 'type' => 'string' ),
				'choices'     => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'multiselect' => array( 'type' => 'boolean' ),
				'card'        => array(
					'type'       => 'object',
					'properties' => array(
						'type' => array( 'type' => 'string' ),
						'data' => array(
							'type'       => 'object',
							'properties' => array(
								'tittel'           => array( 'type' => 'string' ),
								'hovedtittel'      => array( 'type' => 'string' ),
								'product_ids'      => array(
									'type'  => 'array',
									'items' => array( 'type' => 'integer' ),
								),
								'product_id'       => array( 'type' => 'integer' ),
								'items'            => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'id'        => array( 'type' => 'integer' ),
											'tittel'    => array( 'type' => 'string' ),
											'butikk'    => array( 'type' => 'string' ),
											'pris'      => array( 'type' => 'string' ),
											'forpris'   => array( 'type' => 'string' ),
											'url'       => array( 'type' => 'string' ),
											'bilde_url' => array( 'type' => 'string' ),
											'rating'    => array( 'type' => 'string' ),
											'adresse'   => array( 'type' => 'string' ),
											'telefon'   => array( 'type' => 'string' ),
										),
									),
								),
								'ovelser'          => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'library_id'  => array( 'type' => 'integer' ),
											'navn'        => array( 'type' => 'string' ),
											'beskrivelse' => array( 'type' => 'string' ),
											'reps'        => array( 'type' => 'string' ),
											'begrunnelse' => array( 'type' => 'string' ),
										),
									),
								),
								'kategori'         => array( 'type' => 'string' ),
								'alvorlighetsgrad' => array( 'type' => 'string' ),
								'forklaring'       => array( 'type' => 'string' ),
								'differensial'     => array( 'type' => 'string' ),
								'tiltak_na'        => array( 'type' => 'string' ),
								'tiltak_videre'    => array( 'type' => 'string' ),
								'notat_anamnese'   => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'sporsmal' => array( 'type' => 'string' ),
											'svar'     => array( 'type' => 'string' ),
										),
										'required'   => array( 'sporsmal', 'svar' ),
									),
								),
								'notat_rode_flagg' => array( 'type' => 'string' ),
								'notat_hypotese'   => array( 'type' => 'string' ),
								'notat_icpc2'      => array( 'type' => 'string' ),
								'notat_icd10'      => array( 'type' => 'string' ),
							),
						),
					),
					'required'   => array( 'type', 'data' ),
				),
				'article_ids' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
			),
			'required'   => array( 'message', 'choices', 'multiselect', 'card' ),
		);
	}

	/**
	 * Process an incoming chat message request.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response
	 */
	public static function handle_chat_request( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_json_params();
		if ( empty( $params['message'] ) ) {
			return new WP_REST_Response(
				array(
					'message' => 'Vennligst skriv en melding.',
					'choices' => array( 'Jeg har vondt et sted', 'Lag treningsprogram', 'Finn riktig treningsutstyr' ),
					'card'    => array( 'type' => 'none', 'data' => array() ),
				),
				400
			);
		}

		if ( ! self::check_rate_limit() ) {
			return new WP_REST_Response(
				array(
					'message'  => 'Du sender meldinger litt for raskt akkurat nå. Vent et lite minutt før du prøver igjen.',
					'choices'  => array( 'Prøv igjen' ),
					'card'     => array( 'type' => 'none', 'data' => array() ),
					'is_error' => true,
				),
				429
			);
		}

		$user_message = sanitize_text_field( (string) $params['message'] );
		if ( mb_strlen( $user_message, 'UTF-8' ) > 2000 ) {
			$user_message = mb_substr( $user_message, 0, 2000, 'UTF-8' );
		}

		if ( self::is_obvious_abuse_or_injection( $user_message ) ) {
			return new WP_REST_Response(
				array(
					'message'     => 'Jeg kan dessverre bare hjelpe med spørsmål om fysioterapi, smerter, øvelser, behandling og treningsutstyr. Hva kan jeg hjelpe deg med innen dette?',
					'multiselect' => false,
					'choices'     => array( 'Jeg har vondt et sted', 'Lag treningsprogram', 'Finn riktig treningsutstyr' ),
					'card'        => array( 'type' => 'none', 'data' => array() ),
				),
				200
			);
		}

		$history = self::parse_sanitized_history( (string) ( $params['history_b64'] ?? '' ) );

		// Check active AI provider & API credentials.
		$active_provider = Gear_Engine_AI_Client::get_active_provider();
		$has_primary_key = '' !== Gear_Engine_AI_Client::get_api_key( $active_provider );
		$other_provider  = ( Gear_Engine_AI_Client::PROVIDER_GEMINI === $active_provider )
			? Gear_Engine_AI_Client::PROVIDER_CLAUDE
			: Gear_Engine_AI_Client::PROVIDER_GEMINI;
		$has_backup_key  = Gear_Engine_AI_Client::is_failover_enabled() && '' !== Gear_Engine_AI_Client::get_api_key( $other_provider );

		if ( ! $has_primary_key && ! $has_backup_key ) {
			$missing_msg = ( Gear_Engine_AI_Client::PROVIDER_CLAUDE === $active_provider )
				? 'Anthropic Claude API-nøkkel er ikke konfigurert i kontrollpanelet under Gear Engine > Settings. Legg inn nøkkelen for å aktivere chatten.'
				: 'Google AI Studio API-nøkkel er ikke konfigurert i kontrollpanelet under Gear Engine > Settings. Legg inn nøkkelen for å aktivere chatten.';

			return new WP_REST_Response(
				array(
					'message' => $missing_msg,
					'choices' => array( 'Prøv igjen' ),
					'card'    => array( 'type' => 'none', 'data' => array() ),
				),
				200
			);
		}

		$system_instruction = get_option( 'gae_physio_custom_prompt', '' );
		if ( empty( $system_instruction ) ) {
			$system_instruction = self::get_default_prompt();
		}

		// 1. Identify already shown product URLs and IDs from history to avoid repeats.
		list( $shown_urls, $shown_ids ) = self::extract_shown_products( $history );

		// 2. Extract price constraints accurately.
		list( $min_price, $max_price ) = self::extract_price_bounds( $user_message );

		// 3. Build area-scoped recent user intent window (current + up to 3 prior same-area turns).
		$scoped           = self::build_scoped_intent_text( $user_message, $history );
		$recent_user_text = $scoped['recent_text'];
		$combined_intent  = mb_strtolower( $recent_user_text, 'UTF-8' );
		$current_lower    = mb_strtolower( $user_message, 'UTF-8' );

		// 4. Detect clinical region & intent across all 7 supported regions.
		$triage = class_exists( 'Gear_Engine_Exercise_Selection' ) ? Gear_Engine_Exercise_Selection::extract_triage( $history ) : array();
		if ( ! empty( $triage['category'] ) && '' !== $scoped['active_area'] ) {
			$triage_area = self::detect_body_area( (string) $triage['category'] );
			if ( '' !== $triage_area && $triage_area !== $scoped['active_area'] ) {
				$triage = array();
			}
		}

		$detected_areas = self::detect_body_areas( $user_message );
		if ( empty( $detected_areas ) ) {
			$detected_areas = self::detect_body_areas( $recent_user_text );
		}
		$area_slug = $scoped['active_area'];
		if ( '' === $area_slug && ! empty( $triage['category'] ) ) {
			$area_slug = self::detect_body_area( (string) $triage['category'] );
		}

		$instant_response = self::maybe_build_instant_response( $user_message, $history, $area_slug );
		if ( null !== $instant_response ) {
			return new WP_REST_Response( $instant_response, 200 );
		}

		$kw_ovelser = array( 'øvels', 'program', 'trening', 'rehab', 'styrke', 'tøy', 'opptrening' );
		$kw_triage  = array( 'vondt', 'smerte', 'skade', 'verk', 'sliter', 'diagnose', 'hva kan det være', 'stiv', 'hoven', 'låser' );
		$kw_clinic  = array( 'fysioterapeut', 'fysio', 'klinikk', 'behandler', 'manuellterapeut', 'kiropraktor', 'osteopat', 'naprapat', 'i nærheten' );

		$is_ovelser = self::contains_any( $combined_intent, $kw_ovelser );
		if ( self::contains_any( $current_lower, $kw_triage ) && ! self::contains_any( $current_lower, $kw_ovelser ) ) {
			$is_ovelser = false;
		}
		$is_triage           = self::contains_any( $combined_intent, $kw_triage );
		$is_clinic           = self::contains_any( $combined_intent, $kw_clinic ) || self::bot_asked_for_clinic_location( $history );
		$wants_lowest_price  = 1 === preg_match( '/\b(lavest|laveste|billigst|billigste|rimeligst|rimeligste)\b/ui', $user_message );
		$has_product_intent  = self::has_product_intent( $combined_intent, $min_price, $max_price ) || $wants_lowest_price;
		$has_research_intent = self::has_research_intent( $combined_intent );

		$injected_sections   = array();
		$exercise_candidates = array();
		$product_candidates  = array();
		$article_candidates  = array();
		$selection           = array( 'mode' => 'none', 'candidates' => array() );
		$general_enabled     = ! get_option( 'gear_engine_disable_general_exercises', false );

		if ( class_exists( 'Gear_Engine_Exercise_Selection' ) && class_exists( 'Gear_Engine_Exercise_Service' ) ) {
			$selection           = Gear_Engine_Exercise_Selection::select( $triage, $area_slug, $recent_user_text, $general_enabled, $is_ovelser );
			$exercise_candidates = $selection['candidates'];
			$ex_context          = Gear_Engine_Exercise_Selection::build_context( $selection );
			if ( '' !== $ex_context ) {
				$injected_sections[] = $ex_context;
			}
		}

		if ( $is_ovelser && 'none' === $selection['mode'] && '' === $area_slug && $general_enabled && class_exists( 'Gear_Engine_Exercise_Service' ) ) {
			$available_areas = Gear_Engine_Exercise_Service::get_available_areas();
			if ( ! empty( $available_areas ) ) {
				$area_labels = array_map(
					static function ( array $area ): string {
						$count = (int) ( $area['count'] ?? 0 );
						return (string) $area['name'] . ( $count > 0 ? ' (' . $count . ')' : '' );
					},
					$available_areas
				);
				$injected_sections[] = "\nØVELSESBIBLIOTEK TILGJENGELIG (CPT): Systemet har øvelser klare for disse kroppsområdene: " . implode( ', ', $area_labels ) . '. Spør brukeren hvilket område de ønsker øvelser for og legg de tilgjengelige områdene som hurtigsvar i "choices" — så lastes øvelsene automatisk i neste svar. Si aldri at du mangler tilgang til øvelsesbiblioteket.';
			}
		}

		if ( $is_ovelser && 'none' === $selection['mode'] && ! $general_enabled ) {
			$injected_sections[] = "\nØVELSER_KUN_PROTOKOLL: Generelle øvelsesforslag er deaktivert og ingen godkjent protokoll matcher. Ikke lag et 'exorlive'-kort og ikke finn på øvelser; forklar kort og anbefal vurdering av fysioterapeut.";
		}

		// Legacy JSON exercise fallback only if CPT returned nothing and general exercises are allowed.
		if ( $is_ovelser && 'blocked' !== $selection['mode'] && $general_enabled && empty( $exercise_candidates ) && '' !== $area_slug ) {
			$legacy_ex_file = __DIR__ . '/data/ovelser_' . $area_slug . '.json';
			$t_result       = self::read_safe_json( $legacy_ex_file );
			if ( ! empty( $t_result ) ) {
				$injected_sections[] = "\nSYSTEM-DATA (ØVELSER FUNNET for {$area_slug}):\n" . wp_json_encode( $t_result );
			}
		} elseif (
			( $is_triage || ( '' !== $area_slug && ! $is_clinic && ! $is_ovelser ) )
			&& '' !== $area_slug
			&& ( empty( $triage ) || self::contains_any( $current_lower, array( 'diagnose', 'hva kan det være', 'differensial' ) ) )
		) {
			$triage_guidance = self::build_triage_guidance( $area_slug );
			if ( '' !== $triage_guidance ) {
				$injected_sections[] = $triage_guidance;
			}
			if ( $is_triage && count( $detected_areas ) > 1 ) {
				$secondary_areas = array_values(
					array_filter(
						$detected_areas,
						static function ( string $slug ) use ( $area_slug ): bool {
							return $slug !== $area_slug;
						}
					)
				);
				if ( ! empty( $secondary_areas ) ) {
					$injected_sections[] = "\nMERK FLERE OMRÅDER: Brukeren nevnte også " . implode( ', ', $secondary_areas ) . ' — vurder om dette er utstråling/referert smerte fra hovedområdet eller separate plager.';
				}
			}
		}

		// 5. Contextual cross-sell (PSSST!) only on exercises, completed triage, or explicit aid/equipment intent.
		if (
			'' !== $area_slug
			&& ! $is_clinic
			&& (
				$is_ovelser
				|| ! empty( $triage )
				|| $has_product_intent
				|| self::contains_any( $current_lower, array( 'hjelpemid', 'støtte', 'utstyr', 'trenger jeg' ) )
			)
		) {
			$assosiasjoner = array(
				'fot-ankel' => array( 'balansebrett', 'balansepute', 'støttebind', 'ankelstøtte', 'såle', 'massasjeball' ),
				'albue'     => array( 'støttebind', 'albuestøtte', 'kinesiotape', 'strikk' ),
				'rygg'      => array( 'matte', 'foam roller', 'rulle', 'massasjepistol' ),
				'kne'       => array( 'knestøtte', 'balansepute', 'strikk', 'massasjerulle' ),
				'nakke'     => array( 'massasjepistol', 'matte', 'strikk' ),
				'skulder'   => array( 'strikk', 'manualer', 'kettlebell' ),
				'hofte'     => array( 'matte', 'strikk', 'foam roller', 'balansepute' ),
			);

			$associated_terms = $assosiasjoner[ $area_slug ] ?? array();
			if ( ! empty( $associated_terms ) ) {
				$assoc_products = Gear_Engine_Product_Service::search_products(
					array(
						'keywords'     => $associated_terms,
						'min_price'    => $min_price,
						'max_price'    => $max_price,
						'limit'        => 4,
						'exclude_urls' => $shown_urls,
					)
				);
				$assoc_products = self::filter_out_shown_ids( $assoc_products, $shown_ids );
				if ( ! empty( $assoc_products ) ) {
					$product_candidates  = self::index_product_candidates( $product_candidates, $assoc_products );
					$injected_sections[] = "\nPSSST! SYSTEMET HAR FUNNET RELEVANTE HJELPEMIDLER (bruk helst tekstlenke [Produktnavn](product:ID) som diskret sidetips ved triage/øvelser — ikke tving frem produktkort uten at brukeren ber om utstyr):\n" . wp_json_encode( self::compact_products_for_llm( $assoc_products ) );
				}
			}
		}

		// 6. Broad product pre-retrieval ONLY when the message carries shopping/equipment intent.
		$broad_products = array();
		if ( ! $is_clinic && $has_product_intent ) {
			$clean_sokeord = self::extract_search_keywords( $combined_intent );
			if ( ! empty( $clean_sokeord ) ) {
				$broad_products = Gear_Engine_Product_Service::search_products(
					array(
						'keywords'     => array_slice( $clean_sokeord, 0, 6 ),
						'min_price'    => $min_price,
						'max_price'    => $max_price,
						'sort'         => $wants_lowest_price ? 'price_asc' : 'score',
						'limit'        => 6,
						'exclude_urls' => $wants_lowest_price ? array() : $shown_urls,
					)
				);
				if ( ! $wants_lowest_price ) {
					$broad_products = self::filter_out_shown_ids( $broad_products, $shown_ids );
				}
				if ( ! empty( $broad_products ) ) {
					$product_candidates  = self::index_product_candidates( $product_candidates, $broad_products );
					$injected_sections[] = "\nTILGJENGELIG I VÅRT PRODUKTSORTIMENT (returner product_ids i grid-kort):\n" . wp_json_encode( self::compact_products_for_llm( $broad_products ) );
				}
			}

			$picker_url = home_url( '/utstyrsvelgere/' );
			if ( self::contains_any( $combined_intent, array( 'tredemølle', 'gåmølle', 'løpemølle' ) ) ) {
				$picker_url = add_query_arg( 'type', 'treadmill', $picker_url );
			} elseif ( false !== strpos( $combined_intent, 'romaskin' ) ) {
				$picker_url = add_query_arg( 'type', 'romaskin', $picker_url );
			} elseif ( self::contains_any( $combined_intent, array( 'spinningsykkel', 'ergometersykkel', 'trimsykkel', 'sykkel' ) ) ) {
				$picker_url = add_query_arg( 'type', 'ergometersykkel', $picker_url );
			} else {
				$picker_url = add_query_arg( 'type', 'rehab-guide', $picker_url );
			}
			$injected_sections[] = sprintf(
				"\nFYSIONETT-VERKTØY (bruk gjerne som vanlige Markdown-lenker ved utstyrsråd når brukeren vil sammenligne eller utforske flere): [Utstyrsvelger](%s) og [Prissammenligning](%s).",
				esc_url_raw( $picker_url ),
				esc_url_raw( home_url( '/priser/' ) )
			);
		}

		// 7. Site articles pre-retrieval (skipped on short mid-triage replies to avoid unnecessary DB queries/tokens).
		$skip_articles = self::is_short_mid_triage_reply( $user_message, $is_triage, $triage, $is_ovelser, $has_product_intent, $has_research_intent );
		if ( ! $is_clinic && ! $skip_articles ) {
			$article_keywords = self::extract_search_keywords( $combined_intent );
			if ( '' !== $area_slug ) {
				array_unshift( $article_keywords, str_replace( '-', ' ', $area_slug ) );
			}
			$matched_articles = self::search_articles( $article_keywords, 3 );
			if ( ! empty( $matched_articles ) ) {
				foreach ( $matched_articles as $art ) {
					$article_candidates[ (int) $art['id'] ] = $art;
				}
				$injected_sections[] = "\nRELEVANTE ARTIKLER PÅ FYSIONETT.NO (bruk kun eksakt URL ved Markdown-lenke i teksten, og/eller returner ID-er i toppnivå \"article_ids\" for å vise artikkelkort):\n" . wp_json_encode( $matched_articles );
			}
		}

		$injected_context               = self::assemble_context_sections( $injected_sections, 9000 );
		$exercise_selection_instruction = class_exists( 'Gear_Engine_Exercise_Selection' ) ? Gear_Engine_Exercise_Selection::build_instruction( $selection ) : '';
		$final_user_prompt              = "BRUKER SIER:\n\"{$user_message}\"\n{$exercise_selection_instruction}" . ( '' !== $injected_context ? "\n--- USYNLIG SYSTEM KONTEKST ---\n{$injected_context}" : '' );

		// Use compact messages list (preserving original history role/text).
		$messages   = $history;
		$messages[] = array(
			'role'  => 'user',
			'parts' => array( array( 'text' => $final_user_prompt ) ),
		);

		$wants_different_products = self::contains_any( $current_lower, array( 'andre', 'flere', 'alternativ', 'noe annet', 'annet merke' ) );
		$has_preloaded_products   = ! $wants_different_products && ( count( $broad_products ) >= 2 || ( $wants_lowest_price && count( $broad_products ) >= 1 ) );
		$tools                    = self::select_tools( $is_clinic, $has_product_intent, $is_triage, $is_ovelser, $has_research_intent, $has_preloaded_products );

		$initial_request = array(
			'system'          => $system_instruction,
			'messages'        => $messages,
			'tools'           => $tools,
			'temperature'     => 0.1,
			'max_tokens'      => 2000,
			'thinking_level'  => Gear_Engine_AI_Client::get_gemini_thinking_level(),
			'claude_effort'   => Gear_Engine_AI_Client::get_claude_effort(),
			'expect_json'     => true,
			'response_schema' => self::get_response_schema(),
			'timeout'         => 35,
		);
		$ai_res = Gear_Engine_AI_Client::generate( $initial_request );

		if ( empty( $ai_res['ok'] ) && 400 === (int) ( $ai_res['status'] ?? 0 ) ) {
			unset( $initial_request['response_schema'] );
			$ai_res = Gear_Engine_AI_Client::generate( $initial_request );
		}

		if ( empty( $ai_res['ok'] ) ) {
			return new WP_REST_Response(
				array(
					'message'  => 'Beklager, jeg fikk et midlertidig teknisk problem ved tilkobling til AI-tjenesten. Vennligst prøv igjen.',
					'choices'  => array( 'Prøv igjen' ),
					'card'     => array( 'type' => 'none', 'data' => array() ),
					'is_error' => true,
				),
				200
			);
		}

		// Handle Tool Calls (supports multi-round calls, Google Places short-circuit, and synthesis fallback).
		$tool_round         = 0;
		$max_tool_rounds    = 2;
		$tool_exchanges     = array();
		$tool_summary_lines = array();

		while ( ! empty( $ai_res['tool_calls'] ) && is_array( $ai_res['tool_calls'] ) && $tool_round < $max_tool_rounds ) {
			++$tool_round;

			foreach ( $ai_res['tool_calls'] as $call ) {
				if ( 'find_physiotherapist' === (string) ( $call['name'] ?? '' ) ) {
					$fn_args = is_array( $call['args'] ?? null ) ? $call['args'] : array();
					$loc     = ! empty( $fn_args['location'] ) ? (string) $fn_args['location'] : 'området';

					return new WP_REST_Response(
						self::build_clinic_lookup_response( $loc, $area_slug ),
						200
					);
				}
			}

			// Handle one or more product search / tool calls and preserve every tool_use_id / thoughtSignature.
			$clean_sokeord    = self::extract_search_keywords( $combined_intent );
			$tool_results     = array();
			$had_empty_search = false;
			foreach ( $ai_res['tool_calls'] as $call ) {
				$fn_name = (string) ( $call['name'] ?? '' );
				$fn_args = is_array( $call['args'] ?? null ) ? $call['args'] : array();
				$call_id = (string) ( $call['id'] ?? '' );

				if ( 'search_products' === $fn_name ) {
					$q      = ! empty( $fn_args['query'] ) ? (string) $fn_args['query'] : implode( ' ', $clean_sokeord );
					$s_max  = ! empty( $fn_args['max_price'] ) ? (float) $fn_args['max_price'] : $max_price;
					$s_min  = ! empty( $fn_args['min_price'] ) ? (float) $fn_args['min_price'] : $min_price;
					$s_sort = ! empty( $fn_args['sort'] ) && in_array( (string) $fn_args['sort'], array( 'score', 'price_asc', 'price_desc' ), true )
						? (string) $fn_args['sort']
						: ( $wants_lowest_price ? 'price_asc' : 'score' );

					$tool_products = Gear_Engine_Product_Service::search_products(
						array(
							'keywords'     => explode( ' ', mb_strtolower( $q, 'UTF-8' ) ),
							'min_price'    => $s_min,
							'max_price'    => $s_max,
							'sort'         => $s_sort,
							'limit'        => 6,
							'exclude_urls' => 'price_asc' === $s_sort ? array() : $shown_urls,
						)
					);
					if ( 'price_asc' !== $s_sort ) {
						$tool_products = self::filter_out_shown_ids( $tool_products, $shown_ids );
					}
					$product_candidates = self::index_product_candidates( $product_candidates, $tool_products );

					if ( empty( $tool_products ) ) {
						$had_empty_search     = true;
						$tool_summary_lines[] = 'search_products("' . $q . '"): ingen matchende produkter i katalogen';
					} else {
						$tool_summary_lines[] = 'search_products("' . $q . '"): ' . count( $tool_products ) . ' treff (ID: ' . implode( ', ', array_column( $tool_products, 'id' ) ) . ')';
					}

					$compact_result = empty( $tool_products )
						? 'Ingen produkter funnet i databasen som matcher søket.'
						: self::compact_products_for_llm( $tool_products );

					$tool_results[] = array(
						'id'     => $call_id,
						'name'   => $fn_name,
						'result' => $compact_result,
					);
				} elseif ( 'search_pubmed' === $fn_name ) {
					$q                    = ! empty( $fn_args['query'] ) ? (string) $fn_args['query'] : $user_message;
					$pubmed_records       = self::search_pubmed( $q, 3 );
					$tool_summary_lines[] = empty( $pubmed_records )
						? 'search_pubmed("' . $q . '"): ingen PubMed-treff'
						: 'search_pubmed("' . $q . '"): ' . count( $pubmed_records ) . ' artikler';
					$tool_results[]       = array(
						'id'     => $call_id,
						'name'   => $fn_name,
						'result' => empty( $pubmed_records )
							? 'Ingen PubMed-oversiktsartikler funnet for dette søket.'
							: $pubmed_records,
					);
				} else {
					$tool_results[] = array(
						'id'     => $call_id,
						'name'   => $fn_name,
						'result' => 'Ukjent verktøy.',
					);
				}
			}

			if ( empty( $tool_results ) ) {
				break;
			}

			$tool_exchanges[] = array(
				'raw_turn'     => $ai_res['raw_turn'],
				'tool_results' => $tool_results,
			);

			$continuation_request = array(
				'provider'              => $ai_res['provider'],
				'model'                 => $ai_res['model'],
				'allow_failover'        => false,
				'system'                => $system_instruction,
				'messages'              => $messages,
				'tool_exchanges'        => $tool_exchanges,
				'tools'                 => $tools,
				'disable_further_tools' => ( $tool_round >= $max_tool_rounds || ! $had_empty_search ),
				'temperature'           => 0.1,
				'max_tokens'            => 2000,
				'thinking_level'        => 'LOW',
				'claude_effort'         => Gear_Engine_AI_Client::get_claude_effort(),
				'expect_json'           => true,
				'response_schema'       => self::get_response_schema(),
				'timeout'               => 35,
			);
			$ai_res = Gear_Engine_AI_Client::generate( $continuation_request );

			if ( empty( $ai_res['ok'] ) && 400 === (int) ( $ai_res['status'] ?? 0 ) ) {
				unset( $continuation_request['response_schema'] );
				$ai_res = Gear_Engine_AI_Client::generate( $continuation_request );
			}

			if ( empty( $ai_res['ok'] ) ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( '[Gear Engine Chat] Tool continuation failed: ' . (string) ( $ai_res['error'] ?? 'unknown' ) . ' (HTTP ' . (int) ( $ai_res['status'] ?? 0 ) . ')' );
				}
				return new WP_REST_Response(
					array(
						'message'  => 'Beklager, jeg fikk et midlertidig problem da jeg hentet produktdetaljene. Vennligst prøv igjen.',
						'choices'  => array( 'Prøv igjen' ),
						'card'     => array( 'type' => 'none', 'data' => array() ),
						'is_error' => true,
					),
					200
				);
			}
		}

		// Tool-less JSON synthesis safety net if the model still returned tool_use or empty text after tool rounds.
		if ( '' === trim( (string) ( $ai_res['text'] ?? '' ) ) && ! empty( $tool_exchanges ) ) {
			$synth_messages = $messages;
			$last_msg_idx   = count( $synth_messages ) - 1;
			if ( $last_msg_idx >= 0 && isset( $synth_messages[ $last_msg_idx ]['parts'][0]['text'] ) ) {
				$synth_messages[ $last_msg_idx ]['parts'][0]['text'] .= "\n\nVERKTØYRESULTAT (ingen flere søk tillatt — svar brukeren direkte som gyldig JSON, og bruk card.type='none' hvis ingen produkter passer):\n" . implode( "\n", $tool_summary_lines );
			}
			$synth_request = array(
				'provider'              => $ai_res['provider'],
				'model'                 => $ai_res['model'],
				'allow_failover'        => false,
				'system'                => $system_instruction,
				'messages'              => $synth_messages,
				'tools'                 => array(),
				'disable_further_tools' => true,
				'temperature'           => 0.1,
				'max_tokens'            => 2000,
				'thinking_level'        => 'LOW',
				'claude_effort'         => Gear_Engine_AI_Client::get_claude_effort(),
				'expect_json'           => true,
				'response_schema'       => self::get_response_schema(),
				'timeout'               => 35,
			);
			$synth_res = Gear_Engine_AI_Client::generate( $synth_request );
			if ( empty( $synth_res['ok'] ) && 400 === (int) ( $synth_res['status'] ?? 0 ) ) {
				unset( $synth_request['response_schema'] );
				$synth_res = Gear_Engine_AI_Client::generate( $synth_request );
			}
			if ( ! empty( $synth_res['ok'] ) && '' !== trim( (string) ( $synth_res['text'] ?? '' ) ) ) {
				$ai_res = $synth_res;
			}
		}

		// Ensure candidate response is valid JSON, with plain-prose fallback if the model answered cleanly without JSON.
		$json_text = trim( (string) ( $ai_res['text'] ?? '' ) );
		$bot_data  = self::repair_and_decode_json( $json_text );

		if ( ! $bot_data ) {
			if (
				mb_strlen( $json_text, 'UTF-8' ) >= 15
				&& 0 !== strpos( $json_text, '{' )
				&& 0 !== strpos( $json_text, '[' )
				&& false === strpos( $json_text, '"card"' )
			) {
				$bot_data = array(
					'message'     => $json_text,
					'multiselect' => false,
					'choices'     => '' !== $area_slug
						? array( 'Lag øvelser for ' . $area_slug, 'Finn treningsutstyr', 'Start ny vurdering' )
						: array( 'Lag treningsprogram', 'Finn riktig treningsutstyr', 'Jeg har vondt et sted' ),
					'card'        => array( 'type' => 'none', 'data' => array() ),
				);
			} else {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( '[Gear Engine Chat] Invalid JSON candidate: ' . mb_substr( $json_text, 0, 240, 'UTF-8' ) );
				}
				return new WP_REST_Response(
					array(
						'message'  => 'Beklager, jeg fant informasjonen, men slet med å formatere den. Kan du prøve å spørre på nytt?',
						'choices'  => array( 'Prøv igjen' ),
						'card'     => array( 'type' => 'none', 'data' => array() ),
						'is_error' => true,
					),
					200
				);
			}
		}

		// Normalize cards, hydrate product_ids & library_id exercises, and enforce safety gate.
		$rationales = class_exists( 'Gear_Engine_Exercise_Selection' ) ? Gear_Engine_Exercise_Selection::extract_rationales( $bot_data ) : array();
		$bot_data   = self::normalize_bot_response( $bot_data, $exercise_candidates, $product_candidates, $rationales, $article_candidates );
		if ( class_exists( 'Gear_Engine_Exercise_Selection' ) ) {
			$bot_data = Gear_Engine_Exercise_Selection::finalize_response( $bot_data, $selection, $rationales );
		}

		return new WP_REST_Response( $bot_data, 200 );
	}

	/**
	 * Build a clinic search response payload from Google Places without roundtripping back through the LLM.
	 *
	 * @param string $location  Location query string.
	 * @param string $area_slug Active body-area slug, if any.
	 * @return array<string, mixed>
	 */
	private static function build_clinic_lookup_response( string $location, string $area_slug ): array {
		$places_key = trim( (string) get_option( 'gae_google_places_key', '' ) );
		if ( '' === $places_key ) {
			return array(
				'message'     => 'Klinikksøk er ikke aktivert ennå fordi Google Places API-nøkkel mangler i Gear Engine > Settings.',
				'multiselect' => false,
				'card'        => array( 'type' => 'none', 'data' => array() ),
				'choices'     => array( 'Lag treningsprogram', 'Finn riktig treningsutstyr' ),
			);
		}

		$loc     = '' !== trim( $location ) ? sanitize_text_field( $location ) : 'området';
		$clinics = self::search_google_places( $loc );

		if ( empty( $clinics ) ) {
			return array(
				'message'     => 'Jeg fant dessverre ingen fysioterapeuter i ' . ucfirst( $loc ) . ' akkurat nå. Sjekk gjerne om stedsnavnet er stavet riktig, eller prøv en større by i nærheten.',
				'multiselect' => false,
				'card'        => array( 'type' => 'none', 'data' => array() ),
				'choices'     => array( 'Prøv et annet sted', 'Lag treningsprogram', 'Finn riktig treningsutstyr' ),
			);
		}

		$followup_choices = '' !== $area_slug
			? array( 'Lag øvelser for ' . $area_slug, 'Hva kan dette være?', 'Finn nyttige hjelpemidler' )
			: array( 'Lag treningsprogram', 'Finn riktig treningsutstyr', 'Start ny vurdering' );

		return array(
			'message'     => 'Det er veldig lurt å få en lokal fagperson til å undersøke plagene dine. Jeg har søkt opp noen av de best vurderte klinikkene i **' . ucfirst( $loc ) . "** for deg her:\n\nDu kan kontakte dem direkte eller se veibeskrivelse via knappene.",
			'multiselect' => false,
			'card'        => array(
				'type' => 'liste',
				'data' => array(
					'tittel' => 'Klinikker i ' . ucfirst( $loc ),
					'items'  => $clinics,
				),
			),
			'choices'     => $followup_choices,
		);
	}

	/**
	 * Search Google Places API for physiotherapists in a given location,
	 * with 24-hour transient caching and parallel photo media lookups.
	 *
	 * @param string $location Location query string.
	 * @return array<int, array<string, mixed>>
	 */
	public static function search_google_places( string $location ): array {
		$api_key = trim( (string) get_option( 'gae_google_places_key', '' ) );
		if ( '' === $api_key ) {
			return array();
		}

		$norm_loc  = mb_strtolower( trim( preg_replace( '/\s+/', ' ', $location ) ), 'UTF-8' );
		$cache_key = 'gear_engine_places_v3_' . md5( $norm_loc );
		$can_cache = defined( 'WPINC' ) && function_exists( 'get_transient' );

		if ( $can_cache ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$url  = 'https://places.googleapis.com/v1/places:searchText';
		$body = array(
			'textQuery'      => 'fysioterapeut i ' . $location,
			'languageCode'   => 'no',
			'maxResultCount' => 10,
		);

		$response = wp_remote_post(
			$url,
			array(
				'headers' => array(
					'Content-Type'     => 'application/json',
					'X-Goog-Api-Key'   => $api_key,
					'X-Goog-FieldMask' => 'places.displayName,places.formattedAddress,places.rating,places.userRatingCount,places.googleMapsUri,places.photos,places.nationalPhoneNumber,places.websiteUri',
					'Referer'          => home_url( '/' ),
				),
				'body'    => wp_json_encode( $body ),
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array();
		}

		$data    = json_decode( wp_remote_retrieve_body( $response ), true );
		$results = array();

		if ( ! empty( $data['places'] ) && is_array( $data['places'] ) ) {
			$places = $data['places'];

			usort(
				$places,
				static function ( $a, $b ): int {
					$rA = isset( $a['rating'] ) ? (float) $a['rating'] : 0.0;
					$rB = isset( $b['rating'] ) ? (float) $b['rating'] : 0.0;
					if ( abs( $rA - $rB ) < 0.001 ) {
						$revA = isset( $a['userRatingCount'] ) ? (int) $a['userRatingCount'] : 0;
						$revB = isset( $b['userRatingCount'] ) ? (int) $b['userRatingCount'] : 0;
						return $revB - $revA;
					}
					return ( $rB > $rA ) ? 1 : -1;
				}
			);

			$top_places = array_slice( $places, 0, 4 );
			$photo_urls = self::fetch_place_photos_parallel( $top_places, $api_key );

			foreach ( $top_places as $idx => $place ) {
				$rating  = isset( $place['rating'] ) ? (string) $place['rating'] : 'Ny';
				$phone   = isset( $place['nationalPhoneNumber'] ) ? preg_replace( '/[^0-9+ ]/', '', (string) $place['nationalPhoneNumber'] ) : '';
				$address = isset( $place['formattedAddress'] ) ? str_replace( ', Norge', '', (string) $place['formattedAddress'] ) : 'Adresse ikke oppgitt';
				$target  = ! empty( $place['websiteUri'] ) ? $place['websiteUri'] : ( $place['googleMapsUri'] ?? '#' );

				$results[] = array(
					'tittel'    => $place['displayName']['text'] ?? 'Fysioterapeut',
					'rating'    => $rating,
					'adresse'   => $address,
					'telefon'   => $phone,
					'url'       => $target,
					'bilde_url' => $photo_urls[ $idx ] ?? '',
				);
			}
		}

		if ( $can_cache && ! empty( $results ) && function_exists( 'set_transient' ) ) {
			$has_photo = false;
			foreach ( $results as $item ) {
				if ( ! empty( $item['bilde_url'] ) ) {
					$has_photo = true;
					break;
				}
			}
			set_transient( $cache_key, $results, $has_photo ? DAY_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
		}

		return $results;
	}

	/**
	 * Fetch up to 4 clinic photo URIs concurrently when WpOrg\Requests is available.
	 *
	 * @param array<int, array<string, mixed>> $places  Top places slice.
	 * @param string                           $api_key Google Places API key.
	 * @return array<int, string> Map of place index to photoUri.
	 */
	private static function fetch_place_photos_parallel( array $places, string $api_key ): array {
		$headers = array(
			'X-Goog-Api-Key' => $api_key,
			'Referer'        => function_exists( 'home_url' ) ? home_url( '/' ) : '',
		);

		$media_requests = array();
		foreach ( $places as $idx => $place ) {
			if ( ! empty( $place['photos'][0]['name'] ) ) {
				$photo_name             = (string) $place['photos'][0]['name'];
				$media_requests[ $idx ] = array(
					'url'     => "https://places.googleapis.com/v1/{$photo_name}/media?maxHeightPx=400&maxWidthPx=400&skipHttpRedirect=true",
					'headers' => $headers,
					'type'    => 'GET',
				);
			}
		}

		if ( empty( $media_requests ) ) {
			return array();
		}

		$normalize_photo_uri = static function ( string $uri ): string {
			$uri = trim( $uri );
			if ( '' === $uri ) {
				return '';
			}
			if ( 0 === strpos( $uri, '//' ) ) {
				return 'https:' . $uri;
			}
			return $uri;
		};

		$skip_requests_multiple = function_exists( 'has_filter' ) && has_filter( 'pre_http_request' );
		$photo_urls             = array();
		if ( ! $skip_requests_multiple && class_exists( '\\WpOrg\\Requests\\Requests' ) ) {
			try {
				$responses = \WpOrg\Requests\Requests::request_multiple(
					$media_requests,
					array( 'timeout' => 5 )
				);
				foreach ( $responses as $idx => $res ) {
					if ( is_object( $res ) && ! empty( $res->success ) && ! empty( $res->body ) ) {
						$media_data = json_decode( (string) $res->body, true );
						if ( ! empty( $media_data['photoUri'] ) ) {
							$normalized = $normalize_photo_uri( (string) $media_data['photoUri'] );
							if ( '' !== $normalized ) {
								$photo_urls[ $idx ] = $normalized;
							}
						}
					}
				}
				if ( ! empty( $photo_urls ) ) {
					return $photo_urls;
				}
			} catch ( \Throwable $e ) {
				// Fall through to sequential fallback on transport errors.
			}
		}

		foreach ( $media_requests as $idx => $req ) {
			$media_res = wp_remote_get(
				$req['url'],
				array(
					'timeout' => 5,
					'headers' => $headers,
				)
			);
			if ( is_wp_error( $media_res ) ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log( '[Gear Engine Physio Chat] Google Places photo lookup WP_Error: ' . $media_res->get_error_message() );
				}
				continue;
			}
			$status_code = (int) wp_remote_retrieve_response_code( $media_res );
			$body_raw    = wp_remote_retrieve_body( $media_res );
			if ( 200 !== $status_code ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log( sprintf( '[Gear Engine Physio Chat] Google Places photo HTTP %d: %s', $status_code, substr( $body_raw, 0, 300 ) ) );
				}
				continue;
			}
			$media_data = json_decode( $body_raw, true );
			if ( ! empty( $media_data['photoUri'] ) ) {
				$normalized = $normalize_photo_uri( (string) $media_data['photoUri'] );
				if ( '' !== $normalized ) {
					$photo_urls[ $idx ] = $normalized;
				}
			}
		}

		return $photo_urls;
	}

	/**
	 * Safely read and decode a local JSON file.
	 *
	 * @param string $path File path.
	 * @return array<string, mixed>
	 */
	public static function read_safe_json( string $path ): array {
		if ( ! file_exists( $path ) ) {
			return array();
		}
		$content = file_get_contents( $path );
		if ( false === $content ) {
			return array();
		}
		$decoded = json_decode( $content, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Robustly parse and repair LLM JSON responses.
	 *
	 * @param string $json_text Raw LLM output.
	 * @return array<string, mixed>|null
	 */
	private static function repair_and_decode_json( string $json_text ): ?array {
		$start = strpos( $json_text, '{' );
		$end   = strrpos( $json_text, '}' );

		if ( false !== $start && false !== $end && $end >= $start ) {
			$json_text = substr( $json_text, $start, $end - $start + 1 );
		}

		$decoded = json_decode( $json_text, true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}

		$fixed   = preg_replace( '/[\x00-\x1F\x7F]/u', '', $json_text );
		$fixed   = preg_replace( '/(?<!\\\\)\r/', '', (string) $fixed );
		$decoded = json_decode( (string) $fixed, true );

		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Normalize bot response structure, hydrate products/exercises/articles, and clean message Markdown.
	 *
	 * @param array<string, mixed>              $bot_data            Parsed AI response.
	 * @param array<int, array<string, mixed>>  $exercise_candidates Curated CPT exercise candidates.
	 * @param array<int, array<string, mixed>>  $product_candidates  Pre-retrieved/tool CPT product candidates keyed by ID.
	 * @param array<string, string>             $rationales          Per-exercise rationales keyed by library_id.
	 * @param array<int, array<string, mixed>>  $article_candidates  Pre-retrieved published site articles keyed by post ID.
	 * @return array<string, mixed>
	 */
	private static function normalize_bot_response(
		array $bot_data,
		array $exercise_candidates = array(),
		array $product_candidates = array(),
		array $rationales = array(),
		array $article_candidates = array()
	): array {
		if ( ! isset( $bot_data['card'] ) || ! is_array( $bot_data['card'] ) ) {
			$bot_data['card'] = array( 'type' => 'none', 'data' => array() );
		}

		$card_type = strtolower( (string) ( $bot_data['card']['type'] ?? 'none' ) );
		$card_data = is_array( $bot_data['card']['data'] ?? null ) ? $bot_data['card']['data'] : array();
		$items     = is_array( $card_data['items'] ?? null ) ? $card_data['items'] : array();

		if ( 'triage_resultat' === $card_type ) {
			$raw_title = trim( (string) ( $card_data['tittel'] ?? '' ) );
			if ( '' === $raw_title || in_array( mb_strtolower( $raw_title, 'UTF-8' ), array( 'arbeidshypotese', 'foreløpig arbeidshypotese', 'oppsummering', 'vurdering' ), true ) ) {
				$hypo = trim( wp_strip_all_tags( (string) ( $card_data['notat_hypotese'] ?? '' ) ) );
				$hypo = (string) preg_replace( '/^(?:klinisk bilde forenlig med|foreløpig arbeidshypotese:?|arbeidshypotese:?|mistenkt)\s+/iu', '', $hypo );
				$hypo = trim( explode( '.', $hypo )[0] );
				if ( '' !== $hypo ) {
					$derived = mb_substr( $hypo, 0, 70, 'UTF-8' );
					$derived = mb_strtoupper( mb_substr( $derived, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $derived, 1, null, 'UTF-8' );
					$bot_data['card']['data']['tittel'] = $derived;
				} else {
					$cat = trim( (string) ( $card_data['kategori'] ?? '' ) );
					$bot_data['card']['data']['tittel'] = '' !== $cat ? 'Vurdering: ' . $cat : 'Klinisk vurdering';
				}
				$card_data['tittel'] = $bot_data['card']['data']['tittel'];
			}
		}

		// Hydrate optional article recommendations from validated candidates only (never invent URLs).
		$requested_article_ids = array();
		if ( ! empty( $bot_data['article_ids'] ) && is_array( $bot_data['article_ids'] ) ) {
			$requested_article_ids = $bot_data['article_ids'];
		}
		if ( 'artikler' === $card_type && ! empty( $card_data['article_ids'] ) && is_array( $card_data['article_ids'] ) ) {
			$requested_article_ids = array_merge( $requested_article_ids, $card_data['article_ids'] );
		}
		unset( $bot_data['article_ids'] );

		$hydrated_articles = array();
		if ( ! empty( $requested_article_ids ) && ! empty( $article_candidates ) ) {
			$seen_art = array();
			foreach ( $requested_article_ids as $raw_art_id ) {
				$art_id = absint( $raw_art_id );
				if ( $art_id <= 0 || isset( $seen_art[ $art_id ] ) || ! isset( $article_candidates[ $art_id ] ) ) {
					continue;
				}
				$seen_art[ $art_id ] = true;
				$art                 = $article_candidates[ $art_id ];
				$hydrated_articles[] = array(
					'id'     => (int) $art['id'],
					'tittel' => (string) ( $art['tittel'] ?? '' ),
					'utdrag' => (string) ( $art['utdrag'] ?? '' ),
					'url'    => (string) ( $art['url'] ?? '' ),
				);
				if ( count( $hydrated_articles ) >= 3 ) {
					break;
				}
			}
		}
		if ( ! empty( $hydrated_articles ) ) {
			$bot_data['articles'] = $hydrated_articles;
		} else {
			unset( $bot_data['articles'] );
		}
		if ( 'artikler' === $card_type ) {
			$bot_data['card'] = array( 'type' => 'none', 'data' => array() );
			$card_type        = 'none';
			$card_data        = array();
		}

		// Protect card type mismatches between clinic list and product grid.
		if ( 'liste' === $card_type && ! empty( $items[0] ) && is_array( $items[0] ) ) {
			if ( ! isset( $items[0]['rating'] ) && ! isset( $items[0]['adresse'] ) ) {
				$card_type = 'grid';
			}
		} elseif ( 'grid' === $card_type && ! empty( $items[0] ) && is_array( $items[0] ) ) {
			if ( isset( $items[0]['rating'] ) || isset( $items[0]['adresse'] ) ) {
				$card_type = 'liste';
			}
		}
		$bot_data['card']['type'] = $card_type;

		// Hydrate product cards via product_ids / product_id (fast, hallucination-free path).
		if ( 'grid' === $card_type ) {
			$product_ids = is_array( $card_data['product_ids'] ?? null ) ? $card_data['product_ids'] : array();
			if ( ! empty( $product_ids ) ) {
				$hydrated = self::hydrate_products( $product_ids, $product_candidates );
				if ( ! empty( $hydrated ) ) {
					$bot_data['card']['data']['items'] = $hydrated;
				}
			}
			unset( $bot_data['card']['data']['product_ids'] );

			if ( empty( $bot_data['card']['data']['items'] ) || ! is_array( $bot_data['card']['data']['items'] ) ) {
				$bot_data['card'] = array( 'type' => 'none', 'data' => array() );
			} else {
				foreach ( $bot_data['card']['data']['items'] as &$item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}
					$item['tittel']    = $item['tittel'] ?? 'Anbefalt treningsutstyr';
					$item['butikk']    = $item['butikk'] ?? 'Nettbutikk';
					$item['pris']      = $item['pris'] ?? 'Sjekk pris';
					$item['url']       = $item['url'] ?? '#';
					$item['bilde_url'] = ! empty( $item['bilde_url'] ) ? $item['bilde_url'] : 'https://placehold.co/600x450/1e293b/ffffff?text=Bilde+mangler';
				}
				unset( $item );
			}
		} elseif ( in_array( $card_type, array( 'stort_kort', 'lite_kort' ), true ) ) {
			$single_id = absint( $card_data['product_id'] ?? 0 );
			if ( $single_id > 0 ) {
				$hydrated = self::hydrate_products( array( $single_id ), $product_candidates );
				if ( ! empty( $hydrated[0] ) ) {
					$bot_data['card']['data'] = array_merge( $card_data, $hydrated[0] );
				}
			} elseif ( empty( $card_data['tittel'] ) && ! empty( $card_data['items'][0] ) && is_array( $card_data['items'][0] ) ) {
				$bot_data['card']['data'] = $card_data['items'][0];
			}
			unset( $bot_data['card']['data']['product_id'] );

			if ( empty( $bot_data['card']['data']['tittel'] ) && empty( $bot_data['card']['data']['url'] ) ) {
				$bot_data['card'] = array( 'type' => 'none', 'data' => array() );
			} else {
				$d              = &$bot_data['card']['data'];
				$d['tittel']    = $d['tittel'] ?? 'Anbefalt treningsutstyr';
				$d['butikk']    = $d['butikk'] ?? 'Nettbutikk';
				$d['pris']      = $d['pris'] ?? 'Sjekk pris';
				$d['url']       = $d['url'] ?? '#';
				$d['bilde_url'] = ! empty( $d['bilde_url'] ) ? $d['bilde_url'] : 'https://placehold.co/600x450/1e293b/ffffff?text=Bilde+mangler';
				unset( $d );
			}
		}

		// Hydrate and validate exercises.
		if ( 'exorlive' === strtolower( (string) ( $bot_data['card']['type'] ?? 'none' ) ) ) {
			if ( ! isset( $bot_data['card']['data'] ) || ! is_array( $bot_data['card']['data'] ) ) {
				$bot_data['card']['data'] = array();
			}

			$exercises = $bot_data['card']['data']['ovelser'] ?? array();
			$exercises = is_array( $exercises ) ? array_slice( array_values( $exercises ), 0, self::GEAR_ENGINE_MAX_EXERCISES_PER_PROGRAM ) : array();

			if ( ! empty( $exercise_candidates ) ) {
				$candidate_map = array();
				foreach ( $exercise_candidates as $candidate ) {
					if ( isset( $candidate['id'] ) ) {
						$candidate_map[ (string) absint( $candidate['id'] ) ] = $candidate;
					}
				}

				$selected_exercises = array();
				$selected_ids       = array();
				foreach ( $exercises as $exercise ) {
					if ( ! is_array( $exercise ) ) {
						continue;
					}
					$library_id = $exercise['library_id'] ?? $exercise['exercise_id'] ?? '';
					if ( ! is_scalar( $library_id ) || ! preg_match( '/^\d+$/', (string) $library_id ) ) {
						continue;
					}
					$library_id = (string) absint( $library_id );
					if ( '' === $library_id || isset( $selected_ids[ $library_id ] ) || ! isset( $candidate_map[ $library_id ] ) ) {
						continue;
					}

					$record       = $candidate_map[ $library_id ];
					$raw_reason   = $rationales[ $library_id ] ?? ( $exercise['begrunnelse'] ?? '' );
					$clean_reason = is_scalar( $raw_reason ) ? mb_substr( sanitize_text_field( (string) $raw_reason ), 0, 300, 'UTF-8' ) : '';

					$selected_exercises[]        = array(
						'library_id'        => (int) $record['id'],
						'navn'              => $record['title'],
						'beskrivelse'       => $record['description'],
						'reps'              => $record['dosage'],
						'begrunnelse'       => $clean_reason,
						'equipment'         => $record['equipment'] ?? array(),
						'role_label'        => class_exists( 'Gear_Engine_Protocol_Viewer' ) ? Gear_Engine_Protocol_Viewer::get_role_label( (string) ( $record['role'] ?? '' ) ) : '',
						'bilde_url'         => '',
						'exorlive_id'       => $record['exorlive_id'],
						'video_culture'     => $record['video_culture'],
						'video_url'         => $record['video_url'],
						'attribution_url'   => $record['attribution_url'],
						'equipment_details' => $record['equipment_details'] ?? array(),
					);
					$selected_ids[ $library_id ] = true;
				}
				$bot_data['card']['data']['ovelser'] = $selected_exercises;
				if ( empty( $selected_exercises ) ) {
					$bot_data['card'] = array( 'type' => 'none', 'data' => array() );
				}

				$exercises = $selected_exercises;
			}

			foreach ( $exercises as &$exercise ) {
				if ( ! is_array( $exercise ) ) {
					continue;
				}

				$exercise_id         = $exercise['exorlive_id'] ?? '';
				$culture             = $exercise['video_culture'] ?? 'nb-NO';
				$video_url           = $exercise['video_url'] ?? '';
				$has_exorlive_source = is_scalar( $exercise_id ) && '' !== trim( (string) $exercise_id );

				if ( ! $has_exorlive_source && is_scalar( $video_url ) ) {
					$video_parts = wp_parse_url( (string) $video_url );
					if (
						is_array( $video_parts )
						&& in_array( strtolower( (string) ( $video_parts['host'] ?? '' ) ), array( 'exorlive.com', 'www.exorlive.com' ), true )
						&& '/video/' === ( $video_parts['path'] ?? '' )
					) {
						$query = array();
						parse_str( (string) ( $video_parts['query'] ?? '' ), $query );
						$exercise_id         = $query['ex'] ?? '';
						$culture             = $query['culture'] ?? 'nb-NO';
						$has_exorlive_source = true;
					}
				}

				if ( ! $has_exorlive_source && is_scalar( $video_url ) && false !== stripos( (string) $video_url, 'exorlive.com' ) ) {
					$has_exorlive_source = true;
				}
				if ( ! $has_exorlive_source ) {
					continue;
				}

				$canonical_url               = Gear_Engine_Exercise_Service::build_exorlive_video_url( $exercise_id, $culture );
				$exercise['exorlive_id']     = '' !== $canonical_url ? trim( (string) $exercise_id ) : '';
				$exercise['video_culture']   = '' !== $canonical_url && is_scalar( $culture ) && preg_match( '/^[a-z]{2}-[A-Z]{2}$/', (string) $culture ) ? (string) $culture : 'nb-NO';
				$exercise['video_url']       = $canonical_url;
				$exercise['attribution_url'] = '' !== $canonical_url ? 'https://www.exorlive.com/no/ovelser-i-exorlive' : '';
			}
			unset( $exercise );

			if ( 'exorlive' === strtolower( (string) ( $bot_data['card']['type'] ?? 'none' ) ) ) {
				$bot_data['card']['data']['ovelser'] = $exercises;
			}
		}

		// Clean choices.
		if ( isset( $bot_data['choices'] ) && is_array( $bot_data['choices'] ) ) {
			$clean_choices = array();
			foreach ( $bot_data['choices'] as $c ) {
				if ( is_string( $c ) && '' !== trim( $c ) ) {
					$clean_choices[] = sanitize_text_field( trim( $c ) );
				} elseif ( is_array( $c ) && ! empty( $c['text'] ) ) {
					$clean_choices[] = sanitize_text_field( trim( (string) $c['text'] ) );
				} elseif ( is_array( $c ) && ! empty( $c['label'] ) ) {
					$clean_choices[] = sanitize_text_field( trim( (string) $c['label'] ) );
				}
			}
			$bot_data['choices'] = array_values( array_unique( $clean_choices ) );
		}

		if ( empty( $bot_data['choices'] ) ) {
			$bot_data['choices'] = array( 'Jeg har vondt et sted', 'Lag treningsprogram', 'Finn riktig treningsutstyr' );
		}

		$bot_data['multiselect'] = ! empty( $bot_data['multiselect'] );

		// Keep message as clean plain Markdown (frontend handles XSS-safe rendering with zero double-escaping).
		if ( isset( $bot_data['message'] ) && is_string( $bot_data['message'] ) ) {
			$bot_data['message'] = trim( wp_strip_all_tags( $bot_data['message'] ) );
			$bot_data['message'] = self::hydrate_inline_product_links( $bot_data['message'], $product_candidates );
		}

		return $bot_data;
	}

	/**
	 * Validate and hydrate inline `[Label](product:123)` links into verified `{sponsored}` Markdown links.
	 *
	 * @param string                             $message            Sanitized Markdown message.
	 * @param array<int, array<string, mixed>>   $product_candidates Candidate products keyed by ID.
	 * @return string
	 */
	private static function hydrate_inline_product_links( string $message, array $product_candidates ): string {
		if ( '' === $message || false === stripos( $message, '](product:' ) ) {
			return $message;
		}

		if ( ! preg_match_all( '/\[([^\]]+)\]\(product:(\d+)\)/i', $message, $matches ) ) {
			return $message;
		}

		$ids         = array_map( 'absint', $matches[2] );
		$hydrated    = self::hydrate_products( $ids, $product_candidates );
		$by_id       = array();
		foreach ( $hydrated as $product ) {
			$pid = absint( $product['id'] ?? 0 );
			if ( $pid > 0 ) {
				$by_id[ $pid ] = $product;
			}
		}

		$result = preg_replace_callback(
			'/\[([^\]]+)\]\(product:(\d+)\)(?:\s*\(sponset\s+lenke\))?/iu',
			static function ( array $m ) use ( $by_id ): string {
				$label = trim( (string) $m[1] );
				$pid   = absint( $m[2] );
				$prod  = $by_id[ $pid ] ?? null;
				$url   = is_array( $prod ) ? trim( (string) ( $prod['url'] ?? '' ) ) : '';
				if ( '' !== $url && 1 === preg_match( '/^https?:\/\//i', $url ) ) {
					return '[' . $label . '](' . $url . '){sponsored}';
				}
				return $label;
			},
			$message
		);

		return is_string( $result ) ? $result : $message;
	}

	/**
	 * Enforce lightweight IP-based transient rate limiting in full WordPress runtime.
	 *
	 * @return bool True if request is allowed.
	 */
	private static function check_rate_limit(): bool {
		if ( ! defined( 'WPINC' ) || ! function_exists( 'get_transient' ) ) {
			return true;
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( '' === $ip ) {
			return true;
		}
		$key   = 'gear_engine_chat_rl_' . md5( $ip );
		$count = (int) get_transient( $key );
		if ( $count >= self::RATE_LIMIT_MAX_REQUESTS ) {
			return false;
		}
		set_transient( $key, $count + 1, self::RATE_LIMIT_WINDOW_SECONDS );
		return true;
	}

	/**
	 * Decode, slice, and validate chat history from base64 payload.
	 *
	 * @param string $history_b64 Base64-encoded URI-encoded JSON history.
	 * @return array<int, array<string, mixed>>
	 */
	private static function parse_sanitized_history( string $history_b64 ): array {
		if ( '' === $history_b64 || strlen( $history_b64 ) > 120000 ) {
			return array();
		}
		$decoded_b64 = base64_decode( $history_b64, true );
		if ( false === $decoded_b64 ) {
			return array();
		}
		$raw_history = json_decode( urldecode( $decoded_b64 ), true );
		if ( ! is_array( $raw_history ) ) {
			return array();
		}

		$clean = array();
		foreach ( array_slice( $raw_history, -10 ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$role = (string) ( $item['role'] ?? '' );
			if ( ! in_array( $role, array( 'user', 'model' ), true ) ) {
				continue;
			}
			$text = $item['parts'][0]['text'] ?? null;
			if ( ! is_string( $text ) || '' === trim( $text ) ) {
				continue;
			}
			if ( mb_strlen( $text, 'UTF-8' ) > 4000 ) {
				$text = mb_substr( $text, 0, 4000, 'UTF-8' );
			}
			$clean[] = array(
				'role'  => $role,
				'parts' => array( array( 'text' => $text ) ),
			);
		}

		while ( ! empty( $clean ) && 'model' === $clean[0]['role'] ) {
			array_shift( $clean );
		}

		return $clean;
	}

	/**
	 * Extract previously shown product URLs and IDs from both full and compact history entries.
	 *
	 * @param array<int, array<string, mixed>> $history Sanitized history.
	 * @return array{0: string[], 1: int[]} [shown_urls, shown_ids]
	 */
	private static function extract_shown_products( array $history ): array {
		$shown_urls = array();
		$shown_ids  = array();

		foreach ( $history as $h_item ) {
			if ( ( $h_item['role'] ?? '' ) !== 'model' ) {
				continue;
			}
			$txt = (string) ( $h_item['parts'][0]['text'] ?? '' );
			if ( '' === $txt ) {
				continue;
			}

			$decoded = json_decode( $txt, true );
			if ( is_array( $decoded ) && isset( $decoded['card']['data'] ) && is_array( $decoded['card']['data'] ) ) {
				$cdata = $decoded['card']['data'];
				foreach ( (array) ( $cdata['shown_urls'] ?? array() ) as $u ) {
					if ( is_string( $u ) && '' !== trim( $u ) && '#' !== $u ) {
						$shown_urls[] = trim( $u );
					}
				}
				foreach ( (array) ( $cdata['shown_ids'] ?? array() ) as $pid ) {
					$pid = absint( $pid );
					if ( $pid > 0 ) {
						$shown_ids[] = $pid;
					}
				}
				foreach ( (array) ( $cdata['items'] ?? array() ) as $item ) {
					if ( is_array( $item ) ) {
						if ( ! empty( $item['url'] ) && '#' !== $item['url'] ) {
							$shown_urls[] = trim( (string) $item['url'] );
						}
						if ( ! empty( $item['id'] ) ) {
							$shown_ids[] = absint( $item['id'] );
						}
					}
				}
				if ( ! empty( $cdata['url'] ) && '#' !== $cdata['url'] ) {
					$shown_urls[] = trim( (string) $cdata['url'] );
				}
			} elseif ( preg_match_all( '/"url"\s*:\s*"([^"]+)"/i', $txt, $m_urls ) ) {
				foreach ( $m_urls[1] as $u ) {
					if ( '#' !== $u && '' !== trim( $u ) ) {
						$shown_urls[] = trim( $u );
					}
				}
			}
		}

		return array(
			array_values( array_unique( $shown_urls ) ),
			array_values( array_unique( array_filter( $shown_ids ) ) ),
		);
	}

	/**
	 * Check if haystack contains any keyword from list.
	 *
	 * @param string             $haystack Lowercase text.
	 * @param array<int, string> $needles  Lowercase keywords.
	 * @return bool
	 */
	private static function contains_any( string $haystack, array $needles ): bool {
		foreach ( $needles as $kw ) {
			if ( false !== mb_strpos( $haystack, $kw ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Extract clean search keywords from user intent text.
	 *
	 * @param string $combined_intent Lowercase text.
	 * @return array<int, string>
	 */
	private static function extract_search_keywords( string $combined_intent ): array {
		$noise = array(
			'kjøpe', 'finne', 'beste', 'billig', 'billigste', 'har', 'dere', 'noen', 'gode', 'anbefal', 'pris', 'for',
			'trenger', 'ønsker', 'til', 'hva', 'med', 'vis', 'meg', 'andre', 'kan', 'du', 'jeg', 'vi', 'han', 'hun',
			'den', 'det', 'de', 'din', 'min', 'vår', 'hvilken', 'hvilke', 'hvem', 'hvor', 'hvordan', 'hvorfor', 'når',
			'velge', 'velg', 'mellom', 'disse', 'dette', 'denne', 'er', 'var', 'blir', 'ble', 'ha', 'hadde', 'få', 'fikk',
			'ta', 'gjøre', 'skal', 'vil', 'bør', 'må', 'bra', 'finnes', 'som', 'om', 'at', 'da', 'hvis', 'eller', 'men',
			'og', 'også', 'bare', 'kanskje', 'veldig', 'litt', 'mer', 'mest', 'mindre', 'minst', 'av', 'på', 'i', 'en',
			'et', 'ikke', 'ja', 'nei', 'flere', 'produkter', 'produkt', 'utstyr', 'utstyret', 'ting', 'under', 'over',
			'maks', 'max', 'opptil', 'budsjett', 'kroner',
		);

		$clean_msg = str_replace( array( '/', '-', '&', '+', '.', ',', '?', '!' ), ' ', $combined_intent );
		$raw_words = explode( ' ', $clean_msg );
		$keywords  = array();

		foreach ( $raw_words as $word ) {
			$word = trim( $word );
			if ( mb_strlen( $word, 'UTF-8' ) > 2 && ! in_array( $word, $noise, true ) && ! ctype_digit( $word ) ) {
				$keywords[] = $word;
			}
		}

		return array_values( array_unique( $keywords ) );
	}

	/**
	 * Remove products whose IDs were already shown in this session.
	 *
	 * @param array<int, array<string, mixed>> $products  Search results.
	 * @param array<int, int>                  $shown_ids Shown IDs.
	 * @return array<int, array<string, mixed>>
	 */
	private static function filter_out_shown_ids( array $products, array $shown_ids ): array {
		if ( empty( $shown_ids ) ) {
			return $products;
		}
		return array_values(
			array_filter(
				$products,
				static function ( array $p ) use ( $shown_ids ): bool {
					$id = absint( $p['id'] ?? 0 );
					return 0 === $id || ! in_array( $id, $shown_ids, true );
				}
			)
		);
	}

	/**
	 * Index candidate products by post ID for fast hydration.
	 *
	 * @param array<int, array<string, mixed>> $map      Existing map keyed by ID.
	 * @param array<int, array<string, mixed>> $products Newly retrieved products.
	 * @return array<int, array<string, mixed>>
	 */
	private static function index_product_candidates( array $map, array $products ): array {
		foreach ( $products as $p ) {
			$id = absint( $p['id'] ?? 0 );
			if ( $id > 0 ) {
				$map[ $id ] = $p;
			}
		}
		return $map;
	}

	/**
	 * Compact product representations for LLM input (saves tokens & latency).
	 *
	 * @param array<int, array<string, mixed>> $products Full product cards.
	 * @return array<int, array<string, mixed>>
	 */
	private static function compact_products_for_llm( array $products ): array {
		return array_map(
			static function ( array $p ): array {
				$entry = array(
					'id'     => (int) ( $p['id'] ?? 0 ),
					'tittel' => $p['tittel'] ?? '',
					'butikk' => $p['butikk'] ?? '',
					'pris'   => $p['pris'] ?? '',
				);
				if ( ! empty( $p['forpris'] ) ) {
					$entry['forpris'] = $p['forpris'];
				}
				if ( class_exists( 'Gear_Engine_Gear_Picker' ) && method_exists( 'Gear_Engine_Gear_Picker', 'get_enriched_specs_for_title' ) ) {
					$specs = Gear_Engine_Gear_Picker::get_enriched_specs_for_title( (string) ( $p['tittel'] ?? '' ) );
					if ( ! empty( $specs ) ) {
						$entry['specs'] = $specs;
					}
				}
				if ( ! empty( $p['beskrivelse'] ) ) {
					$entry['info'] = wp_trim_words( (string) $p['beskrivelse'], 18 );
				}
				return $entry;
			},
			$products
		);
	}

	/**
	 * Hydrate product cards from candidate map or CPT service by IDs.
	 *
	 * @param array<int, mixed>                $ids                Requested product IDs.
	 * @param array<int, array<string, mixed>> $product_candidates Map keyed by ID.
	 * @return array<int, array<string, mixed>>
	 */
	private static function hydrate_products( array $ids, array $product_candidates ): array {
		$resolved    = array();
		$missing_ids = array();
		$seen        = array();

		foreach ( $ids as $raw_id ) {
			$id = absint( $raw_id );
			if ( $id <= 0 || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			if ( isset( $product_candidates[ $id ] ) ) {
				$resolved[ $id ] = $product_candidates[ $id ];
			} else {
				$missing_ids[] = $id;
			}
			if ( count( $seen ) >= 6 ) {
				break;
			}
		}

		if ( ! empty( $missing_ids ) ) {
			foreach ( Gear_Engine_Product_Service::get_products_by_ids( $missing_ids ) as $item ) {
				$id = absint( $item['id'] ?? 0 );
				if ( $id > 0 ) {
					$resolved[ $id ] = $item;
				}
			}
		}

		$ordered = array();
		foreach ( array_keys( $seen ) as $id ) {
			if ( isset( $resolved[ $id ] ) ) {
				$ordered[] = $resolved[ $id ];
			}
		}
		return $ordered;
	}

	/**
	 * Assemble context sections up to a character budget without cutting inside JSON blocks.
	 *
	 * @param array<int, string> $sections  Ordered context sections (exercises/triage first, products after).
	 * @param int                $max_chars Maximum total length.
	 * @return string
	 */
	private static function assemble_context_sections( array $sections, int $max_chars = 9000 ): string {
		$out = '';
		foreach ( $sections as $sec ) {
			if ( '' === trim( $sec ) ) {
				continue;
			}
			$sec_len = mb_strlen( $sec, 'UTF-8' );
			$cur_len = mb_strlen( $out, 'UTF-8' );
			if ( $cur_len + $sec_len <= $max_chars ) {
				$out .= $sec;
			} elseif ( '' === $out ) {
				$out = mb_substr( $sec, 0, $max_chars, 'UTF-8' );
				break;
			}
		}
		return $out;
	}

	/**
	 * Flush cached published-post index used for chat article suggestions.
	 *
	 * @return void
	 */
	public static function flush_articles_cache(): void {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( self::TRANSIENT_ARTICLES_INDEX );
		}
	}

	/**
	 * Search published WordPress articles (`post`) matching clinical/equipment keywords.
	 *
	 * Uses a lightweight cached index (titles, excerpts, permalinks) to avoid expensive LIKE queries.
	 *
	 * @param array<int, string> $keywords Search terms or body area phrases.
	 * @param int                $limit    Maximum number of articles to return (default 3).
	 * @return array<int, array{id:int,tittel:string,utdrag:string,url:string}>
	 */
	public static function search_articles( array $keywords, int $limit = 3 ): array {
		$limit = max( 1, min( 5, $limit ) );
		$terms = array();
		foreach ( $keywords as $raw_kw ) {
			foreach ( preg_split( '/\s+/', trim( (string) $raw_kw ) ) ?: array() as $part ) {
				$part = mb_strtolower( trim( (string) $part ), 'UTF-8' );
				if ( mb_strlen( $part, 'UTF-8' ) >= 3 ) {
					$terms[] = $part;
				}
			}
		}
		$terms = array_values( array_unique( $terms ) );
		if ( empty( $terms ) ) {
			return array();
		}

		$index = function_exists( 'get_transient' ) ? get_transient( self::TRANSIENT_ARTICLES_INDEX ) : false;
		if ( ! is_array( $index ) ) {
			$index = array();
			if ( class_exists( 'WP_Query' ) ) {
				$q = new WP_Query(
					array(
						'post_type'              => 'post',
						'post_status'            => 'publish',
						'posts_per_page'         => 250,
						'no_found_rows'          => true,
						'update_post_term_cache' => false,
						'update_post_meta_cache' => false,
					)
				);
				foreach ( (array) ( $q->posts ?? array() ) as $post ) {
					$pid = isset( $post->ID ) ? (int) $post->ID : 0;
					if ( $pid <= 0 ) {
						continue;
					}
					$title = html_entity_decode( wp_strip_all_tags( (string) ( $post->post_title ?? '' ) ), ENT_QUOTES, 'UTF-8' );
					$raw_body = '' !== trim( (string) ( $post->post_excerpt ?? '' ) )
						? (string) $post->post_excerpt
						: (string) ( $post->post_content ?? '' );
					if ( function_exists( 'strip_shortcodes' ) ) {
						$raw_body = strip_shortcodes( $raw_body );
					}
					$clean_body = html_entity_decode( wp_strip_all_tags( $raw_body ), ENT_QUOTES, 'UTF-8' );
					$excerpt    = wp_trim_words( $clean_body, 18 );
					$url        = function_exists( 'get_permalink' ) ? (string) get_permalink( $pid ) : '';
					if ( '' === trim( $title ) || '' === trim( $url ) ) {
						continue;
					}
					$index[] = array(
						'id'           => $pid,
						'tittel'       => $title,
						'utdrag'       => $excerpt,
						'url'          => $url,
						'search_title' => mb_strtolower( $title, 'UTF-8' ),
						'search_body'  => mb_strtolower( mb_substr( $clean_body, 0, 1200, 'UTF-8' ), 'UTF-8' ),
					);
				}
			}
			if ( function_exists( 'set_transient' ) ) {
				$ttl = defined( 'MINUTE_IN_SECONDS' ) ? 15 * MINUTE_IN_SECONDS : 900;
				set_transient( self::TRANSIENT_ARTICLES_INDEX, $index, $ttl );
			}
		}

		$scored = array();
		foreach ( $index as $row ) {
			$score = 0;
			foreach ( $terms as $term ) {
				if ( false !== mb_strpos( (string) ( $row['search_title'] ?? '' ), $term, 0, 'UTF-8' ) ) {
					$score += 6;
				} elseif ( false !== mb_strpos( (string) ( $row['search_body'] ?? '' ), $term, 0, 'UTF-8' ) ) {
					$score += 2;
				}
			}
			if ( $score >= 2 ) {
				$scored[] = array(
					'score' => $score,
					'entry' => array(
						'id'     => (int) $row['id'],
						'tittel' => (string) $row['tittel'],
						'utdrag' => (string) $row['utdrag'],
						'url'    => (string) $row['url'],
					),
				);
			}
		}

		usort(
			$scored,
			static function ( array $a, array $b ): int {
				if ( $a['score'] !== $b['score'] ) {
					return $b['score'] <=> $a['score'];
				}
				return $b['entry']['id'] <=> $a['entry']['id'];
			}
		);

		return array_map(
			static function ( array $item ): array {
				return $item['entry'];
			},
			array_slice( $scored, 0, $limit )
		);
	}

	/**
	 * Parse an NCBI E-utilities esummary JSON response into compact citation records.
	 *
	 * @param array<string, mixed> $summary_data Decoded esummary JSON.
	 * @param array<int, string>   $pmids        Ordered PMID list.
	 * @return array<int, array{pmid:string,title:string,journal:string,year:string,authors:string,url:string}>
	 */
	public static function parse_pubmed_summary( array $summary_data, array $pmids ): array {
		$result_map = isset( $summary_data['result'] ) && is_array( $summary_data['result'] ) ? $summary_data['result'] : array();
		$records    = array();

		foreach ( $pmids as $raw_pmid ) {
			$pmid = preg_replace( '/[^\d]/', '', (string) $raw_pmid );
			if ( '' === $pmid || empty( $result_map[ $pmid ] ) || ! is_array( $result_map[ $pmid ] ) ) {
				continue;
			}
			$doc   = $result_map[ $pmid ];
			$title = html_entity_decode( wp_strip_all_tags( (string) ( $doc['title'] ?? '' ) ), ENT_QUOTES, 'UTF-8' );
			$title = rtrim( trim( $title ), '.' );
			if ( '' === $title ) {
				continue;
			}
			$journal = sanitize_text_field( (string) ( $doc['source'] ?? $doc['fulljournalname'] ?? '' ) );
			$pubdate = (string) ( $doc['pubdate'] ?? '' );
			$year    = preg_match( '/\b(19|20)\d{2}\b/', $pubdate, $ym ) ? $ym[0] : '';

			$first_author = '';
			if ( ! empty( $doc['authors'][0]['name'] ) ) {
				$first_author = sanitize_text_field( (string) $doc['authors'][0]['name'] );
				if ( count( $doc['authors'] ) > 1 ) {
					$first_author .= ' et al.';
				}
			}

			$records[] = array(
				'pmid'    => $pmid,
				'title'   => $title,
				'journal' => $journal,
				'year'    => $year,
				'authors' => $first_author,
				'url'     => 'https://pubmed.ncbi.nlm.nih.gov/' . $pmid . '/',
			);
		}

		return $records;
	}

	/**
	 * Query NCBI PubMed E-utilities for peer-reviewed systematic reviews, meta-analyses, and guidelines.
	 *
	 * Uses a 7-day transient cache so repeat research queries avoid external HTTP latency.
	 *
	 * @param string $query Search query (ideally English clinical phrase).
	 * @param int    $limit Maximum number of citations to return (1-5).
	 * @return array<int, array{pmid:string,title:string,journal:string,year:string,authors:string,url:string}>
	 */
	public static function search_pubmed( string $query, int $limit = 3 ): array {
		$clean_q = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( $query ) ) );
		if ( '' === $clean_q ) {
			return array();
		}
		$limit     = max( 1, min( 5, $limit ) );
		$cache_key = 'gear_engine_pubmed_' . md5( mb_strtolower( $clean_q, 'UTF-8' ) . '|' . $limit );

		if ( function_exists( 'get_transient' ) ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		if ( ! function_exists( 'wp_remote_get' ) ) {
			return array();
		}

		$run_esearch = static function ( string $term, int $timeout ) use ( $limit ): array {
			$url = add_query_arg(
				array(
					'db'      => 'pubmed',
					'retmode' => 'json',
					'retmax'  => $limit,
					'sort'    => 'relevance',
					'tool'    => 'fysionett_gear_engine',
					'term'    => $term,
				),
				'https://eutils.ncbi.nlm.nih.gov/entrez/eutils/esearch.fcgi'
			);
			$res = wp_remote_get( $url, array( 'timeout' => $timeout ) );
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				return array();
			}
			$decoded = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			return isset( $decoded['esearchresult']['idlist'] ) && is_array( $decoded['esearchresult']['idlist'] )
				? $decoded['esearchresult']['idlist']
				: array();
		};

		$pmids = $run_esearch( '(' . $clean_q . ') AND (systematic review[pt] OR meta-analysis[pt] OR practice guideline[pt])', 5 );
		if ( empty( $pmids ) ) {
			$pmids = $run_esearch( '(' . $clean_q . ') AND humans[mh]', 4 );
		}
		if ( empty( $pmids ) ) {
			if ( function_exists( 'set_transient' ) ) {
				set_transient( $cache_key, array(), defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 );
			}
			return array();
		}

		$sum_url = add_query_arg(
			array(
				'db'      => 'pubmed',
				'retmode' => 'json',
				'tool'    => 'fysionett_gear_engine',
				'id'      => implode( ',', array_slice( $pmids, 0, $limit ) ),
			),
			'https://eutils.ncbi.nlm.nih.gov/entrez/eutils/esummary.fcgi'
		);
		$sum_res = wp_remote_get( $sum_url, array( 'timeout' => 5 ) );
		$records = array();
		if ( ! is_wp_error( $sum_res ) && 200 === (int) wp_remote_retrieve_response_code( $sum_res ) ) {
			$sum_decoded = json_decode( (string) wp_remote_retrieve_body( $sum_res ), true );
			if ( is_array( $sum_decoded ) ) {
				$records = self::parse_pubmed_summary( $sum_decoded, $pmids );
			}
		}

		if ( function_exists( 'set_transient' ) ) {
			$ttl = ! empty( $records )
				? ( defined( 'DAY_IN_SECONDS' ) ? 7 * DAY_IN_SECONDS : 604800 )
				: ( defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 );
			set_transient( $cache_key, $records, $ttl );
		}

		return $records;
	}
}


// Deprecated alias preserved for backwards compatibility.
if ( ! class_exists( 'GAE_Chat_Agent', false ) ) {
	class_alias( 'Gear_Engine_Chat_Agent', 'GAE_Chat_Agent' );
}
