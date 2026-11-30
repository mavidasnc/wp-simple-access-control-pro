<?php
/**
 * Registrazione dei blocchi dell'area riservata.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Blocks;

use WPSimpleAccessControl\Frontend\CacheHeaders;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;

/**
 * Registra i blocchi dinamici `wpsac/*` (definiti in `blocks/<nome>/block.json`) e lo
 * script dell'editor che li accompagna.
 *
 * I blocchi mostrano contenuti diversi per ogni utente: le pagine che li contengono
 * ricevono gli header anti-cache, come quelle protette.
 */
class BlockRegistrar {

	/**
	 * Handle dello script dei blocchi nell'editor.
	 */
	public const SCRIPT_HANDLE = 'wpsac-blocks';

	/**
	 * Handle dello stile del frontend (usato anche dai blocchi nell'editor).
	 */
	public const STYLE_HANDLE = 'wpsac-frontend';

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Header anti-cache.
	 *
	 * @var CacheHeaders
	 */
	private CacheHeaders $cache;

	/**
	 * Renderer dei blocchi, per nome del blocco.
	 *
	 * @var array<string,callable>
	 */
	private array $renderers;

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository       $config    Configurazione dell'area riservata.
	 * @param CacheHeaders           $cache     Header anti-cache.
	 * @param array<string,callable> $renderers Callback di render per nome della cartella del blocco.
	 */
	public function __construct( ConfigRepository $config, CacheHeaders $cache, array $renderers ) {
		$this->config    = $config;
		$this->cache     = $cache;
		$this->renderers = $renderers;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'editor_data' ) );
		add_action( 'template_redirect', array( $this, 'maybe_disable_cache' ), 2 );
	}

	/**
	 * Registra script, stile e blocchi.
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		$asset_file = WPSAC_PLUGIN_DIR . 'build/blocks.asset.php';

		if ( is_readable( $asset_file ) ) {
			$asset = require $asset_file;

			wp_register_script( self::SCRIPT_HANDLE, WPSAC_PLUGIN_URL . 'build/blocks.js', $asset['dependencies'], $asset['version'], true );
			wp_set_script_translations( self::SCRIPT_HANDLE, 'wp-simple-access-control', WPSAC_PLUGIN_DIR . 'languages' );
		}

		$style_asset = WPSAC_PLUGIN_DIR . 'build/frontend.asset.php';

		if ( is_readable( $style_asset ) && is_readable( WPSAC_PLUGIN_DIR . 'build/frontend.css' ) ) {
			$asset = require $style_asset;
			wp_register_style( self::STYLE_HANDLE, WPSAC_PLUGIN_URL . 'build/frontend.css', array(), $asset['version'] );
		}

		foreach ( $this->renderers as $name => $render ) {
			register_block_type( WPSAC_PLUGIN_DIR . 'blocks/' . $name, array( 'render_callback' => $render ) );
		}
	}

	/**
	 * Passa ai blocchi nell'editor tipologie e tipi di contenuto configurati.
	 *
	 * @return void
	 */
	public function editor_data(): void {
		$user_types    = array();
		$content_types = array();

		foreach ( $this->config->user_types() as $type ) {
			$user_types[] = array(
				'value' => $type->slug,
				'label' => $type->label,
			);
		}

		foreach ( $this->config->content_types() as $type ) {
			$content_types[] = array(
				'value'  => $type->slug,
				'label'  => $type->plural,
				'fields' => $type->fields,
			);
		}

		$data = array(
			'userTypes'    => $user_types,
			'contentTypes' => $content_types,
		);

		wp_add_inline_script( self::SCRIPT_HANDLE, 'window.wpsacBlocks = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Header anti-cache sulle pagine che contengono un blocco dell'area riservata.
	 *
	 * @return void
	 */
	public function maybe_disable_cache(): void {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_queried_object();

		if ( $post instanceof \WP_Post && str_contains( $post->post_content, '<!-- wp:wpsac/' ) ) {
			$this->cache->apply();
		}
	}
}
