/**
 * Editor del blocco "My account".
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { Disabled, PanelBody, ToggleControl } from '@wordpress/components';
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
export default function MyAccountEdit( { attributes, setAttributes } ) {
	const sections = [
		[ 'showProfile', __( 'Profile', 'wp-simple-access-control' ) ],
		[ 'showPassword', __( 'Change password', 'wp-simple-access-control' ) ],
		[
			'showDelete',
			__( 'Delete account', 'wp-simple-access-control' ),
			__(
				'Not shown to administrators and editors, who manage their account from the dashboard.',
				'wp-simple-access-control'
			),
		],
	];

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody
					title={ __( 'Sections', 'wp-simple-access-control' ) }
				>
					{ sections.map( ( [ name, label, help ] ) => (
						<ToggleControl
							__nextHasNoMarginBottom
							key={ name }
							label={ label }
							help={ help }
							checked={ Boolean( attributes[ name ] ) }
							onChange={ ( value ) =>
								setAttributes( { [ name ]: value } )
							}
						/>
					) ) }
				</PanelBody>
			</InspectorControls>

			<Disabled>
				<ServerSideRender
					block="wpsac/my-account"
					attributes={ attributes }
				/>
			</Disabled>
		</div>
	);
}
