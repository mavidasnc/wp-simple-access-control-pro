<?php
/**
 * Blocco "My account".
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Blocks;

use WPSimpleAccessControl\Frontend\Assets;
use WPSimpleAccessControl\Frontend\LoginRenderer;
use WPSimpleAccessControl\ReservedArea\Account\AccountHandler;
use WPSimpleAccessControl\ReservedArea\Registration\FormDefinition;
use WPSimpleAccessControl\ReservedArea\Users\RoleManager;
use WPSimpleAccessControl\Support\Template;

/**
 * Render del blocco `wpsac/my-account`: dati del profilo, cambio password e
 * cancellazione dell'account per l'utente loggato.
 *
 * Attributi: showProfile, showPassword, showDelete.
 */
class MyAccountBlock {

	/**
	 * Tipologie degli utenti.
	 *
	 * @var RoleManager
	 */
	private RoleManager $roles;

	/**
	 * Rendering del form di login (per gli ospiti).
	 *
	 * @var LoginRenderer
	 */
	private LoginRenderer $login;

	/**
	 * Costruttore.
	 *
	 * @param RoleManager   $roles Tipologie degli utenti.
	 * @param LoginRenderer $login Rendering del form di login.
	 */
	public function __construct( RoleManager $roles, LoginRenderer $login ) {
		$this->roles = $roles;
		$this->login = $login;
	}

	/**
	 * HTML del blocco.
	 *
	 * @param mixed $attributes Attributi del blocco.
	 * @return string
	 */
	public function render( $attributes ): string {
		$a = is_array( $attributes ) ? $attributes : array();

		Assets::enqueue();

		// Solo visualizzazione dell'esito dell'ultimo invio: niente nonce.
		$code = isset( $_GET[ AccountHandler::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ AccountHandler::RESULT_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! is_user_logged_in() ) {
			if ( 'deleted' === $code ) {
				return RegistrationFormBlock::notice( __( 'Your account has been deleted.', 'wp-simple-access-control' ), 'success' );
			}

			return $this->login->standalone_form(
				RegistrationFormBlock::current_url(),
				array( 'message' => 'error-session' === $code ? __( 'Your session has expired. Please log in again.', 'wp-simple-access-control' ) : __( 'Log in to manage your account.', 'wp-simple-access-control' ) )
			);
		}

		$user = wp_get_current_user();
		$type = $this->roles->type_of( $user );

		$profile = array(
			self::field( 'profile', 'first_name', __( 'First name', 'wp-simple-access-control' ), 'text', $user->first_name, 'given-name' ),
			self::field( 'profile', 'last_name', __( 'Last name', 'wp-simple-access-control' ), 'text', $user->last_name, 'family-name' ),
			self::field( 'profile', 'email', __( 'Email address', 'wp-simple-access-control' ), 'email', $user->user_email, 'email' ),
			self::field( 'profile', 'current_password', __( 'Current password', 'wp-simple-access-control' ), 'password', '', 'current-password', false, __( 'Needed only to change the email address.', 'wp-simple-access-control' ) ),
		);

		foreach ( null === $type ? array() : $type->fields as $field ) {
			$value     = get_user_meta( $user->ID, $field->meta_key(), true );
			$profile[] = array(
				'name'     => FormDefinition::extra_name( $field ),
				'id'       => 'wpsac-account-profile-' . $field->key,
				'required' => $field->required,
				'options'  => $field->options,
			) + self::field( 'profile', $field->key, $field->label, $field->type, is_scalar( $value ) ? (string) $value : '', 'off' );
		}

		$password = array(
			self::field( 'password', 'current_password', __( 'Current password', 'wp-simple-access-control' ), 'password', '', 'current-password' ),
			/* translators: %d: minimum number of characters. */
			self::field( 'password', 'new_password', __( 'New password', 'wp-simple-access-control' ), 'password', '', 'new-password', true, sprintf( __( 'At least %d characters.', 'wp-simple-access-control' ), FormDefinition::MIN_PASSWORD_LENGTH ) ),
			self::field( 'password', 'new_password_confirm', __( 'Repeat the new password', 'wp-simple-access-control' ), 'password', '', 'new-password' ),
		);

		$delete = array(
			self::field( 'delete', 'current_password', __( 'Current password', 'wp-simple-access-control' ), 'password', '', 'current-password' ),
			self::field( 'delete', 'confirm_delete', __( 'I understand that my account will be deleted permanently.', 'wp-simple-access-control' ), 'checkbox', '', 'off' ),
		);

		list( $message, $kind ) = $this->result_message( $code );

		return Template::render(
			'reserved-account',
			array(
				'action_url'      => admin_url( 'admin-post.php' ),
				'redirect_to'     => RegistrationFormBlock::current_url(),
				'message'         => $message,
				'message_kind'    => $kind,
				'user_type'       => null === $type ? '' : $type->label,
				'profile_fields'  => $profile,
				'password_fields' => $password,
				'delete_fields'   => $delete,
				'show_profile'    => ! empty( $a['showProfile'] ),
				'show_password'   => ! empty( $a['showPassword'] ),
				'show_delete'     => ! empty( $a['showDelete'] ) && AccountHandler::can_delete( $user ),
				'logout_url'      => wp_logout_url( home_url( '/' ) ),
			)
		);
	}

	/**
	 * Dati di un campo per il template `reserved-field`.
	 *
	 * @param string $form         Form a cui appartiene (per id HTML univoci).
	 * @param string $name         Nome del campo.
	 * @param string $label        Etichetta.
	 * @param string $type         Tipo.
	 * @param string $value        Valore.
	 * @param string $autocomplete Attributo autocomplete.
	 * @param bool   $required     Campo obbligatorio.
	 * @param string $help         Testo di aiuto.
	 * @return array<string,mixed>
	 */
	private static function field( string $form, string $name, string $label, string $type, string $value, string $autocomplete, bool $required = true, string $help = '' ): array {
		return array(
			'name'         => $name,
			'id'           => 'wpsac-account-' . $form . '-' . $name,
			'label'        => $label,
			'type'         => $type,
			'required'     => $required,
			'options'      => array(),
			'value'        => $value,
			'error'        => '',
			'autocomplete' => $autocomplete,
			'help'         => $help,
		);
	}

	/**
	 * Messaggio per il codice dell'esito.
	 *
	 * @param string $code Codice.
	 * @return array{0: string, 1: string} Testo e tipo (success o error).
	 */
	private function result_message( string $code ): array {
		$success = array(
			'profile-saved'    => __( 'Your profile has been updated.', 'wp-simple-access-control' ),
			'password-changed' => __( 'Your password has been changed. Your other sessions have been closed.', 'wp-simple-access-control' ),
		);

		$errors = array(
			'error-session'            => __( 'Your session has expired. Please log in again.', 'wp-simple-access-control' ),
			'error-nonce'              => __( 'The form has expired. Please try again.', 'wp-simple-access-control' ),
			'error-name'               => __( 'Please enter your first and last name.', 'wp-simple-access-control' ),
			'error-email'              => __( 'Please enter a valid email address.', 'wp-simple-access-control' ),
			'error-email-taken'        => __( 'Another account already uses this email address.', 'wp-simple-access-control' ),
			'error-password'           => __( 'The current password is not correct.', 'wp-simple-access-control' ),
			'error-password-short'     => sprintf(
				/* translators: %d: minimum number of characters. */
				__( 'The new password must be at least %d characters long.', 'wp-simple-access-control' ),
				FormDefinition::MIN_PASSWORD_LENGTH
			),
			'error-password-mismatch'  => __( 'The two new passwords do not match.', 'wp-simple-access-control' ),
			'error-fields'             => __( 'Please check the required fields of your profile.', 'wp-simple-access-control' ),
			'error-save'               => __( 'Your changes could not be saved. Please try again.', 'wp-simple-access-control' ),
			'error-delete-confirm'     => __( 'Tick the confirmation box to delete your account.', 'wp-simple-access-control' ),
			'error-delete-not-allowed' => __( 'This account cannot be deleted from here. Please contact the site administrator.', 'wp-simple-access-control' ),
		);

		if ( isset( $success[ $code ] ) ) {
			return array( $success[ $code ], 'success' );
		}

		return isset( $errors[ $code ] ) ? array( $errors[ $code ], 'error' ) : array( '', '' );
	}
}
