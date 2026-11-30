<?php
/**
 * Blocco del login per gli utenti in attesa o rifiutati.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Users;

use WPSimpleAccessControl\Domain\AccessOutcome;
use WPSimpleAccessControl\Logging\AccessLogger;

/**
 * Rifiuta l'autenticazione degli utenti con stato "in attesa" o "rifiutato".
 *
 * Vale per ogni via d'accesso che passa da `authenticate` (wp-login.php, form del plugin,
 * XML-RPC) e per le application password della REST API.
 *
 * È registrato sempre, anche con l'area riservata spenta: altrimenti, disattivando il
 * modulo, gli utenti mai approvati potrebbero entrare.
 */
class StatusGuard {

	/**
	 * Codice d'errore: in attesa di approvazione.
	 */
	public const ERROR_PENDING = 'wpsac_pending';

	/**
	 * Codice d'errore: registrazione rifiutata.
	 */
	public const ERROR_REJECTED = 'wpsac_rejected';

	/**
	 * Registro accessi.
	 *
	 * @var AccessLogger
	 */
	private AccessLogger $logger;

	/**
	 * Costruttore.
	 *
	 * @param AccessLogger $logger Registro accessi.
	 */
	public function __construct( AccessLogger $logger ) {
		$this->logger = $logger;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		// Priorità 30: dopo il controllo della password (20), così lo stato si rivela solo a chi la conosce.
		add_filter( 'authenticate', array( $this, 'check_status' ), 30 );
		add_action( 'wp_authenticate_application_password_errors', array( $this, 'check_application_password' ), 10, 2 );
	}

	/**
	 * Trasforma l'utente autenticato in un errore se il suo stato non è "approvato".
	 *
	 * @param mixed $user Utente autenticato, WP_Error o null.
	 * @return mixed
	 */
	public function check_status( $user ) {
		if ( ! $user instanceof \WP_User ) {
			return $user;
		}

		$error = $this->error_for( $user );

		return null === $error ? $user : $error;
	}

	/**
	 * Blocca le application password degli utenti in attesa o rifiutati.
	 *
	 * @param mixed $errors Errori raccolti (WP_Error).
	 * @param mixed $user   Utente.
	 * @return void
	 */
	public function check_application_password( $errors, $user ): void {
		if ( ! $errors instanceof \WP_Error || ! $user instanceof \WP_User ) {
			return;
		}

		$error = $this->error_for( $user );

		if ( null !== $error ) {
			$errors->add( $error->get_error_code(), $error->get_error_message() );
		}
	}

	/**
	 * Errore da restituire per un utente, null se può entrare.
	 *
	 * @param \WP_User $user Utente.
	 * @return \WP_Error|null
	 */
	private function error_for( \WP_User $user ): ?\WP_Error {
		$status = UserStatus::get( $user->ID );

		if ( UserStatus::PENDING === $status ) {
			$this->logger->log( 0, AccessOutcome::LOGIN_PENDING, $user->ID );

			return new \WP_Error( self::ERROR_PENDING, __( 'Your account is waiting for approval. You will receive an email when it is activated.', 'wp-simple-access-control' ) );
		}

		if ( UserStatus::REJECTED === $status ) {
			$this->logger->log( 0, AccessOutcome::LOGIN_REJECTED, $user->ID );

			return new \WP_Error( self::ERROR_REJECTED, __( 'Your registration was not approved.', 'wp-simple-access-control' ) );
		}

		return null;
	}
}
