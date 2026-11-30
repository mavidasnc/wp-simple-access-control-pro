<?php
/**
 * Esito di un tentativo di autenticazione.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\Security;

/**
 * Esito di Authenticator::sign_on(): l'utente autenticato oppure il codice dell'errore.
 */
final class LoginResult {

	/**
	 * Costruttore.
	 *
	 * @param \WP_User|null $user       Utente autenticato, null in caso di errore.
	 * @param string        $error_code Codice del WP_Error restituito dall'autenticazione.
	 */
	public function __construct(
		public readonly ?\WP_User $user,
		public readonly string $error_code = ''
	) {}

	/**
	 * Indica se l'autenticazione è riuscita.
	 *
	 * @return bool
	 */
	public function is_success(): bool {
		return null !== $this->user;
	}
}
