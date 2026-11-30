<?php
/**
 * Stato di approvazione degli utenti dell'area riservata.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Users;

/**
 * Lettura e scrittura dello stato di un utente (user meta `_wpsac_status`).
 *
 * Un utente senza stato è considerato approvato: gli utenti creati prima del modulo,
 * o a mano dall'amministratore, non cambiano comportamento.
 *
 * Questa classe non dipende dalla configurazione: la usa anche StatusGuard, attivo
 * pure quando il modulo è spento.
 */
final class UserStatus {

	/**
	 * In attesa di approvazione.
	 */
	public const PENDING = 'pending';

	/**
	 * Approvato.
	 */
	public const APPROVED = 'approved';

	/**
	 * Registrazione rifiutata.
	 */
	public const REJECTED = 'rejected';

	/**
	 * Stati ammessi.
	 */
	public const ALL = array( self::PENDING, self::APPROVED, self::REJECTED );

	/**
	 * User meta: stato.
	 */
	public const META_STATUS = '_wpsac_status';

	/**
	 * User meta: slug della tipologia utente.
	 */
	public const META_USER_TYPE = '_wpsac_user_type';

	/**
	 * User meta: data (UTC) dell'ultimo cambio di stato.
	 */
	public const META_CHANGED = '_wpsac_status_changed';

	/**
	 * User meta: ID di chi ha cambiato lo stato (0 = sistema).
	 */
	public const META_CHANGED_BY = '_wpsac_status_by';

	/**
	 * User meta: consenso privacy (data UTC e URL dell'informativa).
	 */
	public const META_PRIVACY = '_wpsac_privacy_consent';

	/**
	 * Stato di un utente.
	 *
	 * @param int $user_id ID utente.
	 * @return string Uno degli stati in ALL (approvato se non impostato).
	 */
	public static function get( int $user_id ): string {
		$status = get_user_meta( $user_id, self::META_STATUS, true );

		return in_array( $status, self::ALL, true ) ? (string) $status : self::APPROVED;
	}

	/**
	 * Imposta lo stato di un utente e registra quando e chi l'ha cambiato.
	 *
	 * @param int    $user_id ID utente.
	 * @param string $status  Uno degli stati in ALL.
	 * @return void
	 */
	public static function set( int $user_id, string $status ): void {
		if ( ! in_array( $status, self::ALL, true ) ) {
			return;
		}

		update_user_meta( $user_id, self::META_STATUS, $status );
		update_user_meta( $user_id, self::META_CHANGED, gmdate( 'Y-m-d H:i:s' ) );
		update_user_meta( $user_id, self::META_CHANGED_BY, get_current_user_id() );
	}

	/**
	 * Slug della tipologia salvata sull'utente ('' se non c'è).
	 *
	 * @param int $user_id ID utente.
	 * @return string
	 */
	public static function user_type( int $user_id ): string {
		return (string) get_user_meta( $user_id, self::META_USER_TYPE, true );
	}

	/**
	 * Etichetta tradotta di uno stato.
	 *
	 * @param string $status Stato.
	 * @return string
	 */
	public static function label( string $status ): string {
		return match ( $status ) {
			self::PENDING  => __( 'Pending', 'wp-simple-access-control' ),
			self::REJECTED => __( 'Rejected', 'wp-simple-access-control' ),
			default        => __( 'Approved', 'wp-simple-access-control' ),
		};
	}
}
