/**
 * Scheda "Import / Export": configurazione in un file JSON.
 *
 * L'export scarica la configurazione salvata; l'import la sostituisce interamente
 * (passando dalla stessa validazione del salvataggio).
 */
import { useState } from '@wordpress/element';
import {
	Button,
	Card,
	CardBody,
	FormFileUpload,
	Notice,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { toPayload } from '../utils';

/**
 * Scarica un oggetto come file JSON.
 *
 * @param {Object} data     Dati da scaricare.
 * @param {string} filename Nome del file.
 */
function downloadJson( data, filename ) {
	const blob = new window.Blob( [ JSON.stringify( data, null, 2 ) ], {
		type: 'application/json',
	} );
	const url = window.URL.createObjectURL( blob );
	const link = document.createElement( 'a' );

	link.href = url;
	link.download = filename;
	document.body.appendChild( link );
	link.click();
	link.remove();
	window.URL.revokeObjectURL( url );
}

/**
 * Scheda di import/export.
 *
 * @param {Object}   props          Props del componente.
 * @param {Object}   props.config   Configurazione corrente.
 * @param {boolean}  props.dirty    True se ci sono modifiche non salvate.
 * @param {Function} props.onImport Salva la configurazione importata.
 * @return {Element} La scheda.
 */
export default function ImportExportTab( { config, dirty, onImport } ) {
	const [ error, setError ] = useState( '' );

	const exportConfig = () => {
		const date = new Date().toISOString().slice( 0, 10 );
		// Nel file vanno solo i dati della configurazione, senza spostamenti di utenti.
		const { reassign, ...data } = toPayload( config );
		downloadJson( data, `reserved-area-config-${ date }.json` );
	};

	const importFile = ( event ) => {
		const file = event.target.files?.[ 0 ];
		setError( '' );

		if ( ! file ) {
			return;
		}

		file.text()
			.then( ( text ) => onImport( JSON.parse( text ) ) )
			.catch( () =>
				setError(
					__(
						'The file is not valid JSON.',
						'wp-simple-access-control'
					)
				)
			);

		// Permette di scegliere di nuovo lo stesso file.
		event.target.value = '';
	};

	return (
		<div className="wpsac-ra-config__section">
			<Card className="wpsac-ra-config__card">
				<CardBody>
					<h3 className="wpsac-ra-config__subtitle">
						{ __( 'Export', 'wp-simple-access-control' ) }
					</h3>
					<p className="wpsac-ra-config__help">
						{ __(
							'Download user types, content types and general settings as a JSON file, to copy them to another site.',
							'wp-simple-access-control'
						) }
					</p>
					{ dirty && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'The export contains your unsaved changes too.',
								'wp-simple-access-control'
							) }
						</Notice>
					) }
					<Button variant="secondary" onClick={ exportConfig }>
						{ __(
							'Download configuration',
							'wp-simple-access-control'
						) }
					</Button>
				</CardBody>
				<CardBody>
					<h3 className="wpsac-ra-config__subtitle">
						{ __( 'Import', 'wp-simple-access-control' ) }
					</h3>
					<p className="wpsac-ra-config__help">
						{ __(
							'Replace the whole configuration with the content of a file. Contents and users are not touched.',
							'wp-simple-access-control'
						) }
					</p>
					{ error && (
						<Notice
							status="error"
							onRemove={ () => setError( '' ) }
						>
							{ error }
						</Notice>
					) }
					<FormFileUpload
						__next40pxDefaultSize
						accept="application/json,.json"
						variant="secondary"
						onChange={ importFile }
					>
						{ __(
							'Import configuration…',
							'wp-simple-access-control'
						) }
					</FormFileUpload>
				</CardBody>
			</Card>
		</div>
	);
}
