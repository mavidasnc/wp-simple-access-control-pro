<?php
/**
 * Esiti possibili di una richiesta di accesso.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\Domain;

/**
 * Enum degli esiti registrati nel log accessi.
 *
 * I valori stringa sono quelli salvati nella colonna `outcome` della tabella dei log.
 */
enum AccessOutcome: string {

	case GRANTED            = 'granted';
	case DENIED_NOT_LOGGED  = 'denied_not_logged';
	case DENIED_ROLE        = 'denied_role';
	case DENIED_DISABLED    = 'denied_disabled';
	case LOGIN_SUCCESS      = 'login_success';
	case LOGIN_FAILED       = 'login_failed';
	case LOGIN_RATE_LIMITED = 'login_rate_limited';

	// Area riservata.
	case LOGIN_PENDING        = 'login_pending';
	case LOGIN_REJECTED       = 'login_rejected';
	case DOWNLOAD_GRANTED     = 'download_granted';
	case DOWNLOAD_DENIED      = 'download_denied';
	case REGISTRATION_CREATED = 'registration_created';
	case REGISTRATION_BLOCKED = 'registration_blocked';
	case USER_APPROVED        = 'user_approved';
	case USER_REJECTED        = 'user_rejected';

	/**
	 * Etichetta leggibile dell'esito (usata nella tabella dei log).
	 *
	 * @return string
	 */
	public function label(): string {
		return match ( $this ) {
			self::GRANTED            => __( 'Granted', 'wp-simple-access-control' ),
			self::DENIED_NOT_LOGGED  => __( 'Denied (not logged in)', 'wp-simple-access-control' ),
			self::DENIED_ROLE        => __( 'Denied (wrong role)', 'wp-simple-access-control' ),
			self::DENIED_DISABLED    => __( 'Denied (disabled)', 'wp-simple-access-control' ),
			self::LOGIN_SUCCESS      => __( 'Login successful', 'wp-simple-access-control' ),
			self::LOGIN_FAILED       => __( 'Login failed', 'wp-simple-access-control' ),
			self::LOGIN_RATE_LIMITED => __( 'Login rate limited', 'wp-simple-access-control' ),
			self::LOGIN_PENDING        => __( 'Login refused (pending approval)', 'wp-simple-access-control' ),
			self::LOGIN_REJECTED       => __( 'Login refused (registration rejected)', 'wp-simple-access-control' ),
			self::DOWNLOAD_GRANTED     => __( 'Download', 'wp-simple-access-control' ),
			self::DOWNLOAD_DENIED      => __( 'Download denied', 'wp-simple-access-control' ),
			self::REGISTRATION_CREATED => __( 'Registration', 'wp-simple-access-control' ),
			self::REGISTRATION_BLOCKED => __( 'Registration blocked', 'wp-simple-access-control' ),
			self::USER_APPROVED        => __( 'User approved', 'wp-simple-access-control' ),
			self::USER_REJECTED        => __( 'User rejected', 'wp-simple-access-control' ),
		};
	}
}
