<?php
/**
 * Limite delle registrazioni per IP.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Registration;

use WPSimpleAccessControl\Security\IpResolver;
use WPSimpleAccessControl\Security\RequestRateLimiter;
use WPSimpleAccessControl\Support\Settings;

/**
 * Rate limiting dei form di registrazione: al massimo ATTEMPTS invii (riusciti o
 * scartati dall'anti-spam) per IP in un'ora, poi un'ora di blocco.
 *
 * Contatori separati da quelli del login (ambito `rl_reg`).
 */
class RegistrationRateLimiter extends RequestRateLimiter {

	/**
	 * Invii ammessi per IP nella finestra.
	 */
	public const ATTEMPTS = 5;

	/**
	 * Costruttore.
	 *
	 * @param Settings   $settings Impostazioni globali.
	 * @param IpResolver $ip       Risoluzione dell'IP.
	 */
	public function __construct( Settings $settings, IpResolver $ip ) {
		parent::__construct(
			$settings,
			$ip,
			'rl_reg',
			array(
				/**
				 * Filtra il numero di registrazioni ammesse per IP in un'ora (0 = nessun limite).
				 *
				 * @param int $attempts Registrazioni ammesse.
				 */
				'attempts' => (int) apply_filters( 'wpsac_registration_rate_limit', self::ATTEMPTS ),
				'window'   => HOUR_IN_SECONDS,
				'lockout'  => HOUR_IN_SECONDS,
			)
		);
	}
}
