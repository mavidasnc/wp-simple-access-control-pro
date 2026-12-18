<?php
/**
 * Dati di un elemento riservato pronti per i template.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Content;

use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Download\DownloadEndpoint;

/**
 * Prepara titolo, immagine, descrizione, file e video di un elemento, nella forma usata
 * dai template della griglia e della pagina dell'elemento.
 *
 * Non controlla i permessi: chi lo chiama mostra solo elementi che l'utente può vedere
 * (e l'endpoint di download ricontrolla comunque a ogni file).
 */
class ItemPresenter {

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Endpoint di download.
	 *
	 * @var DownloadEndpoint
	 */
	private DownloadEndpoint $downloads;

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository $config    Configurazione dell'area riservata.
	 * @param DownloadEndpoint $downloads Endpoint di download.
	 */
	public function __construct( ConfigRepository $config, DownloadEndpoint $downloads ) {
		$this->config    = $config;
		$this->downloads = $downloads;
	}

	/**
	 * Dati di un elemento.
	 *
	 * @param \WP_Post $post    Elemento.
	 * @param string   $context `card` (griglia, descrizione breve) oppure `single` (pagina dell'elemento).
	 * @return array<string,mixed>
	 */
	public function present( \WP_Post $post, string $context = 'card' ): array {
		$type = $this->config->content_type_for_post_type( $post->post_type );

		$data = array(
			'id'          => $post->ID,
			'title'       => get_the_title( $post ),
			'url'         => (string) get_permalink( $post ),
			'image'       => 'card' === $context ? get_the_post_thumbnail( $post, 'medium_large', array( 'loading' => 'lazy' ) ) : '',
			'description' => '',
			'downloads'   => array(),
			'zip_url'     => '',
			'video'       => null,
			'terms'       => array(),
		);

		if ( null === $type ) {
			return $data;
		}

		if ( 'card' === $context && $type->has_field( 'description' ) ) {
			$text                = '' !== $post->post_excerpt ? $post->post_excerpt : wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $post->post_content ) ) );
			$data['description'] = wp_trim_words( $text, 25 );
		}

		if ( $type->has_field( 'file' ) || $type->has_field( 'files' ) ) {
			foreach ( ItemMeta::downloads( $post->ID ) as $attachment_id ) {
				$path = get_attached_file( $attachment_id );

				if ( ! is_string( $path ) || ! is_readable( $path ) ) {
					continue;
				}

				$name = get_the_title( $attachment_id );
				$ext  = strtoupper( (string) pathinfo( $path, PATHINFO_EXTENSION ) );

				$data['downloads'][] = array(
					'url'   => $this->downloads->url( $post->ID, $attachment_id ),
					'name'  => $name,
					// Nella card un file con lo stesso nome dell'elemento ripeterebbe il titolo.
					'label' => self::same_text( $name, $data['title'] ) ? __( 'Download', 'wp-simple-access-control' ) : $name,
					'file'  => wp_basename( $path ),
					'size'  => (string) size_format( (int) filesize( $path ) ),
					'ext'   => $ext,
					'icon'  => self::icon_for( $ext ),
				);
			}

			if ( $type->has_field( 'files' ) && $this->downloads->zip_allowed( $post->ID ) ) {
				$data['zip_url'] = $this->downloads->url( $post->ID, DownloadEndpoint::ALL );
			}
		}

		if ( $type->has_field( 'video' ) ) {
			$data['video'] = $this->video( $post->ID );
		}

		if ( $type->has_field( 'taxonomy' ) ) {
			$terms = get_the_terms( $post, $type->taxonomy() );
			$names = is_array( $terms ) ? wp_list_pluck( $terms, 'name' ) : array();

			// Una categoria che si chiama come l'elemento non aggiunge informazioni.
			$data['terms'] = array_values(
				array_filter(
					$names,
					static fn( $name ): bool => ! self::same_text( (string) $name, $data['title'] )
				)
			);
		}

		return $data;
	}

	/**
	 * Dashicon per l'estensione di un file.
	 *
	 * @param string $ext Estensione (maiuscola o minuscola, senza punto).
	 * @return string Classe dashicons.
	 */
	public static function icon_for( string $ext ): string {
		$groups = array(
			'dashicons-media-archive'     => array( 'zip', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'cab' ),
			'dashicons-pdf'               => array( 'pdf' ),
			'dashicons-media-document'    => array( 'doc', 'docx', 'odt', 'rtf', 'pages' ),
			'dashicons-media-text'        => array( 'txt', 'md', 'log', 'ini', 'inf', 'xml', 'json' ),
			'dashicons-media-spreadsheet' => array( 'xls', 'xlsx', 'ods', 'csv', 'numbers' ),
			'dashicons-media-interactive' => array( 'ppt', 'pptx', 'odp', 'key' ),
			'dashicons-format-image'      => array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'tif', 'tiff' ),
			'dashicons-media-video'       => array( 'mp4', 'm4v', 'mov', 'avi', 'webm', 'mkv' ),
			'dashicons-media-audio'       => array( 'mp3', 'wav', 'ogg', 'm4a', 'flac' ),
			'dashicons-desktop'           => array( 'exe', 'msi', 'msu', 'dmg', 'pkg', 'apk' ),
		);

		$ext = strtolower( $ext );

		foreach ( $groups as $icon => $extensions ) {
			if ( in_array( $ext, $extensions, true ) ) {
				return $icon;
			}
		}

		return 'dashicons-media-default';
	}

	/**
	 * Due testi uguali a meno di maiuscole, spazi ai lati ed entità HTML.
	 *
	 * I titoli arrivano da get_the_title() (`&#038;`), i nomi dei termini dal database
	 * (`&amp;`): si confrontano decodificati.
	 *
	 * @param string $a Primo testo.
	 * @param string $b Secondo testo.
	 * @return bool
	 */
	private static function same_text( string $a, string $b ): bool {
		$normalize = static fn( string $text ): string => mb_strtolower( trim( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );

		return '' !== $normalize( $a ) && $normalize( $a ) === $normalize( $b );
	}

	/**
	 * Video dell'elemento: embed (YouTube/Vimeo) o file protetto.
	 *
	 * @param int $post_id ID dell'elemento.
	 * @return array{type: string, html: string, src: string, mime: string}|null
	 */
	private function video( int $post_id ): ?array {
		$video = ItemMeta::video( $post_id );

		if ( 'upload' === $video['source'] ) {
			if ( $video['attachment_id'] <= 0 ) {
				return null;
			}

			return array(
				'type' => 'file',
				'html' => '',
				'src'  => $this->downloads->url( $post_id, $video['attachment_id'], true ),
				'mime' => (string) get_post_mime_type( $video['attachment_id'] ),
			);
		}

		if ( '' === $video['url'] ) {
			return null;
		}

		// L'HTML arriva dai provider oEmbed registrati in WordPress (YouTube, Vimeo).
		$html = wp_oembed_get( $video['url'] );

		return array(
			'type' => 'embed',
			'html' => is_string( $html ) ? $html : '',
			'src'  => $video['url'],
			'mime' => '',
		);
	}
}
