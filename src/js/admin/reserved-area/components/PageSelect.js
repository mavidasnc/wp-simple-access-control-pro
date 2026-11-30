/**
 * Selettore di una pagina pubblicata del sito.
 */
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { decodeEntities } from '@wordpress/html-entities';

/**
 * Select con le pagine pubblicate; il valore è l'ID (0 = nessuna).
 *
 * @param {Object}   props           Props del componente.
 * @param {string}   props.label     Etichetta.
 * @param {string}   props.help      Testo di aiuto.
 * @param {number}   props.value     ID della pagina selezionata.
 * @param {string}   props.emptyText Testo dell'opzione "nessuna".
 * @param {Function} props.onChange  Riceve il nuovo ID.
 * @return {Element} Il controllo.
 */
export default function PageSelect( {
	label,
	help,
	value,
	emptyText,
	onChange,
} ) {
	const pages = useSelect(
		( select ) =>
			select( coreStore ).getEntityRecords( 'postType', 'page', {
				per_page: -1,
				status: 'publish',
				orderby: 'title',
				order: 'asc',
				_fields: 'id,title',
			} ),
		[]
	);

	const options = [
		{
			value: '0',
			label: emptyText ?? __( '— None —', 'wp-simple-access-control' ),
		},
		...( pages ?? [] ).map( ( page ) => ( {
			value: String( page.id ),
			label:
				decodeEntities( page.title?.rendered ?? '' ) || `#${ page.id }`,
		} ) ),
	];

	return (
		<SelectControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			label={ label }
			help={ help }
			value={ String( value ?? 0 ) }
			options={ options }
			onChange={ ( id ) => onChange( parseInt( id, 10 ) || 0 ) }
		/>
	);
}
