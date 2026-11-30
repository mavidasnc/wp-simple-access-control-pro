<?php
/**
 * Blocco "Reserved area dashboard".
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
use WPSimpleAccessControl\ReservedArea\Support\PageLink;
use WPSimpleAccessControl\ReservedArea\Users\RoleManager;
use WPSimpleAccessControl\Support\Template;

/**
 * Render del blocco `wpsac/area-dashboard`: saluto all'utente e sezioni dell'area
 * riservata a cui ha accesso (una per tipo di contenuto, con il link alla sua pagina).
 *
 * Attributi: sections (`[{contentType, pageId, label}]`; vuoto = tutti i tipi),
 * layout (cards|list), showCounts.
 */
class DashboardBlock {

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
	 * Tipologie degli utenti.
	 *
	 * @var RoleManager
	 */
	private RoleManager $roles;

	/**
	 * Rendering del form di login (per gli ospiti).
	 *
	 * @var LoginRenderer
	 */
	private LoginRenderer $login;

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository $config Configurazione dell'area riservata.
	 * @param ContentAccess    $access Verifica di accesso ai contenuti.
	 * @param RoleManager      $roles  Tipologie degli utenti.
	 * @param LoginRenderer    $login  Rendering del form di login.
	 */
	public function __construct( ConfigRepository $config, ContentAccess $access, RoleManager $roles, LoginRenderer $login ) {
		$this->config = $config;
		$this->access = $access;
		$this->roles  = $roles;
		$this->login  = $login;
	}

	/**
	 * HTML del blocco.
	 *
	 * @param mixed $attributes Attributi del blocco.
	 * @return string
	 */
	public function render( $attributes ): string {
		$a = is_array( $attributes ) ? $attributes : array();

		Assets::enqueue();
		wp_enqueue_style( 'dashicons' );

		if ( ! is_user_logged_in() ) {
			return $this->login->standalone_form(
				RegistrationFormBlock::current_url(),
				array( 'message' => __( 'Log in to access the reserved area.', 'wp-simple-access-control' ) )
			);
		}

		$user     = wp_get_current_user();
		$type     = $this->roles->type_of( $user );
		$hidden   = $this->access->hidden_ids();
		$sections = array();

		foreach ( $this->requested_sections( $a ) as $section ) {
			$count = $this->visible_count( $section['type'], $hidden );

			if ( 0 === $count ) {
				continue;
			}

			$sections[] = array(
				'label' => '' !== $section['label'] ? $section['label'] : $section['type']->plural,
				'url'   => PageLink::url( $section['page_id'] ),
				'count' => ! empty( $a['showCounts'] ) ? $count : null,
				'icon'  => $section['type']->icon,
			);
		}

		return Template::render(
			'reserved-dashboard',
			array(
				/* translators: %s: display name of the current user. */
				'greeting'   => sprintf( __( 'Hello %s', 'wp-simple-access-control' ), $user->display_name ),
				'user_type'  => null === $type ? '' : $type->label,
				'sections'   => $sections,
				'layout'     => 'list' === ( $a['layout'] ?? '' ) ? 'list' : 'cards',
				'empty'      => __( 'There are no contents available for your account yet.', 'wp-simple-access-control' ),
				'logout_url' => wp_logout_url( RegistrationFormBlock::current_url() ),
			)
		);
	}

	/**
	 * Sezioni da mostrare: quelle scelte nel blocco, altrimenti un tipo di contenuto ciascuna.
	 *
	 * @param array<string,mixed> $a Attributi del blocco.
	 * @return array<int,array{type: ContentType, page_id: int, label: string}>
	 */
	private function requested_sections( array $a ): array {
		$sections = array();

		foreach ( is_array( $a['sections'] ?? null ) ? $a['sections'] : array() as $raw ) {
			$type = is_array( $raw ) ? $this->config->content_type( (string) ( $raw['contentType'] ?? '' ) ) : null;

			if ( null !== $type ) {
				$sections[] = array(
					'type'    => $type,
					'page_id' => absint( $raw['pageId'] ?? 0 ),
					'label'   => sanitize_text_field( (string) ( $raw['label'] ?? '' ) ),
				);
			}
		}

		if ( array() !== $sections ) {
			return $sections;
		}

		foreach ( $this->config->content_types() as $type ) {
			$sections[] = array(
				'type'    => $type,
				'page_id' => 0,
				'label'   => '',
			);
		}

		return $sections;
	}

	/**
	 * Numero di elementi pubblicati di un tipo che l'utente vede.
	 *
	 * @param ContentType    $type   Tipo di contenuto.
	 * @param array<int,int> $hidden ID nascosti all'utente.
	 * @return int
	 */
	private function visible_count( ContentType $type, array $hidden ): int {
		$query = new \WP_Query(
			$this->access->exclude_from_query(
				array(
					'post_type'      => $type->post_type(),
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
				),
				$hidden
			)
		);

		return (int) $query->found_posts;
	}
}
