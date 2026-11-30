<?php
/**
 * Template di un avviso dell'area riservata (esito della registrazione, utente già loggato, ...).
 *
 * Per personalizzarlo copia questo file in `{tuo-tema}/wp-simple-access-control/reserved-notice.php`.
 *
 * Variabili disponibili in `$args`:
 * - message    string Testo dell'avviso.
 * - kind       string info, success o error.
 * - link_url   string Link facoltativo, vuoto se assente.
 * - link_label string Testo del link.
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
<div class="wpsac-notice wpsac-notice--<?php echo esc_attr( $args['kind'] ); ?>" role="<?php echo 'error' === $args['kind'] ? 'alert' : 'status'; ?>">
	<p class="wpsac-notice__message">
		<?php echo esc_html( $args['message'] ); ?>
		<?php if ( '' !== $args['link_url'] ) : ?>
			<a class="wpsac-notice__link" href="<?php echo esc_url( $args['link_url'] ); ?>"><?php echo esc_html( $args['link_label'] ); ?></a>
		<?php endif; ?>
	</p>
</div>
