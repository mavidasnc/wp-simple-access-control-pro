<?php
/**
 * Meta degli elementi riservati (file e video).
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Content;

use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;

/**
 * Registra e legge i meta dei campi attivabili per tipo:
 * - `_wpsac_file`: ID dell'allegato da scaricare;
 * - `_wpsac_files`: ID degli allegati da scaricare (anche in un unico ZIP);
 * - `_wpsac_video`: `{source: youtube|vimeo|upload, url, attachment_id}`.
 *
 * I meta sono esposti in REST per il pannello dell'editor; la REST degli elementi
 * resta comunque protetta da RestGate.
 */
class ItemMeta {

	/**
	 * Meta: file singolo.
	 */
	public const FILE = '_wpsac_file';

	/**
	 * Meta: più file.
	 */
	public const FILES = '_wpsac_files';

	/**
	 * Meta: video.
	 */
	public const VIDEO = '_wpsac_video';

	/**
	 * Sorgenti video ammesse.
	 */
	public const VIDEO_SOURCES = array( 'youtube', 'vimeo', 'upload' );

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository $config Configurazione dell'area riservata.
	 */
	public function __construct( ConfigRepository $config ) {
		$this->config = $config;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		// Priorità 20: dopo la registrazione dei CPT (5).
		add_action( 'init', array( $this, 'register_meta' ), 20 );
	}

	/**
	 * Registra i meta per i post type che usano i rispettivi campi.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		$auth = static fn( bool $allowed, string $meta_key, int $post_id ): bool => current_user_can( 'edit_post', $post_id );

		foreach ( $this->config->content_types() as $type ) {
			if ( $type->has_field( 'file' ) ) {
				register_post_meta(
					$type->post_type(),
					self::FILE,
					array(
						'type'              => 'integer',
						'single'            => true,
						'default'           => 0,
						'show_in_rest'      => true,
						'sanitize_callback' => 'absint',
						'auth_callback'     => $auth,
					)
				);
			}

			if ( $type->has_field( 'files' ) ) {
				register_post_meta(
					$type->post_type(),
					self::FILES,
					array(
						'type'              => 'array',
						'single'            => true,
						'default'           => array(),
						'show_in_rest'      => array(
							'schema' => array(
								'type'  => 'array',
								'items' => array( 'type' => 'integer' ),
							),
						),
						'sanitize_callback' => static fn( $ids ): array => self::sanitize_ids( $ids ),
						'auth_callback'     => $auth,
					)
				);
			}

			if ( $type->has_field( 'video' ) ) {
				register_post_meta(
					$type->post_type(),
					self::VIDEO,
					array(
						'type'              => 'object',
						'single'            => true,
						'default'           => array(
							'source'        => 'youtube',
							'url'           => '',
							'attachment_id' => 0,
						),
						'show_in_rest'      => array(
							'schema' => array(
								'type'                 => 'object',
								'properties'           => array(
									'source'        => array(
										'type' => 'string',
										'enum' => self::VIDEO_SOURCES,
									),
									'url'           => array( 'type' => 'string' ),
									'attachment_id' => array( 'type' => 'integer' ),
								),
								'additionalProperties' => false,
							),
						),
						'sanitize_callback' => static fn( $video ): array => self::sanitize_video( $video ),
						'auth_callback'     => $auth,
					)
				);
			}
		}
	}

	/**
	 * File scaricabili di un elemento, nell'ordine: file singolo, poi elenco.
	 *
	 * @param int $post_id ID dell'elemento.
	 * @return array<int,int> ID degli allegati esistenti.
	 */
	public static function downloads( int $post_id ): array {
		$ids = array_merge(
			array( absint( get_post_meta( $post_id, self::FILE, true ) ) ),
			self::sanitize_ids( get_post_meta( $post_id, self::FILES, true ) )
		);

		return array_values( array_unique( array_filter( $ids, static fn( int $id ): bool => $id > 0 && 'attachment' === get_post_type( $id ) ) ) );
	}

	/**
	 * Video di un elemento (valori normalizzati).
	 *
	 * @param int $post_id ID dell'elemento.
	 * @return array{source: string, url: string, attachment_id: int}
	 */
	public static function video( int $post_id ): array {
		return self::sanitize_video( get_post_meta( $post_id, self::VIDEO, true ) );
	}

	/**
	 * Tutti gli allegati a cui un elemento dà accesso (file e video caricato).
	 *
	 * @param int $post_id ID dell'elemento.
	 * @return array<int,int>
	 */
	public static function attachment_ids( int $post_id ): array {
		$ids   = self::downloads( $post_id );
		$video = self::video( $post_id );

		if ( 'upload' === $video['source'] && $video['attachment_id'] > 0 ) {
			$ids[] = $video['attachment_id'];
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Normalizza un elenco di ID.
	 *
	 * @param mixed $ids Valore grezzo.
	 * @return array<int,int>
	 */
	public static function sanitize_ids( mixed $ids ): array {
		return is_array( $ids ) ? array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ) : array();
	}

	/**
	 * Normalizza il meta del video.
	 *
	 * @param mixed $video Valore grezzo.
	 * @return array{source: string, url: string, attachment_id: int}
	 */
	public static function sanitize_video( mixed $video ): array {
		$video  = is_array( $video ) ? $video : array();
		$source = in_array( $video['source'] ?? '', self::VIDEO_SOURCES, true ) ? (string) $video['source'] : 'youtube';

		return array(
			'source'        => $source,
			'url'           => 'upload' === $source ? '' : esc_url_raw( (string) ( $video['url'] ?? '' ), array( 'https', 'http' ) ),
			'attachment_id' => 'upload' === $source ? absint( $video['attachment_id'] ?? 0 ) : 0,
		);
	}
}
