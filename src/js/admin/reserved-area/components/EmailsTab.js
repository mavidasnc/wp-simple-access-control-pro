/**
 * Scheda "Emails": destinatari e testi delle email di notifica.
 *
 * Oggetto e testo vuoti usano il testo predefinito (tradotto nella lingua del sito),
 * mostrato come segnaposto del campo.
 */
import {
	Card,
	CardBody,
	CardHeader,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { settings } from '../utils';

/**
 * Scheda delle email.
 *
 * @param {Object}   props          Props del componente.
 * @param {Object}   props.value    Configurazione delle email.
 * @param {Function} props.onChange Riceve la nuova configurazione.
 * @return {Element} La scheda.
 */
export default function EmailsTab( { value, onChange } ) {
	const defaults = settings().emailDefaults ?? {};
	const placeholders = settings().emailPlaceholders ?? [];
	const templates = value?.templates ?? {};

	/**
	 * Aggiorna una proprietà di un modello.
	 *
	 * @param {string} key     Chiave dell'email.
	 * @param {Object} changes Proprietà da modificare.
	 */
	const setTemplate = ( key, changes ) =>
		onChange( {
			...value,
			templates: {
				...templates,
				[ key ]: { ...templates[ key ], ...changes },
			},
		} );

	return (
		<div className="wpsac-ra-config__section">
			<p className="wpsac-ra-config__intro">
				{ __(
					'Leave subject or text empty to use the default one, translated in the language of the site. Placeholders:',
					'wp-simple-access-control'
				) }{ ' ' }
				<code>{ placeholders.join( ' ' ) }</code>
			</p>

			<Card className="wpsac-ra-config__card">
				<CardBody>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'More administrators to notify',
							'wp-simple-access-control'
						) }
						help={ __(
							'Email addresses separated by commas. The site administration email is always notified.',
							'wp-simple-access-control'
						) }
						value={ value?.admin_recipients ?? '' }
						onChange={ ( recipients ) =>
							onChange( {
								...value,
								admin_recipients: recipients,
							} )
						}
					/>
				</CardBody>
			</Card>

			{ Object.entries( defaults ).map( ( [ key, preset ] ) => {
				const template = templates[ key ] ?? {};

				return (
					<Card key={ key } className="wpsac-ra-config__card">
						<CardHeader>
							<strong>{ preset.label }</strong>
						</CardHeader>
						<CardBody>
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Send this email',
									'wp-simple-access-control'
								) }
								checked={ Boolean( template.enabled ) }
								onChange={ ( enabled ) =>
									setTemplate( key, { enabled } )
								}
							/>
							{ template.enabled && (
								<>
									<TextControl
										__nextHasNoMarginBottom
										__next40pxDefaultSize
										label={ __(
											'Subject',
											'wp-simple-access-control'
										) }
										placeholder={ preset.subject }
										value={ template.subject ?? '' }
										onChange={ ( subject ) =>
											setTemplate( key, { subject } )
										}
									/>
									<TextareaControl
										__nextHasNoMarginBottom
										label={ __(
											'Text',
											'wp-simple-access-control'
										) }
										placeholder={ preset.body }
										rows={ 8 }
										value={ template.body ?? '' }
										onChange={ ( body ) =>
											setTemplate( key, { body } )
										}
									/>
								</>
							) }
						</CardBody>
					</Card>
				);
			} ) }
		</div>
	);
}
