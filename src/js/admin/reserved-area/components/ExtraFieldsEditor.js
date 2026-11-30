/**
 * Editor dei campi extra del form di registrazione di una tipologia.
 *
 * I campi base (nome, cognome, email, password, consenso privacy) ci sono sempre
 * e non compaiono qui.
 */
import {
	Button,
	CheckboxControl,
	SelectControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { move, removeAt, settings, slugify, updateAt } from '../utils';

/**
 * Etichette dei tipi di campo.
 *
 * @return {Object} Mappa tipo => etichetta.
 */
function typeLabels() {
	return {
		text: __( 'Text', 'wp-simple-access-control' ),
		textarea: __( 'Paragraph', 'wp-simple-access-control' ),
		email: __( 'Email', 'wp-simple-access-control' ),
		tel: __( 'Phone', 'wp-simple-access-control' ),
		url: __( 'Website', 'wp-simple-access-control' ),
		number: __( 'Number', 'wp-simple-access-control' ),
		select: __( 'Drop-down', 'wp-simple-access-control' ),
		radio: __( 'Radio buttons', 'wp-simple-access-control' ),
		checkbox: __( 'Checkbox', 'wp-simple-access-control' ),
	};
}

/**
 * Editor dei campi extra.
 *
 * @param {Object}   props          Props del componente.
 * @param {Array}    props.value    Campi.
 * @param {Function} props.onChange Riceve il nuovo elenco.
 * @return {Element} L'editor.
 */
export default function ExtraFieldsEditor( { value, onChange } ) {
	const labels = typeLabels();
	const types = settings().fieldTypes ?? Object.keys( labels );
	const withOptions = settings().fieldTypesOptions ?? [ 'select', 'radio' ];

	const add = () =>
		onChange( [
			...value,
			{
				key: '',
				label: '',
				type: 'text',
				options: [],
				required: false,
				show_in_list: false,
				isNew: true,
			},
		] );

	return (
		<div className="wpsac-ra-fields">
			<h3 className="wpsac-ra-fields__title">
				{ __(
					'Extra registration fields',
					'wp-simple-access-control'
				) }
			</h3>
			<p className="wpsac-ra-fields__help">
				{ __(
					'First name, last name, email, password and privacy consent are always asked.',
					'wp-simple-access-control'
				) }
			</p>

			{ value.map( ( field, index ) => {
				const set = ( changes ) =>
					onChange( updateAt( value, index, changes ) );

				return (
					<div className="wpsac-ra-fields__row" key={ index }>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Label', 'wp-simple-access-control' ) }
							value={ field.label }
							onChange={ ( label ) =>
								set(
									field.isNew
										? { label, key: slugify( label, 32 ) }
										: { label }
								)
							}
						/>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Key', 'wp-simple-access-control' ) }
							value={ field.key }
							disabled={ ! field.isNew }
							onChange={ ( key ) =>
								set( { key: slugify( key, 32 ) } )
							}
						/>
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Type', 'wp-simple-access-control' ) }
							value={ field.type }
							options={ types.map( ( type ) => ( {
								value: type,
								label: labels[ type ] ?? type,
							} ) ) }
							onChange={ ( type ) => set( { type } ) }
						/>
						{ withOptions.includes( field.type ) && (
							<TextareaControl
								__nextHasNoMarginBottom
								className="wpsac-ra-fields__options"
								label={ __(
									'Options (one per line)',
									'wp-simple-access-control'
								) }
								value={ ( field.options ?? [] ).join( '\n' ) }
								onChange={ ( text ) =>
									set( { options: text.split( '\n' ) } )
								}
							/>
						) }
						<div className="wpsac-ra-fields__flags">
							<CheckboxControl
								__nextHasNoMarginBottom
								label={ __(
									'Required',
									'wp-simple-access-control'
								) }
								checked={ field.required }
								onChange={ ( required ) => set( { required } ) }
							/>
							<CheckboxControl
								__nextHasNoMarginBottom
								label={ __(
									'Column in the users list',
									'wp-simple-access-control'
								) }
								checked={ field.show_in_list }
								onChange={ ( showInList ) =>
									set( { show_in_list: showInList } )
								}
							/>
						</div>
						<div className="wpsac-ra-fields__actions">
							<Button
								size="small"
								icon="arrow-up-alt2"
								label={ __(
									'Move up',
									'wp-simple-access-control'
								) }
								disabled={ index === 0 }
								onClick={ () =>
									onChange( move( value, index, -1 ) )
								}
							/>
							<Button
								size="small"
								icon="arrow-down-alt2"
								label={ __(
									'Move down',
									'wp-simple-access-control'
								) }
								disabled={ index === value.length - 1 }
								onClick={ () =>
									onChange( move( value, index, 1 ) )
								}
							/>
							<Button
								size="small"
								icon="trash"
								isDestructive
								label={ __(
									'Remove field',
									'wp-simple-access-control'
								) }
								onClick={ () =>
									onChange( removeAt( value, index ) )
								}
							/>
						</div>
					</div>
				);
			} ) }

			<Button variant="link" onClick={ add }>
				{ __( 'Add field', 'wp-simple-access-control' ) }
			</Button>
		</div>
	);
}
