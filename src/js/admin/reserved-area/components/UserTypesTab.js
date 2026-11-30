/**
 * Scheda "User types": elenco delle tipologie utente.
 *
 * Ogni tipologia diventa un ruolo `wpsac_{slug}`; lo slug non si può cambiare
 * dopo il primo salvataggio, perché cambierebbe il ruolo degli utenti già registrati.
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';

import PageSelect from './PageSelect';
import ExtraFieldsEditor from './ExtraFieldsEditor';
import { removeAt, settings, slugify, updateAt } from '../utils';

/**
 * Scheda delle tipologie.
 *
 * Una tipologia salvata che ha utenti non si elimina subito: viene marcata `removed`
 * e l'amministratore sceglie dove spostarne gli utenti (`reassignTo`).
 *
 * @param {Object}   props            Props del componente.
 * @param {Array}    props.value      Tipologie.
 * @param {Object}   props.userCounts Numero di utenti per slug.
 * @param {Function} props.onChange   Riceve il nuovo elenco.
 * @return {Element} La scheda.
 */
export default function UserTypesTab( { value, userCounts, onChange } ) {
	const maxSlug = settings().maxUserTypeSlug ?? 26;

	const add = () =>
		onChange( [
			...value,
			{
				slug: '',
				label: '',
				approval: 'manual',
				thank_you_page_id: 0,
				login_redirect_page_id: 0,
				block_admin: true,
				fields: [],
				isNew: true,
			},
		] );

	return (
		<div className="wpsac-ra-config__section">
			<p className="wpsac-ra-config__intro">
				{ __(
					'Each user type has its own registration form and becomes a WordPress role. The role is assigned when the registration is approved.',
					'wp-simple-access-control'
				) }
			</p>

			{ value.map( ( type, index ) => {
				const set = ( changes ) =>
					onChange( updateAt( value, index, changes ) );
				const users = userCounts?.[ type.slug ] ?? 0;

				// Tipologia con utenti: resta in elenco come "da rimuovere" finché non si sceglie dove spostarli.
				if ( type.removed ) {
					const targets = value.filter(
						( other ) =>
							! other.removed && ! other.isNew && other.slug
					);

					return (
						<Card
							key={ type.slug }
							className="wpsac-ra-config__card"
						>
							<CardBody className="wpsac-ra-config__removed">
								<p>
									{ sprintf(
										/* translators: 1: user type name, 2: number of users. */
										_n(
											'"%1$s" will be removed when you save. Move its %2$d user to:',
											'"%1$s" will be removed when you save. Move its %2$d users to:',
											users,
											'wp-simple-access-control'
										),
										type.label,
										users
									) }
								</p>
								<SelectControl
									__nextHasNoMarginBottom
									__next40pxDefaultSize
									label={ __(
										'Destination user type',
										'wp-simple-access-control'
									) }
									hideLabelFromVision
									value={ type.reassignTo ?? '' }
									options={ [
										{
											value: '',
											label: __(
												'— Choose —',
												'wp-simple-access-control'
											),
										},
										...targets.map( ( other ) => ( {
											value: other.slug,
											label: other.label,
										} ) ),
									] }
									onChange={ ( reassignTo ) =>
										set( { reassignTo } )
									}
								/>
								<Button
									variant="link"
									onClick={ () =>
										set( {
											removed: false,
											reassignTo: undefined,
										} )
									}
								>
									{ __( 'Undo', 'wp-simple-access-control' ) }
								</Button>
							</CardBody>
						</Card>
					);
				}

				return (
					<Card
						key={ type.isNew ? `new-${ index }` : type.slug }
						className="wpsac-ra-config__card"
					>
						<CardHeader>
							<strong>
								{ type.label ||
									__(
										'New user type',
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
									'Name',
									'wp-simple-access-control'
								) }
								value={ type.label }
								onChange={ ( label ) =>
									set(
										type.isNew
											? {
													label,
													slug: slugify(
														label,
														maxSlug
													),
												}
											: { label }
									)
								}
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
												'The slug cannot be changed: it identifies the role of the registered users.',
												'wp-simple-access-control'
											)
								}
								onChange={ ( slug ) =>
									set( { slug: slugify( slug, maxSlug ) } )
								}
							/>
							<SelectControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'Approval',
									'wp-simple-access-control'
								) }
								value={ type.approval }
								options={ [
									{
										value: 'manual',
										label: __(
											'Manual: an administrator approves each registration',
											'wp-simple-access-control'
										),
									},
									{
										value: 'auto',
										label: __(
											'Automatic: the account is active right away',
											'wp-simple-access-control'
										),
									},
								] }
								onChange={ ( approval ) => set( { approval } ) }
							/>
							<PageSelect
								label={ __(
									'Thank-you page',
									'wp-simple-access-control'
								) }
								help={ __(
									'Shown after the registration form is sent.',
									'wp-simple-access-control'
								) }
								emptyText={ __(
									'— Stay on the form page —',
									'wp-simple-access-control'
								) }
								value={ type.thank_you_page_id }
								onChange={ ( id ) =>
									set( { thank_you_page_id: id } )
								}
							/>
							<PageSelect
								label={ __(
									'Page after login',
									'wp-simple-access-control'
								) }
								help={ __(
									'Used by the login block when it redirects by user type.',
									'wp-simple-access-control'
								) }
								emptyText={ __(
									'— Page where the user logged in —',
									'wp-simple-access-control'
								) }
								value={ type.login_redirect_page_id }
								onChange={ ( id ) =>
									set( { login_redirect_page_id: id } )
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Keep these users out of the dashboard',
									'wp-simple-access-control'
								) }
								help={ __(
									'They are redirected from wp-admin to the site and do not see the admin bar.',
									'wp-simple-access-control'
								) }
								checked={ type.block_admin }
								onChange={ ( blockAdmin ) =>
									set( { block_admin: blockAdmin } )
								}
							/>
						</CardBody>
						<CardBody>
							<ExtraFieldsEditor
								value={ type.fields }
								onChange={ ( fields ) => set( { fields } ) }
							/>
						</CardBody>
						<CardBody className="wpsac-ra-config__card-actions">
							<Button
								variant="secondary"
								isDestructive
								onClick={ () =>
									users > 0 && ! type.isNew
										? set( { removed: true } )
										: onChange( removeAt( value, index ) )
								}
							>
								{ __(
									'Remove user type',
									'wp-simple-access-control'
								) }
							</Button>
							{ users > 0 && (
								<span className="wpsac-ra-config__help">
									{ sprintf(
										/* translators: %d: number of users. */
										_n(
											'%d user',
											'%d users',
											users,
											'wp-simple-access-control'
										),
										users
									) }
								</span>
							) }
						</CardBody>
					</Card>
				);
			} ) }

			<Button variant="secondary" onClick={ add }>
				{ __( 'Add user type', 'wp-simple-access-control' ) }
			</Button>
		</div>
	);
}
