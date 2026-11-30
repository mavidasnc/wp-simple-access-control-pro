<?php
/**
 * Ruoli WordPress delle tipologie utente.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Users;

use WPSimpleAccessControl\Domain\AccessOutcome;
use WPSimpleAccessControl\Logging\AccessLogger;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Config\UserType;

/**
 * Gestisce il ciclo di vita dei ruoli `wpsac_{slug}` e i cambi di stato degli utenti.
 *
 * - Al salvataggio della configurazione crea i ruoli nuovi, aggiorna i nomi e rimuove
 *   quelli delle tipologie eliminate (dopo aver spostato gli utenti, se richiesto).
 * - Una tipologia con utenti non si può eliminare senza indicare dove spostarli.
 * - approve() / reject() sono l'unico punto in cui cambia lo stato di un utente.
 */
class RoleManager {

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Registro accessi.
	 *
	 * @var AccessLogger
	 */
	private AccessLogger $logger;

	/**
	 * Spostamenti di utenti chiesti nel salvataggio in corso (slug vecchio => slug nuovo).
	 *
	 * @var array<string,string>
	 */
	private array $pending_reassign = array();

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository $config Configurazione dell'area riservata.
	 * @param AccessLogger     $logger Registro accessi.
	 */
	public function __construct( ConfigRepository $config, AccessLogger $logger ) {
		$this->config = $config;
		$this->logger = $logger;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wpsac_reserved_area_validate_config', array( $this, 'validate_removals' ), 10, 3 );
		add_action( 'wpsac_reserved_area_config_saved', array( $this, 'sync_roles' ), 10, 2 );

		// Ripara i ruoli mancanti (es. configurazione copiata nel database da un altro sito).
		add_action( 'admin_init', array( $this, 'ensure_roles' ) );
	}

	/**
	 * Numero di utenti di ogni tipologia (approvati, in attesa e rifiutati).
	 *
	 * @return array<string,int> Slug => numero di utenti.
	 */
	public function user_counts(): array {
		$counts = array();

		foreach ( $this->config->user_types() as $slug => $type ) {
			$counts[ $slug ] = count( $this->user_ids_of_type( $type ) );
		}

		return $counts;
	}

	/**
	 * Rifiuta il salvataggio se una tipologia eliminata ha utenti e non si è detto dove spostarli.
	 *
	 * Gli spostamenti arrivano nel campo `reassign` dei dati (slug eliminato => slug di destinazione).
	 *
	 * @param mixed $valid  True oppure WP_Error di un controllo precedente.
	 * @param mixed $config Configurazione validata.
	 * @param mixed $input  Dati ricevuti.
	 * @return mixed
	 */
	public function validate_removals( $valid, $config, $input ) {
		if ( is_wp_error( $valid ) || ! is_array( $config ) ) {
			return $valid;
		}

		$kept     = array_column( (array) ( $config['user_types'] ?? array() ), 'slug' );
		$reassign = is_array( $input ) && is_array( $input['reassign'] ?? null ) ? $input['reassign'] : array();
		$errors   = new \WP_Error();

		$this->pending_reassign = array();

		foreach ( $this->config->user_types() as $slug => $type ) {
			if ( in_array( $slug, $kept, true ) ) {
				continue;
			}

			$users = count( $this->user_ids_of_type( $type ) );

			if ( 0 === $users ) {
				continue;
			}

			$target = sanitize_key( (string) ( $reassign[ $slug ] ?? '' ) );

			if ( '' === $target || ! in_array( $target, $kept, true ) ) {
				$errors->add(
					'wpsac_user_type_in_use',
					sprintf(
						/* translators: 1: user type name, 2: number of users. */
						_n( 'The user type "%1$s" still has %2$d user: choose the user type to move it to.', 'The user type "%1$s" still has %2$d users: choose the user type to move them to.', $users, 'wp-simple-access-control' ),
						$type->label,
						$users
					),
					array(
						'status'   => 400,
						'userType' => $slug,
					)
				);
				continue;
			}

			$this->pending_reassign[ $slug ] = $target;
		}

		return $errors->has_errors() ? $errors : $valid;
	}

	/**
	 * Allinea i ruoli alla configurazione appena salvata.
	 *
	 * @param mixed $current  Configurazione salvata (formato di export).
	 * @param mixed $previous Configurazione precedente (formato di export).
	 * @return void
	 */
	public function sync_roles( $current, $previous ): void {
		$current_slugs = array_column( is_array( $current ) ? (array) ( $current['user_types'] ?? array() ) : array(), 'slug' );

		$this->ensure_roles();

		foreach ( is_array( $previous ) ? (array) ( $previous['user_types'] ?? array() ) : array() as $old ) {
			$old_type = UserType::from_array( is_array( $old ) ? $old : array() );

			if ( '' === $old_type->slug || in_array( $old_type->slug, $current_slugs, true ) ) {
				continue;
			}

			$target = $this->config->user_type( $this->pending_reassign[ $old_type->slug ] ?? '' );

			if ( null !== $target ) {
				$this->move_users( $old_type, $target );
			}

			remove_role( $old_type->role() );
		}

		$this->pending_reassign = array();
	}

	/**
	 * Crea i ruoli mancanti e aggiorna i nomi di quelli esistenti.
	 *
	 * @return void
	 */
	public function ensure_roles(): void {
		$roles = wp_roles();

		foreach ( $this->config->user_types() as $type ) {
			$role = $type->role();

			if ( null === get_role( $role ) ) {
				add_role( $role, $type->label, array( 'read' => true ) );
				continue;
			}

			// Rinomina: WordPress non ha un'API, si aggiorna l'opzione dei ruoli.
			if ( ( $roles->roles[ $role ]['name'] ?? '' ) !== $type->label ) {
				$roles->roles[ $role ]['name'] = $type->label;
				$roles->role_names[ $role ]    = $type->label;
				update_option( $roles->role_key, $roles->roles );
			}
		}
	}

	/**
	 * Approva un utente: stato "approvato" e ruolo della sua tipologia.
	 *
	 * @param int $user_id ID utente.
	 * @return bool False se l'utente non esiste.
	 */
	public function approve( int $user_id ): bool {
		$user = get_userdata( $user_id );

		if ( ! $user instanceof \WP_User ) {
			return false;
		}

		$previous = UserStatus::get( $user_id );
		$type     = $this->config->user_type( UserStatus::user_type( $user_id ) );

		UserStatus::set( $user_id, UserStatus::APPROVED );

		// Il ruolo della tipologia si aggiunge senza togliere quelli che l'utente ha già.
		if ( null !== $type && ! in_array( $type->role(), $user->roles, true ) ) {
			$user->add_role( $type->role() );
		}

		if ( UserStatus::APPROVED !== $previous ) {
			$this->logger->log( 0, AccessOutcome::USER_APPROVED, $user_id );

			/**
			 * Dopo l'approvazione di un utente dell'area riservata.
			 *
			 * @param int           $user_id ID utente.
			 * @param UserType|null $type    Tipologia dell'utente.
			 */
			do_action( 'wpsac_user_approved', $user_id, $type );
		}

		return true;
	}

	/**
	 * Rifiuta un utente: stato "rifiutato", nessun ruolo dell'area riservata, sessioni chiuse.
	 *
	 * @param int $user_id ID utente.
	 * @return bool False se l'utente non esiste o è un amministratore.
	 */
	public function reject( int $user_id ): bool {
		$user = get_userdata( $user_id );

		// Un amministratore non si può chiudere fuori dal sito con un clic.
		if ( ! $user instanceof \WP_User || user_can( $user, 'manage_options' ) ) {
			return false;
		}

		$previous = UserStatus::get( $user_id );

		UserStatus::set( $user_id, UserStatus::REJECTED );

		foreach ( $this->config->reserved_roles() as $role ) {
			$user->remove_role( $role );
		}

		\WP_Session_Tokens::get_instance( $user_id )->destroy_all();

		if ( UserStatus::REJECTED !== $previous ) {
			$this->logger->log( 0, AccessOutcome::USER_REJECTED, $user_id );

			/**
			 * Dopo il rifiuto di un utente dell'area riservata.
			 *
			 * @param int           $user_id ID utente.
			 * @param UserType|null $type    Tipologia dell'utente.
			 */
			do_action( 'wpsac_user_rejected', $user_id, $this->config->user_type( UserStatus::user_type( $user_id ) ) );
		}

		return true;
	}

	/**
	 * Cambia la tipologia di un utente; se è approvato, cambia anche il ruolo.
	 *
	 * @param int    $user_id ID utente.
	 * @param string $slug    Slug della nuova tipologia ('' = nessuna).
	 * @return void
	 */
	public function change_type( int $user_id, string $slug ): void {
		$user = get_userdata( $user_id );
		$new  = $this->config->user_type( $slug );

		if ( ! $user instanceof \WP_User ) {
			return;
		}

		$old = $this->config->user_type( UserStatus::user_type( $user_id ) );

		if ( null !== $old && ( null === $new || $old->slug !== $new->slug ) ) {
			$user->remove_role( $old->role() );
		}

		if ( null === $new ) {
			delete_user_meta( $user_id, UserStatus::META_USER_TYPE );
			return;
		}

		update_user_meta( $user_id, UserStatus::META_USER_TYPE, $new->slug );

		if ( UserStatus::APPROVED === UserStatus::get( $user_id ) && ! in_array( $new->role(), $user->roles, true ) ) {
			$user->add_role( $new->role() );
		}
	}

	/**
	 * Tipologia di un utente: quella salvata, altrimenti quella del suo ruolo.
	 *
	 * @param \WP_User $user Utente.
	 * @return UserType|null
	 */
	public function type_of( \WP_User $user ): ?UserType {
		$type = $this->config->user_type( UserStatus::user_type( $user->ID ) );

		if ( null !== $type ) {
			return $type;
		}

		foreach ( $user->roles as $role ) {
			$type = $this->config->user_type_by_role( (string) $role );

			if ( null !== $type ) {
				return $type;
			}
		}

		return null;
	}

	/**
	 * Sposta gli utenti da una tipologia a un'altra (ruolo e meta).
	 *
	 * @param UserType $from Tipologia eliminata.
	 * @param UserType $to   Tipologia di destinazione.
	 * @return void
	 */
	private function move_users( UserType $from, UserType $to ): void {
		foreach ( $this->user_ids_of_type( $from ) as $user_id ) {
			$user = get_userdata( $user_id );

			if ( ! $user instanceof \WP_User ) {
				continue;
			}

			if ( in_array( $from->role(), $user->roles, true ) ) {
				$user->remove_role( $from->role() );
				$user->add_role( $to->role() );
			}

			update_user_meta( $user_id, UserStatus::META_USER_TYPE, $to->slug );
		}
	}

	/**
	 * ID degli utenti di una tipologia: con il suo ruolo oppure con il meta (es. in attesa).
	 *
	 * @param UserType $type Tipologia.
	 * @return array<int,int>
	 */
	private function user_ids_of_type( UserType $type ): array {
		$by_role = get_users(
			array(
				'role'   => $type->role(),
				'fields' => 'ID',
				'number' => -1,
			)
		);

		$by_meta = get_users(
			array(
				'meta_key'   => UserStatus::META_USER_TYPE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- solo in amministrazione, al salvataggio della configurazione.
				'meta_value' => $type->slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- vedi sopra.
				'fields'     => 'ID',
				'number'     => -1,
			)
		);

		return array_values( array_unique( array_map( 'intval', array_merge( $by_role, $by_meta ) ) ) );
	}
}
