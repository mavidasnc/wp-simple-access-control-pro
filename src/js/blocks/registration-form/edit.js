/**
 * Editor del blocco "Registration form".
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	Disabled,
	PanelBody,
	SelectControl,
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
export default function RegistrationFormEdit( { attributes, setAttributes } ) {
	const { userType, showLoginLink, loginPageId } = attributes;
	const userTypes = window.wpsacBlocks?.userTypes ?? [];

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody
					title={ __( 'Settings', 'wp-simple-access-control' ) }
				>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'User type', 'wp-simple-access-control' ) }
						help={ __(
							'The users who register with this form get this user type.',
							'wp-simple-access-control'
						) }
						value={ userType }
						options={ [
							{
								value: '',
								label: __(
									'— Choose —',
									'wp-simple-access-control'
								),
							},
							...userTypes,
						] }
						onChange={ ( value ) =>
							setAttributes( { userType: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Show the "Already have an account?" link',
							'wp-simple-access-control'
						) }
						checked={ showLoginLink }
						onChange={ ( value ) =>
							setAttributes( { showLoginLink: value } )
						}
					/>
					{ showLoginLink && (
						<PageSelect
							label={ __(
								'Login page',
								'wp-simple-access-control'
							) }
							emptyText={ __(
								'— The one in the configuration —',
								'wp-simple-access-control'
							) }
							value={ loginPageId }
							onChange={ ( id ) =>
								setAttributes( { loginPageId: id } )
							}
						/>
					) }
				</PanelBody>
			</InspectorControls>

			<Disabled>
				<ServerSideRender
					block="wpsac/registration-form"
					attributes={ attributes }
				/>
			</Disabled>
		</div>
	);
}
