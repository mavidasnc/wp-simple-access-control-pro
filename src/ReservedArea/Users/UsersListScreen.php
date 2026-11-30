<?php
/**
 * Elenco utenti: tipologia, stato, approvazione.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Users;

use WPSimpleAccessControl\ReservedArea\Admin\ReservedAreaMenu;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;

/**
 * Estende "Utenti > Tutti gli utenti" per l'area riservata:
 * - colonne Tipologia, Stato e campi extra marcati "Column in the users list";
 * - vista "In attesa" e filtro per stato (`?wpsac_status=`);
 * - azioni di gruppo e di riga Approva / Rifiuta;
 * - voce "Pending users" con contatore nel menu "Reserved area".
 */
class UsersListScreen {

	/**
	 * Parametro di query del filtro per stato.
	 */
	public const STATUS_ARG = 'wpsac_status';

	/**
	 * Azione di admin-post per il cambio di stato di un singolo utente.
	 */
	public const ACTION = 'wpsac_user_status';

	/**
	 * Capability richiesta per approvare e rifiutare.
	 */
	public const CAPABILITY = 'promote_users';

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Ruoli e cambi di stato.
	 *
	 * @var RoleManager
	 */
	private RoleManager $roles;

	/**
	 * Numero di utenti in attesa (calcolato una volta per richiesta).
	 *
	 * @var int|null
	 */
	private ?int $pending_count = null;

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository $config Configurazione dell'area riservata.
	 * @param RoleManager      $roles  Ruoli e cambi di stato.
	 */
	public function __construct( ConfigRepository $config, RoleManager $roles ) {
		$this->config = $config;
		$this->roles  = $roles;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'manage_users_columns', array( $this, 'add_columns' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'render_column' ), 10, 3 );
		add_filter( 'views_users', array( $this, 'add_views' ) );
		add_action( 'pre_get_users', array( $this, 'filter_by_status' ) );
		add_filter( 'bulk_actions-users', array( $this, 'add_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-users', array( $this, 'handle_bulk_actions' ), 10, 3 );
		add_filter( 'user_row_actions', array( $this, 'add_row_actions' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_row_action' ) );
		add_action( 'admin_notices', array( $this, 'show_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// Priorità 15: dopo i CPT (10) e le categorie (11), prima della configurazione (20).
		add_action( 'admin_menu', array( $this, 'add_pending_submenu' ), 15 );
	}

	/**
	 * Carica gli stili dei badge nell'elenco utenti.
	 *
	 * @param mixed $hook_suffix Pagina di amministrazione corrente.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ): void {
		$asset_file = WPSAC_PLUGIN_DIR . 'build/admin.asset.php';

		if ( 'users.php' !== $hook_suffix || ! is_readable( $asset_file ) || ! is_readable( WPSAC_PLUGIN_DIR . 'build/admin.css' ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_style( 'wpsac-admin', WPSAC_PLUGIN_URL . 'build/admin.css', array(), $asset['version'] );
	}

	/**
	 * Aggiunge la voce "Pending users" al menu dell'area riservata.
	 *
	 * @return void
	 */
	public function add_pending_submenu(): void {
		$count = $this->pending_count();
		$label = __( 'Pending users', 'wp-simple-access-control' );

		if ( $count > 0 ) {
			$label .= sprintf( ' <span class="awaiting-mod">%s</span>', esc_html( number_format_i18n( $count ) ) );
		}

		add_submenu_page(
			ReservedAreaMenu::MENU_SLUG,
			__( 'Pending users', 'wp-simple-access-control' ),
			$label,
			'list_users',
			'users.php?' . self::STATUS_ARG . '=' . UserStatus::PENDING
		);
	}

	/**
	 * Aggiunge le colonne all'elenco utenti.
	 *
	 * @param mixed $columns Colonne esistenti.
	 * @return array<string,string>
	 */
	public function add_columns( $columns ): array {
		$columns = is_array( $columns ) ? $columns : array();

		$columns['wpsac_user_type'] = __( 'User type', 'wp-simple-access-control' );
		$columns['wpsac_status']    = __( 'Approval', 'wp-simple-access-control' );

		foreach ( $this->list_fields() as $key => $label ) {
			$columns[ 'wpsac_field_' . $key ] = $label;
		}

		return $columns;
	}

	/**
	 * Valore di una colonna dell'area riservata.
	 *
	 * @param mixed $output      Valore calcolato finora.
	 * @param mixed $column_name Nome della colonna.
	 * @param mixed $user_id     ID utente.
	 * @return string
	 */
	public function render_column( $output, $column_name, $user_id ): string {
		$output  = (string) $output;
		$user_id = (int) $user_id;
		$user    = get_userdata( $user_id );

		if ( ! $user instanceof \WP_User ) {
			return $output;
		}

		if ( 'wpsac_user_type' === $column_name ) {
			$type = $this->roles->type_of( $user );
			return null === $type ? '—' : esc_html( $type->label );
		}

		if ( 'wpsac_status' === $column_name ) {
			if ( null === $this->roles->type_of( $user ) && '' === (string) get_user_meta( $user_id, UserStatus::META_STATUS, true ) ) {
				return '—';
			}

			$status = UserStatus::get( $user_id );
			$kind   = match ( $status ) {
				UserStatus::PENDING  => 'warning',
				UserStatus::REJECTED => 'danger',
				default              => 'success',
			};

			return sprintf( '<span class="wpsac-badge wpsac-badge--%s">%s</span>', esc_attr( $kind ), esc_html( UserStatus::label( $status ) ) );
		}

		if ( is_string( $column_name ) && str_starts_with( $column_name, 'wpsac_field_' ) ) {
			$value = get_user_meta( $user_id, $column_name, true );
			return '' === $value || null === $value ? '—' : esc_html( is_scalar( $value ) ? (string) $value : '' );
		}

		return $output;
	}

	/**
	 * Aggiunge le viste "In attesa" e "Rifiutati" sopra l'elenco.
	 *
	 * @param mixed $views Viste esistenti.
	 * @return array<string,string>
	 */
	public function add_views( $views ): array {
		$views   = is_array( $views ) ? $views : array();
		$current = $this->requested_status();

		foreach ( array( UserStatus::PENDING, UserStatus::REJECTED ) as $status ) {
			$count = UserStatus::PENDING === $status ? $this->pending_count() : $this->count_status( $status );

			$views[ 'wpsac_' . $status ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( add_query_arg( self::STATUS_ARG, $status, admin_url( 'users.php' ) ) ),
				$current === $status ? ' class="current" aria-current="page"' : '',
				esc_html( UserStatus::label( $status ) ),
				esc_html( number_format_i18n( $count ) )
			);
		}

		// La vista "Tutti" non è più quella corrente quando si filtra per stato.
		if ( '' !== $current && isset( $views['all'] ) ) {
			$views['all'] = str_replace( array( ' class="current"', ' aria-current="page"' ), '', $views['all'] );
		}

		return $views;
	}

	/**
	 * Applica il filtro per stato alla query dell'elenco utenti.
	 *
	 * @param \WP_User_Query $query Query degli utenti.
	 * @return void
	 */
	public function filter_by_status( \WP_User_Query $query ): void {
		global $pagenow;

		$status = $this->requested_status();

		if ( ! is_admin() || 'users.php' !== $pagenow || '' === $status ) {
			return;
		}

		$meta_query   = (array) $query->get( 'meta_query' );
		$meta_query[] = array(
			'key'   => UserStatus::META_STATUS,
			'value' => $status,
		);

		$query->set( 'meta_query', $meta_query );
	}

	/**
	 * Aggiunge Approva e Rifiuta alle azioni di gruppo.
	 *
	 * @param mixed $actions Azioni esistenti.
	 * @return array<string,string>
	 */
	public function add_bulk_actions( $actions ): array {
		$actions = is_array( $actions ) ? $actions : array();

		if ( current_user_can( self::CAPABILITY ) ) {
			$actions['wpsac_approve'] = __( 'Approve (reserved area)', 'wp-simple-access-control' );
			$actions['wpsac_reject']  = __( 'Reject (reserved area)', 'wp-simple-access-control' );
		}

		return $actions;
	}

	/**
	 * Esegue le azioni di gruppo Approva e Rifiuta.
	 *
	 * @param mixed $redirect URL di ritorno.
	 * @param mixed $action   Azione scelta.
	 * @param mixed $user_ids ID degli utenti selezionati.
	 * @return string
	 */
	public function handle_bulk_actions( $redirect, $action, $user_ids ): string {
		$redirect = (string) $redirect;

		if ( ! in_array( $action, array( 'wpsac_approve', 'wpsac_reject' ), true ) ) {
			return $redirect;
		}

		check_admin_referer( 'bulk-users' );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change the approval of users.', 'wp-simple-access-control' ), 403 );
		}

		$done = 0;

		foreach ( array_map( 'intval', is_array( $user_ids ) ? $user_ids : array() ) as $user_id ) {
			if ( ! current_user_can( 'promote_user', $user_id ) ) {
				continue;
			}

			$ok    = 'wpsac_approve' === $action ? $this->roles->approve( $user_id ) : $this->roles->reject( $user_id );
			$done += $ok ? 1 : 0;
		}

		return add_query_arg(
			array(
				'wpsac_done'  => 'wpsac_approve' === $action ? 'approved' : 'rejected',
				'wpsac_count' => $done,
			),
			remove_query_arg( array( 'wpsac_done', 'wpsac_count' ), $redirect )
		);
	}

	/**
	 * Aggiunge Approva / Rifiuta alle azioni di riga degli utenti dell'area riservata.
	 *
	 * @param mixed $actions Azioni esistenti.
	 * @param mixed $user    Utente della riga.
	 * @return array<string,string>
	 */
	public function add_row_actions( $actions, $user ): array {
		$actions = is_array( $actions ) ? $actions : array();

		if ( ! $user instanceof \WP_User || ! current_user_can( 'promote_user', $user->ID ) || null === $this->roles->type_of( $user ) ) {
			return $actions;
		}

		$status = UserStatus::get( $user->ID );

		if ( UserStatus::APPROVED !== $status ) {
			$actions['wpsac_approve'] = sprintf( '<a href="%s">%s</a>', esc_url( $this->action_url( $user->ID, UserStatus::APPROVED ) ), esc_html__( 'Approve', 'wp-simple-access-control' ) );
		}

		if ( UserStatus::REJECTED !== $status && ! user_can( $user, 'manage_options' ) ) {
			$actions['wpsac_reject'] = sprintf( '<a href="%s" class="delete">%s</a>', esc_url( $this->action_url( $user->ID, UserStatus::REJECTED ) ), esc_html__( 'Reject', 'wp-simple-access-control' ) );
		}

		return $actions;
	}

	/**
	 * Gestisce il link Approva / Rifiuta di una singola riga.
	 *
	 * @return void
	 */
	public function handle_row_action(): void {
		$user_id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0;
		$status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';

		check_admin_referer( self::ACTION . '_' . $user_id . '_' . $status );

		if ( ! current_user_can( 'promote_user', $user_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change the approval of users.', 'wp-simple-access-control' ), 403 );
		}

		$ok = UserStatus::APPROVED === $status ? $this->roles->approve( $user_id ) : ( UserStatus::REJECTED === $status && $this->roles->reject( $user_id ) );

		$back = wp_get_referer();
		$back = false !== $back ? $back : admin_url( 'users.php' );

		wp_safe_redirect(
			add_query_arg(
				array(
					'wpsac_done'  => UserStatus::APPROVED === $status ? 'approved' : 'rejected',
					'wpsac_count' => $ok ? 1 : 0,
				),
				remove_query_arg( array( 'wpsac_done', 'wpsac_count' ), $back )
			)
		);
		exit;
	}

	/**
	 * Mostra l'esito di un'approvazione o di un rifiuto.
	 *
	 * @return void
	 */
	public function show_notice(): void {
		// Solo visualizzazione di un esito: niente nonce.
		$done  = isset( $_GET['wpsac_done'] ) ? sanitize_key( wp_unslash( $_GET['wpsac_done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$count = isset( $_GET['wpsac_count'] ) ? absint( $_GET['wpsac_count'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' === $done ) {
			return;
		}

		$message = 'approved' === $done
			/* translators: %d: number of users. */
			? sprintf( _n( '%d user approved.', '%d users approved.', $count, 'wp-simple-access-control' ), $count )
			/* translators: %d: number of users. */
			: sprintf( _n( '%d user rejected.', '%d users rejected.', $count, 'wp-simple-access-control' ), $count );

		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $message ) );
	}

	/**
	 * Numero di utenti in attesa.
	 *
	 * @return int
	 */
	public function pending_count(): int {
		if ( null === $this->pending_count ) {
			$this->pending_count = $this->count_status( UserStatus::PENDING );
		}

		return $this->pending_count;
	}

	/**
	 * Numero di utenti con un certo stato.
	 *
	 * @param string $status Stato.
	 * @return int
	 */
	private function count_status( string $status ): int {
		$query = new \WP_User_Query(
			array(
				'meta_key'    => UserStatus::META_STATUS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- solo in amministrazione.
				'meta_value'  => $status, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- vedi sopra.
				'fields'      => 'ID',
				'number'      => 1,
				'count_total' => true,
			)
		);

		return (int) $query->get_total();
	}

	/**
	 * Stato richiesto nel filtro dell'elenco ('' se nessuno).
	 *
	 * @return string
	 */
	private function requested_status(): string {
		// Filtro di sola lettura dell'elenco: niente nonce.
		$status = isset( $_GET[ self::STATUS_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::STATUS_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return in_array( $status, UserStatus::ALL, true ) ? $status : '';
	}

	/**
	 * Campi extra da mostrare come colonne (chiave => etichetta), da tutte le tipologie.
	 *
	 * @return array<string,string>
	 */
	private function list_fields(): array {
		$fields = array();

		foreach ( $this->config->user_types() as $type ) {
			foreach ( $type->fields as $field ) {
				if ( $field->show_in_list && ! isset( $fields[ $field->key ] ) ) {
					$fields[ $field->key ] = $field->label;
				}
			}
		}

		return $fields;
	}

	/**
	 * URL firmato per approvare o rifiutare un utente.
	 *
	 * @param int    $user_id ID utente.
	 * @param string $status  Stato da impostare.
	 * @return string
	 */
	private function action_url( int $user_id, string $status ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'user'   => $user_id,
					'status' => $status,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION . '_' . $user_id . '_' . $status
		);
	}
}
