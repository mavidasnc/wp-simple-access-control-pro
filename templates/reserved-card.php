<?php
/**
 * Template di una card della griglia di contenuti riservati.
 *
 * Per personalizzarlo copia questo file in `{tuo-tema}/wp-simple-access-control/reserved-card.php`.
 *
 * Variabili disponibili in `$args`:
 * - id          int         ID dell'elemento.
 * - title       string      Titolo.
 * - url         string      Pagina dell'elemento.
 * - image       string      HTML dell'immagine in evidenza (generato da WordPress), vuoto se assente.
 * - description string      Descrizione breve (testo semplice), vuota se nascosta.
 * - downloads   array       File: url, name, file, size, ext (vuoto se nascosti).
 * - zip_url     string      Link "Scarica tutto", vuoto se non disponibile.
 * - video       array|null  Video: type (embed|file), html (embed), src, mime.
 * - terms       array       Nomi delle categorie.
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
<article class="wpsac-card">
	<?php if ( null !== $args['video'] ) : ?>
		<div class="wpsac-card__media wpsac-card__media--video">
			<?php if ( 'file' === $args['video']['type'] ) : ?>
				<video class="wpsac-card__video" controls preload="metadata" src="<?php echo esc_url( $args['video']['src'] ); ?>"></video>
			<?php else : ?>
				<?php echo $args['video']['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML oEmbed generato da WordPress per un provider registrato. ?>
			<?php endif; ?>
		</div>
	<?php elseif ( '' !== $args['image'] ) : ?>
		<a class="wpsac-card__media" href="<?php echo esc_url( $args['url'] ); ?>" tabindex="-1" aria-hidden="true">
			<?php echo wp_kses_post( $args['image'] ); ?>
		</a>
	<?php endif; ?>

	<div class="wpsac-card__body">
		<h3 class="wpsac-card__title"><a class="wpsac-card__title-link" href="<?php echo esc_url( $args['url'] ); ?>"><?php echo esc_html( $args['title'] ); ?></a></h3>

		<?php if ( array() !== $args['terms'] ) : ?>
			<p class="wpsac-card__terms"><?php echo esc_html( implode( ', ', $args['terms'] ) ); ?></p>
		<?php endif; ?>

		<?php if ( '' !== $args['description'] ) : ?>
			<p class="wpsac-card__description"><?php echo esc_html( $args['description'] ); ?></p>
		<?php endif; ?>
	</div>

	<?php if ( array() !== $args['downloads'] || '' !== $args['zip_url'] ) : ?>
		<ul class="wpsac-card__downloads">
			<?php foreach ( $args['downloads'] as $wpsac_download ) : ?>
				<li class="wpsac-card__download">
					<a class="wpsac-card__download-link" href="<?php echo esc_url( $wpsac_download['url'] ); ?>" rel="nofollow">
						<span class="wpsac-card__download-icon" aria-hidden="true">&#8681;</span>
						<?php echo esc_html( $wpsac_download['name'] ); ?>
						<span class="wpsac-card__download-meta"><?php echo esc_html( trim( $wpsac_download['ext'] . ' · ' . $wpsac_download['size'], ' ·' ) ); ?></span>
					</a>
				</li>
			<?php endforeach; ?>
			<?php if ( '' !== $args['zip_url'] ) : ?>
				<li class="wpsac-card__download">
					<a class="wpsac-button wpsac-button--secondary wpsac-button--small" href="<?php echo esc_url( $args['zip_url'] ); ?>" rel="nofollow"><?php esc_html_e( 'Download all (ZIP)', 'wp-simple-access-control' ); ?></a>
				</li>
			<?php endif; ?>
		</ul>
	<?php endif; ?>
</article>
