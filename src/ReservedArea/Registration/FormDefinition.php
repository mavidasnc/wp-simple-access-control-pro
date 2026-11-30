<?php
/**
 * Definizione del form di registrazione di una tipologia.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Registration;

use WPSimpleAccessControl\ReservedArea\Config\ExtraField;
use WPSimpleAccessControl\ReservedArea\Config\UserType;

/**
 * Un'unica descrizione dei campi del form, usata per stamparlo, validarlo e salvarlo.
 *
 * Campi base (sempre presenti): nome, cognome, email, password (due volte), consenso privacy.
 * Seguono i campi extra della tipologia.
 */
class FormDefinition {

	/**
	 * Lunghezza minima della password.
	 */
	public const MIN_PASSWORD_LENGTH = 8;

	/**
	 * Prefisso dei nomi dei campi extra nel POST (`wpsac_field[chiave]`).
	 */
	public const EXTRA_NAME = 'wpsac_field';

	/**
	 * Tipologia a cui appartiene il form.
	 *
	 * @var UserType
	 */
	private UserType $type;

	/**
	 * Costruttore.
	 *
	 * @param UserType $type Tipologia.
	 */
	public function __construct( UserType $type ) {
		$this->type = $type;
	}

	/**
	 * Valida i dati inviati.
	 *
	 * @param array<string,mixed> $post Dati del POST, già senza slash.
	 * @return array{values: array<string,mixed>, errors: array<string,string>}
	 */
	public function validate( array $post ): array {
		$errors = array();

		$first_name = sanitize_text_field( (string) ( $post['first_name'] ?? '' ) );
		$last_name  = sanitize_text_field( (string) ( $post['last_name'] ?? '' ) );
		$raw_email  = sanitize_text_field( (string) ( $post['email'] ?? '' ) );
		$email      = sanitize_email( $raw_email );
		$password   = is_string( $post['password'] ?? null ) ? $post['password'] : '';
		$confirm    = is_string( $post['password_confirm'] ?? null ) ? $post['password_confirm'] : '';

		if ( '' === $first_name ) {
			$errors['first_name'] = __( 'Please enter your first name.', 'wp-simple-access-control' );
		}

		if ( '' === $last_name ) {
			$errors['last_name'] = __( 'Please enter your last name.', 'wp-simple-access-control' );
		}

		if ( ! is_email( $email ) ) {
			$errors['email'] = __( 'Please enter a valid email address.', 'wp-simple-access-control' );
		} elseif ( false !== email_exists( $email ) ) {
			$errors['email'] = __( 'An account with this email address already exists. Log in, or reset your password if you do not remember it.', 'wp-simple-access-control' );
		}

		if ( strlen( $password ) < self::MIN_PASSWORD_LENGTH ) {
			/* translators: %d: minimum number of characters. */
			$errors['password'] = sprintf( __( 'The password must be at least %d characters long.', 'wp-simple-access-control' ), self::MIN_PASSWORD_LENGTH );
		} elseif ( $password !== $confirm ) {
			$errors['password_confirm'] = __( 'The two passwords do not match.', 'wp-simple-access-control' );
		}

		if ( empty( $post['privacy'] ) ) {
			$errors['privacy'] = __( 'Please accept the privacy policy.', 'wp-simple-access-control' );
		}

		$raw_extra = is_array( $post[ self::EXTRA_NAME ] ?? null ) ? $post[ self::EXTRA_NAME ] : array();
		$extra     = array();

		foreach ( $this->type->fields as $field ) {
			$raw   = $raw_extra[ $field->key ] ?? null;
			$value = $field->sanitize_value( $raw );
			$error = $field->validation_error( $value, $raw );

			if ( null !== $error ) {
				$errors[ self::extra_name( $field ) ] = $error;
			}

			$extra[ $field->key ] = $value;
		}

		return array(
			'values' => array(
				'first_name' => $first_name,
				'last_name'  => $last_name,
				// Un indirizzo non valido viene ripresentato così com'era, per poterlo correggere.
				'email'      => is_email( $email ) ? $email : $raw_email,
				'password'   => $password,
				'fields'     => $extra,
			),
			'errors' => $errors,
		);
	}

	/**
	 * Campi pronti per il template, con i valori inviati in precedenza e gli errori.
	 *
	 * La password non viene mai ripresentata.
	 *
	 * @param array<string,mixed>  $old    Valori inviati (first_name, last_name, email, fields).
	 * @param array<string,string> $errors Errori per nome di campo.
	 * @param string               $uid    Prefisso degli id HTML.
	 * @param string               $privacy_url URL dell'informativa privacy.
	 * @return array<int,array<string,mixed>>
	 */
	public function template_fields( array $old, array $errors, string $uid, string $privacy_url ): array {
		$base = array(
			array( 'first_name', __( 'First name', 'wp-simple-access-control' ), 'text', 'given-name' ),
			array( 'last_name', __( 'Last name', 'wp-simple-access-control' ), 'text', 'family-name' ),
			array( 'email', __( 'Email address', 'wp-simple-access-control' ), 'email', 'email' ),
			array( 'password', __( 'Password', 'wp-simple-access-control' ), 'password', 'new-password' ),
			array( 'password_confirm', __( 'Repeat the password', 'wp-simple-access-control' ), 'password', 'new-password' ),
		);

		$fields = array();

		foreach ( $base as list( $name, $label, $type, $autocomplete ) ) {
			$fields[] = array(
				'name'         => $name,
				'id'           => $uid . '-' . $name,
				'label'        => $label,
				'type'         => $type,
				'required'     => true,
				'options'      => array(),
				'value'        => 'password' === $type ? '' : (string) ( $old[ $name ] ?? '' ),
				'error'        => $errors[ $name ] ?? '',
				'autocomplete' => $autocomplete,
				'help'         => 'password' === $name
					/* translators: %d: minimum number of characters. */
					? sprintf( __( 'At least %d characters.', 'wp-simple-access-control' ), self::MIN_PASSWORD_LENGTH )
					: '',
			);
		}

		$old_extra = is_array( $old['fields'] ?? null ) ? $old['fields'] : array();

		foreach ( $this->type->fields as $field ) {
			$fields[] = array(
				'name'         => self::extra_name( $field ),
				'id'           => $uid . '-' . $field->key,
				'label'        => $field->label,
				'type'         => $field->type,
				'required'     => $field->required,
				'options'      => $field->options,
				'value'        => (string) ( $old_extra[ $field->key ] ?? '' ),
				'error'        => $errors[ self::extra_name( $field ) ] ?? '',
				'autocomplete' => 'off',
				'help'         => '',
			);
		}

		$fields[] = array(
			'name'         => 'privacy',
			'id'           => $uid . '-privacy',
			'label'        => __( 'I have read the privacy policy and I agree to the processing of my personal data.', 'wp-simple-access-control' ),
			'type'         => 'privacy',
			'required'     => true,
			'options'      => array(),
			'value'        => '',
			'error'        => $errors['privacy'] ?? '',
			'autocomplete' => 'off',
			'help'         => '',
			'link'         => $privacy_url,
		);

		return $fields;
	}

	/**
	 * Nome HTML di un campo extra.
	 *
	 * @param ExtraField $field Campo.
	 * @return string
	 */
	public static function extra_name( ExtraField $field ): string {
		return self::EXTRA_NAME . '[' . $field->key . ']';
	}
}
