<?php
/**
 * Visibilità predefinita dei tipi di contenuto riservati.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Visibility;

use WPSimpleAccessControl\Domain\AccessOutcome;
use WPSimpleAccessControl\Domain\AccessPolicy;
use WPSimpleAccessControl\Domain\AccessRule;
use WPSimpleAccessControl\Infrastructure\Repository\AccessRuleRepository;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Config\ContentType;

/**
 * Applica a ogni elemento di un tipo riservato la visibilità predefinita del tipo.
 *
 * - Una regola esplicita attiva (pannello "Access control" dell'elemento) vince sempre.
 * - Altrimenti l'elemento è visibile ai ruoli delle tipologie predefinite del tipo;
 *   se il tipo non ne indica, a tutte le tipologie dell'area riservata.
 * - Un elemento riservato non diventa mai pubblico: senza tipologie configurate, o se
 *   quelle indicate non esistono più, lo vedono solo gli amministratori.
 *
 * Non usa la tabella delle regole: la regola predefinita si calcola al momento, quindi
 * cambiare la configurazione di un tipo vale subito per tutti i suoi elementi.
 */
class TypeDefaultRules {

	/**
	 * Ruolo che nessuno ha: rende un elemento visibile solo agli amministratori.
	 *
	 * Serve perché per AccessPolicy un elenco di ruoli vuoto significa "qualsiasi utente loggato".
	 */
	public const NOBODY_ROLE = 'wpsac_nobody';

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Repository delle regole esplicite.
	 *
	 * @var AccessRuleRepository
	 */
	private AccessRuleRepository $rules;

	/**
	 * Policy di accesso.
	 *
	 * @var AccessPolicy
	 */
	private AccessPolicy $policy;

	/**
	 * ID nascosti già calcolati in questa richiesta, per utente.
	 *
	 * @var array<int,array<int,int>>
	 */
	private array $hidden_cache = array();

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository     $config Configurazione dell'area riservata.
	 * @param AccessRuleRepository $rules  Repository delle regole esplicite.
	 * @param AccessPolicy         $policy Policy di accesso.
	 */
	public function __construct( ConfigRepository $config, AccessRuleRepository $rules, AccessPolicy $policy ) {
		$this->config = $config;
		$this->rules  = $rules;
		$this->policy = $policy;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wpsac_effective_rule', array( $this, 'effective_rule' ), 10, 2 );
		add_filter( 'wpsac_hidden_ids', array( $this, 'hidden_ids' ), 10, 2 );
		add_filter( 'wpsac_editor_data', array( $this, 'editor_data' ) );
	}

	/**
	 * Passa all'editor la visibilità predefinita dei tipi riservati, per il pannello "Access control".
	 *
	 * @param mixed $data Dati dello script dell'editor.
	 * @return array<string,mixed>
	 */
	public function editor_data( $data ): array {
		$data  = is_array( $data ) ? $data : array();
		$types = array();

		foreach ( $this->config->content_types() as $type ) {
			$labels = array();

			foreach ( $this->default_roles( $type ) as $role ) {
				$user_type = $this->config->user_type_by_role( $role );

				if ( null !== $user_type ) {
					$labels[] = $user_type->label;
				}
			}

			$types[ $type->post_type() ] = array(
				'label'     => $type->plural,
				'userTypes' => $labels,
				'fields'    => $type->fields,
			);
		}

		$data['reservedTypes'] = $types;

		return $data;
	}

	/**
	 * Regola effettiva di un contenuto: quella esplicita oppure quella predefinita del tipo.
	 *
	 * @param mixed $rule    Regola esplicita attiva (AccessRule) o null.
	 * @param mixed $post_id ID del contenuto.
	 * @return AccessRule|null
	 */
	public function effective_rule( $rule, $post_id ): ?AccessRule {
		if ( $rule instanceof AccessRule ) {
			return $rule;
		}

		$type = $this->content_type_of( (int) $post_id );

		return null === $type ? null : $this->default_rule( $type, (int) $post_id );
	}

	/**
	 * Regola predefinita di un tipo applicata a un elemento.
	 *
	 * @param ContentType $type    Tipo di contenuto.
	 * @param int         $post_id ID dell'elemento.
	 * @return AccessRule
	 */
	public function default_rule( ContentType $type, int $post_id = 0 ): AccessRule {
		return new AccessRule( $post_id, true, $this->default_roles( $type ) );
	}

	/**
	 * Ruoli che vedono per default gli elementi di un tipo.
	 *
	 * @param ContentType $type Tipo di contenuto.
	 * @return array<int,string> Mai vuoto (vedi NOBODY_ROLE).
	 */
	public function default_roles( ContentType $type ): array {
		$roles = array();

		foreach ( $type->default_user_types as $slug ) {
			$user_type = $this->config->user_type( $slug );

			if ( null !== $user_type ) {
				$roles[] = $user_type->role();
			}
		}

		// Nessuna tipologia indicata: tutte. Non vale se erano indicate e sono state rimosse.
		if ( array() === $type->default_user_types ) {
			$roles = $this->config->reserved_roles();
		}

		return array() === $roles ? array( self::NOBODY_ROLE ) : $roles;
	}

	/**
	 * Indica se l'utente vede per default gli elementi di un tipo.
	 *
	 * @param ContentType   $type Tipo di contenuto.
	 * @param \WP_User|null $user Utente; null = utente corrente.
	 * @return bool
	 */
	public function user_can_view_type( ContentType $type, ?\WP_User $user = null ): bool {
		return AccessOutcome::GRANTED === $this->policy->check( $user ?? wp_get_current_user(), $this->default_roles( $type ) );
	}

	/**
	 * Aggiunge agli ID nascosti gli elementi dei tipi che l'utente non vede per default.
	 *
	 * Gli elementi con una regola esplicita che concede l'accesso restano visibili.
	 *
	 * @param mixed $hidden ID già nascosti dalle regole esplicite.
	 * @param mixed $user   Utente (WP_User).
	 * @return array<int,int>
	 */
	public function hidden_ids( $hidden, $user ): array {
		$hidden = is_array( $hidden ) ? array_map( 'intval', $hidden ) : array();
		$user   = $user instanceof \WP_User ? $user : wp_get_current_user();

		$key = (int) $user->ID;

		if ( ! isset( $this->hidden_cache[ $key ] ) ) {
			$this->hidden_cache[ $key ] = $this->denied_by_default( $user );
		}

		if ( array() === $this->hidden_cache[ $key ] ) {
			return $hidden;
		}

		return array_values( array_unique( array_merge( $hidden, $this->hidden_cache[ $key ] ) ) );
	}

	/**
	 * ID degli elementi che l'utente non vede, tenendo conto delle regole esplicite.
	 *
	 * @param \WP_User $user Utente.
	 * @return array<int,int>
	 */
	private function denied_by_default( \WP_User $user ): array {
		$denied_types = array();

		foreach ( $this->config->content_types() as $type ) {
			if ( ! $this->user_can_view_type( $type, $user ) ) {
				$denied_types[] = $type->post_type();
			}
		}

		if ( array() === $denied_types ) {
			return array();
		}

		$ids      = $this->ids_of_post_types( $denied_types );
		$explicit = $this->rules->find_enabled();

		// Una regola esplicita che concede l'accesso è l'override del singolo elemento.
		return array_values(
			array_filter(
				$ids,
				fn( int $id ): bool => ! isset( $explicit[ $id ] ) || AccessOutcome::GRANTED !== $this->policy->check( $user, $explicit[ $id ]->roles )
			)
		);
	}

	/**
	 * ID di tutti i contenuti dei post type indicati (in cache finché i post non cambiano).
	 *
	 * @param array<int,string> $post_types Post type.
	 * @return array<int,int>
	 */
	private function ids_of_post_types( array $post_types ): array {
		sort( $post_types );

		$cache_key = 'ids_' . md5( implode( ',', $post_types ) ) . '_' . wp_cache_get_last_changed( 'posts' );
		$cached    = wp_cache_get( $cache_key, 'wpsac' );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;

		// I post type vengono dalla configurazione validata; i valori passano comunque da prepare().
		$ids = array_map(
			'intval',
			$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- risultato messo in cache subito sotto.
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type IN (" . implode( ',', array_fill( 0, count( $post_types ), '%s' ) ) . ')',
					$post_types
				)
			)
		);

		wp_cache_set( $cache_key, $ids, 'wpsac' );

		return $ids;
	}

	/**
	 * Tipo di contenuto riservato di un post, se lo è.
	 *
	 * @param int $post_id ID del contenuto.
	 * @return ContentType|null
	 */
	private function content_type_of( int $post_id ): ?ContentType {
		if ( $post_id <= 0 ) {
			return null;
		}

		$post_type = get_post_type( $post_id );

		return is_string( $post_type ) ? $this->config->content_type_for_post_type( $post_type ) : null;
	}
}
