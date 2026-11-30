/**
 * Editor del blocco "Login form".
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	Disabled,
	PanelBody,
	SelectControl,
	TextareaControl,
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
export default function LoginFormEdit( { attributes, setAttributes } ) {
	const {
		redirect,
		redirectPageId,
		showRegisterLink,
		registerPageId,
		message,
	} = attributes;

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody
					title={ __( 'Settings', 'wp-simple-access-control' ) }
				>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'After login',
							'wp-simple-access-control'
						) }
						value={ redirect }
						options={ [
							{
								value: 'current',
								label: __(
									'Stay on this page',
									'wp-simple-access-control'
								),
							},
							{
								value: 'user_type',
								label: __(
									'Go to the page of the user type',
									'wp-simple-access-control'
								),
							},
							{
								value: 'page',
								label: __(
									'Go to a page',
									'wp-simple-access-control'
								),
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { redirect: value } )
						}
					/>
					{ redirect === 'page' && (
						<PageSelect
							label={ __( 'Page', 'wp-simple-access-control' ) }
							value={ redirectPageId }
							onChange={ ( id ) =>
								setAttributes( { redirectPageId: id } )
							}
						/>
					) }
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __(
							'Message above the form',
							'wp-simple-access-control'
						) }
						value={ message }
						onChange={ ( value ) =>
							setAttributes( { message: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Show a "Register" link',
							'wp-simple-access-control'
						) }
						checked={ showRegisterLink }
						onChange={ ( value ) =>
							setAttributes( { showRegisterLink: value } )
						}
					/>
					{ showRegisterLink && (
						<PageSelect
							label={ __(
								'Registration page',
								'wp-simple-access-control'
							) }
							value={ registerPageId }
							onChange={ ( id ) =>
								setAttributes( { registerPageId: id } )
							}
						/>
					) }
				</PanelBody>
			</InspectorControls>

			<Disabled>
				<ServerSideRender
					block="wpsac/login-form"
					attributes={ attributes }
				/>
			</Disabled>
		</div>
	);
}
