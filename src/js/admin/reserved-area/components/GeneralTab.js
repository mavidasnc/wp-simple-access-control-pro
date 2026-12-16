/**
 * Scheda "General": privacy e download.
 */
import {
	Card,
	CardBody,
	FormTokenField,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import PageSelect from './PageSelect';
import { settings } from '../utils';

/**
 * Scheda delle impostazioni generali.
 *
 * @param {Object}   props          Props del componente.
 * @param {Object}   props.value    Impostazioni generali.
 * @param {Function} props.onChange Riceve le nuove impostazioni.
 * @return {Element} La scheda.
 */
export default function GeneralTab( { value, onChange } ) {
	const set = ( changes ) => onChange( { ...value, ...changes } );

	return (
		<div className="wpsac-ra-config__section">
			<Card className="wpsac-ra-config__card">
				<CardBody className="wpsac-ra-config__grid">
					<PageSelect
						label={ __(
							'Privacy policy page',
							'wp-simple-access-control'
						) }
						help={ __(
							'Linked from the consent checkbox of the registration forms. Empty: the privacy policy page set in Settings > Privacy.',
							'wp-simple-access-control'
						) }
						value={ value.privacy_page_id }
						onChange={ ( id ) => set( { privacy_page_id: id } ) }
					/>
					<PageSelect
						label={ __( 'Login page', 'wp-simple-access-control' ) }
						help={ __(
							'The page with the "Login form" block. Used in the emails and in the "Already have an account?" link. Empty: wp-login.php.',
							'wp-simple-access-control'
						) }
						value={ value.login_page_id }
						onChange={ ( id ) => set( { login_page_id: id } ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'Download address',
							'wp-simple-access-control'
						) }
						help={ __(
							'First part of the address of protected downloads, for example /reserved-files/123/456/.',
							'wp-simple-access-control'
						) }
						value={ value.download_base }
						onChange={ ( base ) => set( { download_base: base } ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						min={ 1 }
						max={ 2048 }
						label={ __(
							'Maximum size of "Download all" (MB)',
							'wp-simple-access-control'
						) }
						help={
							settings().zipAvailable
								? __(
										'Items whose files exceed this size do not show the button.',
										'wp-simple-access-control'
									)
								: __(
										'The PHP Zip extension is not available on this server: the "Download all" button is hidden.',
										'wp-simple-access-control'
									)
						}
						value={ value.zip_max_mb }
						onChange={ ( size ) =>
							set( { zip_max_mb: parseInt( size, 10 ) || 1 } )
						}
					/>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'File delivery',
							'wp-simple-access-control'
						) }
						value={ value.download_delivery }
						options={ [
							{
								value: 'php',
								label: __(
									'PHP (works everywhere)',
									'wp-simple-access-control'
								),
							},
							{
								value: 'xsendfile',
								label: __(
									'X-Sendfile (Apache with mod_xsendfile)',
									'wp-simple-access-control'
								),
							},
							{
								value: 'xaccel',
								label: __(
									'X-Accel-Redirect (nginx)',
									'wp-simple-access-control'
								),
							},
							{
								value: 'litespeed',
								label: __(
									'X-LiteSpeed-Location (LiteSpeed)',
									'wp-simple-access-control'
								),
							},
						] }
						help={ __(
							'The web server sends large files faster than PHP. Choose it only if the server is configured for it. On LiteSpeed it is needed for files over 2 GB.',
							'wp-simple-access-control'
						) }
						onChange={ ( delivery ) =>
							set( { download_delivery: delivery } )
						}
					/>
					<div>
						<FormTokenField
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __(
								'Additional file types',
								'wp-simple-access-control'
							) }
							value={ value.upload_extensions ?? [] }
							tokenizeOnSpace
							tokenizeOnBlur
							__experimentalShowHowTo={ false }
							saveTransform={ ( token ) =>
								token.trim().replace( /^\.+/, '' ).toLowerCase()
							}
							onChange={ ( extensions ) =>
								set( { upload_extensions: extensions } )
							}
						/>
						<p className="wpsac-ra-config__help">
							{ __(
								'Extensions that WordPress does not accept, for example exe, msi or cab. Press Enter after each one. Only editors and administrators can upload them. File types that the server or the browser could run (php, html, js, svg…) are refused.',
								'wp-simple-access-control'
							) }
						</p>
					</div>
					{ value.download_delivery === 'xaccel' && (
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __(
								'nginx internal location',
								'wp-simple-access-control'
							) }
							help={ __(
								'The "internal" location that points to the protected files folder.',
								'wp-simple-access-control'
							) }
							value={ value.accel_prefix }
							onChange={ ( prefix ) =>
								set( { accel_prefix: prefix } )
							}
						/>
					) }
				</CardBody>
			</Card>
		</div>
	);
}
