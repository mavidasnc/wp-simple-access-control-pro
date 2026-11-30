<?php
/**
 * Blocco "Login form".
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Blocks;

use WPSimpleAccessControl\Frontend\LoginRenderer;
use WPSimpleAccessControl\ReservedArea\Support\PageLink;

/**
 * Render del blocco `wpsac/login-form`: il form di login del plugin in una pagina qualsiasi.
 *
 * Attributi: redirect (current|user_type|page), redirectPageId, showRegisterLink,
 * registerPageId, message. Agli utenti già loggati mostra chi sono e il link di logout.
 */
class LoginFormBlock {

	/**
	 * Rendering del form di login.
	 *
	 * @var LoginRenderer
	 */
	private LoginRenderer $login;

	/**
	 * Costruttore.
	 *
	 * @param LoginRenderer $login Rendering del form di login.
	 */
	public function __construct( LoginRenderer $login ) {
		$this->login = $login;
	}

	/**
	 * HTML del blocco.
	 *
	 * @param mixed $attributes Attributi del blocco.
	 * @return string
	 */
	public function render( $attributes ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$mode       = (string) ( $attributes['redirect'] ?? 'current' );
		$current    = RegistrationFormBlock::current_url();

		if ( is_user_logged_in() && ! RegistrationFormBlock::is_editor_preview() ) {
			$user = wp_get_current_user();

			return RegistrationFormBlock::notice(
				/* translators: %s: display name of the current user. */
				sprintf( __( 'You are logged in as %s.', 'wp-simple-access-control' ), $user->display_name ),
				'info',
				wp_logout_url( $current ),
				__( 'Log out', 'wp-simple-access-control' )
			);
		}

		$redirect = 'page' === $mode ? PageLink::url( (int) ( $attributes['redirectPageId'] ?? 0 ) ) : '';
		$register = ! empty( $attributes['showRegisterLink'] ) ? PageLink::url( (int) ( $attributes['registerPageId'] ?? 0 ) ) : '';

		return $this->login->standalone_form(
			'' !== $redirect ? $redirect : $current,
			array(
				'message'          => sanitize_textarea_field( (string) ( $attributes['message'] ?? '' ) ),
				'register_url'     => $register,
				'redirect_by_type' => 'user_type' === $mode,
				'back_url'         => $current,
			)
		);
	}
}
