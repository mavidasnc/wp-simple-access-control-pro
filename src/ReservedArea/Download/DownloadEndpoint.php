<?php
/**
 * Endpoint dei download protetti.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Download;

use WPSimpleAccessControl\Domain\AccessOutcome;
use WPSimpleAccessControl\Frontend\ContentAccess;
use WPSimpleAccessControl\Logging\AccessLogger;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Content\ItemMeta;

/**
 * Serve i file degli elementi riservati: `/{base}/{elemento}/{allegato}/` oppure
 * `/{base}/{elemento}/all/` per lo ZIP (senza permalink: `?wpsac_dl_item=&wpsac_dl_file=`).
 *
 * Controlli, in ordine:
 * 1. l'elemento è di un tipo riservato ed è pubblicato (o modificabile dall'utente);
 * 2. l'allegato appartiene all'elemento: un ID qualsiasi non apre file di altri elementi;
 * 3. l'utente può vedere l'elemento (stessa decisione della pagina: ContentAccess).
 *
 * Un ospite viene mandato alla pagina dell'elemento, dove trova il form di login; un utente
 * loggato senza permesso riceve 403. Il link non ha nonce: deve funzionare anche da una
 * pagina in cache o da un segnalibro, e l'accesso si ricontrolla a ogni richiesta.
 */
class DownloadEndpoint {

	/**
	 * Query var: ID dell'elemento.
	 */
	public const VAR_ITEM = 'wpsac_dl_item';

	/**
	 * Query var: ID dell'allegato oppure `all`.
	 */
	public const VAR_FILE = 'wpsac_dl_file';

	/**
	 * Valore di VAR_FILE per lo ZIP di tutti i file.
	 */
	public const ALL = 'all';

	/**
	 * Argomento dell'URL: nome di una dimensione generata (anteprima) del file.
	 */
	public const ARG_SIZE = 'wpsac_size';

	/**
	 * Prefisso dei transient che ricordano un download già registrato.
	 */
	private const LOGGED_PREFIX = 'wpsac_dl_';

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Verifica di accesso ai contenuti.
	 *
	 * @var ContentAccess
	 */
	private ContentAccess $access;

	/**
	 * Registro accessi.
	 *
	 * @var AccessLogger
	 */
	private AccessLogger $logger;

	/**
	 * Invio dei file.
	 *
	 * @var FileStreamer
	 */
	private FileStreamer $streamer;

	/**
	 * Creazione degli ZIP.
	 *
	 * @var ZipBuilder
	 */
	private ZipBuilder $zip;

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository $config   Configurazione dell'area riservata.
	 * @param ContentAccess    $access   Verifica di accesso ai contenuti.
	 * @param AccessLogger     $logger   Registro accessi.
	 * @param FileStreamer     $streamer Invio dei file.
	 * @param ZipBuilder       $zip      Creazione degli ZIP.
	 */
	public function __construct( ConfigRepository $config, ContentAccess $access, AccessLogger $logger, FileStreamer $streamer, ZipBuilder $zip ) {
		$this->config   = $config;
		$this->access   = $access;
		$this->logger   = $logger;
		$this->streamer = $streamer;
		$this->zip      = $zip;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'add_rewrite_rule' ) );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );

		// parse_request: la richiesta si chiude prima della query principale e del tema.
		add_action( 'parse_request', array( $this, 'maybe_serve' ) );
	}

	/**
	 * Regola di rewrite degli URL di download.
	 *
	 * @return void
	 */
	public function add_rewrite_rule(): void {
		$base = preg_quote( (string) $this->config->general()['download_base'], '#' );

		add_rewrite_rule( '^' . $base . '/([0-9]+)/([0-9]+|' . self::ALL . ')/?$', 'index.php?' . self::VAR_ITEM . '=$matches[1]&' . self::VAR_FILE . '=$matches[2]', 'top' );
	}

	/**
	 * Registra le query var.
	 *
	 * @param mixed $vars Query var pubbliche.
	 * @return array<int,string>
	 */
	public function add_query_vars( $vars ): array {
		$vars   = is_array( $vars ) ? $vars : array();
		$vars[] = self::VAR_ITEM;
		$vars[] = self::VAR_FILE;

		return $vars;
	}

	/**
	 * URL di download di un file (o dello ZIP) di un elemento.
	 *
	 * @param int        $item_id ID dell'elemento.
	 * @param int|string $file    ID dell'allegato oppure `all`.
	 * @param bool       $inline  True per aprirlo nel browser (video).
	 * @return string
	 */
	public function url( int $item_id, int|string $file, bool $inline = false ): string {
		$file = self::ALL === $file ? self::ALL : (string) absint( $file );

		if ( '' !== (string) get_option( 'permalink_structure' ) ) {
			$url = home_url( user_trailingslashit( $this->config->general()['download_base'] . '/' . $item_id . '/' . $file ) );
		} else {
			$url = add_query_arg(
				array(
					self::VAR_ITEM => $item_id,
					self::VAR_FILE => $file,
				),
				home_url( '/' )
			);
		}

		return $inline ? add_query_arg( 'inline', '1', $url ) : $url;
	}

	/**
	 * Serve il file se la richiesta è un download.
	 *
	 * @param \WP $wp Richiesta corrente.
	 * @return void
	 */
	public function maybe_serve( \WP $wp ): void {
		$item_id = absint( $wp->query_vars[ self::VAR_ITEM ] ?? 0 );

		if ( 0 === $item_id ) {
			return;
		}

		$file = (string) ( $wp->query_vars[ self::VAR_FILE ] ?? '' );
		$item = get_post( $item_id );

		// 1. Elemento riservato esistente e pubblicato (le bozze solo per chi le modifica).
		if ( ! $item instanceof \WP_Post || null === $this->config->content_type_for_post_type( $item->post_type ) ) {
			$this->not_found();
		}

		if ( 'publish' !== $item->post_status && ! current_user_can( 'edit_post', $item_id ) ) {
			$this->not_found();
		}

		// 2. Il file richiesto deve appartenere all'elemento.
		$attachment_id = self::ALL === $file ? 0 : absint( $file );

		if ( self::ALL !== $file && ! in_array( $attachment_id, ItemMeta::attachment_ids( $item_id ), true ) ) {
			$this->not_found();
		}

		// 3. Stessa decisione di accesso della pagina dell'elemento.
		if ( ! $this->access->can_view( $item_id ) ) {
			$this->logger->log( $item_id, AccessOutcome::DOWNLOAD_DENIED, null, $attachment_id > 0 ? $attachment_id : null );

			if ( ! is_user_logged_in() ) {
				wp_safe_redirect( (string) get_permalink( $item ) );
				exit;
			}

			wp_die( esc_html__( 'Your account is not allowed to download this file.', 'wp-simple-access-control' ), esc_html__( 'Access denied', 'wp-simple-access-control' ), array( 'response' => 403 ) );
		}

		$general = $this->config->general();

		if ( self::ALL === $file ) {
			$this->serve_zip( $item );
		}

		$path = get_attached_file( $attachment_id );

		if ( ! is_string( $path ) || ! is_readable( $path ) ) {
			$this->not_found();
		}

		$size = isset( $_GET[ self::ARG_SIZE ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::ARG_SIZE ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sceglie solo quale anteprima mostrare.

		if ( '' !== $size ) {
			$this->serve_size( $attachment_id, $path, $size );
		}

		$this->log_download( $item_id, $attachment_id );

		$mime   = (string) get_post_mime_type( $attachment_id );
		$inline = ! empty( $_GET['inline'] ) && str_starts_with( $mime, 'video/' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sceglie solo come mostrare il file.

		$this->streamer->send( $path, wp_basename( $path ), $mime, $inline, (string) $general['download_delivery'], (string) $general['accel_prefix'] );
	}

	/**
	 * Invia una dimensione generata del file (non conta come download).
	 *
	 * @param int    $attachment_id ID dell'allegato.
	 * @param string $path          Percorso del file principale.
	 * @param string $size          Nome della dimensione.
	 * @return never
	 */
	private function serve_size( int $attachment_id, string $path, string $size ): never {
		$data = wp_get_attachment_metadata( $attachment_id )['sizes'][ $size ] ?? null;
		$file = is_array( $data ) ? path_join( dirname( $path ), wp_basename( (string) $data['file'] ) ) : '';

		if ( '' === $file || ! is_readable( $file ) ) {
			$this->not_found();
		}

		$general = $this->config->general();

		$this->streamer->send( $file, wp_basename( $file ), (string) $data['mime-type'], true, (string) $general['download_delivery'], (string) $general['accel_prefix'] );
	}

	/**
	 * Registra un download, una volta sola anche se il browser chiede il file a pezzi.
	 *
	 * Un pezzo successivo al primo si registra solo se manca l'inizio: chi parte dal secondo
	 * byte scarica comunque il file.
	 *
	 * @param int $item_id       ID dell'elemento.
	 * @param int $attachment_id ID dell'allegato.
	 * @return void
	 */
	private function log_download( int $item_id, int $attachment_id ): void {
		// Una richiesta HEAD legge solo gli header: non è un download.
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === $_SERVER['REQUEST_METHOD'] ) {
			return;
		}

		$key = self::LOGGED_PREFIX . get_current_user_id() . '_' . $item_id . '_' . $attachment_id;

		if ( ! FileStreamer::is_first_request() && false !== get_transient( $key ) ) {
			return;
		}

		set_transient( $key, 1, DAY_IN_SECONDS );
		$this->logger->log( $item_id, AccessOutcome::DOWNLOAD_GRANTED, null, $attachment_id );
	}

	/**
	 * Indica se lo ZIP di un elemento si può offrire (estensione presente e dimensione nel limite).
	 *
	 * @param int $item_id ID dell'elemento.
	 * @return bool
	 */
	public function zip_allowed( int $item_id ): bool {
		$paths = $this->download_paths( $item_id );

		if ( count( $paths ) < 2 || ! ZipBuilder::is_available() ) {
			return false;
		}

		return ZipBuilder::total_size( $paths ) <= (int) $this->config->general()['zip_max_mb'] * MB_IN_BYTES;
	}

	/**
	 * Crea e invia lo ZIP dei file di un elemento.
	 *
	 * @param \WP_Post $item Elemento.
	 * @return never
	 */
	private function serve_zip( \WP_Post $item ): never {
		$type = $this->config->content_type_for_post_type( $item->post_type );

		if ( null === $type || ! $type->has_field( 'files' ) || ! $this->zip_allowed( $item->ID ) ) {
			$this->not_found();
		}

		$archive = $this->zip->build( $this->download_paths( $item->ID ) );

		if ( is_wp_error( $archive ) ) {
			wp_die( esc_html( $archive->get_error_message() ), '', array( 'response' => 500 ) );
		}

		// Il file temporaneo si cancella a fine richiesta, dopo l'invio.
		register_shutdown_function( 'wp_delete_file', $archive );

		$this->logger->log( $item->ID, AccessOutcome::DOWNLOAD_GRANTED );

		$name = sanitize_file_name( '' !== $item->post_title ? $item->post_title : $item->post_name ) . '.zip';

		$this->streamer->send( $archive, $name, 'application/zip', false );
	}

	/**
	 * Percorsi dei file scaricabili di un elemento.
	 *
	 * @param int $item_id ID dell'elemento.
	 * @return array<int,string>
	 */
	private function download_paths( int $item_id ): array {
		$paths = array();

		foreach ( ItemMeta::downloads( $item_id ) as $attachment_id ) {
			$path = get_attached_file( $attachment_id );

			if ( is_string( $path ) && is_readable( $path ) ) {
				$paths[] = $path;
			}
		}

		return $paths;
	}

	/**
	 * Risposta 404.
	 *
	 * @return never
	 */
	private function not_found(): never {
		wp_die( esc_html__( 'File not found.', 'wp-simple-access-control' ), esc_html__( 'Not found', 'wp-simple-access-control' ), array( 'response' => 404 ) );
	}
}
