<?php
/**
 * Smart exercise importer for CSV, JSON and external-AI workflows.
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides a preview-first import workflow with external AI prompt generation,
 * deterministic auto-fill and automatic protocol phase distribution.
 */
class Gear_Engine_Exercise_Importer {

	public const GEAR_ENGINE_PAGE_SLUG       = 'gear-engine-exercise-import';
	private const GEAR_ENGINE_PREVIEW_ACTION  = 'gear_engine_exercise_csv_preview';
	private const GEAR_ENGINE_SCAN_ACTION     = 'gear_engine_exercise_scan_site';
	private const GEAR_ENGINE_IMPORT_ACTION   = 'gear_engine_exercise_csv_import';
	private const GEAR_ENGINE_TEMPLATE_ACTION = 'gear_engine_exercise_csv_template';
	private const GEAR_ENGINE_PREVIEW_TTL     = 900;
	private const GEAR_ENGINE_RESULT_TTL      = 900;
	private const GEAR_ENGINE_MAX_FILE_BYTES  = 5242880;
	private const GEAR_ENGINE_MAX_ROWS        = 500;

	private const GEAR_ENGINE_META_IMPORT_KEY = '_gear_engine_exercise_import_key';

	/**
	 * Register dashboard routes for the importer.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
		add_action( 'admin_post_' . self::GEAR_ENGINE_PREVIEW_ACTION, array( $this, 'handle_preview' ) );
		add_action( 'admin_post_' . self::GEAR_ENGINE_SCAN_ACTION, array( $this, 'handle_scan' ) );
		add_action( 'admin_post_' . self::GEAR_ENGINE_IMPORT_ACTION, array( $this, 'handle_import' ) );
		add_action( 'admin_post_' . self::GEAR_ENGINE_TEMPLATE_ACTION, array( $this, 'download_template' ) );
	}

	/**
	 * Add an importer submenu below the Exercise Library post type.
	 *
	 * @return void
	 */
	public function register_admin_page(): void {
		add_submenu_page(
			'edit.php?post_type=' . Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE,
			__( 'Importer øvelser', 'gear-engine' ),
			__( 'Import Exercises', 'gear-engine' ),
			'edit_posts',
			self::GEAR_ENGINE_PAGE_SLUG,
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Build a ready-to-copy prompt for external AI tools (ChatGPT, Claude, Gemini).
	 *
	 * Includes live protocol slugs/names, valid body areas, roles, equipment keys
	 * and a strict instruction never to invent ExorLive IDs or media URLs.
	 *
	 * @return string
	 */
	public static function build_external_ai_prompt(): string {
		$areas = array( 'kne', 'rygg', 'skulder', 'hofte', 'fot-ankel', 'nakke', 'arm-albue' );
		$roles = class_exists( 'Gear_Engine_Exercises_CPT' )
			? array_keys( Gear_Engine_Exercises_CPT::get_roles() )
			: array( 'mobility', 'activation', 'strength', 'stability', 'recovery' );

		$equipment_list = array();
		if ( class_exists( 'Gear_Engine_Equipment_Registry' ) ) {
			foreach ( Gear_Engine_Equipment_Registry::get_registry() as $key => $item ) {
				$equipment_list[] = $key . ' (' . (string) ( $item['title'] ?? $key ) . ')';
			}
		}

		$protocol_list = array();
		if ( ! function_exists( 'taxonomy_exists' ) || taxonomy_exists( Gear_Engine_Protocols::GEAR_ENGINE_TAXONOMY ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => Gear_Engine_Protocols::GEAR_ENGINE_TAXONOMY,
					'parent'     => 0,
					'hide_empty' => false,
					'orderby'    => 'name',
				)
			);
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					if ( is_object( $term ) && ! empty( $term->slug ) ) {
						$protocol_list[] = $term->slug . ' (' . $term->name . ')';
					}
				}
			}
		}

		$good_for_terms = array();
		if ( class_exists( 'Gear_Engine_Rehab_Setup' ) ) {
			foreach ( Gear_Engine_Rehab_Setup::get_all_quiz_keywords() as $group ) {
				foreach ( $group as $kw ) {
					$good_for_terms[] = $kw;
				}
			}
			$good_for_terms = array_slice( array_values( array_unique( $good_for_terms ) ), 0, 40 );
		}

		$lines = array(
			'Du er en erfaren norsk fysioterapeut. Lag strukturert øvelsesdata klar for import til WordPress (Gear Engine).',
			'',
			'VIKTIGE REGLER:',
			'1. Svar KUN med en gyldig JSON-liste (array av objekter) inne i én ```json kodeblokk, uten annen forklaring.',
			'2. Språk: Norsk bokmål. Skriv tydelige, pasientvennlige instruksjoner i `description` som nummererte steg skilt med linjeskift (`1. ...\\n2. ...\\n3. ...`).',
			'3. SIKKERHETSREGEL FOR VIDEO/ID: Du må ALDRI dikte opp eller gjette `exorlive_id`, `video_url` eller `source_url`. Hvis jeg har oppgitt en ExorLive-ID/lenke, YouTube-lenke, Vimeo-lenke eller GIF-URL i listen min, kopierer du den nøyaktig inn. Hvis ikke, sett verdien til `""`.',
			'4. Bruk kun disse gyldige verdiene:',
			'   - `area`: ' . implode( ', ', $areas ) . ' (flere skilles med `;`)',
			'   - `role`: ' . implode( ', ', $roles ),
			'   - `risk`: `low` (trygg i akutt/tidlig fase), `moderate` (styrke/belastning i fase 2–3), `high` (tung/avansert, kun manuell protokoll)',
			'   - `phase`: `1`, `2`, `3` eller f.eks. `"1;2"`',
			'   - `equipment`: ' . ( $equipment_list ? implode( ', ', $equipment_list ) : 'egenvekt, strikk, manualer, balansepute, matte, stol' ) . ' (flere skilles med `;`)',
		);

		if ( $protocol_list ) {
			$lines[] = '   - `protocol` (bruk slug fra mine eksisterende protokoller når mulig, ellers beskrivende navn): ' . implode( ', ', array_slice( $protocol_list, 0, 40 ) );
		} else {
			$lines[] = '   - `protocol`: navn eller slug på relevante tilstander/protokoller (f.eks. `slitasjegikt-i-kneet-artrose` eller `Løperkne`)';
		}

		if ( $good_for_terms ) {
			$lines[] = '   - `good_for` (stikkord for tilstander, skilt med komma): f.eks. ' . implode( ', ', array_slice( $good_for_terms, 0, 20 ) );
		}

		$lines[] = '';
		$lines[] = 'EKSEMPEL PÅ ETT OBJEKT:';
		$lines[] = '```json';
		$lines[] = '[';
		$lines[] = '  {';
		$lines[] = '    "title": "Sideliggende musling med strikk",';
		$lines[] = '    "summary": "Skånsom aktivering og styrke for utsiden av hofte og sete for bedre knekontroll.",';
		$lines[] = '    "description": "1. Ligg på siden med knærne bøyd i ca. 45 grader og en lett treningsstrikk rett over knærne.\\n2. Hold føttene samlet og løft det øverste kneet rolig opp mot taket uten å tippe bekkenet bakover.\\n3. Hold øverst i 2 sekunder før du senker kontrollert tilbake.",';
		$lines[] = '    "dosage": "3 x 12 repetisjoner per side, 3 ganger i uken",';
		$lines[] = '    "area": "kne;hofte",';
		$lines[] = '    "equipment": "strikk;matte",';
		$lines[] = '    "role": "activation",';
		$lines[] = '    "risk": "low",';
		$lines[] = '    "good_for": "løperkne, itbs, pfps, artrose",';
		$lines[] = '    "protocol": "smerte-pa-utsiden-av-kneet-loperkne",';
		$lines[] = '    "phase": "1;2",';
		$lines[] = '    "exorlive_id": "7282",';
		$lines[] = '    "video_url": ""';
		$lines[] = '  }';
		$lines[] = ']';
		$lines[] = '```';
		$lines[] = '';
		$lines[] = 'Her er øvelsene / lenkene jeg vil at du skal gjøre om til dette JSON-formatet:';
		$lines[] = '[LIM INN ØVELSESNAVN, EXORLIVE-LENKER/ID-ER, YOUTUBE-LENKER ELLER GIF-LENKER HER]';

		return implode( "\n", $lines );
	}

	/**
	 * Render the guided external-AI, paste & CSV import interface.
	 *
	 * @return void
	 */
	public function render_admin_page(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to import exercises.', 'gear-engine' ) );
		}

		$prompt         = self::build_external_ai_prompt();
		$rehab_url      = admin_url( 'edit.php?post_type=' . Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE . '&page=' . Gear_Engine_Rehab_Setup::PAGE_SLUG );
		$protocol_count = 0;
		if ( ! function_exists( 'taxonomy_exists' ) || taxonomy_exists( Gear_Engine_Protocols::GEAR_ENGINE_TAXONOMY ) ) {
			$top_terms      = get_terms( array( 'taxonomy' => Gear_Engine_Protocols::GEAR_ENGINE_TAXONOMY, 'parent' => 0, 'hide_empty' => false, 'fields' => 'ids' ) );
			$protocol_count = is_array( $top_terms ) ? count( $top_terms ) : 0;
		}
		?>
		<div class="wrap" style="max-width:1100px">
			<h1><?php esc_html_e( 'Smart øvelsesimport (Ekstern AI, JSON & CSV)', 'gear-engine' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Bruk din foretrukne eksterne AI (ChatGPT, Claude eller Gemini) til å fylle ut øvelser – uten API-kostnad i WordPress. Lim svaret rett inn nedenfor, så autoutfyller og fordeler WordPress resten i protokoller og faser.', 'gear-engine' ); ?>
			</p>

			<?php $this->render_import_notice(); ?>

			<div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #00a32a;padding:16px 20px;border-radius:4px;margin:16px 0">
				<h2 style="margin-top:0;font-size:16px"><?php esc_html_e( 'Hurtigvei: Skann videoer du allerede har på nettsiden (helt uten AI)', 'gear-engine' ); ?></h2>
				<p style="margin:6px 0 12px">
					<?php esc_html_e( 'Har du allerede ExorLive-, YouTube-, Vimeo- eller GIF-øvelser i publiserte innlegg og sider? Skann dem rett inn i forhåndsvisningen – med automatisk gjenkjenning av tittel, tekst, kroppsområde, utstyr og rolle – og legg til i biblioteket med ett klikk.', 'gear-engine' ); ?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::GEAR_ENGINE_SCAN_ACTION ); ?>" />
					<?php wp_nonce_field( self::GEAR_ENGINE_SCAN_ACTION, '_gear_engine_exercise_import_nonce' ); ?>
					<div style="display:flex;flex-wrap:wrap;gap:16px;margin-bottom:12px">
						<label>
							<input type="checkbox" name="scan_skip_existing" value="1" checked="checked" />
							<?php esc_html_e( 'Hopp over videoer som allerede finnes i biblioteket', 'gear-engine' ); ?>
						</label>
						<label>
							<input type="checkbox" name="scan_include_gif" value="1" checked="checked" />
							<?php esc_html_e( 'Inkluder animerte .gif-øvelser', 'gear-engine' ); ?>
						</label>
						<?php if ( current_user_can( 'publish_posts' ) ) : ?>
							<label>
								<input type="checkbox" name="publish_valid_rows" value="1" checked="checked" />
								<?php esc_html_e( 'Publiser valgte øvelser direkte', 'gear-engine' ); ?>
							</label>
						<?php endif; ?>
						<label>
							<input type="checkbox" name="auto_distribute_protocols" value="1" checked="checked" />
							<?php esc_html_e( 'Fordel automatisk i matchende protokoller og faser', 'gear-engine' ); ?>
						</label>
					</div>
					<?php submit_button( __( 'Skann innlegg og forhåndsvis øvelser', 'gear-engine' ), 'primary', 'submit', false ); ?>
				</form>
			</div>

			<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px;margin:16px 0">
				<div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;padding:14px 16px;border-radius:4px">
					<h2 style="margin-top:0;font-size:15px"><?php esc_html_e( 'Steg 1: Kopier ferdig AI-prompt', 'gear-engine' ); ?></h2>
					<p style="margin:6px 0 10px">
						<?php
						printf(
							/* translators: %d: number of protocols */
							esc_html__( 'Prompten inkluderer automatisk gyldige kroppsområder, roller, utstyrsregisteret og alle dine %d protokoller fra WordPress.', 'gear-engine' ),
							(int) $protocol_count
						);
						?>
					</p>
					<p style="margin:0 0 8px">
						<button type="button" class="button button-primary" id="gear-engine-copy-ai-prompt"><?php esc_html_e( 'Kopier AI-prompt til utklippstavle', 'gear-engine' ); ?></button>
						<span id="gear-engine-copy-status" style="margin-left:8px;color:#007017;font-weight:600" aria-live="polite"></span>
					</p>
					<details>
						<summary style="cursor:pointer;color:#2271b1"><?php esc_html_e( 'Vis / rediger hele prompten manuelt', 'gear-engine' ); ?></summary>
						<textarea id="gear-engine-ai-prompt-text" readonly rows="10" style="width:100%;margin-top:8px;font-family:monospace;font-size:12px;background:#f6f7f7"><?php echo esc_textarea( $prompt ); ?></textarea>
					</details>
				</div>

				<div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #dba617;padding:14px 16px;border-radius:4px">
					<h2 style="margin-top:0;font-size:15px"><?php esc_html_e( 'Steg 2: Gi AI-en listen din (viktig om ExorLive)', 'gear-engine' ); ?></h2>
					<p style="margin:6px 0 8px">
						<?php esc_html_e( 'AI kjenner ikke dine ExorLive-ID-er. Lim derfor inn øvelsesnavn sammen med ExorLive-lenke/ID, YouTube-lenke eller .gif-lenke hos ekstern AI:', 'gear-engine' ); ?>
					</p>
					<pre style="margin:0;padding:8px;background:#f6f7f7;border:1px solid #dcdcde;font-size:12px;overflow:auto">Knebøy med strikk - https://exorlive.com/video/?ex=7282
Hofteløft på ett ben - exorlive 4123
Tåhev på trinn - https://youtu.be/kJQP7kiw5Fk
Skulderrotasjon - https://fysionett.no/.../skulder.gif</pre>
					<p class="description" style="margin-top:8px">
						<?php esc_html_e( 'Har du ingen videolenke ennå? Da kan øvelsen fortsatt importeres som tekst (med automatisk nøkkel) og få ExorLive-/YouTube-/GIF-lenke senere.', 'gear-engine' ); ?>
					</p>
				</div>
			</div>

			<div style="background:#fff;border:1px solid #c3c4c7;padding:16px 20px;border-radius:4px;margin-bottom:16px">
				<h2 style="margin-top:0;font-size:16px"><?php esc_html_e( 'Steg 3: Lim inn svaret fra AI (JSON eller CSV) – eller last opp fil', 'gear-engine' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::GEAR_ENGINE_PREVIEW_ACTION ); ?>" />
					<?php wp_nonce_field( self::GEAR_ENGINE_PREVIEW_ACTION, '_gear_engine_exercise_import_nonce' ); ?>

					<p>
						<label for="gear-engine-pasted-payload"><strong><?php esc_html_e( 'Lim inn JSON eller CSV direkte fra AI:', 'gear-engine' ); ?></strong></label><br />
						<textarea id="gear-engine-pasted-payload" name="pasted_payload" rows="10" style="width:100%;font-family:monospace;font-size:12.5px" placeholder="<?php esc_attr_e( 'Lim inn ```json [ ... ] ``` eller CSV-tekst her...', 'gear-engine' ); ?>"></textarea>
						<span class="description"><?php esc_html_e( 'Du trenger ikke fjerne ```json eller ```csv rundt svaret. Manglende external_key, område, utstyr, rolle, oppsummering og good_for autoutfylles lokalt før forhåndsvisning.', 'gear-engine' ); ?></span>
					</p>

					<p style="padding:10px 12px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px">
						<label for="gear-engine-exercise-file"><strong><?php esc_html_e( 'Eller last opp .csv / .json-fil (maks 5 MB):', 'gear-engine' ); ?></strong></label>
						<input id="gear-engine-exercise-file" type="file" name="exercise_csv" accept=".csv,.json,text/csv,application/json" />
						<a class="button button-small" style="margin-left:8px" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::GEAR_ENGINE_TEMPLATE_ACTION ), self::GEAR_ENGINE_TEMPLATE_ACTION ) ); ?>"><?php esc_html_e( 'Last ned CSV-mal', 'gear-engine' ); ?></a>
					</p>

					<fieldset style="margin:12px 0;padding:12px 14px;background:#f9f9f9;border:1px solid #dcdcde;border-radius:4px">
						<legend style="font-weight:600;padding:0 6px"><?php esc_html_e( 'Automatisering ved import', 'gear-engine' ); ?></legend>
						<?php if ( current_user_can( 'publish_posts' ) ) : ?>
							<p style="margin:4px 0">
								<label>
									<input type="checkbox" name="publish_valid_rows" value="1" checked="checked" />
									<strong><?php esc_html_e( 'Publiser gyldige øvelser direkte', 'gear-engine' ); ?></strong>
									<span class="description"><?php esc_html_e( '(nødvendig for at øvelser skal kunne fordeles inn i faser og vises i chatten)', 'gear-engine' ); ?></span>
								</label>
							</p>
						<?php endif; ?>
						<p style="margin:4px 0">
							<label>
								<input type="checkbox" name="auto_distribute_protocols" value="1" checked="checked" />
								<strong><?php esc_html_e( 'Sorter og fordel automatisk i matchende protokoller og faser (Fase 1–3)', 'gear-engine' ); ?></strong>
								<span class="description"><?php esc_html_e( '(respekterer risikonivå: Fase 1 får kun lav risiko; manuelle valg røres aldri)', 'gear-engine' ); ?></span>
							</label>
						</p>
						<?php if ( current_user_can( 'edit_terms' ) ) : ?>
							<p style="margin:4px 0">
								<label>
									<input type="checkbox" name="create_missing_protocols" value="1" />
									<strong><?php esc_html_e( 'Opprett ukjente protokoller fra `protocol`-feltet automatisk som utkast', 'gear-engine' ); ?></strong>
									<span class="description"><?php esc_html_e( '(oppretter protokoll med Fase 1–3 og henter klinisk tekst fra triage-konfig når den finnes)', 'gear-engine' ); ?></span>
								</label>
							</p>
						<?php endif; ?>
					</fieldset>

					<?php submit_button( __( 'Forhåndsvis og autoutfyll felter', 'gear-engine' ) ); ?>
				</form>
			</div>

			<details style="background:#fff;border:1px solid #dcdcde;padding:12px 16px;border-radius:4px">
				<summary style="cursor:pointer;font-weight:600"><?php esc_html_e( 'Hvordan fungerer feltene, medier og oppdatering av eksisterende øvelser?', 'gear-engine' ); ?></summary>
				<ul style="list-style:disc;margin:10px 0 6px 20px;line-height:1.6">
					<li><strong><?php esc_html_e( 'Påkrevde felter:', 'gear-engine' ); ?></strong> <?php esc_html_e( '`title` og `description` (helst nummererte steg `1. ... 2. ...`). `external_key` lages automatisk hvis verken nøkkel eller ExorLive-ID er oppgitt.', 'gear-engine' ); ?></li>
					<li><strong><?php esc_html_e( 'Støttet video og animasjon:', 'gear-engine' ); ?></strong> <?php esc_html_e( 'ExorLive (`exorlive_id` eller lenke med `ex=...`), YouTube (`youtu.be` / `youtube.com`), Vimeo (`vimeo.com`), samt direkte HTTPS-lenker til `.gif` og animerte `.webp`.', 'gear-engine' ); ?></li>
					<li><strong><?php esc_html_e( 'Oppdatering uten duplikater:', 'gear-engine' ); ?></strong> <?php esc_html_e( 'Eksisterende øvelser matches og oppdateres på `exorlive_id` først, deretter `external_key`.', 'gear-engine' ); ?></li>
					<li><strong><?php esc_html_e( 'Etter import:', 'gear-engine' ); ?></strong> <?php esc_html_e( 'Nye protokoller opprettet som utkast godkjennes raskt med ett klikk i', 'gear-engine' ); ?> <a href="<?php echo esc_url( $rehab_url ); ?>"><?php esc_html_e( 'Rehab Setup', 'gear-engine' ); ?></a>.</li>
				</ul>
			</details>
		</div>
		<script>
		(function () {
			var btn = document.getElementById('gear-engine-copy-ai-prompt');
			var box = document.getElementById('gear-engine-ai-prompt-text');
			var status = document.getElementById('gear-engine-copy-status');
			if (!btn || !box) {
				return;
			}
			btn.addEventListener('click', function () {
				var text = box.value;
				var done = function () {
					if (status) {
						status.textContent = '<?php echo esc_js( __( 'Kopiert! Lim inn i ChatGPT, Claude eller Gemini.', 'gear-engine' ) ); ?>';
						setTimeout(function () { status.textContent = ''; }, 4000);
					}
				};
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(text).then(done).catch(function () {
						box.focus();
						box.select();
						try { document.execCommand('copy'); done(); } catch (e) {}
					});
				} else {
					box.focus();
					box.select();
					try { document.execCommand('copy'); done(); } catch (e) {}
				}
			});
		})();
		</script>
		<?php
	}

	/**
	 * Validate pasted JSON/CSV or an uploaded file, then store a short-lived preview.
	 *
	 * @return void
	 */
	public function handle_preview(): void {
		$this->verify_request( self::GEAR_ENGINE_PREVIEW_ACTION );

		// Raw pasted JSON/CSV must preserve quotes and newlines; each cell is sanitized per-field inside normalize_row().
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$pasted_raw = isset( $_POST['pasted_payload'] ) && is_string( $_POST['pasted_payload'] ) ? wp_unslash( $_POST['pasted_payload'] ) : '';
		$file       = $_FILES['exercise_csv'] ?? null;
		$has_file   = is_array( $file ) && UPLOAD_ERR_OK === ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) && ! empty( $file['tmp_name'] );

		if ( '' !== trim( $pasted_raw ) ) {
			if ( strlen( $pasted_raw ) > self::GEAR_ENGINE_MAX_FILE_BYTES ) {
				wp_die( esc_html__( 'Innholdet overstiger maksgrensen på 5 MB.', 'gear-engine' ) );
			}
			$preview = self::parse_pasted_payload( $pasted_raw );
		} elseif ( $has_file ) {
			$ext = strtolower( pathinfo( sanitize_file_name( (string) ( $file['name'] ?? '' ) ), PATHINFO_EXTENSION ) );
			if (
				! is_uploaded_file( $file['tmp_name'] )
				|| ! isset( $file['size'] )
				|| (int) $file['size'] > self::GEAR_ENGINE_MAX_FILE_BYTES
				|| ! in_array( $ext, array( 'csv', 'json' ), true )
			) {
				wp_die( esc_html__( 'Last opp en CSV- eller JSON-fil som er maks 5 MB.', 'gear-engine' ) );
			}
			$preview = self::validate_csv_file( $file['tmp_name'] );
		} else {
			wp_die( esc_html__( 'Lim inn JSON/CSV fra AI-en eller velg en CSV/JSON-fil før forhåndsvisning.', 'gear-engine' ) );
		}

		if ( is_wp_error( $preview ) ) {
			wp_die( esc_html( $preview->get_error_message() ) );
		}

		$token                  = wp_generate_password( 32, false, false );
		$preview_key            = self::get_preview_transient_key();
		$publish                = current_user_can( 'publish_posts' ) && ! empty( $_POST['publish_valid_rows'] );
		$auto_distribute        = ! empty( $_POST['auto_distribute_protocols'] );
		$create_missing_protos  = current_user_can( 'edit_terms' ) && ! empty( $_POST['create_missing_protocols'] );

		if ( ! set_transient(
			$preview_key,
			array(
				'token'                    => $token,
				'rows'                     => $preview,
				'publish'                  => $publish,
				'auto_distribute'          => $auto_distribute,
				'create_missing_protocols' => $create_missing_protos,
			),
			self::GEAR_ENGINE_PREVIEW_TTL
		) ) {
			wp_die( esc_html__( 'The import preview could not be saved. Please try again.', 'gear-engine' ) );
		}

		$this->render_preview( $preview, $token, $publish, $auto_distribute, $create_missing_protos );
	}

	/**
	 * Parse pasted JSON (including markdown ```json fences) or CSV/TSV text into normalized preview rows.
	 *
	 * @param string $raw_input Raw pasted text.
	 * @return array|WP_Error
	 */
	public static function parse_pasted_payload( string $raw_input ) {
		$trimmed = preg_replace( '/^\xEF\xBB\xBF/', '', trim( $raw_input ) );
		if ( ! is_string( $trimmed ) || '' === $trimmed ) {
			return new WP_Error( 'gear_engine_exercise_input_empty', __( 'Ingen data ble funnet å importere.', 'gear-engine' ) );
		}

		// Strip optional markdown code fences returned by external AI assistants.
		if ( preg_match( '/^```(?:json|csv|tsv)?\s*\r?\n?(.*?)\r?\n?```\s*$/is', $trimmed, $fence_match ) ) {
			$trimmed = trim( $fence_match[1] );
		}

		$first_char = substr( $trimmed, 0, 1 );
		if ( '[' === $first_char || '{' === $first_char ) {
			return self::parse_json_string( $trimmed );
		}

		return self::parse_csv_string( $trimmed );
	}

	/**
	 * Parse JSON string into normalized preview rows.
	 *
	 * @param string $json Raw JSON string.
	 * @return array|WP_Error
	 */
	private static function parse_json_string( string $json ) {
		$decoded = json_decode( $json, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			return new WP_Error(
				'gear_engine_exercise_json_invalid',
				sprintf(
					/* translators: %s: JSON error message */
					__( 'Ugyldig JSON-format (%s). Sjekk at hele JSON-blokken ble kopiert fra AI-en.', 'gear-engine' ),
					json_last_error_msg()
				)
			);
		}

		if ( isset( $decoded['exercises'] ) && is_array( $decoded['exercises'] ) ) {
			$items = $decoded['exercises'];
		} elseif ( isset( $decoded['ovelser'] ) && is_array( $decoded['ovelser'] ) ) {
			$items = $decoded['ovelser'];
		} elseif ( isset( $decoded['øvelser'] ) && is_array( $decoded['øvelser'] ) ) {
			$items = $decoded['øvelser'];
		} elseif ( isset( $decoded['title'] ) || isset( $decoded['navn'] ) || isset( $decoded['tittel'] ) ) {
			$items = array( $decoded );
		} else {
			$items = $decoded;
		}

		$rows             = array();
		$seen_identifiers = array();
		$line_number      = 0;

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			++$line_number;
			if ( count( $rows ) >= self::GEAR_ENGINE_MAX_ROWS ) {
				return new WP_Error( 'gear_engine_exercise_csv_rows', __( 'Maksimalt 500 øvelser kan importeres om gangen.', 'gear-engine' ) );
			}

			$raw = array();
			foreach ( $item as $key => $val ) {
				$canonical = self::canonicalize_field_name( (string) $key );
				if ( '' === $canonical ) {
					continue;
				}
				if ( is_array( $val ) ) {
					if ( 'description' === $canonical ) {
						$raw[ $canonical ] = implode( "\n", array_map( 'strval', $val ) );
					} elseif ( 'phase' === $canonical ) {
						$raw[ $canonical ] = implode( ';', array_map( 'strval', $val ) );
					} else {
						$raw[ $canonical ] = implode( ';', array_map( 'strval', $val ) );
					}
				} elseif ( is_scalar( $val ) || null === $val ) {
					$raw[ $canonical ] = (string) ( $val ?? '' );
				}
			}

			$row  = self::normalize_row( $raw, $line_number );
			$row  = self::flag_duplicate_identifiers( $row, $line_number, $seen_identifiers );
			$rows[] = $row;
		}

		if ( empty( $rows ) ) {
			return new WP_Error( 'gear_engine_exercise_json_no_rows', __( 'JSON-dataene inneholdt ingen øvelsesobjekter.', 'gear-engine' ) );
		}

		return $rows;
	}

	/**
	 * Parse a CSV/TSV string using comma, semicolon, or tab delimiter.
	 *
	 * @param string $csv_text Raw CSV/TSV content.
	 * @return array|WP_Error
	 */
	private static function parse_csv_string( string $csv_text ) {
		$handle = fopen( 'php://temp', 'r+b' );
		if ( false === $handle ) {
			return new WP_Error( 'gear_engine_exercise_csv_open_failed', __( 'Kunne ikke lese tekstbuffer.', 'gear-engine' ) );
		}
		fwrite( $handle, $csv_text );
		rewind( $handle );
		$rows = self::parse_csv_stream( $handle );
		fclose( $handle );
		return $rows;
	}

	/**
	 * Validate and normalize all rows in an uploaded CSV or JSON file.
	 *
	 * @param string $path Temporary uploaded file path.
	 * @return array|WP_Error
	 */
	public static function validate_csv_file( string $path ) {
		$file_size = is_readable( $path ) ? filesize( $path ) : false;
		if ( false === $file_size || $file_size > self::GEAR_ENGINE_MAX_FILE_BYTES ) {
			return new WP_Error( 'gear_engine_exercise_csv_unreadable', __( 'The CSV file could not be read or exceeds the 5 MB limit.', 'gear-engine' ) );
		}

		$handle = fopen( $path, 'rb' );
		if ( false === $handle ) {
			return new WP_Error( 'gear_engine_exercise_csv_open_failed', __( 'The CSV file could not be opened.', 'gear-engine' ) );
		}

		$peek = fread( $handle, 512 );
		rewind( $handle );
		$peek_clean = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $peek );
		$peek_trim  = ltrim( (string) $peek_clean );
		if ( '' !== $peek_trim && ( '[' === $peek_trim[0] || '{' === $peek_trim[0] ) ) {
			fclose( $handle );
			$raw_json = file_get_contents( $path );
			return is_string( $raw_json ) ? self::parse_pasted_payload( $raw_json ) : new WP_Error( 'gear_engine_exercise_csv_open_failed', __( 'Kunne ikke lese JSON-fil.', 'gear-engine' ) );
		}

		$rows = self::parse_csv_stream( $handle );
		fclose( $handle );
		return $rows;
	}

	/**
	 * Parse an open CSV stream into normalized preview rows.
	 *
	 * @param resource $handle Readable file pointer.
	 * @return array|WP_Error
	 */
	private static function parse_csv_stream( $handle ) {
		$first_line = fgets( $handle );
		if ( false === $first_line ) {
			return new WP_Error( 'gear_engine_exercise_csv_empty', __( 'The CSV file is empty.', 'gear-engine' ) );
		}
		rewind( $handle );
		$first_clean = preg_replace( '/^\xEF\xBB\xBF/', '', $first_line );
		$delimiter   = self::detect_csv_delimiter( (string) $first_clean );

		$raw_headers = fgetcsv( $handle, 0, $delimiter, '"', '' );
		if ( ! is_array( $raw_headers ) ) {
			return new WP_Error( 'gear_engine_exercise_csv_empty', __( 'The CSV file is empty.', 'gear-engine' ) );
		}

		$raw_headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $raw_headers[0] );
		$headers        = array();
		$canonical_seen = array();
		foreach ( $raw_headers as $h ) {
			$canon = self::canonicalize_field_name( (string) $h );
			if ( '' !== $canon ) {
				if ( isset( $canonical_seen[ $canon ] ) ) {
					return new WP_Error( 'gear_engine_exercise_csv_headers_invalid', __( 'The CSV contains duplicate column names. Download the template for the supported columns.', 'gear-engine' ) );
				}
				$canonical_seen[ $canon ] = true;
			}
			$headers[] = $canon;
		}

		if ( ! isset( $canonical_seen['title'] ) || ! isset( $canonical_seen['description'] ) ) {
			return new WP_Error( 'gear_engine_exercise_csv_headers', __( 'The CSV must include title and description columns.', 'gear-engine' ) );
		}

		$rows             = array();
		$seen_identifiers = array();
		$line_number      = 1;
		while ( false !== ( $values = fgetcsv( $handle, 0, $delimiter, '"', '' ) ) ) {
			++$line_number;
			if ( array( null ) === $values || ( 1 === count( $values ) && null === $values[0] ) ) {
				continue;
			}
			if ( count( $rows ) >= self::GEAR_ENGINE_MAX_ROWS ) {
				return new WP_Error( 'gear_engine_exercise_csv_rows', __( 'The CSV may contain no more than 500 data rows.', 'gear-engine' ) );
			}

			$has_extra_columns = count( $values ) > count( $headers );
			$raw               = array();
			foreach ( $headers as $idx => $canon_key ) {
				if ( '' !== $canon_key ) {
					$raw[ $canon_key ] = $values[ $idx ] ?? '';
				}
			}

			$row = self::normalize_row( $raw, $line_number );
			if ( $has_extra_columns ) {
				$row['errors'][] = __( 'This row contains extra comma-separated values. Quote text fields containing commas.', 'gear-engine' );
			}

			$row    = self::flag_duplicate_identifiers( $row, $line_number, $seen_identifiers );
			$rows[] = $row;
		}

		if ( empty( $rows ) ) {
			return new WP_Error( 'gear_engine_exercise_csv_no_rows', __( 'The CSV contains no exercise rows.', 'gear-engine' ) );
		}

		return $rows;
	}

	/**
	 * Detect CSV delimiter from header line (comma, semicolon, or tab).
	 *
	 * @param string $header_line First line of CSV.
	 * @return string
	 */
	private static function detect_csv_delimiter( string $header_line ): string {
		$counts = array(
			','  => substr_count( $header_line, ',' ),
			';'  => substr_count( $header_line, ';' ),
			"\t" => substr_count( $header_line, "\t" ),
		);
		arsort( $counts );
		$top = (string) array_key_first( $counts );
		return ( $counts[ $top ] ?? 0 ) > 0 ? $top : ',';
	}

	/**
	 * Map Norwegian or English column/field names to canonical keys; empty string means ignore extra field.
	 *
	 * @param string $raw_name Column or JSON key name.
	 * @return string
	 */
	private static function canonicalize_field_name( string $raw_name ): string {
		$key = mb_strtolower( trim( $raw_name ), 'UTF-8' );
		$key = str_replace( array( ' ', '-', 'å', 'æ', 'ø' ), array( '_', '_', 'a', 'ae', 'o' ), $key );
		$key = preg_replace( '/[^a-z0-9_]/', '', $key );

		$aliases = array(
			'external_key'   => 'external_key',
			'nokkel'         => 'external_key',
			'key'            => 'external_key',
			'title'          => 'title',
			'navn'           => 'title',
			'tittel'         => 'title',
			'ovelse'         => 'title',
			'description'    => 'description',
			'beskrivelse'    => 'description',
			'instruksjon'    => 'description',
			'instruksjoner'  => 'description',
			'steg'           => 'description',
			'slik_gjor_du'   => 'description',
			'summary'        => 'summary',
			'oppsummering'   => 'summary',
			'ingress'        => 'summary',
			'kort_beskrivelse' => 'summary',
			'area'           => 'area',
			'omrade'         => 'area',
			'kroppsomrade'   => 'area',
			'equipment'      => 'equipment',
			'utstyr'         => 'equipment',
			'hjelpemidler'   => 'equipment',
			'dosage'         => 'dosage',
			'dosering'       => 'dosage',
			'mengde'         => 'dosage',
			'repetisjoner'   => 'dosage',
			'exorlive_id'    => 'exorlive_id',
			'exorlive'       => 'exorlive_id',
			'video_culture'  => 'video_culture',
			'sprak'          => 'video_culture',
			'video_url'      => 'video_url',
			'video'          => 'video_url',
			'gif'            => 'video_url',
			'gif_url'        => 'video_url',
			'media_url'      => 'video_url',
			'source_url'     => 'source_url',
			'kilde'          => 'source_url',
			'kilde_url'      => 'source_url',
			'risk'           => 'risk',
			'risiko'         => 'risk',
			'risikoniva'     => 'risk',
			'good_for'       => 'good_for',
			'egnet_for'      => 'good_for',
			'tilstander'     => 'good_for',
			'diagnoser'      => 'good_for',
			'indikasjoner'   => 'good_for',
			'protocol'       => 'protocol',
			'protokoll'      => 'protocol',
			'protokoller'    => 'protocol',
			'program'        => 'protocol',
			'role'           => 'role',
			'rolle'          => 'role',
			'oktrolle'       => 'role',
			'phase'          => 'phase',
			'fase'           => 'phase',
			'faser'          => 'phase',
		);

		return $aliases[ (string) $key ] ?? '';
	}

	/**
	 * Track seen row identifiers and record duplicate identifier errors.
	 *
	 * @param array<string, mixed>  $row              Normalized row.
	 * @param int                   $line_number      Row line/index.
	 * @param array<string, int>    $seen_identifiers Identifier map (passed by reference).
	 * @return array<string, mixed>
	 */
	private static function flag_duplicate_identifiers( array $row, int $line_number, array &$seen_identifiers ): array {
		foreach ( self::get_row_identifiers( $row['data'] ) as $identifier ) {
			if ( isset( $seen_identifiers[ $identifier ] ) ) {
				$row['errors'][] = sprintf(
					/* translators: %s: duplicate row number */
					__( 'Duplicate identifier also used on row %s.', 'gear-engine' ),
					$seen_identifiers[ $identifier ]
				);
			} else {
				$seen_identifiers[ $identifier ] = $line_number;
			}
		}
		return $row;
	}

	/**
	 * Handle confirmation and import valid rows only.
	 *
	 * @return void
	 */
	public function handle_import(): void {
		$this->verify_request( self::GEAR_ENGINE_IMPORT_ACTION );

		$submitted_token = isset( $_POST['preview_token'] ) ? sanitize_text_field( wp_unslash( $_POST['preview_token'] ) ) : '';
		$preview_key     = self::get_preview_transient_key();
		$preview         = get_transient( $preview_key );
		if ( ! is_array( $preview ) || empty( $preview['token'] ) || ! hash_equals( (string) $preview['token'], $submitted_token ) ) {
			wp_die( esc_html__( 'Forhåndsvisningen er utløpt. Lim inn dataene eller last opp filen på nytt.', 'gear-engine' ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- normalized per-field inside import_rows().
		$raw_overrides = isset( $_POST['row_overrides'] ) && is_array( $_POST['row_overrides'] ) ? wp_unslash( $_POST['row_overrides'] ) : array();
		$publish       = current_user_can( 'publish_posts' ) && ! empty( $preview['publish'] );
		if ( isset( $_POST['publish_valid_rows'] ) ) {
			$publish = current_user_can( 'publish_posts' ) && '1' === (string) wp_unslash( $_POST['publish_valid_rows'] );
		}
		$auto_distribute = isset( $_POST['auto_distribute_protocols'] )
			? '1' === (string) wp_unslash( $_POST['auto_distribute_protocols'] )
			: ! empty( $preview['auto_distribute'] );
		$create_missing  = current_user_can( 'edit_terms' ) && (
			isset( $_POST['create_missing_protocols'] )
				? '1' === (string) wp_unslash( $_POST['create_missing_protocols'] )
				: ! empty( $preview['create_missing_protocols'] )
		);
		$selected_indices = null;
		if ( ! empty( $_POST['row_selection_active'] ) ) {
			$selected_indices = isset( $_POST['row_selected'] ) && is_array( $_POST['row_selected'] )
				? array_map( 'absint', wp_unslash( $_POST['row_selected'] ) )
				: array();
		}

		$results = self::import_rows(
			$preview['rows'],
			$publish,
			array(
				'overrides'                => $raw_overrides,
				'selected_indices'         => $selected_indices,
				'auto_distribute'          => $auto_distribute,
				'create_missing_protocols' => $create_missing,
			)
		);
		delete_transient( $preview_key );
		set_transient( self::get_result_transient_key(), $results, self::GEAR_ENGINE_RESULT_TTL );
		$url = add_query_arg(
			array(
				'page'              => self::GEAR_ENGINE_PAGE_SLUG,
				'imported'          => $results['imported'],
				'updated'           => $results['updated'],
				'skipped'           => $results['skipped'],
				'failed'            => $results['failed'],
				'protocols_updated' => $results['protocols_updated'] ?? 0,
				'exercises_placed'  => $results['exercises_placed'] ?? 0,
			),
			admin_url( 'edit.php?post_type=' . Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Download a CSV header template.
	 *
	 * @return void
	 */
	public function download_template(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to download this template.', 'gear-engine' ) );
		}
		check_admin_referer( self::GEAR_ENGINE_TEMPLATE_ACTION );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="gear-engine-exercises-template.csv"' );
		$output = fopen( 'php://output', 'wb' );
		if ( false === $output ) {
			wp_die( esc_html__( 'The CSV template could not be generated.', 'gear-engine' ) );
		}
		fputcsv( $output, array( 'external_key', 'title', 'description', 'summary', 'area', 'equipment', 'dosage', 'exorlive_id', 'video_culture', 'video_url', 'source_url', 'risk', 'good_for', 'protocol', 'role', 'phase' ) );
		fclose( $output );
		exit;
	}

	/**
	 * Validate, normalize and deterministically auto-fill one imported exercise record.
	 *
	 * @param array $raw         Raw fields.
	 * @param int   $line_number Line or row number.
	 * @return array
	 */
	private static function normalize_row( array $raw, int $line_number ): array {
		$get_text = static function ( string $key ) use ( $raw ): string {
			$value = $raw[ $key ] ?? '';
			return is_scalar( $value ) ? trim( sanitize_textarea_field( (string) $value ) ) : '';
		};

		$data = array(
			'external_key'  => sanitize_key( $get_text( 'external_key' ) ),
			'title'         => sanitize_text_field( $get_text( 'title' ) ),
			'description'   => $get_text( 'description' ),
			'summary'       => sanitize_textarea_field( $get_text( 'summary' ) ),
			'area'          => self::parse_terms( $get_text( 'area' ), '/[;,]/' ),
			'equipment'     => self::parse_terms( $get_text( 'equipment' ), '/[;,]/' ),
			'dosage'        => sanitize_text_field( $get_text( 'dosage' ) ),
			'exorlive_id'   => $get_text( 'exorlive_id' ),
			'video_culture' => $get_text( 'video_culture' ),
			'video_url'     => $get_text( 'video_url' ),
			'source_url'    => $get_text( 'source_url' ),
			'risk'          => $get_text( 'risk' ),
			'role'          => $get_text( 'role' ),
			'good_for'      => Gear_Engine_Exercises_CPT::sanitize_good_for( $get_text( 'good_for' ) ),
			// Null means the field is absent, so existing protocol tags are left untouched on update.
			'protocol'      => array_key_exists( 'protocol', $raw ) ? self::parse_terms( $get_text( 'protocol' ), '/[;,]/' ) : null,
			'phase'         => self::parse_phases( $get_text( 'phase' ) ),
		);
		$errors      = array();
		$auto_filled = array();

		if ( '' === $data['title'] ) {
			$errors[] = __( 'Title is required.', 'gear-engine' );
		}
		if ( '' === $data['description'] ) {
			$errors[] = __( 'Description is required.', 'gear-engine' );
		}
		if ( '' !== $data['exorlive_id'] ) {
			if ( false !== stripos( $data['exorlive_id'], 'ex=' ) ) {
				$raw_qs = wp_parse_url( $data['exorlive_id'], PHP_URL_QUERY );
				parse_str( is_string( $raw_qs ) ? $raw_qs : $data['exorlive_id'], $ex_args );
				$data['exorlive_id'] = isset( $ex_args['ex'] ) && is_scalar( $ex_args['ex'] ) ? (string) $ex_args['ex'] : $data['exorlive_id'];
			}
			$data['exorlive_id'] = Gear_Engine_Exercises_CPT::sanitize_exorlive_id_static( $data['exorlive_id'] );
			if ( '' === $data['exorlive_id'] ) {
				$errors[] = __( 'ExorLive ID must contain only digits.', 'gear-engine' );
			}
		}
		// Derive the ID from a pasted ExorLive link (ex=1234) so only the URL is needed.
		if ( '' === $data['exorlive_id'] && '' !== $data['video_url'] ) {
			$url_host = wp_parse_url( $data['video_url'], PHP_URL_HOST );
			$url_qs   = wp_parse_url( $data['video_url'], PHP_URL_QUERY );
			if ( is_string( $url_host ) && is_string( $url_qs ) && false !== stripos( $url_host, 'exorlive.com' ) ) {
				parse_str( $url_qs, $url_args );
				if ( isset( $url_args['ex'] ) && is_scalar( $url_args['ex'] ) ) {
					$data['exorlive_id'] = Gear_Engine_Exercises_CPT::sanitize_exorlive_id_static( (string) $url_args['ex'] );
				}
			}
		}
		if ( '' !== $data['video_culture'] ) {
			$data['video_culture'] = Gear_Engine_Exercises_CPT::sanitize_video_culture_static( $data['video_culture'] );
			if ( 'nb-NO' === $data['video_culture'] && ! preg_match( '/^[a-z]{2}-[A-Z]{2}$/', $get_text( 'video_culture' ) ) ) {
				$errors[] = __( 'Video culture must use a locale such as nb-NO.', 'gear-engine' );
			}
		} else {
			$data['video_culture'] = 'nb-NO';
		}
		if ( '' !== $data['video_url'] ) {
			$data['video_url'] = Gear_Engine_Exercises_CPT::sanitize_video_url_static( $data['video_url'] );
			if ( '' === $data['video_url'] ) {
				$errors[] = __( 'Video URL must be a valid HTTPS link from ExorLive, YouTube, Vimeo, or a GIF/WebP image.', 'gear-engine' );
			}
		}
		if ( '' !== $data['risk'] ) {
			$data['risk'] = Gear_Engine_Exercises_CPT::sanitize_risk( $data['risk'] );
			if ( '' === $data['risk'] ) {
				$errors[] = __( 'Risk must be low, moderate, or high.', 'gear-engine' );
			}
		}
		if ( '' !== $data['role'] ) {
			$data['role'] = Gear_Engine_Exercises_CPT::sanitize_role( $data['role'] );
			if ( '' === $data['role'] ) {
				$errors[] = __( 'Role must be mobility, activation, strength, stability, or recovery.', 'gear-engine' );
			}
		}
		if ( '' !== $data['source_url'] ) {
			$data['source_url'] = esc_url_raw( $data['source_url'] );
			if ( ! wp_http_validate_url( $data['source_url'] ) ) {
				$errors[] = __( 'Source URL must be a valid HTTP or HTTPS URL.', 'gear-engine' );
			}
		}

		// Deterministic local auto-fill for missing editorial fields (never guesses risk or media IDs).
		$context_text = trim(
			$data['title'] . ' ' . $data['description'] . ' ' . $data['summary'] . ' ' . $data['good_for']
			. ' ' . implode( ' ', is_array( $data['protocol'] ) ? $data['protocol'] : array() )
		);

		if ( empty( $data['area'] ) && '' !== $context_text && class_exists( 'Gear_Engine_Rehab_Setup' ) ) {
			$suggested_area = Gear_Engine_Rehab_Setup::suggest_area( $context_text );
			if ( '' !== $suggested_area ) {
				$data['area']  = array( $suggested_area );
				$auto_filled[] = 'area';
			}
		} else {
			$data['area'] = array_values( array_unique( array_filter( array_map( 'sanitize_title', $data['area'] ) ) ) );
		}

		if ( empty( $data['equipment'] ) && '' !== $context_text && class_exists( 'Gear_Engine_Rehab_Setup' ) ) {
			$suggested_equip = Gear_Engine_Rehab_Setup::suggest_equipment( $data['title'] . ' ' . $data['description'] );
			if ( $suggested_equip ) {
				$data['equipment'] = $suggested_equip;
				$auto_filled[]     = 'equipment';
			}
		} elseif ( ! empty( $data['equipment'] ) && class_exists( 'Gear_Engine_Equipment_Registry' ) ) {
			$normalized_equip = array();
			foreach ( $data['equipment'] as $eq ) {
				$resolved           = Gear_Engine_Equipment_Registry::resolve_term( $eq );
				$normalized_equip[] = $resolved ? (string) $resolved['key'] : $eq;
			}
			$data['equipment'] = array_values( array_unique( array_filter( $normalized_equip ) ) );
		}

		if ( '' === $data['role'] && '' !== $data['title'] . $data['description'] && class_exists( 'Gear_Engine_Rehab_Setup' ) ) {
			$suggested_role = Gear_Engine_Rehab_Setup::suggest_role( $data['title'] . ' ' . $data['description'] );
			if ( '' !== $suggested_role ) {
				$data['role']  = $suggested_role;
				$auto_filled[] = 'role';
			}
		}

		if ( '' === $data['summary'] && '' !== $data['description'] ) {
			$summary_line = self::build_auto_summary( $data['description'] );
			if ( '' !== $summary_line ) {
				$data['summary'] = $summary_line;
				$auto_filled[]   = 'summary';
			}
		}

		if ( '' === $data['good_for'] && '' !== $context_text && class_exists( 'Gear_Engine_Rehab_Setup' ) ) {
			$quiz_kw = Gear_Engine_Rehab_Setup::get_all_quiz_keywords();
			if ( $quiz_kw ) {
				$suggested_gf = Gear_Engine_Rehab_Setup::suggest_good_for( $context_text, $quiz_kw );
				if ( $suggested_gf ) {
					$data['good_for'] = Gear_Engine_Exercises_CPT::sanitize_good_for( implode( ', ', $suggested_gf ) );
					$auto_filled[]    = 'good_for';
				}
			}
		}

		if ( '' === $data['exorlive_id'] && '' === $data['external_key'] && '' !== $data['title'] ) {
			$area_prefix         = ! empty( $data['area'][0] ) ? $data['area'][0] : 'ovelse';
			$data['external_key'] = sanitize_key( sanitize_title( $area_prefix . '-' . $data['title'] ) );
			if ( '' !== $data['external_key'] ) {
				$auto_filled[] = 'external_key';
			}
		}
		if ( '' === $data['exorlive_id'] && '' === $data['external_key'] ) {
			$errors[] = __( 'Provide an ExorLive ID or external_key for reliable updates.', 'gear-engine' );
		}

		return array(
			'line'        => $line_number,
			'data'        => $data,
			'errors'      => $errors,
			'auto_filled' => $auto_filled,
		);
	}

	/**
	 * Build a short clinical summary from the first step/sentence of a description.
	 *
	 * @param string $description Raw instructions.
	 * @return string
	 */
	private static function build_auto_summary( string $description ): string {
		$first = preg_split( '/\r?\n/', trim( $description ) );
		$line  = trim( (string) ( $first[0] ?? '' ) );
		$line  = preg_replace( '/^(?:\d+[.)]\s*|[-*•]\s*|(?:steg|step)\s*\d+\s*:\s*)/iu', '', $line );
		$line  = trim( (string) $line );
		if ( mb_strlen( $line, 'UTF-8' ) > 160 ) {
			$line = mb_substr( $line, 0, 157, 'UTF-8' ) . '...';
		}
		return sanitize_text_field( $line );
	}

	/**
	 * Parse delimited taxonomy terms.
	 *
	 * @param string $value     Raw field.
	 * @param string $pattern   Regex delimiter pattern.
	 * @return array<int, string>
	 */
	private static function parse_terms( string $value, string $pattern = '/;/' ): array {
		$parts = preg_split( $pattern, $value );
		if ( ! is_array( $parts ) ) {
			return array();
		}
		$terms = array_map( 'sanitize_text_field', $parts );
		return array_values( array_unique( array_filter( array_map( 'trim', $terms ) ) ) );
	}

	/**
	 * Parse phase numbers (1, 2, 3) from strings such as "1;2" or "Fase 2".
	 *
	 * @param string $value Raw phase string.
	 * @return array<int, int>
	 */
	private static function parse_phases( string $value ): array {
		$phases = array();
		if ( preg_match_all( '/([123])/', $value, $matches ) ) {
			foreach ( $matches[1] as $num ) {
				$phases[] = (int) $num;
			}
		}
		$phases = array_values( array_unique( $phases ) );
		sort( $phases );
		return $phases;
	}

	/**
	 * Return stable identifiers used for duplicate detection.
	 *
	 * @param array $data Normalized exercise data.
	 * @return array
	 */
	private static function get_row_identifiers( array $data ): array {
		$identifiers = array();
		if ( '' !== $data['exorlive_id'] ) {
			$identifiers[] = 'exorlive:' . $data['exorlive_id'];
		}
		if ( '' !== $data['external_key'] ) {
			$identifiers[] = 'key:' . $data['external_key'];
		}
		return $identifiers;
	}

	/**
	 * Insert or update valid preview rows, optionally applying overrides and auto-distributing phases.
	 *
	 * @param array $rows    Preview rows.
	 * @param bool  $publish Whether to publish imported rows.
	 * @param array $options Optional keys: overrides, auto_distribute, create_missing_protocols.
	 * @return array
	 */
	public static function import_rows( array $rows, bool $publish = false, array $options = array() ): array {
		$results = array(
			'imported'          => 0,
			'updated'           => 0,
			'skipped'           => 0,
			'failed'            => 0,
			'protocols_updated' => 0,
			'exercises_placed'  => 0,
			'errors'            => array(),
		);

		$overrides                = is_array( $options['overrides'] ?? null ) ? $options['overrides'] : array();
		$selected_indices         = isset( $options['selected_indices'] ) && is_array( $options['selected_indices'] )
			? array_map( 'absint', $options['selected_indices'] )
			: null;
		$create_missing_protocols = ! empty( $options['create_missing_protocols'] );
		$auto_distribute          = ! empty( $options['auto_distribute'] );
		$touched_post_ids         = array();
		$touched_protocol_ids     = array();

		foreach ( $rows as $row_index => $row ) {
			if ( null !== $selected_indices && ! in_array( (int) $row_index, $selected_indices, true ) ) {
				++$results['skipped'];
				continue;
			}
			if ( ! empty( $row['errors'] ) || empty( $row['data'] ) ) {
				++$results['skipped'];
				continue;
			}

			$data = $row['data'];
			if ( isset( $overrides[ $row_index ] ) && is_array( $overrides[ $row_index ] ) ) {
				$ov = $overrides[ $row_index ];
				if ( array_key_exists( 'title', $ov ) && is_scalar( $ov['title'] ) ) {
					$override_title = trim( sanitize_text_field( (string) $ov['title'] ) );
					if ( '' !== $override_title ) {
						$data['title'] = $override_title;
					}
				}
				if ( array_key_exists( 'risk', $ov ) && '' !== (string) $ov['risk'] ) {
					$data['risk'] = Gear_Engine_Exercises_CPT::sanitize_risk( $ov['risk'] );
				}
				if ( array_key_exists( 'role', $ov ) && '' !== (string) $ov['role'] ) {
					$data['role'] = Gear_Engine_Exercises_CPT::sanitize_role( $ov['role'] );
				}
				if ( array_key_exists( 'phase', $ov ) ) {
					$data['phase'] = self::parse_phases( is_scalar( $ov['phase'] ) ? (string) $ov['phase'] : '' );
				}
			}

			$existing_id = self::find_existing_post_id( $data );
			if ( is_wp_error( $existing_id ) ) {
				++$results['failed'];
				$results['errors'][] = sprintf(
					/* translators: 1: CSV row number, 2: error message */
					__( 'Row %1$d: %2$s', 'gear-engine' ),
					(int) ( $row['line'] ?? 0 ),
					$existing_id->get_error_message()
				);
				continue;
			}
			$post_status = $publish ? 'publish' : ( $existing_id ? get_post_status( $existing_id ) : 'draft' );
			$post_status = $post_status ?: 'draft';
			$post_args   = array(
				'post_type'    => Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE,
				'post_status'  => $post_status,
				'post_title'   => $data['title'],
				'post_content' => $data['description'],
				'post_excerpt' => $data['summary'],
			);

			if ( $existing_id ) {
				$post_args['ID'] = $existing_id;
				$post_id         = wp_update_post( $post_args, true );
			} else {
				$post_id = wp_insert_post( $post_args, true );
			}

			if ( is_wp_error( $post_id ) || ! $post_id ) {
				++$results['failed'];
				$results['errors'][] = sprintf(
					/* translators: %d: CSV row number */
					__( 'Row %d could not be saved.', 'gear-engine' ),
					(int) ( $row['line'] ?? 0 )
				);
				continue;
			}

			$post_id            = (int) $post_id;
			$touched_post_ids[] = $post_id;

			update_post_meta( $post_id, Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_EXORLIVE_ID, $data['exorlive_id'] );
			update_post_meta( $post_id, Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_VIDEO_CULTURE, $data['video_culture'] );
			update_post_meta( $post_id, Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_VIDEO_URL, $data['video_url'] );
			update_post_meta( $post_id, Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_DOSAGE, $data['dosage'] );
			update_post_meta( $post_id, Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_SOURCE_URL, $data['source_url'] );
			update_post_meta( $post_id, self::GEAR_ENGINE_META_IMPORT_KEY, $data['external_key'] );
			if ( '' !== $data['risk'] ) {
				update_post_meta( $post_id, Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_RISK, $data['risk'] );
			}
			if ( ! empty( $data['role'] ) ) {
				wp_set_object_terms( $post_id, array( $data['role'] ), Gear_Engine_Exercises_CPT::GEAR_ENGINE_ROLE_TAXONOMY );
			}
			if ( isset( $data['good_for'] ) && '' !== $data['good_for'] ) {
				update_post_meta( $post_id, Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_GOOD_FOR, $data['good_for'] );
			}

			// Assign matching existing protocols (or create draft protocols when explicitly opted in).
			if ( is_array( $data['protocol'] ) ) {
				$protocol_ids = array();
				$row_phases   = ! empty( $data['phase'] ) && is_array( $data['phase'] ) ? $data['phase'] : array();
				foreach ( $data['protocol'] as $protocol_name ) {
					$term    = get_term_by( 'slug', sanitize_title( $protocol_name ), Gear_Engine_Protocols::GEAR_ENGINE_TAXONOMY );
					$term    = $term ? $term : get_term_by( 'name', $protocol_name, Gear_Engine_Protocols::GEAR_ENGINE_TAXONOMY );
					$term_id = ( $term && ! is_wp_error( $term ) ) ? (int) $term->term_id : 0;

					if ( $term_id < 1 && $create_missing_protocols && class_exists( 'Gear_Engine_Rehab_Setup' ) ) {
						$term_id = (int) ( Gear_Engine_Rehab_Setup::ensure_protocol_from_name( $protocol_name ) ?? 0 );
					}

					if ( $term_id > 0 ) {
						$protocol_ids[]         = $term_id;
						$touched_protocol_ids[] = $term_id;
						if ( $row_phases && class_exists( 'Gear_Engine_Protocol_Autofill' ) ) {
							foreach ( $row_phases as $phase_num ) {
								$phase_term_id = Gear_Engine_Protocol_Autofill::get_or_create_phase_term_id( $term_id, (int) $phase_num );
								if ( $phase_term_id > 0 ) {
									$protocol_ids[] = $phase_term_id;
								}
							}
						}
					} else {
						$results['errors'][] = sprintf(
							/* translators: 1: CSV row number, 2: protocol name */
							__( 'Row %1$d: protocol "%2$s" does not exist and was not assigned. Create it under Exercise Library > Protocols first.', 'gear-engine' ),
							(int) ( $row['line'] ?? 0 ),
							$protocol_name
						);
					}
				}
				wp_set_object_terms( $post_id, array_values( array_unique( $protocol_ids ) ), Gear_Engine_Protocols::GEAR_ENGINE_TAXONOMY );
			}

			$area_result      = wp_set_object_terms( $post_id, $data['area'], Gear_Engine_Exercises_CPT::GEAR_ENGINE_AREA_TAXONOMY );
			$equipment_result = wp_set_object_terms( $post_id, $data['equipment'], Gear_Engine_Exercises_CPT::GEAR_ENGINE_EQUIPMENT_TAXONOMY );
			if ( is_wp_error( $area_result ) || is_wp_error( $equipment_result ) ) {
				++$results['failed'];
				$term_error = is_wp_error( $area_result ) ? $area_result : $equipment_result;
				$results['errors'][] = sprintf(
					/* translators: 1: CSV row number, 2: error message */
					__( 'Row %1$d: %2$s', 'gear-engine' ),
					(int) ( $row['line'] ?? 0 ),
					$term_error->get_error_message()
				);
				continue;
			}

			++$results[ $existing_id ? 'updated' : 'imported' ];
		}

		if ( $auto_distribute && $touched_post_ids && class_exists( 'Gear_Engine_Protocol_Autofill' ) ) {
			$dist                         = Gear_Engine_Protocol_Autofill::auto_distribute_exercises( $touched_post_ids, $touched_protocol_ids );
			$results['protocols_updated'] = (int) ( $dist['protocols_updated'] ?? 0 );
			$results['exercises_placed']  = (int) ( $dist['exercises_placed'] ?? 0 );
		}

		return $results;
	}

	/**
	 * Find an existing exercise by ExorLive ID or external import key.
	 *
	 * @param array $data Normalized data.
	 * @return int|WP_Error
	 */
	private static function find_existing_post_id( array $data ) {
		$matches = array();
		if ( '' !== $data['exorlive_id'] ) {
			$matches = get_posts(
				array(
					'post_type'      => Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 2,
					'fields'         => 'ids',
					'meta_key'       => Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_EXORLIVE_ID,
					'meta_value'     => $data['exorlive_id'],
				)
			);
		}

		$key_matches = array();
		if ( '' !== $data['external_key'] ) {
			$key_matches = get_posts(
				array(
					'post_type'      => Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 2,
					'fields'         => 'ids',
					'meta_key'       => self::GEAR_ENGINE_META_IMPORT_KEY,
					'meta_value'     => $data['external_key'],
				)
			);
		}

		$ids = array_unique( array_map( 'absint', array_merge( $matches, $key_matches ) ) );
		if ( count( $ids ) > 1 || count( $matches ) > 1 || count( $key_matches ) > 1 ) {
			return new WP_Error( 'gear_engine_exercise_import_ambiguous', __( 'The import identifiers match multiple exercises.', 'gear-engine' ) );
		}
		return empty( $ids ) ? 0 : (int) reset( $ids );
	}

	/**
	 * Verify capability and action nonce for a mutating request.
	 *
	 * @param string $action Action name.
	 * @return void
	 */
	private function verify_request( string $action ): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to import exercises.', 'gear-engine' ) );
		}
		check_admin_referer( $action, '_gear_engine_exercise_import_nonce' );
	}

	/**
	 * Format a compact media badge string for a preview row.
	 *
	 * @param array<string, mixed> $data Normalized row data.
	 * @return string
	 */
	private static function describe_row_media( array $data ): string {
		if ( '' !== (string) ( $data['exorlive_id'] ?? '' ) ) {
			return sprintf( 'ExorLive #%s', $data['exorlive_id'] );
		}
		$url = (string) ( $data['video_url'] ?? '' );
		if ( '' === $url ) {
			return __( 'Kun tekst', 'gear-engine' );
		}
		if ( Gear_Engine_Exercises_CPT::is_image_media_url( $url ) ) {
			return __( 'GIF / WebP', 'gear-engine' );
		}
		if ( false !== stripos( $url, 'youtube.com' ) || false !== stripos( $url, 'youtu.be' ) ) {
			return 'YouTube';
		}
		if ( false !== stripos( $url, 'vimeo.com' ) ) {
			return 'Vimeo';
		}
		return __( 'Video-URL', 'gear-engine' );
	}

	/**
	 * Handle a site scan request to discover existing exercise videos in posts and pages.
	 *
	 * @return void
	 */
	public function handle_scan(): void {
		$this->verify_request( self::GEAR_ENGINE_SCAN_ACTION );

		$skip_existing   = ! empty( $_POST['scan_skip_existing'] );
		$include_gif     = ! empty( $_POST['scan_include_gif'] );
		$publish         = current_user_can( 'publish_posts' ) && ! empty( $_POST['publish_valid_rows'] );
		$auto_distribute = ! empty( $_POST['auto_distribute_protocols'] );

		$rows = self::scan_site_posts_for_exercises(
			array(
				'skip_existing' => $skip_existing,
				'include_gif'   => $include_gif,
			)
		);

		if ( empty( $rows ) ) {
			$url = add_query_arg(
				array(
					'page'       => self::GEAR_ENGINE_PAGE_SLUG,
					'scan_empty' => 1,
				),
				admin_url( 'edit.php?post_type=' . Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE )
			);
			wp_safe_redirect( $url );
			exit;
		}

		$token       = wp_generate_password( 32, false, false );
		$preview_key = self::get_preview_transient_key();
		if ( ! set_transient(
			$preview_key,
			array(
				'token'                    => $token,
				'rows'                     => $rows,
				'publish'                  => $publish,
				'auto_distribute'          => $auto_distribute,
				'create_missing_protocols' => false,
				'source'                   => 'site_scan',
			),
			self::GEAR_ENGINE_PREVIEW_TTL
		) ) {
			wp_die( esc_html__( 'Forhåndsvisningen kunne ikke lagres. Prøv igjen.', 'gear-engine' ) );
		}

		$this->render_preview( $rows, $token, $publish, $auto_distribute, false, 'site_scan' );
	}

	/**
	 * Scan published posts and pages for embedded exercise videos (ExorLive, YouTube, Vimeo, optional GIF).
	 *
	 * @param array<string, mixed> $args Optional keys: limit, post_types, include_gif, skip_existing.
	 * @return array<int, array<string, mixed>>
	 */
	public static function scan_site_posts_for_exercises( array $args = array() ): array {
		$limit         = isset( $args['limit'] ) ? max( 1, min( self::GEAR_ENGINE_MAX_ROWS, absint( $args['limit'] ) ) ) : 200;
		$post_types    = ! empty( $args['post_types'] ) && is_array( $args['post_types'] ) ? array_map( 'sanitize_key', $args['post_types'] ) : array( 'post', 'page' );
		$include_gif   = array_key_exists( 'include_gif', $args ) ? ! empty( $args['include_gif'] ) : true;
		$skip_existing = array_key_exists( 'skip_existing', $args ) ? ! empty( $args['skip_existing'] ) : true;

		$posts_by_id = array();
		foreach ( $post_types as $post_type ) {
			$found = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'publish',
					'posts_per_page' => $limit,
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);
			foreach ( is_array( $found ) ? $found : array() as $post ) {
				if ( is_object( $post ) && ! empty( $post->ID ) && ! isset( $posts_by_id[ (int) $post->ID ] ) ) {
					$posts_by_id[ (int) $post->ID ] = $post;
				}
			}
		}

		$rows             = array();
		$seen_media_keys  = array();
		$seen_identifiers = array();
		$row_line         = 0;

		foreach ( $posts_by_id as $post ) {
			$content = (string) ( $post->post_content ?? '' );
			if ( '' === trim( $content ) ) {
				continue;
			}
			$permalink  = function_exists( 'get_permalink' ) ? (string) get_permalink( (int) $post->ID ) : '';
			$extracted  = self::extract_media_from_post_content( $content, (string) ( $post->post_title ?? '' ), $permalink, $include_gif );
			foreach ( $extracted as $row ) {
				$data      = $row['data'];
				$media_key = '' !== $data['exorlive_id']
					? 'exorlive:' . $data['exorlive_id']
					: 'video:' . $data['video_url'];
				if ( isset( $seen_media_keys[ $media_key ] ) ) {
					continue;
				}
				$seen_media_keys[ $media_key ] = true;

				$already_exists = self::exercise_exists_by_media( $data );
				if ( $skip_existing && $already_exists ) {
					continue;
				}

				++$row_line;
				$row['line']               = $row_line;
				$row['already_in_library'] = $already_exists;
				$row['source_post_title']  = (string) ( $post->post_title ?? '' );
				$row                       = self::flag_duplicate_identifiers( $row, $row_line, $seen_identifiers );
				$rows[]                    = $row;

				if ( count( $rows ) >= self::GEAR_ENGINE_MAX_ROWS ) {
					return $rows;
				}
			}
		}

		return $rows;
	}

	/**
	 * Extract exercise media items and surrounding context from a single post's HTML content.
	 *
	 * Only ExorLive, YouTube, Vimeo, and optional .gif links are matched (.webp is skipped to avoid static article photos).
	 *
	 * @param string $content     Post HTML/content.
	 * @param string $post_title  Source article title.
	 * @param string $permalink   Source article URL.
	 * @param bool   $include_gif Whether to include animated .gif images.
	 * @return array<int, array<string, mixed>>
	 */
	public static function extract_media_from_post_content( string $content, string $post_title = '', string $permalink = '', bool $include_gif = true ): array {
		$patterns = array(
			'https?://(?:www\.)?exorlive\.com/video/[^\s"\'<>]+',
			'https?://(?:www\.|m\.|music\.)?(?:youtube\.com/(?:watch\?[^\s"\'<>]*v=[A-Za-z0-9_-]{11}[^\s"\'<>]*|embed/[A-Za-z0-9_-]{11}[^\s"\'<>]*|shorts/[A-Za-z0-9_-]{11}[^\s"\'<>]*)|youtu\.be/[A-Za-z0-9_-]{11}[^\s"\'<>]*)',
			'https?://(?:player\.|www\.)?vimeo\.com/(?:video/)?[0-9]+[^\s"\'<>]*',
		);
		if ( $include_gif ) {
			$patterns[] = 'https?://[^\s"\'<>]+\.gif(?:\?[^\s"\'<>]*)?';
		}
		$regex = '#(?:' . implode( '|', $patterns ) . ')#i';

		if ( ! preg_match_all( $regex, $content, $matches, PREG_OFFSET_CAPTURE ) || empty( $matches[0] ) ) {
			return array();
		}

		$candidates = array();
		$seen_local = array();
		foreach ( $matches[0] as $match ) {
			$raw_url = html_entity_decode( (string) $match[0], ENT_QUOTES, 'UTF-8' );
			$raw_url = rtrim( $raw_url, '.,);]' );
			$offset  = (int) $match[1];

			if ( false !== stripos( $raw_url, 's.w.org/images/core/emoji' ) || false !== stripos( $raw_url, 'gravatar.com' ) ) {
				continue;
			}
			$https_url = (string) preg_replace( '#^http://#i', 'https://', $raw_url );
			$clean_url = Gear_Engine_Exercises_CPT::sanitize_video_url_static( $https_url );
			if ( '' === $clean_url ) {
				continue;
			}

			$exorlive_id = '';
			$host        = (string) ( wp_parse_url( $clean_url, PHP_URL_HOST ) ?? '' );
			if ( false !== stripos( $host, 'exorlive.com' ) ) {
				$qs = (string) ( wp_parse_url( $clean_url, PHP_URL_QUERY ) ?? '' );
				parse_str( $qs, $qs_args );
				$exorlive_id = Gear_Engine_Exercises_CPT::sanitize_exorlive_id_static( $qs_args['ex'] ?? '' );
			}
			$dedupe_key = '' !== $exorlive_id ? 'ex:' . $exorlive_id : 'url:' . $clean_url;
			if ( isset( $seen_local[ $dedupe_key ] ) ) {
				continue;
			}
			$seen_local[ $dedupe_key ] = true;
			$candidates[]              = array(
				'url'         => $clean_url,
				'exorlive_id' => $exorlive_id,
				'offset'      => $offset,
			);
		}

		$results        = array();
		$total          = count( $candidates );
		$content_len    = strlen( $content );
		$prev_end       = 0;
		$untitled_index = 0;

		foreach ( $candidates as $idx => $item ) {
			$offset       = $item['offset'];
			$next_offset  = ( $idx + 1 < $total ) ? $candidates[ $idx + 1 ]['offset'] : $content_len;
			$before_html  = substr( $content, $prev_end, max( 0, $offset - $prev_end ) );
			$after_html   = substr( $content, $offset, max( 0, $next_offset - $offset ) );
			if ( preg_match( '/<h[2-4]\b/i', $after_html, $next_h, PREG_OFFSET_CAPTURE ) ) {
				$after_html = substr( $after_html, 0, (int) $next_h[0][1] );
			}
			$prev_end = $offset;

			$heading = self::extract_nearby_heading( $before_html );
			if ( '' === $heading ) {
				++$untitled_index;
				$base_title = '' !== trim( $post_title ) ? trim( $post_title ) : __( 'Øvelse', 'gear-engine' );
				$heading    = $untitled_index > 1 ? $base_title . ' (#' . $untitled_index . ')' : $base_title;
			}

			$used_fallback_desc = false;
			$description        = self::extract_nearby_description( $before_html . "\n" . $after_html );
			if ( '' === $description ) {
				$used_fallback_desc = true;
				$label              = '' !== trim( $post_title ) ? trim( $post_title ) : $heading;
				$description        = sprintf(
					/* translators: %s: source post title */
					__( 'Øvelse hentet fra artikkelen «%s». Legg gjerne til stegvis beskrivelse.', 'gear-engine' ),
					$label
				);
			}

			$row = self::normalize_row(
				array(
					'title'       => $heading,
					'description' => $description,
					'exorlive_id' => $item['exorlive_id'],
					'video_url'   => '' === $item['exorlive_id'] ? $item['url'] : '',
					'source_url'  => $permalink,
				),
				$idx + 1
			);
			if ( $used_fallback_desc ) {
				$row['auto_filled'][] = 'description';
			}
			$results[] = $row;
		}

		return $results;
	}

	/**
	 * Extract the nearest h2-h4 heading preceding a media embed.
	 *
	 * @param string $html_chunk HTML before the embed.
	 * @return string
	 */
	private static function extract_nearby_heading( string $html_chunk ): string {
		if ( ! preg_match_all( '/<h[2-4][^>]*>(.*?)<\/h[2-4]>/is', $html_chunk, $matches ) || empty( $matches[1] ) ) {
			return '';
		}
		$raw     = (string) end( $matches[1] );
		$heading = trim( wp_strip_all_tags( html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ) ) );
		$heading = (string) preg_replace( '/^(?:øvelse\s*\d+\s*[:.-]\s*|\d+[.)]\s*)/iu', '', $heading );
		return sanitize_text_field( trim( $heading ) );
	}

	/**
	 * Extract step-by-step instructions or clean paragraph text around a media embed.
	 *
	 * @param string $html_chunk HTML around the embed.
	 * @return string
	 */
	private static function extract_nearby_description( string $html_chunk ): string {
		$clean = (string) preg_replace( '#<(iframe|script|style|h[1-6])[^>]*>.*?</\1>#is', "\n", $html_chunk );
		if ( function_exists( 'strip_shortcodes' ) ) {
			$clean = strip_shortcodes( $clean );
		} else {
			$clean = (string) preg_replace( '/\[[^\]]+\]/', '', $clean );
		}

		$blocks = array();
		if ( preg_match_all( '/<li[^>]*>(.*?)<\/li>/is', $clean, $li_matches ) && ! empty( $li_matches[1] ) ) {
			$step_num = 1;
			foreach ( $li_matches[1] as $li ) {
				$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( (string) $li, ENT_QUOTES, 'UTF-8' ) ) ) );
				if ( '' !== $text ) {
					$blocks[] = $step_num . '. ' . $text;
					++$step_num;
				}
			}
		}

		if ( empty( $blocks ) && preg_match_all( '/<p[^>]*>(.*?)<\/p>/is', $clean, $p_matches ) && ! empty( $p_matches[1] ) ) {
			foreach ( $p_matches[1] as $p ) {
				$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( (string) $p, ENT_QUOTES, 'UTF-8' ) ) ) );
				if ( mb_strlen( $text, 'UTF-8' ) >= 12 && 0 !== strpos( $text, 'http' ) ) {
					$blocks[] = $text;
				}
			}
		}

		if ( empty( $blocks ) ) {
			$plain = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( $clean, ENT_QUOTES, 'UTF-8' ) ) ) );
			$plain = (string) preg_replace( '#https?://\S+#i', '', $plain );
			$plain = trim( $plain );
			if ( mb_strlen( $plain, 'UTF-8' ) >= 15 ) {
				$blocks[] = $plain;
			}
		}

		$joined = trim( implode( "\n", array_slice( $blocks, 0, 8 ) ) );
		if ( mb_strlen( $joined, 'UTF-8' ) > 1200 ) {
			$joined = mb_substr( $joined, 0, 1197, 'UTF-8' ) . '...';
		}
		return sanitize_textarea_field( $joined );
	}

	/**
	 * Check whether an exercise with matching ExorLive ID, external_key, or video_url already exists.
	 *
	 * @param array<string, mixed> $data Normalized exercise data.
	 * @return bool
	 */
	private static function exercise_exists_by_media( array $data ): bool {
		$existing_id = self::find_existing_post_id( $data );
		if ( is_int( $existing_id ) && $existing_id > 0 ) {
			return true;
		}
		if ( ! empty( $data['video_url'] ) ) {
			$url_matches = get_posts(
				array(
					'post_type'      => Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_VIDEO_URL,
					'meta_value'     => $data['video_url'],
				)
			);
			if ( ! empty( $url_matches ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Render a validated, editable preview table with selection checkboxes, auto-fill indicators and row-level errors.
	 *
	 * @param array  $rows                  Preview rows.
	 * @param string $token                 Confirmation token.
	 * @param bool   $publish               Publish choice.
	 * @param bool   $auto_distribute       Auto-distribute choice.
	 * @param bool   $create_missing_protos Create unknown protocols choice.
	 * @param string $source                Source identifier ('site_scan' or '').
	 * @return void
	 */
	private function render_preview( array $rows, string $token, bool $publish, bool $auto_distribute = false, bool $create_missing_protos = false, string $source = '' ): void {
		$valid_count = count(
			array_filter(
				$rows,
				static function ( $row ): bool {
					return empty( $row['errors'] );
				}
			)
		);
		$roles = Gear_Engine_Exercises_CPT::get_roles();
		?>
		<div class="wrap" style="max-width:1320px">
			<h1>
				<?php
				echo 'site_scan' === $source
					? esc_html__( 'Funnet øvelsesvideoer på nettsiden – velg hva som skal inn i biblioteket', 'gear-engine' )
					: esc_html__( 'Forhåndsvisning av øvelsesimport', 'gear-engine' );
				?>
			</h1>
			<p>
				<?php
				printf(
					/* translators: 1: valid row count, 2: total row count */
					esc_html__( '%1$d gyldige øvelser av %2$d. Fjern avhuking for eventuelle vanlige blogginnlegg/videoer du ikke vil ta med, og juster tittel, rolle, risikonivå eller fase ved behov.', 'gear-engine' ),
					(int) $valid_count,
					count( $rows )
				);
				$results = get_transient( self::get_result_transient_key() );
				if ( is_array( $results ) && ! empty( $results['errors'] ) && is_array( $results['errors'] ) ) {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Noen rader hadde merknader:', 'gear-engine' ) . '</p><ul>';
					foreach ( $results['errors'] as $error ) {
						echo '<li>' . esc_html( (string) $error ) . '</li>';
					}
					echo '</ul></div>';
				}
				delete_transient( self::get_result_transient_key() );
				?>
			</p>
			<?php if ( $valid_count > 0 ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::GEAR_ENGINE_IMPORT_ACTION ); ?>" />
					<input type="hidden" name="preview_token" value="<?php echo esc_attr( $token ); ?>" />
					<input type="hidden" name="publish_valid_rows" value="<?php echo $publish ? '1' : '0'; ?>" />
					<input type="hidden" name="auto_distribute_protocols" value="<?php echo $auto_distribute ? '1' : '0'; ?>" />
					<input type="hidden" name="create_missing_protocols" value="<?php echo $create_missing_protos ? '1' : '0'; ?>" />
					<input type="hidden" name="row_selection_active" value="1" />
					<?php wp_nonce_field( self::GEAR_ENGINE_IMPORT_ACTION, '_gear_engine_exercise_import_nonce' ); ?>
			<?php endif; ?>

			<table class="widefat striped" style="margin:12px 0">
				<thead>
					<tr>
						<th style="width:42px;text-align:center">
							<input type="checkbox" id="gear-engine-select-all" checked="checked" aria-label="<?php esc_attr_e( 'Velg alle', 'gear-engine' ); ?>" />
						</th>
						<th><?php esc_html_e( 'Øvelse & media', 'gear-engine' ); ?></th>
						<th><?php esc_html_e( 'Område & utstyr', 'gear-engine' ); ?></th>
						<th><?php esc_html_e( 'Rolle', 'gear-engine' ); ?></th>
						<th><?php esc_html_e( 'Risiko', 'gear-engine' ); ?></th>
						<th><?php esc_html_e( 'Protokoll & fase', 'gear-engine' ); ?></th>
						<th><?php esc_html_e( 'Status', 'gear-engine' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $idx => $row ) : ?>
						<?php
						$data         = $row['data'];
						$auto_filled  = (array) ( $row['auto_filled'] ?? array() );
						$media_label  = self::describe_row_media( $data );
						$proto_text   = is_array( $data['protocol'] ) ? implode( ', ', $data['protocol'] ) : '—';
						$phase_val    = ! empty( $data['phase'] ) && is_array( $data['phase'] ) ? implode( ';', $data['phase'] ) : '';
						$risk_empty   = '' === (string) $data['risk'];
						$is_valid     = empty( $row['errors'] );
						$in_library   = ! empty( $row['already_in_library'] );
						$src_post     = (string) ( $row['source_post_title'] ?? '' );
						?>
						<tr>
							<td style="text-align:center">
								<?php if ( $is_valid ) : ?>
									<input type="checkbox" class="gear-engine-row-check" name="row_selected[]" value="<?php echo esc_attr( (string) $idx ); ?>" <?php checked( ! $in_library ); ?> />
								<?php else : ?>
									—
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $is_valid ) : ?>
									<input type="text" name="row_overrides[<?php echo esc_attr( (string) $idx ); ?>][title]" value="<?php echo esc_attr( $data['title'] ); ?>" style="width:100%;font-weight:600;margin-bottom:4px" />
								<?php else : ?>
									<strong><?php echo esc_html( $data['title'] ); ?></strong><br />
								<?php endif; ?>
								<small style="color:#50575e">
									<?php echo esc_html( $media_label ); ?> ·
									<?php echo esc_html( $data['external_key'] ?: '—' ); ?>
									<?php if ( in_array( 'external_key', $auto_filled, true ) ) : ?>
										<span style="background:#e7f3ff;color:#0a4b78;padding:1px 5px;border-radius:3px"><?php esc_html_e( 'Auto-nøkkel', 'gear-engine' ); ?></span>
									<?php endif; ?>
									<?php if ( '' !== $src_post ) : ?>
										<br /><?php echo esc_html( sprintf( __( 'Fra: %s', 'gear-engine' ), $src_post ) ); ?>
									<?php endif; ?>
								</small>
							</td>
							<td>
								<div>
									<?php echo esc_html( $data['area'] ? implode( ', ', $data['area'] ) : '—' ); ?>
									<?php if ( in_array( 'area', $auto_filled, true ) ) : ?>
										<span style="background:#e7f3ff;color:#0a4b78;padding:1px 5px;border-radius:3px;font-size:11px"><?php esc_html_e( 'Auto', 'gear-engine' ); ?></span>
									<?php endif; ?>
								</div>
								<small style="color:#50575e">
									<?php echo esc_html( $data['equipment'] ? implode( ', ', $data['equipment'] ) : __( 'Ingen utstyr', 'gear-engine' ) ); ?>
									<?php if ( in_array( 'equipment', $auto_filled, true ) ) : ?>
										<span style="background:#e7f3ff;color:#0a4b78;padding:1px 5px;border-radius:3px;font-size:11px"><?php esc_html_e( 'Auto', 'gear-engine' ); ?></span>
									<?php endif; ?>
								</small>
							</td>
							<td>
								<?php if ( $is_valid ) : ?>
									<select name="row_overrides[<?php echo esc_attr( (string) $idx ); ?>][role]">
										<option value=""><?php esc_html_e( '— Velg —', 'gear-engine' ); ?></option>
										<?php foreach ( $roles as $slug => $label ) : ?>
											<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $data['role'], $slug ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
									<?php if ( in_array( 'role', $auto_filled, true ) ) : ?>
										<br /><span style="background:#e7f3ff;color:#0a4b78;padding:1px 5px;border-radius:3px;font-size:11px"><?php esc_html_e( 'Auto', 'gear-engine' ); ?></span>
									<?php endif; ?>
								<?php else : ?>
									<?php echo esc_html( $data['role'] ?: '—' ); ?>
								<?php endif; ?>
							</td>
							<td <?php echo $risk_empty && $is_valid ? 'style="background:#fff8e5"' : ''; ?>>
								<?php if ( $is_valid ) : ?>
									<select name="row_overrides[<?php echo esc_attr( (string) $idx ); ?>][risk]">
										<option value=""><?php esc_html_e( '— Ikke satt —', 'gear-engine' ); ?></option>
										<option value="low" <?php selected( $data['risk'], 'low' ); ?>><?php esc_html_e( 'Lav (Fase 1–3)', 'gear-engine' ); ?></option>
										<option value="moderate" <?php selected( $data['risk'], 'moderate' ); ?>><?php esc_html_e( 'Moderat (Fase 2–3)', 'gear-engine' ); ?></option>
										<option value="high" <?php selected( $data['risk'], 'high' ); ?>><?php esc_html_e( 'Høy (kun manuell)', 'gear-engine' ); ?></option>
									</select>
								<?php else : ?>
									<?php echo esc_html( $data['risk'] ?: '—' ); ?>
								<?php endif; ?>
							</td>
							<td>
								<div><?php echo esc_html( '' !== $proto_text ? $proto_text : '—' ); ?></div>
								<?php if ( $is_valid ) : ?>
									<select name="row_overrides[<?php echo esc_attr( (string) $idx ); ?>][phase]" style="margin-top:4px">
										<option value="" <?php selected( $phase_val, '' ); ?>><?php esc_html_e( 'Auto-fordel etter risiko/rolle', 'gear-engine' ); ?></option>
										<option value="1" <?php selected( $phase_val, '1' ); ?>><?php esc_html_e( 'Fase 1', 'gear-engine' ); ?></option>
										<option value="2" <?php selected( $phase_val, '2' ); ?>><?php esc_html_e( 'Fase 2', 'gear-engine' ); ?></option>
										<option value="3" <?php selected( $phase_val, '3' ); ?>><?php esc_html_e( 'Fase 3', 'gear-engine' ); ?></option>
										<option value="1;2" <?php selected( $phase_val, '1;2' ); ?>><?php esc_html_e( 'Fase 1 + 2', 'gear-engine' ); ?></option>
										<option value="2;3" <?php selected( $phase_val, '2;3' ); ?>><?php esc_html_e( 'Fase 2 + 3', 'gear-engine' ); ?></option>
									</select>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( ! $is_valid ) : ?>
									<span style="color:#b32d2e"><?php echo esc_html( implode( ' ', $row['errors'] ) ); ?></span>
								<?php elseif ( $in_library ) : ?>
									<span style="color:#996800;font-weight:600"><?php esc_html_e( 'Finnes allerede (oppdateres hvis avhuket)', 'gear-engine' ); ?></span>
								<?php else : ?>
									<span style="color:#007017;font-weight:600"><?php esc_html_e( 'Klar', 'gear-engine' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( 'site_scan' === $source ) : ?>
				<?php
				$raw_lines = array();
				foreach ( $rows as $r ) {
					$d     = $r['data'];
					$media = '' !== $d['exorlive_id'] ? 'https://exorlive.com/video/?culture=nb-NO&ex=' . $d['exorlive_id'] : $d['video_url'];
					$raw_lines[] = $d['title'] . ' - ' . $media;
				}
				?>
				<details style="margin:10px 0;background:#fff;border:1px solid #dcdcde;padding:10px 14px;border-radius:4px">
					<summary style="cursor:pointer;color:#2271b1"><?php esc_html_e( 'Valgfritt: Kopier skannet råliste (hvis du heller vil finpusse tekster med ekstern AI først)', 'gear-engine' ); ?></summary>
					<textarea readonly rows="6" style="width:100%;margin-top:8px;font-family:monospace;font-size:12px"><?php echo esc_textarea( implode( "\n", $raw_lines ) ); ?></textarea>
				</details>
			<?php endif; ?>

			<?php if ( $valid_count > 0 ) : ?>
				<?php submit_button( $auto_distribute ? __( 'Importer valgte øvelser og fordel i protokoller', 'gear-engine' ) : __( 'Importer valgte øvelser', 'gear-engine' ) ); ?>
				</form>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE . '&page=' . self::GEAR_ENGINE_PAGE_SLUG ) ); ?>"><?php esc_html_e( 'Avbryt og gå tilbake', 'gear-engine' ); ?></a></p>
		</div>
		<script>
		(function () {
			var master = document.getElementById('gear-engine-select-all');
			if (!master) {
				return;
			}
			master.addEventListener('change', function () {
				var boxes = document.querySelectorAll('.gear-engine-row-check');
				for (var i = 0; i < boxes.length; i++) {
					boxes[i].checked = master.checked;
				}
			});
		})();
		</script>
		<?php
	}

	/**
	 * Show the result notice after an import or empty scan, including auto-distribution summary.
	 *
	 * @return void
	 */
	private function render_import_notice(): void {
		if ( isset( $_GET['scan_empty'] ) && '1' === sanitize_key( (string) wp_unslash( $_GET['scan_empty'] ) ) ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'Fant ingen nye ExorLive-, YouTube-, Vimeo- eller GIF-øvelser i publiserte innlegg/sider (alle funn finnes eventuelt allerede i biblioteket).', 'gear-engine' ) . '</p></div>';
			return;
		}
		if ( ! isset( $_GET['imported'], $_GET['updated'], $_GET['skipped'], $_GET['failed'] ) ) {
			return;
		}
		foreach ( array( 'imported', 'updated', 'skipped', 'failed' ) as $count_key ) {
			if ( ! is_scalar( $_GET[ $count_key ] ) ) {
				return;
			}
		}
		$imported   = absint( wp_unslash( $_GET['imported'] ) );
		$updated    = absint( wp_unslash( $_GET['updated'] ) );
		$skipped    = absint( wp_unslash( $_GET['skipped'] ) );
		$failed     = absint( wp_unslash( $_GET['failed'] ) );
		$protos_upd = isset( $_GET['protocols_updated'] ) && is_scalar( $_GET['protocols_updated'] ) ? absint( wp_unslash( $_GET['protocols_updated'] ) ) : 0;
		$placed     = isset( $_GET['exercises_placed'] ) && is_scalar( $_GET['exercises_placed'] ) ? absint( wp_unslash( $_GET['exercises_placed'] ) ) : 0;

		$msg = sprintf(
			/* translators: 1: imported count, 2: updated count, 3: skipped count, 4: failed count */
			__( 'Import fullført: %1$d opprettet, %2$d oppdatert, %3$d hoppet over, %4$d feilet.', 'gear-engine' ),
			$imported,
			$updated,
			$skipped,
			$failed
		);
		if ( $placed > 0 ) {
			$msg .= ' ' . sprintf(
				/* translators: 1: placed count, 2: protocol count */
				__( 'Automatisk fordeling la til %1$d fasekoblinger på tvers av %2$d protokoller.', 'gear-engine' ),
				$placed,
				$protos_upd
			);
		}
		$rehab_url = admin_url( 'edit.php?post_type=' . Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE . '&page=' . Gear_Engine_Rehab_Setup::PAGE_SLUG );
		$lib_url   = admin_url( 'edit.php?post_type=' . Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msg ) . ' <a href="' . esc_url( $rehab_url ) . '">' . esc_html__( 'Se / godkjenn protokoller i Rehab Setup', 'gear-engine' ) . '</a> · <a href="' . esc_url( $lib_url ) . '">' . esc_html__( 'Åpne øvelsesbiblioteket', 'gear-engine' ) . '</a></p></div>';

		$results = get_transient( self::get_result_transient_key() );
		if ( is_array( $results ) && ! empty( $results['errors'] ) && is_array( $results['errors'] ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p><strong>' . esc_html__( 'Merknader fra importen:', 'gear-engine' ) . '</strong></p><ul style="list-style:disc;margin-left:20px">';
			foreach ( $results['errors'] as $err ) {
				echo '<li>' . esc_html( (string) $err ) . '</li>';
			}
			echo '</ul></div>';
		}
		delete_transient( self::get_result_transient_key() );
	}

	/**
	 * Get a per-user preview transient key.
	 *
	 * @return string
	 */
	private static function get_preview_transient_key(): string {
		return 'gear_engine_exercise_import_preview_' . absint( get_current_user_id() );
	}

	/**
	 * Get a per-user import result transient key.
	 *
	 * @return string
	 */
	private static function get_result_transient_key(): string {
		return 'gear_engine_exercise_import_result_' . absint( get_current_user_id() );
	}
}
