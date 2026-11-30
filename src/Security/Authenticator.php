<?php
/**
 * Autenticazione dei form di login del plugin.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\Security;

/**
 * Unico punto in cui i form del plugin autenticano un utente.
 *
 * Oggi è un involucro di `wp_signon()` (che imposta i cookie e fa scattare `wp_login`,
 * quindi anche i plugin di 2FA). Tenerlo separato permette di aggiungere in seguito un
 * secondo passaggio (2FA nativa) senza toccare chi gestisce i form.
 */
class Authenticator {

	/**
	 * Autentica l'utente e, se le credenziali sono valide, apre la sessione.
	 *
	 * @param string $login    Nome utente o email.
	 * @param string $password Password (non sanitizzata).
	 * @param bool   $remember True per la sessione lunga ("Ricordami").
	 * @return LoginResult
	 */
	public function sign_on( string $login, string $password, bool $remember ): LoginResult {
		$user = wp_signon(
			array(
				'user_login'    => $login,
				'user_password' => $password,
				'remember'      => $remember,
			)
		);

		if ( is_wp_error( $user ) ) {
			return new LoginResult( null, (string) $user->get_error_code() );
		}

		return new LoginResult( $user );
	}
}
