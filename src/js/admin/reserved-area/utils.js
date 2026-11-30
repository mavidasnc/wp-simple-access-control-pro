/**
 * Funzioni di supporto dell'app di configurazione.
 */

/**
 * Ricava uno slug da un testo: minuscolo, senza accenti, solo lettere, numeri e trattini bassi.
 *
 * @param {string} text      Testo di partenza.
 * @param {number} maxLength Lunghezza massima.
 * @return {string} Lo slug.
 */
export function slugify( text, maxLength ) {
	return ( text ?? '' )
		.normalize( 'NFD' )
		.replace( /[̀-ͯ]/g, '' )
		.toLowerCase()
		.replace( /[^a-z0-9]+/g, '_' )
		.replace( /^_+|_+$/g, '' )
		.slice( 0, maxLength );
}

/**
 * Sostituisce l'elemento in posizione `index` di un array con una sua copia aggiornata.
 *
 * @param {Array}  list    Elenco originale.
 * @param {number} index   Posizione dell'elemento.
 * @param {Object} changes Proprietà da modificare.
 * @return {Array} Nuovo elenco.
 */
export function updateAt( list, index, changes ) {
	return list.map( ( item, position ) =>
		position === index ? { ...item, ...changes } : item
	);
}

/**
 * Rimuove l'elemento in posizione `index`.
 *
 * @param {Array}  list  Elenco originale.
 * @param {number} index Posizione dell'elemento.
 * @return {Array} Nuovo elenco.
 */
export function removeAt( list, index ) {
	return list.filter( ( item, position ) => position !== index );
}

/**
 * Sposta un elemento di una posizione verso l'alto (-1) o verso il basso (+1).
 *
 * @param {Array}  list      Elenco originale.
 * @param {number} index     Posizione dell'elemento.
 * @param {number} direction -1 oppure +1.
 * @return {Array} Nuovo elenco.
 */
export function move( list, index, direction ) {
	const target = index + direction;

	if ( target < 0 || target >= list.length ) {
		return list;
	}

	const copy = [ ...list ];
	[ copy[ index ], copy[ target ] ] = [ copy[ target ], copy[ index ] ];

	return copy;
}

/**
 * Dati passati da PHP (ReservedAreaMenu::enqueue_assets()).
 *
 * @return {Object} Impostazioni dell'app.
 */
export function settings() {
	return window.wpsacReservedArea ?? {};
}

/**
 * Prepara la configurazione per il salvataggio o l'export.
 *
 * Toglie i dati di servizio (`meta`) e le tipologie marcate come rimosse, e raccoglie
 * in `reassign` dove spostarne gli utenti.
 *
 * @param {Object} config Configurazione in memoria.
 * @return {Object} Dati da inviare.
 */
export function toPayload( config ) {
	const { meta, reassign: previous, ...rest } = config;
	const reassign = {};

	( rest.user_types ?? [] ).forEach( ( type ) => {
		if ( type.removed ) {
			reassign[ type.slug ] = type.reassignTo ?? '';
		}
	} );

	return {
		...rest,
		user_types: ( rest.user_types ?? [] ).filter(
			( type ) => ! type.removed
		),
		reassign,
	};
}
