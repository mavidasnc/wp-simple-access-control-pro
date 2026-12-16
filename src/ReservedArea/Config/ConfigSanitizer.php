<?php
/**
 * Validazione della configurazione dell'area riservata.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Config;

use WPSimpleAccessControl\ReservedArea\Download\UploadTypes;
use WPSimpleAccessControl\ReservedArea\Mail\EmailTemplates;

/**
 * Valida e normalizza la configurazione ricevuta dall'app di amministrazione o da un import JSON.
 *
 * Un unico percorso per entrambe le fonti: i valori correggibili vengono normalizzati
 * (cast, default), quelli che renderebbero la configurazione incoerente (slug duplicati
 * o troppo lunghi, etichette vuote) producono un errore e niente viene salvato.
 */
class ConfigSanitizer {

	/**
	 * Chiavi riservate ai campi base del form: un campo extra non può usarle.
	 */
	private const RESERVED_FIELD_KEYS = array( 'first_name', 'last_name', 'email', 'user_email', 'password', 'pass', 'privacy', 'user_type', 'nonce' );

	/**
	 * Modalità di invio dei file ammesse.
	 */
	public const DELIVERIES = array( 'php', 'xsendfile', 'xaccel', 'litespeed' );

	/**
	 * Valori di default delle impostazioni generali.
	 *
	 * @return array<string,mixed>
	 */
	public static function general_defaults(): array {
		return array(
			'privacy_page_id'   => 0,
			'login_page_id'     => 0,
			'download_base'     => 'reserved-files',
			'zip_max_mb'        => 200,
			'download_delivery' => 'php',
			'accel_prefix'      => '/wpsac-protected/',
			'upload_extensions' => array(),
		);
	}

	/**
	 * Valida l'intera configurazione.
	 *
	 * @param mixed $input Configurazione grezza (array decodificato dal JSON).
	 * @return array{general: array<string,mixed>, user_types: array<int,array<string,mixed>>, content_types: array<int,array<string,mixed>>, emails: array<string,mixed>}|\WP_Error
	 */
	public function sanitize( mixed $input ): array|\WP_Error {
		$errors = new \WP_Error();

		if ( ! is_array( $input ) ) {
			$errors->add( 'wpsac_invalid_config', __( 'The configuration is not valid JSON.', 'wp-simple-access-control' ), array( 'status' => 400 ) );
			return $errors;
		}

		$user_types    = $this->sanitize_user_types( $input['user_types'] ?? array(), $errors );
		$reassign      = is_array( $input['reassign'] ?? null ) ? $input['reassign'] : array();
		$content_types = $this->sanitize_content_types( $input['content_types'] ?? array(), array_column( $user_types, 'slug' ), $reassign, $errors );
		$general       = $this->sanitize_general( $input['general'] ?? array(), $errors );
		$emails        = $this->sanitize_emails( $input['emails'] ?? array() );

		if ( $errors->has_errors() ) {
			$errors->add_data( array( 'status' => 400 ), $errors->get_error_code() );
			return $errors;
		}

		return array(
			'general'       => $general,
			'user_types'    => $user_types,
			'content_types' => $content_types,
			'emails'        => $emails,
		);
	}

	/**
	 * Valori di default delle email: destinatari extra vuoti, modelli col solo flag "attiva".
	 *
	 * Oggetto e testo vuoti significano "usa il testo predefinito" (vedi EmailTemplates).
	 *
	 * @return array<string,mixed>
	 */
	public static function emails_defaults(): array {
		$templates = array();

		foreach ( EmailTemplates::defaults() as $key => $default ) {
			$templates[ $key ] = array(
				'enabled' => $default['enabled'],
				'subject' => '',
				'body'    => '',
			);
		}

		return array(
			'admin_recipients' => '',
			'templates'        => $templates,
		);
	}

	/**
	 * Valida la configurazione delle email.
	 *
	 * @param mixed $input Configurazione grezza.
	 * @return array<string,mixed>
	 */
	public function sanitize_emails( mixed $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::emails_defaults();
		$raw      = is_array( $input['templates'] ?? null ) ? $input['templates'] : array();

		// Destinatari extra: solo indirizzi validi, separati da virgola.
		$recipients = array_filter( array_map( 'sanitize_email', explode( ',', (string) ( $input['admin_recipients'] ?? '' ) ) ), 'is_email' );

		$templates = array();

		foreach ( $defaults['templates'] as $key => $default ) {
			$item = is_array( $raw[ $key ] ?? null ) ? $raw[ $key ] : array();

			$templates[ $key ] = array(
				'enabled' => array_key_exists( 'enabled', $item ) ? (bool) $item['enabled'] : $default['enabled'],
				'subject' => sanitize_text_field( (string) ( $item['subject'] ?? '' ) ),
				'body'    => sanitize_textarea_field( (string) ( $item['body'] ?? '' ) ),
			);
		}

		return array(
			'admin_recipients' => implode( ', ', $recipients ),
			'templates'        => $templates,
		);
	}

	/**
	 * Valida le impostazioni generali (valori non validi = default, formati di file non ammessi = errore).
	 *
	 * @param mixed     $input  Impostazioni grezze.
	 * @param \WP_Error $errors Errori raccolti.
	 * @return array<string,mixed>
	 */
	public function sanitize_general( mixed $input, \WP_Error $errors ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::general_defaults();

		$base   = sanitize_title( (string) ( $input['download_base'] ?? '' ) );
		$prefix = '/' . trim( sanitize_text_field( (string) ( $input['accel_prefix'] ?? '' ) ), '/' ) . '/';

		return array(
			'privacy_page_id'   => absint( $input['privacy_page_id'] ?? 0 ),
			'login_page_id'     => absint( $input['login_page_id'] ?? 0 ),
			'download_base'     => '' !== $base ? $base : $defaults['download_base'],
			'zip_max_mb'        => min( 2048, max( 1, absint( $input['zip_max_mb'] ?? $defaults['zip_max_mb'] ) ) ),
			'download_delivery' => in_array( $input['download_delivery'] ?? '', self::DELIVERIES, true ) ? (string) $input['download_delivery'] : $defaults['download_delivery'],
			'accel_prefix'      => '//' !== $prefix ? $prefix : $defaults['accel_prefix'],
			'upload_extensions' => $this->sanitize_extensions( $input['upload_extensions'] ?? array(), $errors ),
		);
	}

	/**
	 * Valida i formati di file aggiuntivi: estensioni minuscole, senza punto.
	 *
	 * @param mixed     $input  Elenco grezzo.
	 * @param \WP_Error $errors Errori raccolti.
	 * @return array<int,string>
	 */
	private function sanitize_extensions( mixed $input, \WP_Error $errors ): array {
		$output = array();

		foreach ( is_array( $input ) ? $input : array() as $raw ) {
			$extension = strtolower( ltrim( trim( is_string( $raw ) ? $raw : '' ), '.' ) );

			if ( '' === $extension ) {
				continue;
			}

			if ( ! UploadTypes::is_safe( $extension ) ) {
				/* translators: %s: file extension. */
				$errors->add( 'wpsac_invalid_config', sprintf( __( 'The file type "%s" cannot be allowed: it is not valid, or the server or the browser could run it.', 'wp-simple-access-control' ), sanitize_text_field( $extension ) ) );
				continue;
			}

			$output[] = $extension;
		}

		return array_values( array_unique( $output ) );
	}

	/**
	 * Valida l'elenco delle tipologie utente.
	 *
	 * @param mixed     $input  Elenco grezzo.
	 * @param \WP_Error $errors Errori raccolti.
	 * @return array<int,array<string,mixed>>
	 */
	private function sanitize_user_types( mixed $input, \WP_Error $errors ): array {
		$output = array();
		$seen   = array();

		foreach ( is_array( $input ) ? $input : array() as $index => $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}

			$slug  = sanitize_key( (string) ( $raw['slug'] ?? '' ) );
			$label = sanitize_text_field( (string) ( $raw['label'] ?? '' ) );
			/* translators: %d: position of the user type in the list. */
			$name = '' !== $label ? $label : sprintf( __( 'User type #%d', 'wp-simple-access-control' ), (int) $index + 1 );

			if ( '' === $slug || strlen( $slug ) > UserType::MAX_SLUG_LENGTH ) {
				/* translators: 1: user type name, 2: maximum number of characters. */
				$errors->add( 'wpsac_invalid_config', sprintf( __( '%1$s: the slug is required and can be at most %2$d characters (lowercase letters, numbers, dashes, underscores).', 'wp-simple-access-control' ), $name, UserType::MAX_SLUG_LENGTH ) );
				continue;
			}

			if ( isset( $seen[ $slug ] ) ) {
				/* translators: %s: slug. */
				$errors->add( 'wpsac_invalid_config', sprintf( __( 'Two user types use the slug "%s".', 'wp-simple-access-control' ), $slug ) );
				continue;
			}

			if ( '' === $label ) {
				/* translators: %s: slug. */
				$errors->add( 'wpsac_invalid_config', sprintf( __( 'The user type "%s" needs a name.', 'wp-simple-access-control' ), $slug ) );
				continue;
			}

			$seen[ $slug ] = true;

			$output[] = array(
				'slug'                   => $slug,
				'label'                  => $label,
				'approval'               => in_array( $raw['approval'] ?? '', UserType::APPROVALS, true ) ? (string) $raw['approval'] : 'manual',
				'thank_you_page_id'      => absint( $raw['thank_you_page_id'] ?? 0 ),
				'login_redirect_page_id' => absint( $raw['login_redirect_page_id'] ?? 0 ),
				'block_admin'            => ! array_key_exists( 'block_admin', $raw ) || ! empty( $raw['block_admin'] ),
				'fields'                 => $this->sanitize_fields( $raw['fields'] ?? array(), $label, $errors ),
			);
		}

		return $output;
	}

	/**
	 * Valida i campi extra di una tipologia.
	 *
	 * @param mixed     $input  Elenco grezzo.
	 * @param string    $owner  Nome della tipologia (per i messaggi d'errore).
	 * @param \WP_Error $errors Errori raccolti.
	 * @return array<int,array<string,mixed>>
	 */
	private function sanitize_fields( mixed $input, string $owner, \WP_Error $errors ): array {
		$output = array();
		$seen   = array();

		foreach ( is_array( $input ) ? $input : array() as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}

			$key   = sanitize_key( (string) ( $raw['key'] ?? '' ) );
			$label = sanitize_text_field( (string) ( $raw['label'] ?? '' ) );
			$type  = in_array( $raw['type'] ?? '', ExtraField::TYPES, true ) ? (string) $raw['type'] : 'text';

			// Le opzioni arrivano come array oppure come testo con una voce per riga.
			$options = $raw['options'] ?? array();
			$options = is_string( $options ) ? preg_split( '/\r\n|\r|\n/', $options ) : $options;
			$options = array_values( array_unique( array_filter( array_map( static fn( $option ): string => sanitize_text_field( (string) $option ), is_array( $options ) ? $options : array() ), static fn( string $option ): bool => '' !== $option ) ) );

			if ( '' === $key || strlen( $key ) > 32 || in_array( $key, self::RESERVED_FIELD_KEYS, true ) ) {
				/* translators: 1: user type name, 2: field label. */
				$errors->add( 'wpsac_invalid_config', sprintf( __( '%1$s: the field "%2$s" needs a key of at most 32 characters that is not used by the base fields.', 'wp-simple-access-control' ), $owner, $label ) );
				continue;
			}

			if ( isset( $seen[ $key ] ) ) {
				/* translators: 1: user type name, 2: field key. */
				$errors->add( 'wpsac_invalid_config', sprintf( __( '%1$s: two fields use the key "%2$s".', 'wp-simple-access-control' ), $owner, $key ) );
				continue;
			}

			if ( '' === $label ) {
				/* translators: 1: user type name, 2: field key. */
				$errors->add( 'wpsac_invalid_config', sprintf( __( '%1$s: the field "%2$s" needs a label.', 'wp-simple-access-control' ), $owner, $key ) );
				continue;
			}

			if ( in_array( $type, ExtraField::TYPES_WITH_OPTIONS, true ) && array() === $options ) {
				/* translators: 1: user type name, 2: field label. */
				$errors->add( 'wpsac_invalid_config', sprintf( __( '%1$s: the field "%2$s" needs at least one option.', 'wp-simple-access-control' ), $owner, $label ) );
				continue;
			}

			$seen[ $key ] = true;

			$output[] = array(
				'key'          => $key,
				'label'        => $label,
				'type'         => $type,
				'options'      => in_array( $type, ExtraField::TYPES_WITH_OPTIONS, true ) ? $options : array(),
				'required'     => ! empty( $raw['required'] ),
				'show_in_list' => ! empty( $raw['show_in_list'] ),
			);
		}

		return $output;
	}

	/**
	 * Valida l'elenco dei tipi di contenuto.
	 *
	 * @param mixed             $input      Elenco grezzo.
	 * @param array<int,string> $user_types Slug delle tipologie valide.
	 * @param array<mixed>      $reassign   Tipologie eliminate (slug => slug di destinazione).
	 * @param \WP_Error         $errors     Errori raccolti.
	 * @return array<int,array<string,mixed>>
	 */
	private function sanitize_content_types( mixed $input, array $user_types, array $reassign, \WP_Error $errors ): array {
		$output   = array();
		$seen     = array();
		$rewrites = array();

		foreach ( is_array( $input ) ? $input : array() as $index => $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}

			$slug     = sanitize_key( (string) ( $raw['slug'] ?? '' ) );
			$singular = sanitize_text_field( (string) ( $raw['singular'] ?? '' ) );
			$plural   = sanitize_text_field( (string) ( $raw['plural'] ?? '' ) );
			/* translators: %d: position of the content type in the list. */
			$name = '' !== $plural ? $plural : sprintf( __( 'Content type #%d', 'wp-simple-access-control' ), (int) $index + 1 );

			if ( '' === $slug || strlen( $slug ) > ContentType::MAX_SLUG_LENGTH ) {
				/* translators: 1: content type name, 2: maximum number of characters. */
				$errors->add( 'wpsac_invalid_config', sprintf( __( '%1$s: the slug is required and can be at most %2$d characters (lowercase letters, numbers, dashes, underscores).', 'wp-simple-access-control' ), $name, ContentType::MAX_SLUG_LENGTH ) );
				continue;
			}

			if ( isset( $seen[ $slug ] ) ) {
				/* translators: %s: slug. */
				$errors->add( 'wpsac_invalid_config', sprintf( __( 'Two content types use the slug "%s".', 'wp-simple-access-control' ), $slug ) );
				continue;
			}

			if ( '' === $singular || '' === $plural ) {
				/* translators: %s: slug. */
				$errors->add( 'wpsac_invalid_config', sprintf( __( 'The content type "%s" needs a singular and a plural name.', 'wp-simple-access-control' ), $slug ) );
				continue;
			}

			$rewrite = sanitize_title( (string) ( $raw['rewrite_slug'] ?? '' ) );
			$rewrite = '' !== $rewrite ? $rewrite : str_replace( '_', '-', $slug );

			if ( isset( $rewrites[ $rewrite ] ) ) {
				/* translators: %s: URL slug. */
				$errors->add( 'wpsac_invalid_config', sprintf( __( 'Two content types use the URL slug "%s".', 'wp-simple-access-control' ), $rewrite ) );
				continue;
			}

			$icon = sanitize_html_class( (string) ( $raw['icon'] ?? '' ) );
			$icon = str_starts_with( $icon, 'dashicons-' ) ? $icon : ContentType::DEFAULT_ICON;

			$raw_fields = is_array( $raw['fields'] ?? null ) ? $raw['fields'] : array();
			$fields     = array();

			foreach ( ContentType::FIELDS as $key => $default ) {
				$fields[ $key ] = array_key_exists( $key, $raw_fields ) ? (bool) $raw_fields[ $key ] : $default;
			}

			// Chi vedeva il tipo con una tipologia eliminata passa a quella in cui si spostano i suoi utenti.
			$chosen   = is_array( $raw['default_user_types'] ?? null ) ? $raw['default_user_types'] : array();
			$chosen   = array_map( static fn( $value ): string => sanitize_key( (string) $value ), $chosen );
			$chosen   = array_map( static fn( string $value ): string => in_array( $value, $user_types, true ) ? $value : sanitize_key( (string) ( $reassign[ $value ] ?? $value ) ), $chosen );
			$defaults = array_values( array_intersect( array_unique( $chosen ), $user_types ) );

			// Un elenco vuoto significa "tutte le tipologie": non ci si deve arrivare eliminandone una.
			if ( array() !== $chosen && array() === $defaults ) {
				/* translators: %s: plural name of the content type. */
				$errors->add( 'wpsac_invalid_config', sprintf( __( '%s: the user types that could see this content type no longer exist. Choose who can see it.', 'wp-simple-access-control' ), $name ) );
				continue;
			}

			$seen[ $slug ]        = true;
			$rewrites[ $rewrite ] = true;

			$output[] = array(
				'slug'               => $slug,
				'singular'           => $singular,
				'plural'             => $plural,
				'rewrite_slug'       => $rewrite,
				'icon'               => $icon,
				'fields'             => $fields,
				'default_user_types' => $defaults,
			);
		}

		return $output;
	}
}
