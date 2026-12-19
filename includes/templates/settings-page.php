<?php
/**
 * Admin template: Gear Engine settings page (Norwegian live-ready UI).
 *
 * Rendered by Gear_Engine_Settings::render_settings_page().
 * Available variables: $published, $catalog_cap, $next_cron, $last_report,
 * $sync_limit, $only_stock, $min_price, $max_price, $min_discount,
 * $active_feed_labels, $page_slug, $option_group.
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
?>
<div class="wrap gae-settings-wrap">
	<h1>
		<span class="dashicons dashicons-heart" style="font-size:30px; width:30px; height:30px; vertical-align:middle; margin-right:8px; color:#16a34a;"></span>
		<?php esc_html_e( 'Gear Engine — Produktsynk og innstillinger', 'gear-engine' ); ?>
	</h1>

	<!-- Status- og synkroniseringskort -->
	<div class="gae-admin-card gae-status-card">
		<div class="gae-status-grid">
			<div class="gae-status-item">
				<span class="gae-status-label"><?php esc_html_e( 'Produkter i katalogen', 'gear-engine' ); ?></span>
				<span class="gae-status-value" id="gae-total-products-val">
					<?php
					echo esc_html( number_format_i18n( $published ) );
					if ( $catalog_cap > 0 ) {
						echo ' <span style="font-size:13px; font-weight:normal; color:#64748b;">/ ' . esc_html( number_format_i18n( $catalog_cap ) ) . ' ' . esc_html__( 'maks', 'gear-engine' ) . '</span>';
					} else {
						echo ' <span style="font-size:13px; font-weight:normal; color:#64748b;">(' . esc_html__( 'ubegrenset', 'gear-engine' ) . ')</span>';
					}
					?>
				</span>
			</div>
			<div class="gae-status-item">
				<span class="gae-status-label"><?php esc_html_e( 'Aktive partnerfeeder', 'gear-engine' ); ?></span>
				<span class="gae-status-value" id="gae-active-feeds-stat">
					<?php
					printf(
						esc_html__( '%1$d av %2$d', 'gear-engine' ),
						count( $active_feed_labels ),
						Gear_Engine_Settings::MAX_FEED_SLOTS
					);
					?>
				</span>
			</div>
			<div class="gae-status-item">
				<span class="gae-status-label"><?php esc_html_e( 'Sist synkronisert', 'gear-engine' ); ?></span>
				<span class="gae-status-value" id="gae-last-sync-val">
					<?php
					if ( ! empty( $last_report['time'] ) ) {
						echo esc_html( human_time_diff( (int) $last_report['time'] ) . ' ' . __( 'siden', 'gear-engine' ) );
					} else {
						echo esc_html__( 'Aldri synkronisert', 'gear-engine' );
					}
					?>
				</span>
			</div>
			<div class="gae-status-item">
				<span class="gae-status-label"><?php esc_html_e( 'Neste automatiske synk', 'gear-engine' ); ?></span>
				<span class="gae-status-value">
					<?php
					if ( $next_cron ) {
						echo esc_html( __( 'Om', 'gear-engine' ) . ' ' . human_time_diff( time(), (int) $next_cron ) );
					} else {
						echo esc_html__( 'Ikke planlagt', 'gear-engine' );
					}
					?>
				</span>
			</div>
		</div>

		<?php if ( ! empty( $last_report ) ) : ?>
			<div class="gae-sync-report-summary" id="gae-last-sync-report">
				<strong><?php esc_html_e( 'Siste synkrapport:', 'gear-engine' ); ?></strong>
				<span>
					<?php
					printf(
						/* translators: 1: inserted, 2: updated, 3: unchanged, 4: out of stock, 5: skipped, 6: processed */
						esc_html__( 'Nye: %1$d | Oppdatert: %2$d | Uendret: %3$d | Merket utsolgt: %4$d | Filtrert bort: %5$d | Behandlet: %6$d', 'gear-engine' ),
						absint( $last_report['inserted'] ?? 0 ),
						absint( $last_report['updated'] ?? 0 ),
						absint( $last_report['unchanged'] ?? 0 ),
						absint( $last_report['marked_out_of_stock'] ?? 0 ),
						absint( $last_report['skipped'] ?? 0 ),
						absint( $last_report['processed'] ?? 0 )
					);
					?>
				</span>
				<?php if ( ! empty( $last_report['skip_reasons'] ) ) : ?>
					<div class="gae-report-skips" style="color:#b45309; margin-top:4px; font-size:12px;">
						<?php
						$gae_skip_groups = array();
						foreach ( (array) $last_report['skip_reasons'] as $gae_reason => $gae_count ) {
							$gae_group = trim( (string) preg_replace( '/\s*\([^()]*\)\s*$/u', '', (string) $gae_reason ) );
							if ( '' === $gae_group ) {
								$gae_group = (string) $gae_reason;
							}
							$gae_skip_groups[ $gae_group ] = ( $gae_skip_groups[ $gae_group ] ?? 0 ) + (int) $gae_count;
						}
						arsort( $gae_skip_groups );
						$gae_parts = array();
						foreach ( array_slice( $gae_skip_groups, 0, 5, true ) as $gae_group_name => $gae_group_count ) {
							$gae_parts[] = sprintf( '%s ×%d', $gae_group_name, $gae_group_count );
						}
						echo esc_html( implode( ' | ', $gae_parts ) );
						if ( count( $gae_skip_groups ) > 5 ) :
							$gae_all_parts = array();
							foreach ( $gae_skip_groups as $gae_group_name => $gae_group_count ) {
								$gae_all_parts[] = sprintf( '%s ×%d', $gae_group_name, $gae_group_count );
							}
							?>
							<details style="margin-top:2px;">
								<summary style="cursor:pointer;"><?php printf( esc_html__( 'Vis alle årsaker (%d)', 'gear-engine' ), count( $gae_skip_groups ) ); ?></summary>
								<div><?php echo esc_html( implode( ' | ', $gae_all_parts ) ); ?></div>
							</details>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( ! empty( $last_report['errors'] ) ) : ?>
					<div class="gae-report-errors" style="color:#ef4444; margin-top:4px;">
						<?php echo esc_html( implode( ' | ', (array) $last_report['errors'] ) ); ?>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<!-- Live fremdriftsboks under chunked synkronisering -->
		<div id="gae-sync-progress" class="gae-sync-progress" style="display:none;">
			<div class="gae-progress-header">
				<strong id="gae-progress-feed-label"><?php esc_html_e( 'Starter synkronisering...', 'gear-engine' ); ?></strong>
				<button type="button" id="gae-cancel-sync-btn" class="button button-small"><?php esc_html_e( 'Avbryt', 'gear-engine' ); ?></button>
			</div>
			<div class="gae-progress-track">
				<div id="gae-progress-fill" class="gae-progress-fill" style="width: 5%;"></div>
			</div>
			<div id="gae-progress-counters" class="gae-progress-counters">
				<?php esc_html_e( 'Forbereder feed...', 'gear-engine' ); ?>
			</div>
		</div>

		<div class="gae-manual-actions" style="margin-top: 8px; padding-top: 12px;">
			<div class="gae-action-buttons">
				<button type="button" id="gae-sync-now-btn" class="button button-primary">
					<span class="dashicons dashicons-update"></span>
					<span><?php esc_html_e( 'Synkroniser alle aktive', 'gear-engine' ); ?></span>
				</button>
				<button type="button" id="gae-bg-sync-btn" class="button button-secondary">
					<span class="dashicons dashicons-clock"></span>
					<span><?php esc_html_e( 'Kjør i bakgrunnen', 'gear-engine' ); ?></span>
				</button>
				<span id="gae-sync-spinner" class="spinner" style="float:none; margin: 0 4px;"></span>
				<span id="gae-sync-status-msg" style="font-weight:600;"></span>
			</div>
			<div>
				<button type="button" id="gae-clear-products-btn" class="button button-link-delete">
					<span class="dashicons dashicons-trash"></span>
					<span><?php esc_html_e( 'Tøm katalog', 'gear-engine' ); ?></span>
				</button>
			</div>
		</div>
	</div>

	<form method="post" action="options.php" id="gae-main-settings-form">
		<?php settings_fields( $option_group ); ?>

		<!-- Synkroniserte skjulte felt for interaktive filtre -->
		<input type="hidden" id="gae_allowed_categories" name="gae_allowed_categories" value="<?php echo esc_attr( get_option( 'gae_allowed_categories', 'Tredemølle, Romaskin, Spinningsykkel, Vektstang, Vektvest, Treningsbenk, Crosstrainer, Styrkepakke' ) ); ?>" />
		<input type="hidden" id="gae_excluded_keywords" name="gae_excluded_keywords" value="<?php echo esc_attr( get_option( 'gae_excluded_keywords', 'reservedel, bruksanvisning, brukermanual, reservedeler, kabel, skrue, mutter, smøremiddel, underlagsmatte, sokker, drikkeflaske, plakat' ) ); ?>" />
		<input type="hidden" id="gae_min_price" name="gae_min_price" value="<?php echo esc_attr( (string) $min_price ); ?>" />
		<input type="hidden" id="gae_max_price" name="gae_max_price" value="<?php echo esc_attr( (string) $max_price ); ?>" />
		<input type="hidden" id="gae_min_discount_pct" name="gae_min_discount_pct" value="<?php echo esc_attr( (string) $min_discount ); ?>" />
		<input type="hidden" id="gae_only_in_stock" name="gae_only_in_stock" value="<?php echo $only_stock ? '1' : '0'; ?>" />
		<input type="hidden" id="gae_max_items_per_sync" name="gae_max_items_per_sync" value="<?php echo esc_attr( (string) $sync_limit ); ?>" />

		<!-- 1. Partnerfeeder-tabell -->
		<table class="form-table" role="presentation" style="margin-top:0;">
			<?php do_settings_fields( $page_slug, 'gae_section_feeds' ); ?>
		</table>

		<!-- 2. Filter og kvalitetshygiene -->
		<div class="gae-admin-card">
			<div class="gae-feeds-card-header" style="margin-bottom:14px;">
				<div class="gae-feeds-card-title">
					<span class="dashicons dashicons-filter"></span>
					<div>
						<h3><?php esc_html_e( 'Kategorifilter og kataloghygiene', 'gear-engine' ); ?></h3>
						<p class="description">
							<?php esc_html_e( 'Kategorier under brukes bare på feeder med modus «Kun utvalgte kategorier». Ekskluderte nøkkelord og prisgrenser beskytter hele katalogen (inkl. Omnisearch, prissammenligning og produktkort).', 'gear-engine' ); ?>
						</p>
					</div>
				</div>
			</div>

			<div class="gae-filter-box-full">
				<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 8px;">
					<label class="gae-filter-heading" style="margin-bottom: 0;">
						<?php esc_html_e( 'Tillatte kategorier (for filtrerte feeder som apotek / varehus)', 'gear-engine' ); ?>
					</label>
					<div class="gae-pill-actions">
						<button type="button" id="gae-select-all-cats" class="button button-small"><?php esc_html_e( 'Velg alle', 'gear-engine' ); ?></button>
						<button type="button" id="gae-clear-all-cats" class="button button-small"><?php esc_html_e( 'Fjern alle', 'gear-engine' ); ?></button>
					</div>
				</div>
				<div id="gae-category-pills" class="gae-pills-wrap"></div>
				<div class="gae-add-pill-row" style="margin-top: 8px; display: flex; gap: 8px;">
					<input type="text" id="gae-new-cat-input" placeholder="<?php esc_attr_e( 'Legg til kategori (f.eks. Knestøtte, Balansebrett)...', 'gear-engine' ); ?>" class="regular-text" style="height: 30px; font-size: 12px; max-width: 340px;" />
					<button type="button" id="gae-add-cat-btn" class="button button-secondary"><?php esc_html_e( '+ Legg til kategori', 'gear-engine' ); ?></button>
				</div>
			</div>

			<div class="gae-filter-grid" style="margin-top: 14px;">
				<div class="gae-filter-box">
					<label class="gae-filter-heading"><?php esc_html_e( 'Ekskluderte nøkkelord (filtrerer bort reservedeler og tilbehør)', 'gear-engine' ); ?></label>
					<div id="gae-keyword-chips" class="gae-chips-wrap"></div>
					<div style="margin-top: 8px; display: flex; gap: 6px;">
						<input type="text" id="gae-new-kw-input" placeholder="<?php esc_attr_e( 'Blokker ord...', 'gear-engine' ); ?>" style="height: 28px; font-size: 12px; width: 160px;" />
						<button type="button" id="gae-add-kw-btn" class="button button-small"><?php esc_html_e( '+ Blokker', 'gear-engine' ); ?></button>
					</div>
				</div>

				<div class="gae-filter-box">
					<label class="gae-filter-heading"><?php esc_html_e( 'Prisgrense, lagerstatus og maks nye per kjøring', 'gear-engine' ); ?></label>
					<div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px;">
						<div>
							<span style="font-size: 11px; color: #64748b; display: block;"><?php esc_html_e( 'Min pris (kr)', 'gear-engine' ); ?></span>
							<input type="number" id="gae-quick-min-price" value="<?php echo esc_attr( (string) $min_price ); ?>" min="0" step="50" style="width: 95px;" />
						</div>
						<div>
							<span style="font-size: 11px; color: #64748b; display: block;"><?php esc_html_e( 'Maks pris (kr)', 'gear-engine' ); ?></span>
							<input type="number" id="gae-quick-max-price" value="<?php echo esc_attr( (string) $max_price ); ?>" min="0" step="500" style="width: 95px;" />
						</div>
						<div>
							<span style="font-size: 11px; color: #64748b; display: block;"><?php esc_html_e( 'Min rabatt %', 'gear-engine' ); ?></span>
							<input type="number" id="gae-quick-min-discount" value="<?php echo esc_attr( (string) $min_discount ); ?>" min="0" max="99" style="width: 75px;" />
						</div>
					</div>
					<label style="font-weight: 600; font-size: 13px; cursor: pointer; color: #1e293b; display:block; margin-bottom:10px;">
						<input type="checkbox" id="gae-quick-in-stock" value="1" <?php checked( $only_stock ); ?> />
						<?php esc_html_e( 'Kun produkter på lager ved ny import', 'gear-engine' ); ?>
					</label>
					<div class="gae-limit-selector">
						<span style="font-size: 11px; color: #64748b; margin-right: 4px;"><?php esc_html_e( 'Maks oppdateringer/kjøring:', 'gear-engine' ); ?></span>
						<button type="button" class="button gae-limit-btn <?php echo ( 100 === $sync_limit ) ? 'is-active' : ''; ?>" data-limit="100">100</button>
						<button type="button" class="button gae-limit-btn <?php echo ( 250 === $sync_limit ) ? 'is-active' : ''; ?>" data-limit="250">250</button>
						<button type="button" class="button gae-limit-btn <?php echo ( 500 === $sync_limit ) ? 'is-active' : ''; ?>" data-limit="500">500</button>
						<button type="button" class="button gae-limit-btn <?php echo ( 0 === $sync_limit ) ? 'is-active' : ''; ?>" data-limit="0"><?php esc_html_e( 'Alle', 'gear-engine' ); ?></button>
						<input type="number" id="gae-quick-limit-input" value="<?php echo esc_attr( (string) $sync_limit ); ?>" min="0" max="50000" class="small-text" />
					</div>
				</div>
			</div>
		</div>

		<!-- 3. Aktive moduler og gradvis lansering -->
		<div class="gae-admin-card">
			<div class="gae-feeds-card-header" style="margin-bottom:12px;">
				<div class="gae-feeds-card-title">
					<span class="dashicons dashicons-admin-plugins"></span>
					<div>
						<h3><?php esc_html_e( 'Aktive moduler og gradvis lansering', 'gear-engine' ); ?></h3>
						<p class="description">
							<?php esc_html_e( 'Velg hvilke valgfrie moduler som skal være aktive på nettstedet. Produktsynk, Utstyrsvelgerne, Omnisearch og detaljmodalen er alltid aktive.', 'gear-engine' ); ?>
						</p>
					</div>
				</div>
			</div>
			<input type="hidden" name="gear_engine_active_modules[_saved]" value="1" />
			<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px;">
				<label style="display:flex; gap:8px; align-items:flex-start; padding:10px 12px; border:1px solid #e2e8f0; border-radius:8px; background:#f8fafc; cursor:pointer;">
					<input type="checkbox" name="gear_engine_active_modules[price_comparison]" value="1" <?php checked( ! empty( $active_mods['price_comparison'] ) ); ?> style="margin-top:3px;" />
					<span>
						<strong><?php esc_html_e( 'Prissammenlignings-katalog (/priser/)', 'gear-engine' ); ?></strong><br />
						<span class="description"><?php esc_html_e( 'Aktiverer katalogsiden [gear_engine_price_comparison]. Innleste feed-produkter vises alltid i Omnisearch uansett.', 'gear-engine' ); ?></span>
					</span>
				</label>
				<label style="display:flex; gap:8px; align-items:flex-start; padding:10px 12px; border:1px solid #e2e8f0; border-radius:8px; background:#f8fafc; cursor:pointer;">
					<input type="checkbox" name="gear_engine_active_modules[triage]" value="1" <?php checked( ! empty( $active_mods['triage'] ) ); ?> style="margin-top:3px;" />
					<span>
						<strong><?php esc_html_e( 'Symptomsjekker', 'gear-engine' ); ?></strong><br />
						<span class="description"><?php esc_html_e( 'Aktiverer kroppsdel-triage ([gear_engine_triage]) og oppføringer i Omnisearch.', 'gear-engine' ); ?></span>
					</span>
				</label>
				<label style="display:flex; gap:8px; align-items:flex-start; padding:10px 12px; border:1px solid #e2e8f0; border-radius:8px; background:#f8fafc; cursor:pointer;">
					<input type="checkbox" name="gear_engine_active_modules[protocols]" value="1" <?php checked( ! empty( $active_mods['protocols'] ) ); ?> style="margin-top:3px;" />
					<span>
						<strong><?php esc_html_e( 'Treningsprogrammer og øvelser', 'gear-engine' ); ?></strong><br />
						<span class="description"><?php esc_html_e( 'Aktiverer treningsprogrammer ([gear_engine_protocols]), øvelsesbibliotek og søketreff.', 'gear-engine' ); ?></span>
					</span>
				</label>
				<label style="display:flex; gap:8px; align-items:flex-start; padding:10px 12px; border:1px solid #e2e8f0; border-radius:8px; background:#f8fafc; cursor:pointer;">
					<input type="checkbox" name="gear_engine_active_modules[physio_chat]" value="1" <?php checked( ! empty( $active_mods['physio_chat'] ) ); ?> style="margin-top:3px;" />
					<span>
						<strong><?php esc_html_e( 'Digital fysio (AI-chat)', 'gear-engine' ); ?></strong><br />
						<span class="description"><?php esc_html_e( 'Aktiverer AI-chat ([gae_physio_chat]) og snarvei i Omnisearch.', 'gear-engine' ); ?></span>
					</span>
				</label>
			</div>
		</div>

		<!-- 4. Avanserte synkinnstillinger (sammenleggbar) -->
		<details class="gae-advanced-details gae-admin-card">
			<summary class="gae-advanced-summary">
				<span class="dashicons dashicons-admin-generic"></span>
				<?php esc_html_e( 'Avanserte katalog- og butikkinnstillinger', 'gear-engine' ); ?>
				<span class="gae-advanced-hint"><?php esc_html_e( '(Maks katalogstørrelse, skannegrense, butikkfilter, påkrevde nøkkelord)', 'gear-engine' ); ?></span>
			</summary>
			<div class="gae-advanced-body">
				<table class="form-table" role="presentation">
					<?php do_settings_fields( $page_slug, 'gae_section_filters' ); ?>
				</table>
			</div>
		</details>

		<!-- 4. Google AI Studio & Fysio-veileder (sammenleggbar) -->
		<details class="gae-advanced-details gae-admin-card">
			<summary class="gae-advanced-summary">
				<span class="dashicons dashicons-superhero"></span>
				<?php esc_html_e( 'AI-leverandør (Gemini & Claude) & Fysio-veileder', 'gear-engine' ); ?>
				<span class="gae-advanced-hint"><?php esc_html_e( '(Gemini/Claude API-nøkkel, modellvalg, Google Places, kliniske protokoller)', 'gear-engine' ); ?></span>
			</summary>
			<div class="gae-advanced-body">
				<?php $this->render_ai_section_intro(); ?>
				<table class="form-table" role="presentation">
					<?php do_settings_fields( $page_slug, 'gae_section_ai' ); ?>
				</table>
			</div>
		</details>

		<div class="gae-unified-save-bar">
			<?php submit_button( __( 'Lagre alle innstillinger', 'gear-engine' ), 'primary large', 'submit', false ); ?>
			<span class="description" style="margin-left: 12px;">
				<?php esc_html_e( 'Lagrer alle feeder, importmoduser, kategorier, prisgrenser og avanserte innstillinger samlet.', 'gear-engine' ); ?>
			</span>
		</div>
	</form>
</div>
