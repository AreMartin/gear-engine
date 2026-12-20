<?php
/**
 * Gear picker diagnostics page template.
 *
 * Expects $report (array) from Gear_Engine_Picker_Diagnostics::build_report().
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

$gear_engine_status_labels = array(
	'ready'     => __( 'Ready', 'gear-engine' ),
	'attention' => __( 'Needs attention', 'gear-engine' ),
	'broken'    => __( 'Not working', 'gear-engine' ),
);
$gear_engine_level_labels  = array(
	'ok'   => __( 'Good', 'gear-engine' ),
	'tip'  => __( 'Tip', 'gear-engine' ),
	'warn' => __( 'Fix', 'gear-engine' ),
	'bad'  => __( 'Fix first', 'gear-engine' ),
);
$gear_engine_ready_count   = count( array_filter( $report, static function ( $r ) { return 'ready' === $r['status']; } ) );
?>
<div class="wrap gear-engine-diag">
	<h1><?php esc_html_e( 'Gear Pickers Health', 'gear-engine' ); ?></h1>
	<p class="gear-engine-diag__intro">
		<?php esc_html_e( 'Each gear picker builds its recommendations from the products imported from your affiliate feeds. This page checks every picker against your real products and tells you what to fix. Reload the page after changes to see the new result.', 'gear-engine' ); ?>
	</p>

	<?php if ( ! empty( $import_notice ) && is_array( $import_notice ) && ! empty( $import_notice['message'] ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( 'error' === ( $import_notice['type'] ?? '' ) ? 'error' : 'success' ); ?> is-dismissible">
			<p><?php echo esc_html( (string) $import_notice['message'] ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( ! $report ) : ?>
		<p><?php esc_html_e( 'No gear pickers found.', 'gear-engine' ); ?></p>
	<?php else : ?>
		<p class="gear-engine-diag__summary">
			<?php
			printf(
				/* translators: 1: ready pickers, 2: total pickers */
				esc_html__( '%1$d of %2$d pickers are ready to use.', 'gear-engine' ),
				(int) $gear_engine_ready_count,
				count( $report )
			);
			?>
		</p>
	<?php endif; ?>

	<section class="gear-engine-diag__card gear-engine-diag__card--tools" id="gear-engine-missing-specs-tools">
		<header class="gear-engine-diag__head">
			<h2><?php esc_html_e( 'Manglende specs — Eksport og import', 'gear-engine' ); ?></h2>
			<span class="gear-engine-diag__badge gear-engine-diag__badge--<?php echo esc_attr( ( (int) ( $missing_total ?? 0 ) > 0 ) ? 'attention' : 'ready' ); ?>">
				<?php
				printf(
					/* translators: %s: count of products missing verified specs */
					esc_html__( '%s produkter mangler specs', 'gear-engine' ),
					esc_html( number_format_i18n( (int) ( $missing_total ?? 0 ) ) )
				);
				?>
			</span>
		</header>
		<p>
			<?php esc_html_e( '1) Kopier eller last ned listen over produkter som mangler verifiserte tall (dyreste først). 2) Fyll inn riktige verdier og lim JSON-teksten tilbake under for å lagre dem permanent. Fremtidige feed-oppdateringer overskriver aldri lagrede specs.', 'gear-engine' ); ?>
		</p>

		<div class="gear-engine-diag__toolbar">
			<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" class="gear-engine-diag__toolbar">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( Gear_Engine_CPT::POST_TYPE ); ?>" />
				<input type="hidden" name="page" value="<?php echo esc_attr( Gear_Engine_Picker_Diagnostics::PAGE_SLUG ); ?>" />
				<label for="gear-engine-missing-picker" class="screen-reader-text"><?php esc_html_e( 'Filtrer på utstyrsvelger', 'gear-engine' ); ?></label>
				<select id="gear-engine-missing-picker" name="missing_picker">
					<option value=""><?php esc_html_e( 'Alle utstyrsvelgere', 'gear-engine' ); ?></option>
					<?php foreach ( (array) ( $picker_options ?? array() ) as $gear_engine_type => $gear_engine_label ) : ?>
						<option value="<?php echo esc_attr( $gear_engine_type ); ?>" <?php selected( (string) ( $selected_picker ?? '' ), (string) $gear_engine_type ); ?>>
							<?php echo esc_html( $gear_engine_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Filtrer', 'gear-engine' ); ?></button>
			</form>

			<?php if ( ! empty( $missing_specs ) ) : ?>
				<button type="button" class="button button-secondary" id="gear-engine-copy-missing-json" data-copy-target="gear-engine-missing-json">
					<?php esc_html_e( 'Kopier JSON', 'gear-engine' ); ?>
				</button>
				<span id="gear-engine-copy-status" class="gear-engine-diag__copy-status" aria-live="polite"></span>
			<?php endif; ?>

			<?php
			$gear_engine_export_url = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'gear_engine_export_missing_specs',
						'picker' => (string) ( $selected_picker ?? '' ),
					),
					admin_url( 'admin-post.php' )
				),
				'gear_engine_export_missing_specs',
				'gear_engine_export_nonce'
			);
			?>
			<a href="<?php echo esc_url( $gear_engine_export_url ); ?>" class="button">
				<?php esc_html_e( 'Last ned JSON', 'gear-engine' ); ?>
			</a>
		</div>

		<?php if ( ! empty( $missing_specs ) ) : ?>
			<details class="gear-engine-diag__details">
				<summary>
					<?php
					printf(
						/* translators: 1: shown rows, 2: total rows */
						esc_html__( 'Vis eksport-JSON (%1$d av %2$d)', 'gear-engine' ),
						count( $missing_specs ),
						(int) ( $missing_total ?? count( $missing_specs ) )
					);
					?>
				</summary>
				<textarea id="gear-engine-missing-json" class="gear-engine-diag__textarea" rows="10" readonly><?php echo esc_textarea( (string) wp_json_encode( $missing_specs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></textarea>
			</details>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Importer utfylte specs (JSON)', 'gear-engine' ); ?></h3>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="gear_engine_import_specs" />
			<?php wp_nonce_field( 'gear_engine_import_specs', 'gear_engine_import_specs_nonce' ); ?>
			<label for="gear-engine-specs-json" class="screen-reader-text"><?php esc_html_e( 'Lim inn utfylt JSON', 'gear-engine' ); ?></label>
			<textarea id="gear-engine-specs-json" name="gear_engine_specs_json" class="gear-engine-diag__textarea" rows="8" placeholder='[{"post_id": 123, "ean": "...", "specs": {"weight": 182, "speed": 20}}]'></textarea>
			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Lagre specs', 'gear-engine' ); ?></button>
			</p>
		</form>
	</section>

	<script>
	(function () {
		var btn = document.getElementById('gear-engine-copy-missing-json');
		if (!btn) { return; }
		btn.addEventListener('click', function () {
			var target = document.getElementById(btn.getAttribute('data-copy-target') || '');
			var status = document.getElementById('gear-engine-copy-status');
			if (!target) { return; }
			var text = target.value || '';
			var done = function () {
				if (status) { status.textContent = 'Kopiert!'; }
				setTimeout(function () { if (status) { status.textContent = ''; } }, 2500);
			};
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text).then(done).catch(function () {
					target.select();
					try { document.execCommand('copy'); done(); } catch (e) {}
				});
			} else {
				target.select();
				try { document.execCommand('copy'); done(); } catch (e) {}
			}
		});
	})();
	</script>

	<?php foreach ( $report as $gear_engine_row ) : ?>
		<section class="gear-engine-diag__card gear-engine-diag__card--<?php echo esc_attr( $gear_engine_row['status'] ); ?>">
			<header class="gear-engine-diag__head">
				<h2><?php echo esc_html( $gear_engine_row['label'] ); ?></h2>
				<span class="gear-engine-diag__badge gear-engine-diag__badge--<?php echo esc_attr( $gear_engine_row['status'] ); ?>"><?php echo esc_html( $gear_engine_status_labels[ $gear_engine_row['status'] ] ); ?></span>
			</header>

			<p class="gear-engine-diag__shortcode">
				<label><?php esc_html_e( 'Shortcode:', 'gear-engine' ); ?>
					<input type="text" readonly class="gear-engine-diag__code" value="<?php echo esc_attr( $gear_engine_row['shortcode'] ); ?>" onclick="this.select();" />
				</label>
			</p>

			<?php if ( ! empty( $gear_engine_row['stats'] ) ) : ?>
				<p class="gear-engine-diag__count">
					<strong><?php echo esc_html( number_format_i18n( $gear_engine_row['stats']['qualified'] ) ); ?></strong>
					<?php
					printf(
						/* translators: %s: total gear products */
						esc_html__( 'products can be recommended (out of %s gear products on the site)', 'gear-engine' ),
						esc_html( number_format_i18n( $gear_engine_row['stats']['total'] ) )
					);
					?>
				</p>
			<?php endif; ?>

			<p class="gear-engine-diag__where">
				<strong><?php esc_html_e( 'Used on:', 'gear-engine' ); ?></strong>
				<?php if ( $gear_engine_row['usage'] ) : ?>
					<?php
					$gear_engine_links = array();
					foreach ( $gear_engine_row['usage'] as $gear_engine_page ) {
						$gear_engine_links[] = '<a href="' . esc_url( $gear_engine_page['url'] ) . '">' . esc_html( $gear_engine_page['title'] ) . '</a>';
					}
					echo wp_kses( implode( ', ', $gear_engine_links ), array( 'a' => array( 'href' => array() ) ) );
					?>
				<?php else : ?>
					<?php esc_html_e( 'No published page yet', 'gear-engine' ); ?>
				<?php endif; ?>
			</p>

			<?php if ( ! empty( $gear_engine_row['error'] ) && current_user_can( 'manage_options' ) ) : ?>
				<p class="gear-engine-diag__error"><?php echo esc_html( $gear_engine_row['error'] ); ?></p>
			<?php endif; ?>

			<h3><?php esc_html_e( 'What to do', 'gear-engine' ); ?></h3>
			<ul class="gear-engine-diag__advice">
				<?php foreach ( $gear_engine_row['advice'] as $gear_engine_item ) : ?>
					<li class="gear-engine-diag__advice-item gear-engine-diag__advice-item--<?php echo esc_attr( $gear_engine_item['level'] ); ?>">
						<span class="gear-engine-diag__level"><?php echo esc_html( $gear_engine_level_labels[ $gear_engine_item['level'] ] ); ?></span>
						<?php echo esc_html( $gear_engine_item['text'] ); ?>
					</li>
				<?php endforeach; ?>
			</ul>

			<?php if ( ! empty( $gear_engine_row['stats'] ) && $gear_engine_row['stats']['total'] > 0 ) : ?>
				<details class="gear-engine-diag__details">
					<summary><?php esc_html_e( 'Why some products are left out', 'gear-engine' ); ?></summary>
					<?php if ( ! $gear_engine_row['stats']['reasons'] ) : ?>
						<p><?php esc_html_e( 'Every product on the site qualifies.', 'gear-engine' ); ?></p>
					<?php else : ?>
						<table class="widefat striped">
							<thead><tr>
								<th><?php esc_html_e( 'Reason', 'gear-engine' ); ?></th>
								<th><?php esc_html_e( 'Products', 'gear-engine' ); ?></th>
								<th><?php esc_html_e( 'Examples and what to do', 'gear-engine' ); ?></th>
							</tr></thead>
							<tbody>
							<?php foreach ( $gear_engine_row['stats']['reasons'] as $gear_engine_code => $gear_engine_n ) : ?>
								<?php $gear_engine_info = $gear_engine_row['reasons'][ $gear_engine_code ] ?? array( 'label' => $gear_engine_code, 'help' => '' ); ?>
								<tr>
									<td><?php echo esc_html( $gear_engine_info['label'] ); ?></td>
									<td><?php echo esc_html( number_format_i18n( $gear_engine_n ) ); ?></td>
									<td>
										<?php if ( ! empty( $gear_engine_row['stats']['samples'][ $gear_engine_code ] ) ) : ?>
											<em><?php echo esc_html( implode( ' · ', $gear_engine_row['stats']['samples'][ $gear_engine_code ] ) ); ?></em><br />
										<?php endif; ?>
										<?php echo esc_html( $gear_engine_info['help'] ); ?>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</details>

				<?php if ( $gear_engine_row['stats']['qualified'] > 0 ) : ?>
					<details class="gear-engine-diag__details">
						<summary><?php esc_html_e( 'How well the product details are read', 'gear-engine' ); ?></summary>
						<p><?php esc_html_e( 'The picker reads specifications (speed, weight, features) from each product description. When a number is missing it may guess from the price, which is less accurate. Features that are not mentioned count as "no".', 'gear-engine' ); ?></p>
						<table class="widefat striped">
							<thead><tr>
								<th><?php esc_html_e( 'Detail', 'gear-engine' ); ?></th>
								<th><?php esc_html_e( 'Found in description', 'gear-engine' ); ?></th>
								<th><?php esc_html_e( 'Guessed from price', 'gear-engine' ); ?></th>
								<th><?php esc_html_e( 'Not found', 'gear-engine' ); ?></th>
							</tr></thead>
							<tbody>
							<?php foreach ( $gear_engine_row['stats']['specs'] as $gear_engine_key => $gear_engine_spec ) : ?>
								<tr>
									<td><?php echo esc_html( str_replace( '_', ' ', $gear_engine_key ) ); ?></td>
									<td><?php echo esc_html( number_format_i18n( $gear_engine_spec['found'] ) ); ?></td>
									<td><?php echo esc_html( number_format_i18n( $gear_engine_spec['guessed'] ) ); ?></td>
									<td><?php echo esc_html( number_format_i18n( $gear_engine_spec['missing'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</details>
				<?php endif; ?>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>

	<p class="description">
		<?php esc_html_e( 'The setup file of each picker lives in modules/gear-picker/configs/. Product lists are cached for an hour and refresh when a gear product is saved.', 'gear-engine' ); ?>
	</p>
</div>
