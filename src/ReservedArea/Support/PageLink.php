<?php
/**
 * Link alle pagine scelte nella configurazione.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Support;

/**
 * Permalink di una pagina indicata per ID nella configurazione (ringraziamento, login, privacy).
 *
 * L'ID passa dal filtro `wpsac_page_id`, che i plugin multilingua usano per restituire
 * la pagina tradotta nella lingua corrente.
 */
final class PageLink {

	/**
	 * URL della pagina, stringa vuota se non è impostata o non esiste.
	 *
	 * @param int $page_id ID della pagina (0 = nessuna).
	 * @return string
	 */
	public static function url( int $page_id ): string {
		if ( $page_id <= 0 ) {
			return '';
		}

		/**
		 * Filtra l'ID di una pagina scelta nella configurazione dell'area riservata.
		 *
		 * @param int $page_id ID della pagina.
		 */
		$page_id = (int) apply_filters( 'wpsac_page_id', $page_id );
		$url     = get_permalink( $page_id );

		return is_string( $url ) ? $url : '';
	}
}
