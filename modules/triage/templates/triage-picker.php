<?php
/**
 * Triage region picker template.
 *
 * Expects $cards (array of region, label, summary, chips, badge, url) from Gear_Engine_Triage::render_picker().
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
?>
<div class="gear-engine-triage-picker" role="group" aria-label="<?php esc_attr_e( 'Velg område for symptomsjekk', 'gear-engine' ); ?>">
	<div class="gear-engine-triage-picker__header">
		<div class="overline"><?php esc_html_e( 'Digital triage · ca. 2 minutter', 'gear-engine' ); ?></div>
		<h2 class="headline-l gear-engine-triage-picker__title"><?php esc_html_e( 'Hvor har du vondt?', 'gear-engine' ); ?></h2>
		<p class="body-m muted gear-engine-triage-picker__intro"><?php esc_html_e( 'Velg området som plager deg mest for å starte en målrettet vurdering.', 'gear-engine' ); ?></p>
	</div>

	<div class="region-grid">
		<?php foreach ( $cards as $card ) : ?>
			<?php
			$subtitle = ! empty( $card['subtitle'] ) ? (string) $card['subtitle'] : (string) ( $card['summary'] ?? '' );
			?>
			<a class="region-tile region-card <?php echo ! empty( $card['image_url'] ) ? 'has-image' : 'is-text-only'; ?>" href="<?php echo esc_url( $card['url'] ); ?>">
				<?php if ( ! empty( $card['image_url'] ) ) : ?>
					<div class="tile-img-box" aria-hidden="true">
						<?php
						$img_pos    = ! empty( $card['image_position'] ) ? $card['image_position'] : 'center center';
						$media_html = '<img src="' . esc_url( $card['image_url'] ) . '" alt="" class="tile-image" width="256" height="253" style="object-position:' . esc_attr( $img_pos ) . ';" loading="lazy">';
						/**
						 * Filters the media HTML rendered inside a region tile.
						 *
						 * @param string $media_html Media markup.
						 * @param array  $card       Card metadata.
						 */
						echo apply_filters( 'gear_engine_triage_region_card_media', $media_html, $card ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					</div>
				<?php else : ?>
					<div class="tile-img-box tile-img-box--icon" aria-hidden="true">
						<?php echo Gear_Engine_Triage::get_icon_svg( (string) ( $card['icon'] ?? 'activity' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				<?php endif; ?>
				<div class="region-tile__body">
					<span class="region-tile__label"><?php echo esc_html( $card['label'] ); ?></span>
					<?php if ( '' !== $subtitle ) : ?>
						<span class="region-tile__sub"><?php echo esc_html( $subtitle ); ?></span>
					<?php endif; ?>
				</div>
				<div class="region-tile__right">
					<?php if ( ! empty( $card['badge'] ) ) : ?>
						<span class="region-tile__pill"><?php echo esc_html( $card['badge'] ); ?></span>
					<?php endif; ?>
					<span class="rc-action" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6"/></svg>
					</span>
				</div>
			</a>
		<?php endforeach; ?>
	</div>
</div>
