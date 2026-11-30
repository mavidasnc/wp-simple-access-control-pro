<?php
/**
 * Limitazione dei tentativi per indirizzo IP.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\Security;

use WPSimpleAccessControl\Support\Settings;

/**
 * Rate limiting per indirizzo IP, basato su transient.
 *
 * Dopo `attempts` tentativi entro `window` secondi l'IP viene bloccato per `lockout`
 * secondi: il tentativo successivo (il N+1°) viene rifiutato senza essere elaborato.
 * Con `attempts` = 0 il limite è disattivato.
 *
 * Ogni uso ha il suo ambito (`scope`), cioè contatori separati: i login falliti non
 * consumano il limite delle registrazioni e viceversa. I limiti vengono dalle
 * impostazioni `rate_limit_*`, oppure da valori fissi passati al costruttore.
 */
class RequestRateLimiter {

	/**
	 * Impostazioni globali.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Risoluzione dell'IP.
	 *
	 * @var IpResolver
	 */
	private IpResolver $ip;

	/**
	 * Ambito dei contatori (parte del nome del transient).
	 *
	 * @var string
	 */
	private string $scope;

	/**
	 * Limiti fissi (attempts, window, lockout) che sostituiscono le impostazioni.
	 *
	 * @var array<string,int>
	 */
	private array $limits;

	/**
	 * Costruttore.
	 *
	 * @param Settings          $settings Impostazioni globali.
	 * @param IpResolver        $ip       Risoluzione dell'IP.
	 * @param string            $scope    Ambito dei contatori; `rl` è quello dei login.
	 * @param array<string,int> $limits   Limiti fissi: chiavi `attempts`, `window`, `lockout` (secondi).
	 */
	public function __construct( Settings $settings, IpResolver $ip, string $scope = 'rl', array $limits = array() ) {
		$this->settings = $settings;
		$this->ip       = $ip;
		$this->scope    = sanitize_key( $scope );
		$this->limits   = $limits;
	}

	/**
	 * Indica se l'IP corrente è attualmente bloccato.
	 *
	 * @return bool
	 */
	public function is_limited(): bool {
		if ( ! $this->is_enabled() ) {
			return false;
		}

		return false !== get_transient( $this->key( 'lock' ) );
	}

	/**
	 * Registra un tentativo e, se si supera la soglia, blocca l'IP.
	 *
	 * @return void
	 */
	public function record_failure(): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		$window = max( 1, $this->limit( 'window' ) );
		$key    = $this->key( 'count' );
		$now    = time();

		// Finestra fissa: il contatore conserva l'istante del primo errore per non allungare la scadenza.
		$data = get_transient( $key );
		$data = is_array( $data ) && isset( $data['count'], $data['start'] ) ? $data : array(
			'count' => 0,
			'start' => $now,
		);

		++$data['count'];

		if ( $data['count'] >= $this->limit( 'attempts' ) ) {
			set_transient( $this->key( 'lock' ), 1, max( 1, $this->limit( 'lockout' ) ) );
			delete_transient( $key );
			return;
		}

		set_transient( $key, $data, max( 1, $window - ( $now - (int) $data['start'] ) ) );
	}

	/**
	 * Azzera il contatore (es. dopo un login riuscito).
	 *
	 * @return void
	 */
	public function clear(): void {
		delete_transient( $this->key( 'count' ) );
	}

	/**
	 * Il limite è attivo solo con una soglia positiva e un IP noto.
	 *
	 * @return bool
	 */
	private function is_enabled(): bool {
		return $this->limit( 'attempts' ) > 0 && null !== $this->ip->client_ip();
	}

	/**
	 * Valore di un limite: quello fisso, se passato al costruttore, altrimenti l'impostazione `rate_limit_*`.
	 *
	 * @param string $name `attempts`, `window` oppure `lockout`.
	 * @return int
	 */
	private function limit( string $name ): int {
		return (int) ( $this->limits[ $name ] ?? $this->settings->get( 'rate_limit_' . $name ) );
	}

	/**
	 * Chiave del transient: contiene solo l'hash dell'IP, mai l'IP in chiaro.
	 *
	 * Con l'ambito `rl` la chiave è `wpsac_rl_{tipo}_{hash}`, la stessa delle versioni precedenti.
	 *
	 * @param string $type `count` (contatore) oppure `lock` (blocco attivo).
	 * @return string
	 */
	private function key( string $type ): string {
		return 'wpsac_' . $this->scope . '_' . $type . '_' . md5( (string) $this->ip->client_ip() );
	}
}
