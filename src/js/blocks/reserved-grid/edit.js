/**
 * Editor del blocco "Reserved content grid".
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	Disabled,
	PanelBody,
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';

/**
 * Impostazioni del blocco e anteprima generata dal server.
 *
 * @param {Object}   props               Props del blocco.
 * @param {Object}   props.attributes    Attributi.
 * @param {Function} props.setAttributes Aggiorna gli attributi.
 * @return {Element} L'editor del blocco.
 */
export default function ReservedGridEdit( { attributes, setAttributes } ) {
	const contentTypes = window.wpsacBlocks?.contentTypes ?? [];
	const current = contentTypes.find(
		( type ) => type.value === attributes.contentType
	);
	const fields = current?.fields ?? {};

	/**
	 * Interruttore legato a un attributo booleano.
	 *
	 * @param {string} name  Attributo.
	 * @param {string} label Etichetta.
	 * @return {Element} Il controllo.
	 */
	const toggle = ( name, label ) => (
		<ToggleControl
			__nextHasNoMarginBottom
			label={ label }
			checked={ Boolean( attributes[ name ] ) }
			onChange={ ( value ) => setAttributes( { [ name ]: value } ) }
		/>
	);

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody
					title={ __( 'Content', 'wp-simple-access-control' ) }
				>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'Content type',
							'wp-simple-access-control'
						) }
						value={ attributes.contentType }
						options={ [
							{
								value: '',
								label: __(
									'— Choose —',
									'wp-simple-access-control'
								),
							},
							...contentTypes.map( ( { value, label } ) => ( {
								value,
								label,
							} ) ),
						] }
						onChange={ ( value ) =>
							setAttributes( { contentType: value } )
						}
					/>
					<RangeControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Columns', 'wp-simple-access-control' ) }
						min={ 1 }
						max={ 6 }
						value={ attributes.columns }
						onChange={ ( value ) =>
							setAttributes( { columns: value } )
						}
					/>
					<RangeControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'Items per page',
							'wp-simple-access-control'
						) }
						min={ 1 }
						max={ 100 }
						value={ attributes.perPage }
						onChange={ ( value ) =>
							setAttributes( { perPage: value } )
						}
					/>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Order by', 'wp-simple-access-control' ) }
						value={ `${ attributes.orderBy }/${ attributes.order }` }
						options={ [
							{
								value: 'date/desc',
								label: __(
									'Newest first',
									'wp-simple-access-control'
								),
							},
							{
								value: 'date/asc',
								label: __(
									'Oldest first',
									'wp-simple-access-control'
								),
							},
							{
								value: 'title/asc',
								label: __(
									'Title A-Z',
									'wp-simple-access-control'
								),
							},
							{
								value: 'menu_order/asc',
								label: __(
									'Manual order',
									'wp-simple-access-control'
								),
							},
						] }
						onChange={ ( value ) => {
							const [ orderBy, order ] = value.split( '/' );
							setAttributes( { orderBy, order } );
						} }
					/>
				</PanelBody>
				<PanelBody title={ __( 'Card', 'wp-simple-access-control' ) }>
					{ fields.taxonomy &&
						toggle(
							'showFilters',
							__( 'Category filter', 'wp-simple-access-control' )
						) }
					{ fields.description &&
						toggle(
							'showDescription',
							__( 'Description', 'wp-simple-access-control' )
						) }
					{ ( fields.file || fields.files ) &&
						toggle(
							'showDownload',
							__( 'Download links', 'wp-simple-access-control' )
						) }
					{ fields.files &&
						toggle(
							'showDownloadAll',
							__(
								'"Download all" button',
								'wp-simple-access-control'
							)
						) }
					{ fields.video &&
						toggle(
							'showVideo',
							__( 'Video', 'wp-simple-access-control' )
						) }
				</PanelBody>
				<PanelBody
					title={ __( 'Messages', 'wp-simple-access-control' ) }
					initialOpen={ false }
				>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'When there is nothing to show',
							'wp-simple-access-control'
						) }
						value={ attributes.emptyMessage }
						onChange={ ( value ) =>
							setAttributes( { emptyMessage: value } )
						}
					/>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'Visitors not logged in see',
							'wp-simple-access-control'
						) }
						value={ attributes.guestFallback }
						options={ [
							{
								value: 'login',
								label: __(
									'The login form',
									'wp-simple-access-control'
								),
							},
							{
								value: 'message',
								label: __(
									'A message',
									'wp-simple-access-control'
								),
							},
							{
								value: 'nothing',
								label: __(
									'Nothing',
									'wp-simple-access-control'
								),
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { guestFallback: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<Disabled>
				<ServerSideRender
					block="wpsac/reserved-grid"
					attributes={ attributes }
				/>
			</Disabled>
		</div>
	);
}
