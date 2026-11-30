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
		<input type="hidden" name="redirect_to" value="<?php echo esc_url( $args['redirect_to'] ); ?>" />
		<input type="hidden" name="<?php echo esc_attr( $args['token_name'] ); ?>" value="<?php echo esc_attr( $args['token'] ); ?>" />
		<?php wp_nonce_field( $args['nonce_action'], 'wpsac_nonce' ); ?>

		<?php // Campo trappola: nascosto agli utenti, i bot tendono a compilarlo. ?>
		<p class="wpsac-register__trap" aria-hidden="true">
			<label for="<?php echo esc_attr( $args['uid'] ); ?>-website">Website</label>
			<input type="text" name="<?php echo esc_attr( $args['honeypot'] ); ?>" id="<?php echo esc_attr( $args['uid'] ); ?>-website" value="" tabindex="-1" autocomplete="off" />
		</p>

		<?php foreach ( $args['fields'] as $wpsac_field ) : ?>
			<?php
			$wpsac_error_id = $wpsac_field['id'] . '-error';
			$wpsac_invalid  = '' !== $wpsac_field['error'] ? ' aria-invalid="true" aria-describedby="' . esc_attr( $wpsac_error_id ) . '"' : '';
			$wpsac_required = $wpsac_field['required'] ? ' required' : '';
			?>
			<div class="wpsac-register__field wpsac-register__field--<?php echo esc_attr( $wpsac_field['type'] ); ?>">
				<?php if ( 'privacy' === $wpsac_field['type'] || 'checkbox' === $wpsac_field['type'] ) : ?>
					<label class="wpsac-register__label wpsac-register__label--inline">
						<input type="checkbox" name="<?php echo esc_attr( $wpsac_field['name'] ); ?>" id="<?php echo esc_attr( $wpsac_field['id'] ); ?>" value="1"<?php checked( '1', $wpsac_field['value'] ); ?><?php echo $wpsac_required . $wpsac_invalid; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributi costruiti sopra con esc_attr(). ?> />
						<span class="wpsac-register__choice">
							<?php echo esc_html( $wpsac_field['label'] ); ?>
							<?php if ( ! empty( $wpsac_field['link'] ) ) : ?>
								<a class="wpsac-register__link" href="<?php echo esc_url( $wpsac_field['link'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Read the privacy policy', 'wp-simple-access-control' ); ?></a>
							<?php endif; ?>
						</span>
					</label>
				<?php elseif ( 'radio' === $wpsac_field['type'] ) : ?>
					<fieldset class="wpsac-register__group"<?php echo $wpsac_invalid; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- costruito sopra con esc_attr(). ?>>
						<legend class="wpsac-register__label"><?php echo esc_html( $wpsac_field['label'] ); ?><?php echo $wpsac_field['required'] ? ' <span class="wpsac-register__required" aria-hidden="true">*</span>' : ''; ?></legend>
						<?php foreach ( $wpsac_field['options'] as $wpsac_index => $wpsac_option ) : ?>
							<label class="wpsac-register__label wpsac-register__label--inline">
								<input type="radio" name="<?php echo esc_attr( $wpsac_field['name'] ); ?>" value="<?php echo esc_attr( $wpsac_option ); ?>"<?php checked( $wpsac_option, $wpsac_field['value'] ); ?><?php echo $wpsac_required; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- valore fisso. ?> />
								<span class="wpsac-register__choice"><?php echo esc_html( $wpsac_option ); ?></span>
							</label>
						<?php endforeach; ?>
					</fieldset>
				<?php else : ?>
					<label class="wpsac-register__label" for="<?php echo esc_attr( $wpsac_field['id'] ); ?>">
						<?php echo esc_html( $wpsac_field['label'] ); ?><?php echo $wpsac_field['required'] ? ' <span class="wpsac-register__required" aria-hidden="true">*</span>' : ''; ?>
					</label>
					<?php if ( 'textarea' === $wpsac_field['type'] ) : ?>
						<textarea class="wpsac-register__input" name="<?php echo esc_attr( $wpsac_field['name'] ); ?>" id="<?php echo esc_attr( $wpsac_field['id'] ); ?>" rows="4"<?php echo $wpsac_required . $wpsac_invalid; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributi costruiti sopra con esc_attr(). ?>><?php echo esc_textarea( $wpsac_field['value'] ); ?></textarea>
					<?php elseif ( 'select' === $wpsac_field['type'] ) : ?>
						<select class="wpsac-register__input" name="<?php echo esc_attr( $wpsac_field['name'] ); ?>" id="<?php echo esc_attr( $wpsac_field['id'] ); ?>"<?php echo $wpsac_required . $wpsac_invalid; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributi costruiti sopra con esc_attr(). ?>>
							<option value=""><?php esc_html_e( '— Choose —', 'wp-simple-access-control' ); ?></option>
							<?php foreach ( $wpsac_field['options'] as $wpsac_option ) : ?>
								<option value="<?php echo esc_attr( $wpsac_option ); ?>"<?php selected( $wpsac_option, $wpsac_field['value'] ); ?>><?php echo esc_html( $wpsac_option ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php else : ?>
						<input class="wpsac-register__input" type="<?php echo esc_attr( $wpsac_field['type'] ); ?>" name="<?php echo esc_attr( $wpsac_field['name'] ); ?>" id="<?php echo esc_attr( $wpsac_field['id'] ); ?>" value="<?php echo esc_attr( $wpsac_field['value'] ); ?>" autocomplete="<?php echo esc_attr( $wpsac_field['autocomplete'] ); ?>"<?php echo $wpsac_required . $wpsac_invalid; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributi costruiti sopra con esc_attr(). ?> />
					<?php endif; ?>
				<?php endif; ?>

				<?php if ( '' !== $wpsac_field['help'] ) : ?>
					<p class="wpsac-register__help"><?php echo esc_html( $wpsac_field['help'] ); ?></p>
				<?php endif; ?>

				<?php if ( '' !== $wpsac_field['error'] ) : ?>
					<p class="wpsac-register__field-error" id="<?php echo esc_attr( $wpsac_error_id ); ?>"><?php echo esc_html( $wpsac_field['error'] ); ?></p>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>

		<p class="wpsac-register__submit">
			<button class="wpsac-register__button" type="submit"><?php esc_html_e( 'Register', 'wp-simple-access-control' ); ?></button>
		</p>
	</form>

	<?php if ( '' !== $args['login_url'] ) : ?>
		<p class="wpsac-register__links">
			<?php esc_html_e( 'Already have an account?', 'wp-simple-access-control' ); ?>
			<a class="wpsac-register__link" href="<?php echo esc_url( $args['login_url'] ); ?>"><?php esc_html_e( 'Log in', 'wp-simple-access-control' ); ?></a>
		</p>
	<?php endif; ?>
</div>
