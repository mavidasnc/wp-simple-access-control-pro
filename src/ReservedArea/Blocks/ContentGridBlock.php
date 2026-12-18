<?php
/**
 * Blocco "Reserved content grid".
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Blocks;

use WPSimpleAccessControl\Frontend\Assets;
use WPSimpleAccessControl\Frontend\ContentAccess;
use WPSimpleAccessControl\Frontend\LoginRenderer;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Config\ContentType;
use WPSimpleAccessControl\ReservedArea\Content\ItemPresenter;
use WPSimpleAccessControl\Support\Template;

/**
 * Render del blocco `wpsac/reserved-grid`: le card degli elementi di un tipo che
 * l'utente corrente può vedere, con filtro per categoria e paginazione.
 *
 * Gli elementi nascosti all'utente si tolgono dalla query con ContentAccess, la stessa
 * decisione usata da pagina, REST e feed.
 */
class ContentGridBlock {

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
	 * Dati degli elementi per i template.
	 *
	 * @var ItemPresenter
	 */
	private ItemPresenter $presenter;

	/**
	 * Rendering del form di login (per gli ospiti).
	 *
	 * @var LoginRenderer
	 */
	private LoginRenderer $login;

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository $config    Configurazione dell'area riservata.
	 * @param ContentAccess    $access    Verifica di accesso ai contenuti.
	 * @param ItemPresenter    $presenter Dati degli elementi per i template.
	 * @param LoginRenderer    $login     Rendering del form di login.
	 */
	public function __construct( ConfigRepository $config, ContentAccess $access, ItemPresenter $presenter, LoginRenderer $login ) {
		$this->config    = $config;
		$this->access    = $access;
		$this->presenter = $presenter;
		$this->login     = $login;
	}

	/**
	 * HTML del blocco.
	 *
	 * @param mixed $attributes Attributi del blocco.
	 * @return string
	 */
	public function render( $attributes ): string {
		$a       = is_array( $attributes ) ? $attributes : array();
		$preview = RegistrationFormBlock::is_editor_preview();
		$type    = $this->config->content_type( (string) ( $a['contentType'] ?? '' ) );

		Assets::enqueue();

		if ( null === $type ) {
			return $preview ? RegistrationFormBlock::notice( __( 'Choose the content type of this grid in the block settings.', 'wp-simple-access-control' ) ) : '';
		}

		// Un elemento riservato non è mai pubblico: agli ospiti si mostra subito l'alternativa.
		if ( ! is_user_logged_in() ) {
			return $this->guest_fallback( (string) ( $a['guestFallback'] ?? 'login' ) );
		}

		wp_enqueue_style( 'dashicons' ); // Icone dei file.

		$page_arg = 'wpsac_p_' . $type->slug;
		$term_arg = 'wpsac_t_' . $type->slug;

		// Paginazione e filtro sono parametri di sola lettura dell'elenco: niente nonce.
		$page = isset( $_GET[ $page_arg ] ) ? max( 1, absint( $_GET[ $page_arg ] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$term = isset( $_GET[ $term_arg ] ) ? sanitize_title( wp_unslash( $_GET[ $term_arg ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$query = new \WP_Query( $this->query_args( $type, $a, $page, $term ) );
		$cards = array();

		foreach ( $query->posts as $post ) {
			if ( $post instanceof \WP_Post ) {
				$cards[] = Template::render( 'reserved-card', $this->card_args( $post, $a ) );
			}
		}

		$filters = ! empty( $a['showFilters'] ) ? $this->filters( $type, $term_arg, $term ) : array();

		$empty = sanitize_text_field( (string) ( $a['emptyMessage'] ?? '' ) );

		return Template::render(
			'reserved-grid',
			array(
				'content_type' => $type->slug,
				'columns'      => min( 6, max( 1, (int) ( $a['columns'] ?? 3 ) ) ),
				'cards'        => $cards,
				'filters'      => $filters[0] ?? array(),
				'subfilters'   => array_slice( $filters, 1 ),
				'empty'        => '' !== $empty ? $empty : __( 'There are no contents available for your account.', 'wp-simple-access-control' ),
				'pagination'   => (string) paginate_links(
					array(
						'base'      => add_query_arg( $page_arg, '%#%' ),
						'format'    => '',
						'current'   => $page,
						'total'     => (int) $query->max_num_pages,
						'prev_text' => __( 'Previous', 'wp-simple-access-control' ),
						'next_text' => __( 'Next', 'wp-simple-access-control' ),
					)
				),
			)
		);
	}

	/**
	 * Argomenti della query degli elementi visibili.
	 *
	 * @param ContentType         $type Tipo di contenuto.
	 * @param array<string,mixed> $a    Attributi del blocco.
	 * @param int                 $page Pagina richiesta.
	 * @param string              $term Slug della categoria scelta ('' = tutte).
	 * @return array<string,mixed>
	 */
	private function query_args( ContentType $type, array $a, int $page, string $term ): array {
		$orderby = in_array( $a['orderBy'] ?? '', array( 'date', 'title', 'menu_order' ), true ) ? (string) $a['orderBy'] : 'date';

		$args = array(
			'post_type'           => $type->post_type(),
			'post_status'         => 'publish',
			'posts_per_page'      => min( 100, max( 1, (int) ( $a['perPage'] ?? 12 ) ) ),
			'paged'               => $page,
			'orderby'             => array(
				$orderby => 'asc' === ( $a['order'] ?? '' ) ? 'ASC' : 'DESC',
				'ID'     => 'DESC',
			),
			'ignore_sticky_posts' => true,
		);

		if ( '' !== $term && $type->has_field( 'taxonomy' ) ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- filtro scelto dall'utente.
				array(
					'taxonomy' => $type->taxonomy(),
					'field'    => 'slug',
					'terms'    => $term,
				),
			);
		}

		return $this->access->exclude_from_query( $args, $this->access->hidden_ids() );
	}

	/**
	 * Dati di una card, secondo le opzioni del blocco.
	 *
	 * @param \WP_Post            $post Elemento.
	 * @param array<string,mixed> $a    Attributi del blocco.
	 * @return array<string,mixed>
	 */
	private function card_args( \WP_Post $post, array $a ): array {
		$item = $this->presenter->present( $post, 'card' );

		if ( empty( $a['showDescription'] ) ) {
			$item['description'] = '';
		}

		if ( empty( $a['showDownload'] ) ) {
			$item['downloads'] = array();
		}

		if ( empty( $a['showDownloadAll'] ) ) {
			$item['zip_url'] = '';
		}

		if ( empty( $a['showVideo'] ) ) {
			$item['video'] = null;
		}

		return $item;
	}

	/**
	 * Link di filtro per categoria, una riga per livello.
	 *
	 * La prima riga ha le categorie principali; le sottocategorie compaiono in una riga
	 * sotto solo per la categoria scelta.
	 *
	 * @param ContentType $type     Tipo di contenuto.
	 * @param string      $term_arg Parametro di query del filtro.
	 * @param string      $current  Categoria scelta.
	 * @return array<int,array<int,array{label: string, url: string, current: bool}>>
	 */
	private function filters( ContentType $type, string $term_arg, string $current ): array {
		if ( ! $type->has_field( 'taxonomy' ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $type->taxonomy(),
				'hide_empty' => true,
			)
		);

		if ( ! is_array( $terms ) || array() === $terms ) {
			return array();
		}

		$base   = remove_query_arg( array( $term_arg, 'wpsac_p_' . $type->slug ) );
		$terms  = array_column( $terms, null, 'term_id' );
		$chosen = array_search( $current, array_column( $terms, 'slug', 'term_id' ), true );
		$path   = false === $chosen ? array() : array_merge( array( $chosen ), get_ancestors( $chosen, $type->taxonomy(), 'taxonomy' ) );
		$rows   = array();

		// Dalla radice alla categoria scelta: una riga con i figli di ogni livello.
		foreach ( array_merge( array( 0 ), array_reverse( $path ) ) as $parent ) {
			$row = 0 !== $parent ? array() : array(
				array(
					'label'   => __( 'All', 'wp-simple-access-control' ),
					'url'     => $base,
					'current' => '' === $current,
				),
			);

			foreach ( wp_list_filter( $terms, array( 'parent' => $parent ) ) as $term ) {
				$row[] = array(
					'label'   => $term->name,
					'url'     => add_query_arg( $term_arg, $term->slug, $base ),
					'current' => in_array( $term->term_id, $path, true ),
				);
			}

			if ( array() !== $row ) {
				$rows[] = $row;
			}
		}

		return $rows;
	}

	/**
	 * Cosa mostrare agli ospiti: form di login, messaggio o niente.
	 *
	 * @param string $mode `login`, `message` o `nothing`.
	 * @return string
	 */
	private function guest_fallback( string $mode ): string {
		if ( 'nothing' === $mode ) {
			return '';
		}

		if ( 'message' === $mode ) {
			return RegistrationFormBlock::notice( __( 'This content is reserved. Please log in to view it.', 'wp-simple-access-control' ) );
		}

		return $this->login->standalone_form(
			RegistrationFormBlock::current_url(),
			array( 'message' => __( 'This content is reserved. Please log in to view it.', 'wp-simple-access-control' ) )
		);
	}
}
