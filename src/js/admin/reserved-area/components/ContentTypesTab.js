/**
 * Scheda "Content types": elenco dei tipi di contenuto riservati.
 *
 * Ogni tipo diventa un custom post type `wpsac_{slug}` sotto il menu "Reserved area".
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { removeAt, settings, slugify, updateAt } from '../utils';

/**
 * Etichette dei campi attivabili.
 *
 * @return {Object} Mappa campo => [etichetta, aiuto].
 */
function fieldLabels() {
	return {
		file: [
			__( 'Single file', 'wp-simple-access-control' ),
			__(
				'One protected file to download (PDF, ZIP, DWG…).',
				'wp-simple-access-control'
			),
		],
		files: [
			__( 'Multiple files', 'wp-simple-access-control' ),
			__(
				'A list of protected files, with a "Download all" ZIP button.',
				'wp-simple-access-control'
			),
		],
		video: [
			__( 'Video', 'wp-simple-access-control' ),
			__(
				'A YouTube or Vimeo link, or an uploaded video.',
				'wp-simple-access-control'
			),
		],
		description: [
			__( 'Description', 'wp-simple-access-control' ),
			__(
				'Text written in the block editor.',
				'wp-simple-access-control'
			),
		],
		taxonomy: [
			__( 'Categories', 'wp-simple-access-control' ),
			__(
				'Categories to group the items and filter the grid.',
				'wp-simple-access-control'
			),
		],
	};
}

/**
 * Scheda dei tipi di contenuto.
 *
 * @param {Object}   props           Props del componente.
 * @param {Array}    props.value     Tipi di contenuto.
 * @param {Array}    props.userTypes Tipologie utente (per la visibilità predefinita).
 * @param {Function} props.onChange  Riceve il nuovo elenco.
 * @return {Element} La scheda.
 */
export default function ContentTypesTab( { value, userTypes, onChange } ) {
	const maxSlug = settings().maxContentTypeSlug ?? 14;
	const labels = fieldLabels();
	const savedUserTypes = userTypes.filter( ( type ) => type.slug );

	const add = () =>
		onChange( [
			...value,
			{
				slug: '',
				singular: '',
				plural: '',
				rewrite_slug: '',
				icon: 'dashicons-media-document',
				fields: {
					file: true,
					files: false,
					video: false,
					description: false,
					taxonomy: false,
				},
				default_user_types: [],
				isNew: true,
			},
		] );

	return (
		<div className="wpsac-ra-config__section">
			<p className="wpsac-ra-config__intro">
				{ __(
					'Each content type gets its own menu entry under "Reserved area". Title and featured image are always available.',
					'wp-simple-access-control'
				) }
			</p>

			{ value.map( ( type, index ) => {
				const set = ( changes ) =>
					onChange( updateAt( value, index, changes ) );
				const defaults = type.default_user_types ?? [];

				return (
					<Card
						key={ type.isNew ? `new-${ index }` : type.slug }
						className="wpsac-ra-config__card"
					>
						<CardHeader>
							<strong>
								<span
									className={ `dashicons ${ type.icon } wpsac-ra-config__icon` }
									aria-hidden="true"
								/>
								{ type.plural ||
									__(
										'New content type',
										'wp-simple-access-control'
									) }
							</strong>
							{ ! type.isNew && (
								<code>{ `wpsac_${ type.slug }` }</code>
							) }
						</CardHeader>
						<CardBody className="wpsac-ra-config__grid">
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'Plural name',
									'wp-simple-access-control'
								) }
								value={ type.plural }
								onChange={ ( plural ) =>
									set(
										type.isNew
											? {
													plural,
													slug: slugify(
														plural,
														maxSlug
													),
												}
											: { plural }
									)
								}
							/>
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'Singular name',
									'wp-simple-access-control'
								) }
								value={ type.singular }
								onChange={ ( singular ) => set( { singular } ) }
							/>
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'Slug',
									'wp-simple-access-control'
								) }
								value={ type.slug }
								disabled={ ! type.isNew }
								maxLength={ maxSlug }
								help={
									type.isNew
										? sprintf(
												/* translators: %d: maximum number of characters. */
												__(
													'Up to %d characters. It cannot be changed later.',
													'wp-simple-access-control'
												),
												maxSlug
											)
										: __(
												'The slug cannot be changed: it identifies the stored items.',
												'wp-simple-access-control'
											)
								}
								onChange={ ( slug ) =>
									set( { slug: slugify( slug, maxSlug ) } )
								}
							/>
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'URL slug',
									'wp-simple-access-control'
								) }
								value={ type.rewrite_slug }
								help={ __(
									'Used in the address of each item. Leave empty to use the slug.',
									'wp-simple-access-control'
								) }
								onChange={ ( rewrite ) =>
									set( { rewrite_slug: rewrite } )
								}
							/>
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'Menu icon',
									'wp-simple-access-control'
								) }
								value={ type.icon }
								help={ __(
									'A Dashicons class, for example dashicons-media-document.',
									'wp-simple-access-control'
								) }
								onChange={ ( icon ) => set( { icon } ) }
							/>
						</CardBody>
						<CardBody>
							<h3 className="wpsac-ra-config__subtitle">
								{ __( 'Fields', 'wp-simple-access-control' ) }
							</h3>
							{ Object.entries( labels ).map(
								( [ key, [ label, help ] ] ) => (
									<ToggleControl
										__nextHasNoMarginBottom
										key={ key }
										label={ label }
										help={ help }
										checked={ Boolean(
											type.fields?.[ key ]
										) }
										onChange={ ( checked ) =>
											set( {
												fields: {
													...type.fields,
													[ key ]: checked,
												},
											} )
										}
									/>
								)
							) }
						</CardBody>
						<CardBody>
							<h3 className="wpsac-ra-config__subtitle">
								{ __(
									'Visible by default to',
									'wp-simple-access-control'
								) }
							</h3>
							<p className="wpsac-ra-config__help">
								{ __(
									'Nothing selected: every user type. A single item can override this from its editor sidebar.',
									'wp-simple-access-control'
								) }
							</p>
							{ savedUserTypes.length === 0 && (
								<p className="wpsac-ra-config__help">
									{ __(
										'Add a user type first.',
										'wp-simple-access-control'
									) }
								</p>
							) }
							{ savedUserTypes.map( ( userType ) => (
								<CheckboxControl
									__nextHasNoMarginBottom
									key={ userType.slug }
									label={ userType.label || userType.slug }
									checked={ defaults.includes(
										userType.slug
									) }
									onChange={ ( checked ) =>
										set( {
											default_user_types: checked
												? [ ...defaults, userType.slug ]
												: defaults.filter(
														( slug ) =>
															slug !==
															userType.slug
													),
										} )
									}
								/>
							) ) }
						</CardBody>
						<CardBody className="wpsac-ra-config__card-actions">
							<Button
								variant="secondary"
								isDestructive
								onClick={ () =>
									onChange( removeAt( value, index ) )
								}
							>
								{ __(
									'Remove content type',
									'wp-simple-access-control'
								) }
							</Button>
							<span className="wpsac-ra-config__help">
								{ __(
									'Removing a content type hides its items but does not delete them.',
									'wp-simple-access-control'
								) }
							</span>
						</CardBody>
					</Card>
				);
			} ) }

			<Button variant="secondary" onClick={ add }>
				{ __( 'Add content type', 'wp-simple-access-control' ) }
			</Button>
		</div>
	);
}
