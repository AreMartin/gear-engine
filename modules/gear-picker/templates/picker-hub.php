<?php
/**
 * Gear picker hub template.
 *
 * Expects $categories (array), $items (array) and $initial_category (string) from Gear_Engine_Gear_Picker::render_hub().
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! function_exists( 'gear_engine_hub_icon' ) ) {
	/**
	 * Return an inline SVG icon for a hub card.
	 *
	 * @param string $icon Icon key.
	 * @return string SVG markup.
	 */
	function gear_engine_hub_icon( string $icon ): string {
		return Gear_Engine_Gear_Picker::get_hub_icon( $icon );
	}
}
?>
<div class="gear-engine-hub" data-initial-category="<?php echo esc_attr( $initial_category ); ?>">
	<header class="gear-engine-hub__header">
		<div class="gear-engine-hub__badge">
			<span class="gear-engine-hub__badge-dot"></span>
			<?php esc_html_e( 'Smarte utstyrsvelgere · 1 minutt', 'gear-engine' ); ?>
		</div>
		<h1 class="gear-engine-hub__title"><?php esc_html_e( 'Finn riktig treningsutstyr for kroppen din', 'gear-engine' ); ?></h1>
		<p class="gear-engine-hub__ingress">
			<?php esc_html_e( 'Velg kategori eller ta en 1-minutters test for å finne optimal modell, riktig demping og beste dagspris.', 'gear-engine' ); ?>
		</p>

		<!-- Category Filter Chips -->
		<?php
		$counts = array( 'all' => count( $items ) );
		foreach ( $items as $it ) {
			$c = $it['category'] ?? '';
			if ( $c ) {
				$counts[ $c ] = ( $counts[ $c ] ?? 0 ) + 1;
			}
		}
		?>
		<?php if ( count( $categories ) > 1 ) : ?>
			<div class="gear-engine-hub__chips" role="tablist" aria-label="<?php esc_attr_e( 'Filtrer etter treningskategori', 'gear-engine' ); ?>">
				<?php foreach ( $categories as $cat_id => $cat ) : ?>
					<?php
					$is_active = ( $cat_id === $initial_category || ( '' === $initial_category && 'all' === $cat_id ) );
					$count     = $counts[ $cat_id ] ?? 0;
					?>
					<button type="button"
						class="gear-engine-hub__chip fp-chip<?php echo $is_active ? ' gear-engine-hub__chip--active' : ''; ?>"
						data-category="<?php echo esc_attr( $cat_id ); ?>"
						role="tab"
						aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>">
						<span class="gear-engine-hub__chip-check chip-check material-symbols-outlined" aria-hidden="true">check</span>
						<span class="gear-engine-hub__chip-label"><?php echo esc_html( $cat['label'] ); ?></span>
						<span class="gear-engine-hub__chip-count chip-count"><?php echo esc_html( (string) $count ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</header>

	<?php if ( empty( $items ) ) : ?>
		<p class="gear-engine-hub__empty"><?php esc_html_e( 'Ingen utstyrsvelgere er tilgjengelige akkurat nå.', 'gear-engine' ); ?></p>
	<?php else : ?>
		<!-- Cards Grid -->
		<div class="gear-engine-hub__grid">
			<?php foreach ( $items as $item ) : ?>
				<?php
				$is_available = ! empty( $item['available'] );
				$card_href    = $is_available
					? esc_url( add_query_arg( 'type', $item['slug'] ) )
					: '#';
				?>
				<?php if ( $is_available ) : ?>
					<a class="gear-engine-hub__card fp-tile"
						href="<?php echo esc_url( $card_href ); ?>"
						data-category="<?php echo esc_attr( $item['category'] ); ?>"
						aria-label="<?php echo esc_attr( $item['title'] ); ?>">
						<div class="gear-engine-hub__card-media tile-media">
							<?php if ( ! empty( $item['image'] ) ) : ?>
								<img src="<?php echo esc_url( $item['image'] ); ?>" alt="<?php echo esc_attr( $item['title'] ); ?>" class="gear-engine-hub__card-img tile-image" loading="lazy" />
							<?php else : ?>
								<div class="gear-engine-hub__card-icon-box">
									<?php echo Gear_Engine_Gear_Picker::get_hub_icon( (string) ( $item['icon'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</div>
							<?php endif; ?>
						</div>
						<div class="gear-engine-hub__card-title tile-label"><?php echo esc_html( $item['title'] ); ?></div>
					</a>
				<?php else : ?>
					<div class="gear-engine-hub__card gear-engine-hub__card--upcoming fp-tile upcoming"
						data-category="<?php echo esc_attr( $item['category'] ); ?>"
						tabindex="0"
						role="button"
						aria-disabled="true"
						aria-label="<?php echo esc_attr( $item['title'] . ' (' . __( 'Kommer snart', 'gear-engine' ) . ')' ); ?>">
						<div class="gear-engine-hub__card-media tile-media">
							<?php if ( ! empty( $item['image'] ) ) : ?>
								<img src="<?php echo esc_url( $item['image'] ); ?>" alt="<?php echo esc_attr( $item['title'] ); ?>" class="gear-engine-hub__card-img tile-image" loading="lazy" />
							<?php else : ?>
								<div class="gear-engine-hub__card-icon-box">
									<?php echo Gear_Engine_Gear_Picker::get_hub_icon( (string) ( $item['icon'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</div>
							<?php endif; ?>
						</div>
						<div class="gear-engine-hub__card-title tile-label"><?php echo esc_html( $item['title'] ); ?></div>
						<div class="gear-engine-hub__card-sub tile-sub"><?php esc_html_e( 'Kommer snart', 'gear-engine' ); ?></div>
					</div>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>

