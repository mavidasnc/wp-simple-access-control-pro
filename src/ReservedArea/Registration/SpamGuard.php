<?php
/**
 * Protezione anti-spam del form di registrazione.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Registration;

/**
 * Due controlli senza servizi esterni:
 * - honeypot: un campo nascosto agli utenti che i bot tendono a riempire;
 * - time-trap: un token firmato con l'ora di apertura del form; un invio troppo rapido
 *   (meno di MIN_SECONDS) o troppo vecchio viene scartato.
 */
class SpamGuard {

	/**
	 * Nome del campo honeypot.
	 */
	public const HONEYPOT = 'wpsac_website';

	/**
	 * Nome del campo con il token temporale.
	 */
	public const TOKEN = 'wpsac_ts';

	/**
	 * Secondi minimi tra apertura e invio del form.
	 */
	public const MIN_SECONDS = 3;

	/**
	 * Durata massima di un form aperto (secondi).
	 */
	public const MAX_SECONDS = DAY_IN_SECONDS;

	/**
	 * Token da inserire nel form: ora corrente e firma.
	 *
	 * @param int|null $time Istante (per i test); null = adesso.
	 * @return string
	 */
	public function token( ?int $time = null ): string {
		$time = $time ?? time();

		return $time . '.' . $this->sign( $time );
	}

	/**
	 * Indica se l'invio supera i controlli anti-spam.
	 *
	 * @param array<string,mixed> $post Dati del POST.
	 * @return bool
	 */
	public function passes( array $post ): bool {
		// Il campo trappola deve arrivare vuoto (un array conta come compilato).
		$honeypot = $post[ self::HONEYPOT ] ?? '';

		if ( ! is_string( $honeypot ) || '' !== trim( $honeypot ) ) {
			return false;
		}

		$parts = explode( '.', is_string( $post[ self::TOKEN ] ?? null ) ? $post[ self::TOKEN ] : '', 2 );

		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return false;
		}

		$time = (int) $parts[0];

		if ( ! hash_equals( $this->sign( $time ), $parts[1] ) ) {
			return false;
		}

		$elapsed = time() - $time;

		return $elapsed >= self::MIN_SECONDS && $elapsed <= self::MAX_SECONDS;
	}

	/**
	 * Firma dell'istante, legata alle chiavi segrete del sito.
	 *
	 * @param int $time Istante.
	 * @return string
	 */
	private function sign( int $time ): string {
		return substr( wp_hash( $time . '|wpsac_register', 'nonce' ), 0, 20 );
	}
}
