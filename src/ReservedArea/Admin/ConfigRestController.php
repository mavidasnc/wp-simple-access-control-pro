<?php
/**
 * Endpoint REST della configurazione dell'area riservata.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Admin;

use WPSimpleAccessControl\Admin\BlockEditor\RestController;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Config\ConfigSanitizer;
use WPSimpleAccessControl\ReservedArea\Users\RoleManager;

/**
 * Espone `wpsac/v1/reserved-area/config`:
 * - GET: configurazione corrente (stesso formato dell'export JSON);
 * - PUT/POST: salva una configurazione completa (dall'app di amministrazione o da un import).
 *
 * Solo per chi ha `manage_options`.
 */
class ConfigRestController {

	/**
	 * Rotta della configurazione.
	 */
	public const ROUTE = '/reserved-area/config';

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Validazione della configurazione.
	 *
	 * @var ConfigSanitizer
	 */
	private ConfigSanitizer $sanitizer;

	/**
	 * Ruoli delle tipologie (per il numero di utenti).
	 *
	 * @var RoleManager
	 */
	private RoleManager $roles;

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository $config    Configurazione dell'area riservata.
	 * @param ConfigSanitizer  $sanitizer Validazione della configurazione.
	 * @param RoleManager      $roles     Ruoli delle tipologie.
	 */
	public function __construct( ConfigRepository $config, ConfigSanitizer $sanitizer, RoleManager $roles ) {
		$this->config    = $config;
		$this->sanitizer = $sanitizer;
		$this->roles     = $roles;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registra le rotte.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			RestController::NAMESPACE,
			self::ROUTE,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_config' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_config' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);
	}

	/**
	 * Solo gli amministratori del sito gestiscono la configurazione.
	 *
	 * @return bool
	 */
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Restituisce la configurazione corrente.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_config(): \WP_REST_Response {
		return rest_ensure_response( $this->response_data() );
	}

	/**
	 * Configurazione più i dati di servizio per l'app (chiave `meta`, ignorata dall'import).
	 *
	 * @return array<string,mixed>
	 */
	private function response_data(): array {
		$data         = $this->config->to_array();
		$data['meta'] = array( 'user_counts' => $this->roles->user_counts() );

		return $data;
	}

	/**
	 * Valida e salva la configurazione ricevuta.
	 *
	 * @param \WP_REST_Request $request Richiesta REST (corpo JSON).
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_config( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		// Con un corpo non JSON WordPress restituisce null: diventa una configurazione vuota (e quindi non valida).
		$input = (array) $request->get_json_params();

		if ( array() === $input ) {
			return new \WP_Error( 'wpsac_invalid_config', __( 'The configuration is not valid JSON.', 'wp-simple-access-control' ), array( 'status' => 400 ) );
		}

		// Un JSON qualsiasi, l'export di un altro plugin o di un formato futuro azzererebbe la configurazione.
		if ( ConfigRepository::EXPORT_FORMAT !== ( $input['format'] ?? '' ) ) {
			return new \WP_Error( 'wpsac_invalid_config', __( 'This file is not a reserved area configuration.', 'wp-simple-access-control' ), array( 'status' => 400 ) );
		}

		if ( isset( $input['version'] ) && (int) $input['version'] > ConfigRepository::EXPORT_VERSION ) {
			return new \WP_Error( 'wpsac_invalid_config', __( 'This configuration was exported by a newer version of the plugin.', 'wp-simple-access-control' ), array( 'status' => 400 ) );
		}

		$config = $this->sanitizer->sanitize( $input );

		if ( is_wp_error( $config ) ) {
			return $config;
		}

		/**
		 * Ultima verifica prima di salvare la configurazione dell'area riservata.
		 *
		 * Restituire un WP_Error per rifiutare il salvataggio (es. una tipologia
		 * rimossa che ha ancora utenti).
		 *
		 * @param true|\WP_Error      $valid  True se la configurazione può essere salvata.
		 * @param array<string,mixed> $config Configurazione validata.
		 * @param array<string,mixed> $input  Dati ricevuti (possono contenere opzioni extra, es. riassegnazioni).
		 */
		$valid = apply_filters( 'wpsac_reserved_area_validate_config', true, $config, $input );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$this->config->save( $config );

		return rest_ensure_response( $this->response_data() );
	}
}
