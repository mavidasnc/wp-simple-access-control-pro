<?php
/**
 * Limitazione dei tentativi di login.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\Security;

use WPSimpleAccessControl\Support\Settings;

/**
 * Rate limiting dei login falliti, per indirizzo IP.
 *
 * Dopo `rate_limit_attempts` tentativi falliti entro `rate_limit_window` secondi
 * l'IP viene bloccato per `rate_limit_lockout` secondi: il tentativo successivo
 * (il N+1°) viene rifiutato senza nemmeno controllare le credenziali.
 * Con `rate_limit_attempts` = 0 il limite è disattivato.
 */
class LoginRateLimiter extends RequestRateLimiter {

	/**
	 * Costruttore: ambito `rl` e limiti presi dalle impostazioni.
	 *
	 * @param Settings   $settings Impostazioni globali.
	 * @param IpResolver $ip       Risoluzione dell'IP.
	 */
	public function __construct( Settings $settings, IpResolver $ip ) {
		parent::__construct( $settings, $ip, 'rl' );
	}
}
