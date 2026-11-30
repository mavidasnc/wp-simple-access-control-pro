<?php
/**
 * Template della dashboard dell'area riservata (blocco "Reserved area dashboard").
 *
 * Per personalizzarlo copia questo file in `{tuo-tema}/wp-simple-access-control/reserved-dashboard.php`.
 *
 * Variabili disponibili in `$args`:
 * - greeting   string Saluto con il nome dell'utente.
 * - user_type  string Nome della tipologia dell'utente, vuoto se nessuna.
 * - sections   array  Sezioni accessibili: label, url (vuoto = senza link), count (null = nascosto), icon (dashicon).
 * - layout     string cards oppure list.
 * - empty      string Messaggio se non ci sono sezioni.
 * - logout_url string URL di logout.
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
<div class="wpsac-dashboard wpsac-dashboard--<?php echo esc_attr( $args['layout'] ); ?>">
	<header class="wpsac-dashboard__header">
		<p class="wpsac-dashboard__greeting">
			<?php echo esc_html( $args['greeting'] ); ?>
			<?php if ( '' !== $args['user_type'] ) : ?>
				<span class="wpsac-dashboard__type"><?php echo esc_html( $args['user_type'] ); ?></span>
			<?php endif; ?>
		</p>
		<a class="wpsac-dashboard__logout" href="<?php echo esc_url( $args['logout_url'] ); ?>"><?php esc_html_e( 'Log out', 'wp-simple-access-control' ); ?></a>
	</header>

	<?php if ( array() === $args['sections'] ) : ?>
		<p class="wpsac-dashboard__empty"><?php echo esc_html( $args['empty'] ); ?></p>
	<?php else : ?>
		<ul class="wpsac-dashboard__sections">
			<?php foreach ( $args['sections'] as $wpsac_section ) : ?>
				<li class="wpsac-dashboard__section">
					<?php if ( '' !== $wpsac_section['url'] ) : ?>
						<a class="wpsac-dashboard__link" href="<?php echo esc_url( $wpsac_section['url'] ); ?>">
					<?php else : ?>
						<span class="wpsac-dashboard__link">
					<?php endif; ?>
						<span class="dashicons <?php echo esc_attr( $wpsac_section['icon'] ); ?> wpsac-dashboard__icon" aria-hidden="true"></span>
						<span class="wpsac-dashboard__label"><?php echo esc_html( $wpsac_section['label'] ); ?></span>
						<?php if ( null !== $wpsac_section['count'] ) : ?>
							<span class="wpsac-dashboard__count"><?php echo esc_html( number_format_i18n( (int) $wpsac_section['count'] ) ); ?></span>
						<?php endif; ?>
					<?php echo '' !== $wpsac_section['url'] ? '</a>' : '</span>'; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
