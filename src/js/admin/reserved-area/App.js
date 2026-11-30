/**
 * App di configurazione dell'area riservata.
 *
 * Responsabilità: caricare la configurazione da `wpsac/v1/reserved-area/config`,
 * tenerla in memoria mentre l'amministratore la modifica e salvarla tutta insieme.
 * La validazione vera avviene sul server (ConfigSanitizer): qui si mostrano solo
 * gli errori che restituisce.
 */
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';
import { Button, Notice, Spinner, TabPanel } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import GeneralTab from './components/GeneralTab';
import EmailsTab from './components/EmailsTab';
import UserTypesTab from './components/UserTypesTab';
import ContentTypesTab from './components/ContentTypesTab';
import ImportExportTab from './components/ImportExportTab';
import { toPayload } from './utils';

export const CONFIG_PATH = '/wpsac/v1/reserved-area/config';

/**
 * Trasforma l'errore di apiFetch in un elenco di messaggi.
 *
 * Un WP_Error con più messaggi arriva come `message` + `additional_errors`.
 *
 * @param {Object} error Errore restituito da apiFetch.
 * @return {string[]} Messaggi da mostrare.
 */
export function errorMessages( error ) {
	const messages = [
		error?.message ?? __( 'Unknown error.', 'wp-simple-access-control' ),
	];

	( error?.additional_errors ?? [] ).forEach( ( item ) => {
		if ( item?.message ) {
			messages.push( item.message );
		}
	} );

	return messages;
}

/**
 * Componente principale.
 *
 * @return {Element} L'app.
 */
export default function App() {
	const [ config, setConfig ] = useState( null );
	const [ dirty, setDirty ] = useState( false );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	useEffect( () => {
		apiFetch( { path: CONFIG_PATH } )
			.then( setConfig )
			.catch( ( error ) =>
				setNotice( {
					status: 'error',
					messages: errorMessages( error ),
				} )
			);
	}, [] );

	// Avvisa prima di lasciare la pagina con modifiche non salvate.
	useEffect( () => {
		const warn = ( event ) => {
			if ( dirty ) {
				event.preventDefault();
				event.returnValue = '';
			}
		};

		window.addEventListener( 'beforeunload', warn );

		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	/**
	 * Aggiorna una sezione della configurazione.
	 *
	 * @param {string} key   Sezione (general, user_types, content_types).
	 * @param {*}      value Nuovo valore.
	 */
	const update = ( key, value ) => {
		setConfig( ( current ) => ( { ...current, [ key ]: value } ) );
		setDirty( true );
	};

	/**
	 * Salva una configurazione completa (anche da import) e la sostituisce con quella del server.
	 *
	 * @param {Object} data Configurazione da salvare.
	 * @return {Promise<boolean>} True se il salvataggio è riuscito.
	 */
	const save = async ( data ) => {
		setSaving( true );
		setNotice( null );

		try {
			const saved = await apiFetch( {
				path: CONFIG_PATH,
				method: 'PUT',
				data: toPayload( data ),
			} );

			setConfig( saved );
			setDirty( false );
			setNotice( {
				status: 'success',
				messages: [
					__( 'Configuration saved.', 'wp-simple-access-control' ),
				],
			} );

			return true;
		} catch ( error ) {
			setNotice( { status: 'error', messages: errorMessages( error ) } );

			return false;
		} finally {
			setSaving( false );
		}
	};

	if ( ! config ) {
		return notice ? (
			<Notice status={ notice.status } isDismissible={ false }>
				{ notice.messages.join( ' ' ) }
			</Notice>
		) : (
			<Spinner />
		);
	}

	const tabs = [
		{
			name: 'user_types',
			title: __( 'User types', 'wp-simple-access-control' ),
		},
		{
			name: 'content_types',
			title: __( 'Content types', 'wp-simple-access-control' ),
		},
		{
			name: 'emails',
			title: __( 'Emails', 'wp-simple-access-control' ),
		},
		{
			name: 'general',
			title: __( 'General', 'wp-simple-access-control' ),
		},
		{
			name: 'transfer',
			title: __( 'Import / Export', 'wp-simple-access-control' ),
		},
	];

	return (
		<div className="wpsac-ra-config">
			{ notice && (
				<Notice
					className="wpsac-ra-config__notice"
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.messages.length === 1 ? (
						notice.messages[ 0 ]
					) : (
						<ul className="wpsac-ra-config__errors">
							{ notice.messages.map( ( message, index ) => (
								<li key={ index }>{ message }</li>
							) ) }
						</ul>
					) }
				</Notice>
			) }

			<TabPanel className="wpsac-ra-config__tabs" tabs={ tabs }>
				{ ( tab ) => {
					switch ( tab.name ) {
						case 'user_types':
							return (
								<UserTypesTab
									value={ config.user_types }
									userCounts={
										config.meta?.user_counts ?? {}
									}
									onChange={ ( value ) =>
										update( 'user_types', value )
									}
								/>
							);
						case 'content_types':
							return (
								<ContentTypesTab
									value={ config.content_types }
									userTypes={ config.user_types }
									onChange={ ( value ) =>
										update( 'content_types', value )
									}
								/>
							);
						case 'emails':
							return (
								<EmailsTab
									value={ config.emails }
									onChange={ ( value ) =>
										update( 'emails', value )
									}
								/>
							);
						case 'general':
							return (
								<GeneralTab
									value={ config.general }
									onChange={ ( value ) =>
										update( 'general', value )
									}
								/>
							);
						default:
							return (
								<ImportExportTab
									config={ config }
									dirty={ dirty }
									onImport={ save }
								/>
							);
					}
				} }
			</TabPanel>

			<div className="wpsac-ra-config__actions">
				<Button
					variant="primary"
					isBusy={ saving }
					disabled={ saving || ! dirty }
					onClick={ () => save( config ) }
				>
					{ __( 'Save configuration', 'wp-simple-access-control' ) }
				</Button>
				{ dirty && (
					<span className="wpsac-ra-config__unsaved">
						{ __(
							'You have unsaved changes.',
							'wp-simple-access-control'
						) }
					</span>
				) }
			</div>
		</div>
	);
}
