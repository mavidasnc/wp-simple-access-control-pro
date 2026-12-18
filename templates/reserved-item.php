<?php
/**
 * Template di video e file in fondo alla pagina di un elemento riservato.
 *
 * Per personalizzarlo copia questo file in `{tuo-tema}/wp-simple-access-control/reserved-item.php`.
 *
 * Variabili disponibili in `$args`: le stesse di `reserved-card.php` (image e description sono vuote).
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
<div class="wpsac-item">
	<?php if ( null !== $args['video'] ) : ?>
		<div class="wpsac-item__video">
			<?php if ( 'file' === $args['video']['type'] ) : ?>
				<video class="wpsac-item__player" controls preload="metadata" src="<?php echo esc_url( $args['video']['src'] ); ?>"></video>
			<?php else : ?>
				<?php echo $args['video']['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML oEmbed generato da WordPress per un provider registrato. ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( array() !== $args['downloads'] ) : ?>
		<h2 class="wpsac-item__title"><?php esc_html_e( 'Downloads', 'wp-simple-access-control' ); ?></h2>
		<ul class="wpsac-item__downloads">
			<?php foreach ( $args['downloads'] as $wpsac_download ) : ?>
				<li class="wpsac-item__download">
					<a class="wpsac-item__download-link" href="<?php echo esc_url( $wpsac_download['url'] ); ?>" rel="nofollow">
						<span class="dashicons <?php echo esc_attr( $wpsac_download['icon'] ); ?> wpsac-item__download-icon" aria-hidden="true"></span>
						<span class="wpsac-item__download-name"><?php echo esc_html( $wpsac_download['name'] ); ?></span>
					</a>
					<span class="wpsac-item__download-meta"><?php echo esc_html( trim( $wpsac_download['ext'] . ' · ' . $wpsac_download['size'], ' ·' ) ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( '' !== $args['zip_url'] ) : ?>
			<p class="wpsac-item__all">
				<a class="wpsac-button" href="<?php echo esc_url( $args['zip_url'] ); ?>" rel="nofollow"><?php esc_html_e( 'Download all (ZIP)', 'wp-simple-access-control' ); ?></a>
			</p>
		<?php endif; ?>
	<?php endif; ?>
</div>
