<?php
/**
 * Esclusione dei contenuti riservati da sitemap, feed e indicizzazione.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Visibility;

use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;

/**
 * Tiene i tipi di contenuto riservati fuori da:
 * - sitemap del core, di Yoast SEO e di Rank Math;
 * - feed RSS (anche se richiesti con `?post_type=`);
 * - indicizzazione dei motori di ricerca (`noindex` sulle pagine degli elementi).
 *
 * La ricerca interna è già esclusa dal CPT (`exclude_from_search`).
 */
class IndexingGuard {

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
		add_filter( 'wp_sitemaps_post_types', array( $this, 'filter_core_sitemap' ) );
		add_filter( 'wpseo_sitemap_exclude_post_type', array( $this, 'exclude_post_type' ), 10, 2 );
		add_filter( 'wpseo_sitemap_exclude_taxonomy', array( $this, 'exclude_taxonomy' ), 10, 2 );
		add_filter( 'rank_math/sitemap/exclude_post_type', array( $this, 'exclude_post_type' ), 10, 2 );
		add_filter( 'rank_math/sitemap/exclude_taxonomy', array( $this, 'exclude_taxonomy' ), 10, 2 );
		add_action( 'pre_get_posts', array( $this, 'exclude_from_feeds' ) );
		add_filter( 'wp_robots', array( $this, 'add_noindex' ) );
	}

	/**
	 * Toglie i CPT riservati dalla sitemap del core.
	 *
	 * @param mixed $post_types Post type della sitemap (nome => oggetto).
	 * @return mixed
	 */
	public function filter_core_sitemap( $post_types ) {
		if ( ! is_array( $post_types ) ) {
			return $post_types;
		}

		return array_diff_key( $post_types, array_flip( $this->config->post_types() ) );
	}

	/**
	 * Yoast SEO / Rank Math: esclude un post type riservato dalla sitemap.
	 *
	 * @param mixed $excluded  Esclusione decisa finora.
	 * @param mixed $post_type Nome del post type.
	 * @return bool
	 */
	public function exclude_post_type( $excluded, $post_type ): bool {
		return (bool) $excluded || ( is_string( $post_type ) && in_array( $post_type, $this->config->post_types(), true ) );
	}

	/**
	 * Yoast SEO / Rank Math: esclude la tassonomia di un tipo riservato dalla sitemap.
	 *
	 * @param mixed $excluded Esclusione decisa finora.
	 * @param mixed $taxonomy Nome della tassonomia.
	 * @return bool
	 */
	public function exclude_taxonomy( $excluded, $taxonomy ): bool {
		if ( (bool) $excluded || ! is_string( $taxonomy ) ) {
			return (bool) $excluded;
		}

		foreach ( $this->config->content_types() as $type ) {
			if ( $type->taxonomy() === $taxonomy ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Toglie i CPT riservati dai feed, anche quando vengono chiesti esplicitamente.
	 *
	 * @param \WP_Query $query Query in preparazione.
	 * @return void
	 */
	public function exclude_from_feeds( \WP_Query $query ): void {
		if ( ! $query->is_feed() ) {
			return;
		}

		$reserved  = $this->config->post_types();
		$requested = $query->get( 'post_type' );

		if ( array() === $reserved || '' === $requested || array() === $requested ) {
			return;
		}

		// "any" comprende tutti i tipi pubblici: si elencano quelli ammessi.
		if ( 'any' === $requested ) {
			$requested = array_values( get_post_types( array( 'exclude_from_search' => false ) ) );
		}

		$allowed = array_values( array_diff( (array) $requested, $reserved ) );

		if ( array() !== $allowed ) {
			$query->set( 'post_type', $allowed );
			return;
		}

		// Erano chiesti solo tipi riservati: il feed resta vuoto.
		$query->set( 'post__in', array( 0 ) );
	}

	/**
	 * Aggiunge `noindex` alle pagine degli elementi riservati.
	 *
	 * @param mixed $robots Direttive robots.
	 * @return mixed
	 */
	public function add_noindex( $robots ) {
		$post_types = $this->config->post_types();

		// Con un elenco vuoto is_singular() varrebbe per qualsiasi contenuto singolo.
		if ( ! is_array( $robots ) || array() === $post_types || ! is_singular( $post_types ) ) {
			return $robots;
		}

		$robots['noindex']  = true;
		$robots['nofollow'] = true;

		return $robots;
	}
}
