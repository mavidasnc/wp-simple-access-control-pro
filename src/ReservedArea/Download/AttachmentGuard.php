<?php
/**
 * Protezione degli allegati dell'area riservata.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Download;

/**
 * Impedisce che i file protetti escano da altre strade:
 * - la pagina dell'allegato risponde 404;
 * - l'endpoint REST `wp/v2/media` non li elenca né li mostra a chi non gestisce i media;
 * - `wp_get_attachment_url()` punta all'endpoint di download, non al file.
 */
class AttachmentGuard {

	/**
	 * Endpoint di download.
	 *
	 * @var DownloadEndpoint
	 */
	private DownloadEndpoint $endpoint;

	/**
	 * Costruttore.
	 *
	 * @param DownloadEndpoint $endpoint Endpoint di download.
	 */
	public function __construct( DownloadEndpoint $endpoint ) {
		$this->endpoint = $endpoint;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'hide_attachment_page' ), 0 );
		add_filter( 'rest_attachment_query', array( $this, 'filter_rest_collection' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'guard_rest_single' ), 10, 3 );
		add_filter( 'wp_get_attachment_url', array( $this, 'filter_url' ), 10, 2 );
	}

	/**
	 * Pagina dell'allegato di un file protetto: 404.
	 *
	 * @return void
	 */
	public function hide_attachment_page(): void {
		if ( ! is_attachment() || current_user_can( 'upload_files' ) ) {
			return;
		}

		$id = (int) get_queried_object_id();

		if ( $id > 0 && ProtectedStorage::is_protected( $id ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	/**
	 * Toglie i file protetti dalle collezioni REST dei media.
	 *
	 * @param mixed $args Argomenti della query.
	 * @return array<string,mixed>
	 */
	public function filter_rest_collection( $args ): array {
		$args = is_array( $args ) ? $args : array();

		if ( current_user_can( 'upload_files' ) ) {
			return $args;
		}

		$meta_query   = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
		$meta_query[] = array(
			'key'     => ProtectedStorage::META_PROTECTED,
			'compare' => 'NOT EXISTS',
		);

		$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- solo per chi non gestisce i media.

		return $args;
	}

	/**
	 * Blocca la lettura REST di un singolo file protetto.
	 *
	 * @param mixed            $response Risposta già decisa (di solito null).
	 * @param mixed            $handler  Handler della rotta.
	 * @param \WP_REST_Request $request  Richiesta.
	 * @return mixed
	 */
	public function guard_rest_single( $response, $handler, \WP_REST_Request $request ) {
		if ( null !== $response || current_user_can( 'upload_files' ) ) {
			return $response;
		}

		if ( 1 !== preg_match( '#^/wp/v2/media/(\d+)#', $request->get_route(), $match ) ) {
			return $response;
		}

		if ( ProtectedStorage::is_protected( (int) $match[1] ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to view this file.', 'wp-simple-access-control' ), array( 'status' => 403 ) );
		}

		return $response;
	}

	/**
	 * URL di un file protetto: l'endpoint di download del suo elemento.
	 *
	 * @param mixed $url           URL calcolato da WordPress.
	 * @param mixed $attachment_id ID dell'allegato.
	 * @return mixed
	 */
	public function filter_url( $url, $attachment_id ) {
		$attachment_id = (int) $attachment_id;

		if ( ! ProtectedStorage::is_protected( $attachment_id ) ) {
			return $url;
		}

		$item = (int) get_post_meta( $attachment_id, ProtectedStorage::META_ITEM, true );

		return $item > 0 ? $this->endpoint->url( $item, $attachment_id ) : $url;
	}
}
