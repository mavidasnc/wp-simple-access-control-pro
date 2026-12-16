<?php
/**
 * Template della griglia di contenuti riservati (blocco "Reserved content grid").
 *
 * Per personalizzarlo copia questo file in `{tuo-tema}/wp-simple-access-control/reserved-grid.php`.
 * Le singole card hanno un template a parte: `reserved-card.php`.
 *
 * Variabili disponibili in `$args`:
 * - content_type string            Slug del tipo di contenuto.
 * - columns      int               Numero di colonne (1-6).
 * - cards        array<int,string> HTML delle card, già escapato dal template della card.
 * - filters      array             Link di filtro delle categorie principali: label, url, current (vuoto = nessun filtro).
 * - subfilters   array             Righe di link delle sottocategorie della categoria scelta, una per livello.
 * - empty        string            Messaggio se non ci sono elementi.
 * - pagination   string            HTML della paginazione (paginate_links), vuoto se una sola pagina.
 *
 * @package WPSimpleAccessControl
 *
 * @var array<string,mixed> $args
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wpsac-grid wpsac-grid--<?php echo esc_attr( $args['content_type'] ); ?>" style="--wpsac-grid-columns: <?php echo (int) $args['columns']; ?>;">
	<?php if ( array() !== $args['filters'] ) : ?>
		<nav aria-label="<?php esc_attr_e( 'Filter by category', 'wp-simple-access-control' ); ?>">
			<?php foreach ( array_merge( array( $args['filters'] ), $args['subfilters'] ) as $wpsac_level => $wpsac_row ) : ?>
				<div class="wpsac-grid__filters<?php echo $wpsac_level > 0 ? ' wpsac-grid__filters--sub' : ''; ?>">
					<?php foreach ( $wpsac_row as $wpsac_filter ) : ?>
						<a class="wpsac-grid__filter<?php echo $wpsac_filter['current'] ? ' wpsac-grid__filter--current' : ''; ?>" href="<?php echo esc_url( $wpsac_filter['url'] ); ?>"<?php echo $wpsac_filter['current'] ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $wpsac_filter['label'] ); ?></a>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>

	<?php if ( array() === $args['cards'] ) : ?>
		<p class="wpsac-grid__empty"><?php echo esc_html( $args['empty'] ); ?></p>
	<?php else : ?>
		<div class="wpsac-grid__items">
			<?php
			foreach ( $args['cards'] as $wpsac_card ) {
				echo $wpsac_card; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML già escapato dal template della card.
			}
			?>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $args['pagination'] ) : ?>
		<nav class="wpsac-grid__pagination" aria-label="<?php esc_attr_e( 'Pages', 'wp-simple-access-control' ); ?>">
			<?php echo wp_kses_post( $args['pagination'] ); ?>
		</nav>
	<?php endif; ?>
</div>
