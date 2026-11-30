/**
 * Editor del blocco "Reserved area dashboard".
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	Button,
	Disabled,
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';

import PageSelect from '../../admin/reserved-area/components/PageSelect';

/**
 * Impostazioni del blocco e anteprima generata dal server.
 *
 * @param {Object}   props               Props del blocco.
 * @param {Object}   props.attributes    Attributi.
 * @param {Function} props.setAttributes Aggiorna gli attributi.
 * @return {Element} L'editor del blocco.
 */
export default function AreaDashboardEdit( { attributes, setAttributes } ) {
	const { sections, layout, showCounts } = attributes;
	const contentTypes = window.wpsacBlocks?.contentTypes ?? [];

	/**
	 * Aggiorna una sezione.
	 *
	 * @param {number} index   Posizione.
	 * @param {Object} changes Proprietà da modificare.
	 */
	const setSection = ( index, changes ) =>
		setAttributes( {
			sections: sections.map( ( section, position ) =>
				position === index ? { ...section, ...changes } : section
			),
		} );

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody
					title={ __( 'Settings', 'wp-simple-access-control' ) }
				>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Layout', 'wp-simple-access-control' ) }
						value={ layout }
						options={ [
							{
								value: 'cards',
								label: __(
									'Cards',
									'wp-simple-access-control'
								),
							},
							{
								value: 'list',
								label: __( 'List', 'wp-simple-access-control' ),
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { layout: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Show the number of items',
							'wp-simple-access-control'
						) }
						checked={ showCounts }
						onChange={ ( value ) =>
							setAttributes( { showCounts: value } )
						}
					/>
				</PanelBody>
				<PanelBody
					title={ __( 'Sections', 'wp-simple-access-control' ) }
				>
					<p>
						{ __(
							'No section: every content type is listed, without links. Each user sees only the sections with contents they can access.',
							'wp-simple-access-control'
						) }
					</p>
					{ sections.map( ( section, index ) => (
						<div key={ index } className="wpsac-panel__group">
							<SelectControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'Content type',
									'wp-simple-access-control'
								) }
								value={ section.contentType ?? '' }
								options={ [
									{
										value: '',
										label: __(
											'— Choose —',
											'wp-simple-access-control'
										),
									},
									...contentTypes.map(
										( { value, label } ) => ( {
											value,
											label,
										} )
									),
								] }
								onChange={ ( value ) =>
									setSection( index, { contentType: value } )
								}
							/>
							<PageSelect
								label={ __(
									'Page of the section',
									'wp-simple-access-control'
								) }
								value={ section.pageId ?? 0 }
								onChange={ ( id ) =>
									setSection( index, { pageId: id } )
								}
							/>
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'Label (optional)',
									'wp-simple-access-control'
								) }
								value={ section.label ?? '' }
								onChange={ ( value ) =>
									setSection( index, { label: value } )
								}
							/>
							<Button
								variant="link"
								isDestructive
								onClick={ () =>
									setAttributes( {
										sections: sections.filter(
											( item, position ) =>
												position !== index
										),
									} )
								}
							>
								{ __(
									'Remove section',
									'wp-simple-access-control'
								) }
							</Button>
						</div>
					) ) }
					<Button
						variant="secondary"
						onClick={ () =>
							setAttributes( {
								sections: [
									...sections,
									{ contentType: '', pageId: 0, label: '' },
								],
							} )
						}
					>
						{ __( 'Add section', 'wp-simple-access-control' ) }
					</Button>
				</PanelBody>
			</InspectorControls>

			<Disabled>
				<ServerSideRender
					block="wpsac/area-dashboard"
					attributes={ attributes }
				/>
			</Disabled>
		</div>
	);
}
