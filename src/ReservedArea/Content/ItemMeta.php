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

		// Chi può essere agganciato a un elemento: vale per ogni via di scrittura (REST, XML-RPC, plugin).
		add_filter( 'add_post_metadata', array( $this, 'guard_write' ), 10, 4 );
		add_filter( 'update_post_metadata', array( $this, 'guard_write' ), 10, 4 );
		add_filter( 'update_post_metadata_by_mid', array( $this, 'guard_write_by_mid' ), 10, 3 );
	}

	/**
	 * Registra i meta per i post type che usano i rispettivi campi.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		$auth = static fn( bool $allowed, string $meta_key, int $post_id ): bool => current_user_can( 'edit_post', $post_id );

		foreach ( $this->config->content_types() as $type ) {
			add_filter( 'rest_pre_insert_' . $type->post_type(), array( $this, 'guard_rest' ), 10, 2 );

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
	 * Impedisce di agganciare a un elemento un allegato che l'utente non può modificare.
	 *
	 * Un elemento dà accesso ai suoi file e li sposta nella cartella protetta: senza questo
	 * controllo chi può creare una bozza leggerebbe i file degli altri elementi, o
	 * toglierebbe dal sito un media pubblico, indicandone l'ID.
	 *
	 * @param mixed $check    Esito deciso da altri filtri (null = si procede).
	 * @param mixed $post_id  ID dell'elemento.
	 * @param mixed $meta_key Chiave del meta.
	 * @param mixed $value    Valore da salvare.
	 * @return mixed False per rifiutare la scrittura.
	 */
	public function guard_write( $check, $post_id, $meta_key, $value ) {
		return self::can_attach( (int) $post_id, array( (string) $meta_key => $value ) ) ? $check : false;
	}

	/**
	 * Stesso controllo per le scritture che indicano l'ID del meta (es. XML-RPC).
	 *
	 * @param mixed $check   Esito deciso da altri filtri (null = si procede).
	 * @param mixed $meta_id ID del meta.
	 * @param mixed $value   Valore da salvare.
	 * @return mixed False per rifiutare la scrittura.
	 */
	public function guard_write_by_mid( $check, $meta_id, $value ) {
		$meta = get_metadata_by_mid( 'post', (int) $meta_id );

		return is_object( $meta ) ? $this->guard_write( $check, $meta->post_id, $meta->meta_key, $value ) : $check;
	}

	/**
	 * Rifiuta con un messaggio chiaro, prima di salvare l'elemento, gli allegati non ammessi.
	 *
	 * @param mixed            $prepared Elemento pronto per il salvataggio (o WP_Error).
	 * @param \WP_REST_Request $request  Richiesta REST.
	 * @return mixed
	 */
	public function guard_rest( $prepared, \WP_REST_Request $request ) {
		$meta = $request->get_param( 'meta' );

		if ( is_wp_error( $prepared ) || ! is_array( $meta ) || self::can_attach( (int) $request->get_param( 'id' ), $meta ) ) {
			return $prepared;
		}

		return new \WP_Error( 'wpsac_forbidden_file', __( 'You can only add files that you are allowed to edit.', 'wp-simple-access-control' ), array( 'status' => 403 ) );
	}

	/**
	 * Indica se l'utente corrente può salvare questi meta: i file nuovi devono essere allegati
	 * che può modificare, quelli già presenti nell'elemento restano ammessi.
	 *
	 * Senza un utente (WP-CLI, cron) non c'è niente da limitare.
	 *
	 * @param int                 $post_id ID dell'elemento (0 = nuovo).
	 * @param array<string,mixed> $meta    Meta da salvare, per chiave.
	 * @return bool
	 */
	private static function can_attach( int $post_id, array $meta ): bool {
		$meta = array_intersect_key( $meta, array_flip( array( self::FILE, self::FILES, self::VIDEO ) ) );

		if ( array() === $meta || ! is_user_logged_in() ) {
			return true;
		}

		$current = array();

		foreach ( $post_id > 0 ? array( self::FILE, self::FILES, self::VIDEO ) : array() as $key ) {
			$current = array_merge( $current, self::ids_in( $key, get_post_meta( $post_id, $key, true ) ) );
		}

		foreach ( $meta as $key => $value ) {
			foreach ( array_diff( self::ids_in( $key, $value ), $current ) as $attachment_id ) {
				if ( ! current_user_can( 'edit_post', $attachment_id ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * ID degli allegati contenuti nel valore di un meta.
	 *
	 * @param string $key   Una delle costanti FILE, FILES, VIDEO.
	 * @param mixed  $value Valore del meta.
	 * @return array<int,int>
	 */
	private static function ids_in( string $key, mixed $value ): array {
		return match ( $key ) {
			self::FILE  => self::sanitize_ids( array( $value ) ),
			self::VIDEO => self::sanitize_ids( array( self::sanitize_video( $value )['attachment_id'] ) ),
			default     => self::sanitize_ids( $value ),
		};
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
