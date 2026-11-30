<?php
/**
 * Template di un campo dei form dell'area riservata (registrazione, il mio account).
 *
 * Per personalizzarlo copia questo file in `{tuo-tema}/wp-simple-access-control/reserved-field.php`.
 *
 * Variabili disponibili in `$args`:
 * - name         string            Nome del campo nel POST.
 * - id           string            Id HTML.
 * - label        string            Etichetta.
 * - type         string            text, textarea, email, tel, url, number, password, select, radio, checkbox, privacy.
 * - required     bool              Campo obbligatorio.
 * - options      array<int,string> Opzioni (select e radio).
 * - value        string            Valore corrente.
 * - error        string            Errore del campo, vuoto se assente.
 * - autocomplete string            Valore dell'attributo autocomplete.
 * - help         string            Testo di aiuto, vuoto se assente.
 * - link         string            (solo privacy) URL dell'informativa.
 *
 * @package WPSimpleAccessControl
 *
 * @var array<string,mixed> $args
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Attributi ARIA e "required" del controllo.
$wpsac_error_id = $args['id'] . '-error';
$wpsac_invalid  = '' !== $args['error'] ? ' aria-invalid="true" aria-describedby="' . esc_attr( $wpsac_error_id ) . '"' : '';
$wpsac_required = $args['required'] ? ' required' : '';
?>
<div class="wpsac-field wpsac-field--<?php echo esc_attr( $args['type'] ); ?>">
	<?php if ( 'privacy' === $args['type'] || 'checkbox' === $args['type'] ) : ?>
		<label class="wpsac-field__label wpsac-field__label--inline">
			<input type="checkbox" name="<?php echo esc_attr( $args['name'] ); ?>" id="<?php echo esc_attr( $args['id'] ); ?>" value="1"<?php checked( '1', $args['value'] ); ?><?php echo $wpsac_required . $wpsac_invalid; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributi costruiti sopra con esc_attr(). ?> />
			<span class="wpsac-field__choice">
				<?php echo esc_html( $args['label'] ); ?>
				<?php if ( ! empty( $args['link'] ) ) : ?>
					<a class="wpsac-field__link" href="<?php echo esc_url( $args['link'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Read the privacy policy', 'wp-simple-access-control' ); ?></a>
				<?php endif; ?>
			</span>
		</label>
	<?php elseif ( 'radio' === $args['type'] ) : ?>
		<fieldset class="wpsac-field__group"<?php echo $wpsac_invalid; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- costruito sopra con esc_attr(). ?>>
			<legend class="wpsac-field__label"><?php echo esc_html( $args['label'] ); ?><?php echo $args['required'] ? ' <span class="wpsac-field__required" aria-hidden="true">*</span>' : ''; ?></legend>
			<?php foreach ( $args['options'] as $wpsac_index => $wpsac_option ) : ?>
				<label class="wpsac-field__label wpsac-field__label--inline">
					<input type="radio" name="<?php echo esc_attr( $args['name'] ); ?>" value="<?php echo esc_attr( $wpsac_option ); ?>"<?php checked( $wpsac_option, $args['value'] ); ?><?php echo $wpsac_required; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- valore fisso. ?> />
					<span class="wpsac-field__choice"><?php echo esc_html( $wpsac_option ); ?></span>
				</label>
			<?php endforeach; ?>
		</fieldset>
	<?php else : ?>
		<label class="wpsac-field__label" for="<?php echo esc_attr( $args['id'] ); ?>">
			<?php echo esc_html( $args['label'] ); ?><?php echo $args['required'] ? ' <span class="wpsac-field__required" aria-hidden="true">*</span>' : ''; ?>
		</label>
		<?php if ( 'textarea' === $args['type'] ) : ?>
			<textarea class="wpsac-field__input" name="<?php echo esc_attr( $args['name'] ); ?>" id="<?php echo esc_attr( $args['id'] ); ?>" rows="4"<?php echo $wpsac_required . $wpsac_invalid; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributi costruiti sopra con esc_attr(). ?>><?php echo esc_textarea( $args['value'] ); ?></textarea>
		<?php elseif ( 'select' === $args['type'] ) : ?>
			<select class="wpsac-field__input" name="<?php echo esc_attr( $args['name'] ); ?>" id="<?php echo esc_attr( $args['id'] ); ?>"<?php echo $wpsac_required . $wpsac_invalid; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributi costruiti sopra con esc_attr(). ?>>
				<option value=""><?php esc_html_e( '— Choose —', 'wp-simple-access-control' ); ?></option>
				<?php foreach ( $args['options'] as $wpsac_option ) : ?>
					<option value="<?php echo esc_attr( $wpsac_option ); ?>"<?php selected( $wpsac_option, $args['value'] ); ?>><?php echo esc_html( $wpsac_option ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php else : ?>
			<input class="wpsac-field__input" type="<?php echo esc_attr( $args['type'] ); ?>" name="<?php echo esc_attr( $args['name'] ); ?>" id="<?php echo esc_attr( $args['id'] ); ?>" value="<?php echo esc_attr( $args['value'] ); ?>" autocomplete="<?php echo esc_attr( $args['autocomplete'] ); ?>"<?php echo $wpsac_required . $wpsac_invalid; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributi costruiti sopra con esc_attr(). ?> />
		<?php endif; ?>
	<?php endif; ?>

	<?php if ( '' !== $args['help'] ) : ?>
		<p class="wpsac-field__help"><?php echo esc_html( $args['help'] ); ?></p>
	<?php endif; ?>

	<?php if ( '' !== $args['error'] ) : ?>
		<p class="wpsac-field__error" id="<?php echo esc_attr( $wpsac_error_id ); ?>"><?php echo esc_html( $args['error'] ); ?></p>
	<?php endif; ?>
</div>
