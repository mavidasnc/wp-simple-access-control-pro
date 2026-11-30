/**
 * Pannello "Files" degli elementi riservati.
 *
 * Responsabilità: scegliere dalla Media Library i file da scaricare e il video
 * dell'elemento, scrivendo i meta `_wpsac_file`, `_wpsac_files` e `_wpsac_video`.
 * Al salvataggio il server sposta i file scelti nella cartella protetta.
 *
 * Compare solo per i tipi dell'area riservata e mostra i campi attivi per il tipo
 * (`window.wpsacEditor.reservedTypes[postType].fields`).
 */
import * as editor from '@wordpress/editor';
import * as editPost from '@wordpress/edit-post';
import { useSelect } from '@wordpress/data';
import { useEntityProp, store as coreStore } from '@wordpress/core-data';
import { MediaUpload, MediaUploadCheck } from '@wordpress/block-editor';
import { Button, SelectControl, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const PluginDocumentSettingPanel =
	editor.PluginDocumentSettingPanel ?? editPost.PluginDocumentSettingPanel;

/**
 * Elenco dei file scelti, con il nome letto dalla Media Library.
 *
 * @param {Object}   props          Props del componente.
 * @param {number[]} props.ids      ID degli allegati.
 * @param {Function} props.onRemove Riceve l'ID da togliere.
 * @return {Element|null} L'elenco.
 */
function FileList( { ids, onRemove } ) {
	const media = useSelect(
		( select ) =>
			ids.map( ( id ) =>
				select( coreStore ).getMedia( id, { context: 'view' } )
			),
		[ ids ]
	);

	if ( ! ids.length ) {
		return null;
	}

	return (
		<ul className="wpsac-panel__files">
			{ ids.map( ( id, index ) => (
				<li key={ id } className="wpsac-panel__file">
					<span className="wpsac-panel__file-name">
						{ media[ index ]?.title?.rendered ||
							media[ index ]?.source_url?.split( '/' ).pop() ||
							`#${ id }` }
					</span>
					<Button
						size="small"
						icon="no-alt"
						isDestructive
						label={ __( 'Remove', 'wp-simple-access-control' ) }
						onClick={ () => onRemove( id ) }
					/>
				</li>
			) ) }
		</ul>
	);
}

/**
 * Contenuto del pannello.
 *
 * @param {Object} props          Props del componente.
 * @param {string} props.postType Post type dell'elemento.
 * @param {Object} props.fields   Campi attivi del tipo.
 * @return {Element} Il pannello.
 */
function ReservedFieldsContent( { postType, fields } ) {
	const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );
	const updateMeta = ( key, value ) => setMeta( { ...meta, [ key ]: value } );

	const file = meta?._wpsac_file ?? 0;
	const files = meta?._wpsac_files ?? [];
	const video = meta?._wpsac_video ?? {
		source: 'youtube',
		url: '',
		attachment_id: 0,
	};

	return (
		<PluginDocumentSettingPanel
			name="wpsac-reserved-files"
			title={ __( 'Files', 'wp-simple-access-control' ) }
			className="wpsac-panel"
		>
			<p className="wpsac-panel__help">
				{ __(
					'The chosen files are moved to a protected folder when you save: they can be downloaded only by the users who can see this item.',
					'wp-simple-access-control'
				) }
			</p>

			<MediaUploadCheck>
				{ fields.file && (
					<div className="wpsac-panel__group">
						<strong>
							{ __( 'File', 'wp-simple-access-control' ) }
						</strong>
						<FileList
							ids={ file ? [ file ] : [] }
							onRemove={ () => updateMeta( '_wpsac_file', 0 ) }
						/>
						<MediaUpload
							onSelect={ ( item ) =>
								updateMeta( '_wpsac_file', item.id )
							}
							value={ file }
							render={ ( { open } ) => (
								<Button variant="secondary" onClick={ open }>
									{ file
										? __(
												'Replace file',
												'wp-simple-access-control'
											)
										: __(
												'Choose file',
												'wp-simple-access-control'
											) }
								</Button>
							) }
						/>
					</div>
				) }

				{ fields.files && (
					<div className="wpsac-panel__group">
						<strong>
							{ __( 'Files', 'wp-simple-access-control' ) }
						</strong>
						<FileList
							ids={ files }
							onRemove={ ( id ) =>
								updateMeta(
									'_wpsac_files',
									files.filter( ( other ) => other !== id )
								)
							}
						/>
						<MediaUpload
							multiple
							onSelect={ ( items ) =>
								updateMeta( '_wpsac_files', [
									...new Set( [
										...files,
										...items.map( ( item ) => item.id ),
									] ),
								] )
							}
							render={ ( { open } ) => (
								<Button variant="secondary" onClick={ open }>
									{ __(
										'Add files',
										'wp-simple-access-control'
									) }
								</Button>
							) }
						/>
					</div>
				) }

				{ fields.video && (
					<div className="wpsac-panel__group">
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Video', 'wp-simple-access-control' ) }
							value={ video.source }
							options={ [
								{ value: 'youtube', label: 'YouTube' },
								{ value: 'vimeo', label: 'Vimeo' },
								{
									value: 'upload',
									label: __(
										'Uploaded video',
										'wp-simple-access-control'
									),
								},
							] }
							onChange={ ( source ) =>
								updateMeta( '_wpsac_video', {
									source,
									url: '',
									attachment_id: 0,
								} )
							}
						/>
						{ video.source === 'upload' ? (
							<>
								<FileList
									ids={
										video.attachment_id
											? [ video.attachment_id ]
											: []
									}
									onRemove={ () =>
										updateMeta( '_wpsac_video', {
											...video,
											attachment_id: 0,
										} )
									}
								/>
								<MediaUpload
									allowedTypes={ [ 'video' ] }
									onSelect={ ( item ) =>
										updateMeta( '_wpsac_video', {
											...video,
											attachment_id: item.id,
										} )
									}
									render={ ( { open } ) => (
										<Button
											variant="secondary"
											onClick={ open }
										>
											{ __(
												'Choose video',
												'wp-simple-access-control'
											) }
										</Button>
									) }
								/>
							</>
						) : (
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								type="url"
								label={ __(
									'Video address',
									'wp-simple-access-control'
								) }
								value={ video.url }
								onChange={ ( url ) =>
									updateMeta( '_wpsac_video', {
										...video,
										url,
									} )
								}
							/>
						) }
					</div>
				) }
			</MediaUploadCheck>
		</PluginDocumentSettingPanel>
	);
}

/**
 * Pannello esterno: solo per i tipi riservati con almeno un campo file o video.
 *
 * @return {Element|null} Il pannello, oppure null.
 */
export default function ReservedFieldsPanel() {
	const postType = useSelect(
		( select ) => select( editor.store ).getCurrentPostType(),
		[]
	);

	const fields = window.wpsacEditor?.reservedTypes?.[ postType ]?.fields;

	if ( ! fields || ! ( fields.file || fields.files || fields.video ) ) {
		return null;
	}

	return <ReservedFieldsContent postType={ postType } fields={ fields } />;
}
