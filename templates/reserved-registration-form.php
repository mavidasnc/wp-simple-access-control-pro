<?php
/**
 * Template del form di registrazione all'area riservata (blocco "Registration form").
 *
 * Per personalizzarlo copia questo file in `{tuo-tema}/wp-simple-access-control/reserved-registration-form.php`.
 * Il file non deve contenere logica: riceve tutto già pronto in `$args`.
 *
 * Variabili disponibili in `$args`:
 * - uid            string Prefisso degli id HTML.
 * - user_type      string Slug della tipologia.
 * - user_type_name string Nome della tipologia.
 * - action_url     string URL di admin-post.php.
 * - action         string Nome dell'azione.
 * - nonce_action   string Azione del nonce.
 * - page_id        int    ID della pagina che contiene il form.
 * - redirect_to    string URL a cui tornare dopo l'invio.
 * - fields         array  Campi: name, id, label, type, required, options, value, error, autocomplete, help (e link per la privacy).
 * - error          string Errore generale, vuoto se assente.
 * - honeypot       string Nome del campo trappola anti-spam.
 * - token_name     string Nome del campo con il token temporale.
 * - token          string Valore del token temporale.
 * - locale         string Lingua della pagina (per le email all'utente).
 * - login_url      string Link "Hai già un account?", vuoto se nascosto.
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
<div class="wpsac-register" id="wpsac-register">
	<?php if ( '' !== $args['error'] ) : ?>
		<p class="wpsac-register__error" role="alert"><?php echo esc_html( $args['error'] ); ?></p>
	<?php endif; ?>

	<form class="wpsac-register__form" method="post" action="<?php echo esc_url( $args['action_url'] ); ?>" novalidate>
		<input type="hidden" name="action" value="<?php echo esc_attr( $args['action'] ); ?>" />
		<input type="hidden" name="user_type" value="<?php echo esc_attr( $args['user_type'] ); ?>" />
		<input type="hidden" name="page_id" value="<?php echo (int) $args['page_id']; ?>" />
		<input type="hidden" name="wpsac_locale" value="<?php echo esc_attr( $args['locale'] ); ?>" />
		<input type="hidden" name="redirect_to" value="<?php echo esc_url( $args['redirect_to'] ); ?>" />
		<input type="hidden" name="<?php echo esc_attr( $args['token_name'] ); ?>" value="<?php echo esc_attr( $args['token'] ); ?>" />
		<?php wp_nonce_field( $args['nonce_action'], 'wpsac_nonce' ); ?>

		<?php // Campo trappola: nascosto agli utenti, i bot tendono a compilarlo. ?>
		<p class="wpsac-register__trap" aria-hidden="true">
			<label for="<?php echo esc_attr( $args['uid'] ); ?>-website">Website</label>
			<input type="text" name="<?php echo esc_attr( $args['honeypot'] ); ?>" id="<?php echo esc_attr( $args['uid'] ); ?>-website" value="" tabindex="-1" autocomplete="off" />
		</p>

		<?php foreach ( $args['fields'] as $wpsac_field ) : ?>
			<?php echo \WPSimpleAccessControl\Support\Template::render( 'reserved-field', $wpsac_field ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML già escapato dal template. ?>
		<?php endforeach; ?>

		<p class="wpsac-register__submit">
			<button class="wpsac-button" type="submit"><?php esc_html_e( 'Register', 'wp-simple-access-control' ); ?></button>
		</p>
	</form>

	<?php if ( '' !== $args['login_url'] ) : ?>
		<p class="wpsac-register__links">
			<?php esc_html_e( 'Already have an account?', 'wp-simple-access-control' ); ?>
			<a class="wpsac-register__link" href="<?php echo esc_url( $args['login_url'] ); ?>"><?php esc_html_e( 'Log in', 'wp-simple-access-control' ); ?></a>
		</p>
	<?php endif; ?>
</div>
