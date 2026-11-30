<?php
/**
 * Template della pagina "Il mio account" (blocco "My account").
 *
 * Per personalizzarlo copia questo file in `{tuo-tema}/wp-simple-access-control/reserved-account.php`.
 *
 * Variabili disponibili in `$args`:
 * - action_url    string URL di admin-post.php.
 * - redirect_to   string Pagina a cui tornare dopo l'invio.
 * - message       string Esito dell'ultimo invio, vuoto se assente.
 * - message_kind  string success oppure error.
 * - user_type     string Nome della tipologia dell'utente.
 * - profile_fields, password_fields, delete_fields array Campi delle tre sezioni (forma di reserved-field.php).
 * - show_profile, show_password, show_delete bool Sezioni da mostrare.
 * - logout_url    string URL di logout.
 *
 * @package WPSimpleAccessControl
 *
 * @var array<string,mixed> $args
 */

declare(strict_types=1);

use WPSimpleAccessControl\Support\Template;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="wpsac-account" id="wpsac-account">
	<?php if ( '' !== $args['message'] ) : ?>
		<p class="wpsac-account__message wpsac-account__message--<?php echo esc_attr( $args['message_kind'] ); ?>" role="<?php echo 'error' === $args['message_kind'] ? 'alert' : 'status'; ?>"><?php echo esc_html( $args['message'] ); ?></p>
	<?php endif; ?>

	<?php if ( '' !== $args['user_type'] ) : ?>
		<p class="wpsac-account__type">
			<?php
			/* translators: %s: user type name. */
			echo esc_html( sprintf( __( 'Account type: %s', 'wp-simple-access-control' ), $args['user_type'] ) );
			?>
		</p>
	<?php endif; ?>

	<?php if ( $args['show_profile'] ) : ?>
		<section class="wpsac-account__section">
			<h2 class="wpsac-account__title"><?php esc_html_e( 'Profile', 'wp-simple-access-control' ); ?></h2>
			<form class="wpsac-account__form" method="post" action="<?php echo esc_url( $args['action_url'] ); ?>">
				<input type="hidden" name="action" value="wpsac_account_profile" />
				<input type="hidden" name="redirect_to" value="<?php echo esc_url( $args['redirect_to'] ); ?>" />
				<?php wp_nonce_field( 'wpsac_account_profile', 'wpsac_nonce' ); ?>
				<?php
				foreach ( $args['profile_fields'] as $wpsac_field ) {
					echo Template::render( 'reserved-field', $wpsac_field ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML già escapato dal template del campo.
				}
				?>
				<p class="wpsac-account__actions">
					<button class="wpsac-button" type="submit"><?php esc_html_e( 'Save profile', 'wp-simple-access-control' ); ?></button>
				</p>
			</form>
		</section>
	<?php endif; ?>

	<?php if ( $args['show_password'] ) : ?>
		<section class="wpsac-account__section">
			<h2 class="wpsac-account__title"><?php esc_html_e( 'Password', 'wp-simple-access-control' ); ?></h2>
			<form class="wpsac-account__form" method="post" action="<?php echo esc_url( $args['action_url'] ); ?>">
				<input type="hidden" name="action" value="wpsac_account_password" />
				<input type="hidden" name="redirect_to" value="<?php echo esc_url( $args['redirect_to'] ); ?>" />
				<?php wp_nonce_field( 'wpsac_account_password', 'wpsac_nonce' ); ?>
				<?php
				foreach ( $args['password_fields'] as $wpsac_field ) {
					echo Template::render( 'reserved-field', $wpsac_field ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML già escapato dal template del campo.
				}
				?>
				<p class="wpsac-account__actions">
					<button class="wpsac-button" type="submit"><?php esc_html_e( 'Change password', 'wp-simple-access-control' ); ?></button>
				</p>
			</form>
		</section>
	<?php endif; ?>

	<?php if ( $args['show_delete'] ) : ?>
		<section class="wpsac-account__section wpsac-account__section--danger">
			<h2 class="wpsac-account__title"><?php esc_html_e( 'Delete account', 'wp-simple-access-control' ); ?></h2>
			<p class="wpsac-account__text"><?php esc_html_e( 'Your account and your personal data will be deleted. This cannot be undone.', 'wp-simple-access-control' ); ?></p>
			<form class="wpsac-account__form" method="post" action="<?php echo esc_url( $args['action_url'] ); ?>">
				<input type="hidden" name="action" value="wpsac_account_delete" />
				<input type="hidden" name="redirect_to" value="<?php echo esc_url( $args['redirect_to'] ); ?>" />
				<?php wp_nonce_field( 'wpsac_account_delete', 'wpsac_nonce' ); ?>
				<?php
				foreach ( $args['delete_fields'] as $wpsac_field ) {
					echo Template::render( 'reserved-field', $wpsac_field ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML già escapato dal template del campo.
				}
				?>
				<p class="wpsac-account__actions">
					<button class="wpsac-button wpsac-button--danger" type="submit"><?php esc_html_e( 'Delete my account', 'wp-simple-access-control' ); ?></button>
				</p>
			</form>
		</section>
	<?php endif; ?>

	<p class="wpsac-account__logout"><a href="<?php echo esc_url( $args['logout_url'] ); ?>"><?php esc_html_e( 'Log out', 'wp-simple-access-control' ); ?></a></p>
</div>
