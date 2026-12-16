<?php
/**
 * Registrazione dei custom post type dei tipi di contenuto riservati.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Content;

use WPSimpleAccessControl\ReservedArea\Admin\ReservedAreaMenu;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Config\ContentType;

/**
 * Registra un CPT `wpsac_{slug}` (e, se attiva, la sua tassonomia) per ogni tipo di contenuto.
 *
 * I CPT sono pubblici (hanno un permalink, protetto dal Gate) ma esclusi dalla ricerca,
 * senza archivio e raccolti sotto il menu "Reserved area". Le regole di rewrite vengono
 * rigenerate solo quando cambiano gli slug, confrontando un'impronta salvata in un'opzione.
 */
class PostTypeRegistrar {

	/**
	 * Opzione con l'impronta delle regole di rewrite registrate.
	 */
	public const OPTION_REWRITE_HASH = 'wpsac_ra_rewrite_hash';

	/**
	 * Versione delle regole di rewrite del modulo: incrementarla quando se ne aggiunge o cambia una.
	 */
	private const RULES_VERSION = 2;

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
		// Priorità 5: prima di PanelRegistrar (20) e RestGate (30), che leggono i post type supportati.
		add_action( 'init', array( $this, 'register_post_types' ), 5 );
		add_action( 'wp_loaded', array( $this, 'maybe_flush_rewrite_rules' ) );

		// Priorità 11: subito dopo i sottomenu dei CPT, prima della configurazione (20).
		add_action( 'admin_menu', array( $this, 'add_taxonomy_submenus' ), 11 );
	}

	/**
	 * Aggiunge al menu "Reserved area" le categorie dei tipi che le usano.
	 *
	 * WordPress mostra le tassonomie solo sotto il menu proprio del CPT, che qui non esiste
	 * (i CPT stanno sotto un menu condiviso).
	 *
	 * @return void
	 */
	public function add_taxonomy_submenus(): void {
		foreach ( $this->config->content_types() as $type ) {
			if ( ! $type->has_field( 'taxonomy' ) || ! taxonomy_exists( $type->taxonomy() ) ) {
				continue;
			}

			add_submenu_page(
				ReservedAreaMenu::MENU_SLUG,
				/* translators: %s: plural name of the content type. */
				sprintf( __( '%s categories', 'wp-simple-access-control' ), $type->plural ),
				/* translators: %s: plural name of the content type. */
				esc_html( sprintf( __( '%s categories', 'wp-simple-access-control' ), $type->plural ) ),
				'manage_categories',
				'edit-tags.php?taxonomy=' . $type->taxonomy() . '&post_type=' . $type->post_type()
			);
		}
	}

	/**
	 * Registra CPT e tassonomie.
	 *
	 * @return void
	 */
	public function register_post_types(): void {
		foreach ( $this->config->content_types() as $type ) {
			register_post_type( $type->post_type(), $this->post_type_args( $type ) );

			if ( $type->has_field( 'taxonomy' ) ) {
				register_taxonomy( $type->taxonomy(), $type->post_type(), $this->taxonomy_args( $type ) );
			}
		}
	}

	/**
	 * Rigenera le regole di rewrite se gli slug sono cambiati dall'ultima volta.
	 *
	 * @return void
	 */
	public function maybe_flush_rewrite_rules(): void {
		$hash = $this->rewrite_hash();

		if ( get_option( self::OPTION_REWRITE_HASH ) === $hash ) {
			return;
		}

		flush_rewrite_rules( false );
		update_option( self::OPTION_REWRITE_HASH, $hash );
	}

	/**
	 * Dimentica l'impronta delle regole: alla prossima richiesta, col modulo acceso, si rigenerano.
	 *
	 * Serve quando il modulo o il plugin si riaccendono: nel frattempo WordPress può aver
	 * rigenerato le regole senza quelle dell'area riservata, e l'impronta non lo direbbe.
	 *
	 * @return void
	 */
	public static function forget_rewrite_rules(): void {
		delete_option( self::OPTION_REWRITE_HASH );
	}

	/**
	 * Impronta di tutto ciò che genera regole di rewrite nel modulo.
	 *
	 * @return string
	 */
	private function rewrite_hash(): string {
		$parts = array( 'rules:' . self::RULES_VERSION, 'download:' . (string) $this->config->general()['download_base'] );

		foreach ( $this->config->content_types() as $type ) {
			$parts[] = $type->post_type() . ':' . $type->rewrite_slug;
		}

		return md5( implode( '|', $parts ) );
	}

	/**
	 * Argomenti di register_post_type() per un tipo di contenuto.
	 *
	 * @param ContentType $type Tipo di contenuto.
	 * @return array<string,mixed>
	 */
	private function post_type_args( ContentType $type ): array {
		$args = array(
			'labels'              => $this->labels( $type ),
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => true,
			'has_archive'         => false,
			'show_ui'             => true,
			'show_in_menu'        => ReservedAreaMenu::MENU_SLUG,
			'show_in_nav_menus'   => false,
			'show_in_admin_bar'   => true,
			'show_in_rest'        => true,
			'menu_icon'           => $type->icon,
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
			'hierarchical'        => false,
			'rewrite'             => array(
				'slug'       => $type->rewrite_slug,
				'with_front' => false,
				'feeds'      => false,
			),
			// L'editor serve sempre: i campi del tipo stanno nel pannello della sidebar.
			'supports'            => array( 'title', 'editor', 'thumbnail', 'custom-fields', 'revisions', 'page-attributes' ),
		);

		// Senza descrizione il contenuto resta vuoto: si blocca l'inserimento di blocchi.
		if ( ! $type->has_field( 'description' ) ) {
			$args['template']      = array();
			$args['template_lock'] = 'all';
		}

		/**
		 * Filtra gli argomenti del CPT di un tipo di contenuto riservato.
		 *
		 * @param array<string,mixed> $args Argomenti di register_post_type().
		 * @param ContentType         $type Tipo di contenuto.
		 */
		return (array) apply_filters( 'wpsac_reserved_post_type_args', $args, $type );
	}

	/**
	 * Argomenti di register_taxonomy() per la tassonomia di un tipo.
	 *
	 * La tassonomia serve a raggruppare gli elementi e filtrare la griglia: non ha pagine
	 * pubbliche, che elencherebbero contenuti riservati.
	 *
	 * @param ContentType $type Tipo di contenuto.
	 * @return array<string,mixed>
	 */
	private function taxonomy_args( ContentType $type ): array {
		return array(
			'labels'             => array(
				/* translators: %s: plural name of the content type. */
				'name'          => sprintf( __( '%s categories', 'wp-simple-access-control' ), $type->plural ),
				'singular_name' => __( 'Category', 'wp-simple-access-control' ),
				'menu_name'     => __( 'Categories', 'wp-simple-access-control' ),
				'all_items'     => __( 'All categories', 'wp-simple-access-control' ),
				'add_new_item'  => __( 'Add category', 'wp-simple-access-control' ),
				'edit_item'     => __( 'Edit category', 'wp-simple-access-control' ),
			),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'show_in_rest'       => true,
			'show_admin_column'  => true,
			'show_tagcloud'      => false,
			'hierarchical'       => true,
			'rewrite'            => false,
		);
	}

	/**
	 * Etichette del CPT.
	 *
	 * @param ContentType $type Tipo di contenuto.
	 * @return array<string,string>
	 */
	private function labels( ContentType $type ): array {
		return array(
			'name'               => $type->plural,
			'singular_name'      => $type->singular,
			'menu_name'          => $type->plural,
			'all_items'          => $type->plural,
			/* translators: %s: singular name of the content type. */
			'add_new_item'       => sprintf( __( 'Add %s', 'wp-simple-access-control' ), $type->singular ),
			/* translators: %s: singular name of the content type. */
			'edit_item'          => sprintf( __( 'Edit %s', 'wp-simple-access-control' ), $type->singular ),
			/* translators: %s: singular name of the content type. */
			'new_item'           => sprintf( __( 'New %s', 'wp-simple-access-control' ), $type->singular ),
			/* translators: %s: singular name of the content type. */
			'view_item'          => sprintf( __( 'View %s', 'wp-simple-access-control' ), $type->singular ),
			/* translators: %s: plural name of the content type. */
			'search_items'       => sprintf( __( 'Search %s', 'wp-simple-access-control' ), $type->plural ),
			/* translators: %s: plural name of the content type. */
			'not_found'          => sprintf( __( 'No %s found.', 'wp-simple-access-control' ), $type->plural ),
			/* translators: %s: plural name of the content type. */
			'not_found_in_trash' => sprintf( __( 'No %s found in Trash.', 'wp-simple-access-control' ), $type->plural ),
		);
	}
}
