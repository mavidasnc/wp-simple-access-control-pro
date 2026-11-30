<?php
/**
 * Campo extra del form di registrazione di una tipologia utente.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Config;

/**
 * Definizione di un campo aggiuntivo (es. azienda, P.IVA): valore immutabile.
 *
 * Il valore inserito dall'utente viene salvato nello user meta `wpsac_field_{key}`.
 */
final class ExtraField {

	/**
	 * Tipi di campo ammessi.
	 */
	public const TYPES = array( 'text', 'textarea', 'email', 'tel', 'url', 'number', 'select', 'radio', 'checkbox' );

	/**
	 * Tipi che richiedono un elenco di opzioni.
	 */
	public const TYPES_WITH_OPTIONS = array( 'select', 'radio' );

	/**
	 * Prefisso dello user meta in cui viene salvato il valore.
	 */
	public const META_PREFIX = 'wpsac_field_';

	/**
	 * Costruttore.
	 *
	 * @param string            $key          Chiave del campo (sanitize_key).
	 * @param string            $label        Etichetta mostrata nel form.
	 * @param string            $type         Tipo del campo (vedi TYPES).
	 * @param array<int,string> $options      Opzioni per select e radio.
	 * @param bool              $required     True se obbligatorio.
	 * @param bool              $show_in_list True se compare come colonna nell'elenco utenti.
	 */
	public function __construct(
		public readonly string $key,
		public readonly string $label,
		public readonly string $type = 'text',
		public readonly array $options = array(),
		public readonly bool $required = false,
		public readonly bool $show_in_list = false
	) {}

	/**
	 * Nome dello user meta in cui si salva il valore.
	 *
	 * @return string
	 */
	public function meta_key(): string {
		return self::META_PREFIX . $this->key;
	}

	/**
	 * Sanitizza il valore inviato per questo campo.
	 *
	 * @param mixed $raw Valore ricevuto (già senza slash).
	 * @return string Valore pulito; stringa vuota se assente o non valido.
	 */
	public function sanitize_value( mixed $raw ): string {
		if ( 'checkbox' === $this->type ) {
			return empty( $raw ) ? '' : '1';
		}

		if ( ! is_scalar( $raw ) ) {
			return '';
		}

		$raw = (string) $raw;

		return match ( $this->type ) {
			'textarea' => sanitize_textarea_field( $raw ),
			'email'    => (string) sanitize_email( $raw ),
			'url'      => esc_url_raw( $raw, array( 'http', 'https' ) ),
			'number'   => is_numeric( $raw ) ? (string) ( 0 + $raw ) : '',
			'tel'      => (string) preg_replace( '/[^0-9+()\s.\-]/', '', $raw ),
			'select', 'radio' => in_array( $raw, $this->options, true ) ? $raw : '',
			default    => sanitize_text_field( $raw ),
		};
	}

	/**
	 * Errore di validazione del valore (già sanitizzato), null se è valido.
	 *
	 * @param string $value Valore sanitizzato.
	 * @param mixed  $raw   Valore ricevuto, per distinguere "vuoto" da "non valido".
	 * @return string|null Messaggio d'errore.
	 */
	public function validation_error( string $value, mixed $raw ): ?string {
		$sent = is_scalar( $raw ) && '' !== trim( (string) $raw );

		if ( '' === $value && $this->required ) {
			/* translators: %s: field label. */
			return sprintf( __( '"%s" is required.', 'wp-simple-access-control' ), $this->label );
		}

		if ( '' === $value && $sent && 'checkbox' !== $this->type ) {
			/* translators: %s: field label. */
			return sprintf( __( '"%s" is not valid.', 'wp-simple-access-control' ), $this->label );
		}

		return null;
	}

	/**
	 * Crea il campo da un array già sanitizzato (vedi ConfigSanitizer).
	 *
	 * @param array<string,mixed> $data Dati del campo.
	 * @return self
	 */
	public static function from_array( array $data ): self {
		return new self(
			(string) ( $data['key'] ?? '' ),
			(string) ( $data['label'] ?? '' ),
			in_array( $data['type'] ?? '', self::TYPES, true ) ? (string) $data['type'] : 'text',
			array_values( array_map( 'strval', is_array( $data['options'] ?? null ) ? $data['options'] : array() ) ),
			! empty( $data['required'] ),
			! empty( $data['show_in_list'] )
		);
	}

	/**
	 * Rappresentazione come array (formato di salvataggio ed export).
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'key'          => $this->key,
			'label'        => $this->label,
			'type'         => $this->type,
			'options'      => $this->options,
			'required'     => $this->required,
			'show_in_list' => $this->show_in_list,
		);
	}
}
