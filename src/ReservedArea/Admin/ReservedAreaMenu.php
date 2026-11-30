<?php
/**
 * Menu di amministrazione dell'area riservata.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Admin;

use WPSimpleAccessControl\ReservedArea\Config\ContentType;
use WPSimpleAccessControl\ReservedArea\Config\ExtraField;
use WPSimpleAccessControl\ReservedArea\Config\UserType;
use WPSimpleAccessControl\ReservedArea\Mail\EmailTemplates;

/**
 * Menu di primo livello "Reserved area".
 *
 * Raccoglie i CPT dei tipi di contenuto (registrati con `show_in_menu` = MENU_SLUG)
 * e la pagina di configurazione, un'app React servita da `build/admin-reserved-area.js`.
 */
class ReservedAreaMenu {

	/**
	 * Slug del menu e della pagina di configurazione.
	 */
	public const MENU_SLUG = 'wpsac-reserved-area';

	/**
	 * Handle dello script dell'app.
	 */
	private const HANDLE = 'wpsac-admin-reserved-area';

	/**
	 * Hook suffix della pagina di configurazione (per caricare gli asset solo lì).
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		// Priorità 9: il menu deve esistere prima che WordPress aggiunga i sottomenu dei CPT (priorità 10).
		add_action( 'admin_menu', array( $this, 'add_menu' ), 9 );

		// Priorità 20: la configurazione va in fondo, dopo i CPT.
		add_action( 'admin_menu', array( $this, 'add_config_submenu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Aggiunge il menu di primo livello.
	 *
	 * La capability è `edit_posts`: chi gestisce i contenuti vede il menu, mentre la pagina
	 * di configurazione richiede `manage_options`. Se il primo sottomenu non è accessibile,
	 * WordPress fa puntare il menu al primo che lo è.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		add_menu_page(
			__( 'Reserved area', 'wp-simple-access-control' ),
			__( 'Reserved area', 'wp-simple-access-control' ),
			'edit_posts',
			self::MENU_SLUG,
			array( $this, 'render' ),
			'dashicons-lock',
			26
		);
	}

	/**
	 * Aggiunge la pagina di configurazione come ultima voce del menu.
	 *
	 * @return void
	 */
	public function add_config_submenu(): void {
		$hook = add_submenu_page(
			self::MENU_SLUG,
			__( 'Reserved area configuration', 'wp-simple-access-control' ),
			__( 'Configuration', 'wp-simple-access-control' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render' )
		);

		$this->hook_suffix = is_string( $hook ) ? $hook : '';

		/*
		 * Quando i CPT aggiungono il primo sottomenu, WordPress inserisce in testa una copia della
		 * voce principale con lo stesso slug: si tiene solo l'ultima (la configurazione, in fondo).
		 */
		global $submenu;

		if ( ! isset( $submenu[ self::MENU_SLUG ] ) || ! is_array( $submenu[ self::MENU_SLUG ] ) ) {
			return;
		}

		$duplicates = array_keys( array_filter( $submenu[ self::MENU_SLUG ], static fn( $entry ): bool => self::MENU_SLUG === ( $entry[2] ?? '' ) ) );

		array_pop( $duplicates );

		foreach ( $duplicates as $index ) {
			unset( $submenu[ self::MENU_SLUG ][ $index ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- rimozione della copia automatica della voce principale.
		}
	}

	/**
	 * Carica l'app di configurazione (solo nella sua pagina e solo se la build esiste).
	 *
	 * @param string $hook_suffix Pagina di amministrazione corrente.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		$asset_file = WPSAC_PLUGIN_DIR . 'build/admin-reserved-area.asset.php';

		if ( ! is_readable( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script( self::HANDLE, WPSAC_PLUGIN_URL . 'build/admin-reserved-area.js', $asset['dependencies'], $asset['version'], true );

		if ( is_readable( WPSAC_PLUGIN_DIR . 'build/admin-reserved-area.css' ) ) {
			wp_enqueue_style( self::HANDLE, WPSAC_PLUGIN_URL . 'build/admin-reserved-area.css', array( 'wp-components' ), $asset['version'] );
		}

		wp_set_script_translations( self::HANDLE, 'wp-simple-access-control', WPSAC_PLUGIN_DIR . 'languages' );

		$data = array(
			'fieldTypes'         => ExtraField::TYPES,
			'fieldTypesOptions'  => ExtraField::TYPES_WITH_OPTIONS,
			'contentFields'      => array_keys( ContentType::FIELDS ),
			'maxUserTypeSlug'    => UserType::MAX_SLUG_LENGTH,
			'maxContentTypeSlug' => ContentType::MAX_SLUG_LENGTH,
			'zipAvailable'       => class_exists( \ZipArchive::class ),
			'emailDefaults'      => EmailTemplates::defaults(),
			'emailPlaceholders'  => EmailTemplates::PLACEHOLDERS,
		);

		wp_add_inline_script( self::HANDLE, 'window.wpsacReservedArea = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Stampa il contenitore dell'app.
	 *
	 * @return void
	 */
	public function render(): void {
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Reserved area configuration', 'wp-simple-access-control' ) . '</h1>';

		if ( ! is_readable( WPSAC_PLUGIN_DIR . 'build/admin-reserved-area.js' ) ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html__( 'The configuration screen is not built. Run "npm run build" in the plugin folder.', 'wp-simple-access-control' ) );
		}

		echo '<div id="wpsac-reserved-area-app"></div></div>';
	}
}
