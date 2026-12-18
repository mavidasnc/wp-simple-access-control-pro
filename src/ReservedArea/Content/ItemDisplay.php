<?php
/**
 * File e video sulla pagina di un elemento riservato.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Content;

use WPSimpleAccessControl\Frontend\Assets;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\Support\Template;

/**
 * Aggiunge al contenuto della pagina di un elemento riservato il video e i link di
 * download (template `reserved-item`).
 *
 * Il Gate ha già deciso l'accesso prima del rendering: chi arriva qui può vedere l'elemento.
 */
class ItemDisplay {

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Dati degli elementi per i template.
	 *
	 * @var ItemPresenter
	 */
	private ItemPresenter $presenter;

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository $config    Configurazione dell'area riservata.
	 * @param ItemPresenter    $presenter Dati degli elementi per i template.
	 */
	public function __construct( ConfigRepository $config, ItemPresenter $presenter ) {
		$this->config    = $config;
		$this->presenter = $presenter;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		// Priorità 20: dopo wpautop e i blocchi, prima del form di login (PHP_INT_MAX) che sostituisce tutto.
		add_filter( 'the_content', array( $this, 'append' ), 20 );
	}

	/**
	 * Aggiunge video e file al contenuto dell'elemento.
	 *
	 * @param mixed $content Contenuto (alcuni plugin chiamano il filtro con null).
	 * @return string
	 */
	public function append( $content ): string {
		$content = (string) $content;
		$post    = get_post();

		// Solo il contenuto dell'elemento della pagina (anche nei block theme, fuori dal loop classico), mai negli estratti.
		if ( ! $post instanceof \WP_Post || ! is_singular( $post->post_type ) || get_queried_object_id() !== $post->ID || doing_filter( 'get_the_excerpt' ) ) {
			return $content;
		}

		if ( null === $this->config->content_type_for_post_type( $post->post_type ) ) {
			return $content;
		}

		$item = $this->presenter->present( $post, 'single' );

		if ( array() === $item['downloads'] && null === $item['video'] ) {
			return $content;
		}

		Assets::enqueue();
		wp_enqueue_style( 'dashicons' ); // Icone dei file.

		return $content . Template::render( 'reserved-item', $item );
	}
}
