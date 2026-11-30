<?php
/**
 * Lettura e scrittura della configurazione dell'area riservata.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Config;

/**
 * Accesso alle opzioni dell'area riservata (per sito):
 * - `wpsac_ra_general`: impostazioni generali (download, privacy);
 * - `wpsac_user_types`: tipologie utente;
 * - `wpsac_content_types`: tipi di contenuto.
 *
 * Le opzioni contengono valori già validati da ConfigSanitizer; qui vengono solo
 * trasformati in oggetti e tenuti in memoria per la durata della richiesta.
 */
class ConfigRepository {

	/**
	 * Opzione delle impostazioni generali.
	 */
	public const OPTION_GENERAL = 'wpsac_ra_general';

	/**
	 * Opzione delle tipologie utente.
	 */
	public const OPTION_USER_TYPES = 'wpsac_user_types';

	/**
	 * Opzione dei tipi di contenuto.
	 */
	public const OPTION_CONTENT_TYPES = 'wpsac_content_types';

	/**
	 * Opzione delle email.
	 */
	public const OPTION_EMAILS = 'wpsac_ra_emails';

	/**
	 * Identificativo del formato di export.
	 */
	public const EXPORT_FORMAT = 'wpsac-reserved-area';

	/**
	 * Versione del formato di export.
	 */
	public const EXPORT_VERSION = 1;

	/**
	 * Tipologie utente in cache, per slug.
	 *
	 * @var array<string,UserType>|null
	 */
	private ?array $user_types = null;

	/**
	 * Tipi di contenuto in cache, per slug.
	 *
	 * @var array<string,ContentType>|null
	 */
	private ?array $content_types = null;

	/**
	 * Impostazioni generali (con i default per le chiavi mancanti).
	 *
	 * @return array<string,mixed>
	 */
	public function general(): array {
		$saved = get_option( self::OPTION_GENERAL, array() );

		return array_merge( ConfigSanitizer::general_defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Configurazione delle email (con i default per le chiavi mancanti).
	 *
	 * @return array{admin_recipients: string, templates: array<string,array{enabled: bool, subject: string, body: string}>}
	 */
	public function emails(): array {
		$saved    = get_option( self::OPTION_EMAILS, array() );
		$saved    = is_array( $saved ) ? $saved : array();
		$defaults = ConfigSanitizer::emails_defaults();
		$result   = array(
			'admin_recipients' => (string) ( $saved['admin_recipients'] ?? '' ),
			'templates'        => array(),
		);

		foreach ( $defaults['templates'] as $key => $default ) {
			$item = is_array( $saved['templates'][ $key ] ?? null ) ? $saved['templates'][ $key ] : array();

			$result['templates'][ $key ] = array(
				'enabled' => (bool) ( $item['enabled'] ?? $default['enabled'] ),
				'subject' => (string) ( $item['subject'] ?? '' ),
				'body'    => (string) ( $item['body'] ?? '' ),
			);
		}

		return $result;
	}

	/**
	 * Tutte le tipologie utente, per slug.
	 *
	 * @return array<string,UserType>
	 */
	public function user_types(): array {
		if ( null === $this->user_types ) {
			$this->user_types = array();

			foreach ( $this->read_list( self::OPTION_USER_TYPES ) as $data ) {
				$type = UserType::from_array( $this->translate_user_type( $data ) );

				if ( '' !== $type->slug ) {
					$this->user_types[ $type->slug ] = $type;
				}
			}
		}

		return $this->user_types;
	}

	/**
	 * Tipologia per slug.
	 *
	 * @param string $slug Slug della tipologia.
	 * @return UserType|null
	 */
	public function user_type( string $slug ): ?UserType {
		return $this->user_types()[ $slug ] ?? null;
	}

	/**
	 * Tipologia associata a un ruolo WordPress.
	 *
	 * @param string $role Slug del ruolo.
	 * @return UserType|null
	 */
	public function user_type_by_role( string $role ): ?UserType {
		if ( ! str_starts_with( $role, UserType::ROLE_PREFIX ) ) {
			return null;
		}

		return $this->user_type( substr( $role, strlen( UserType::ROLE_PREFIX ) ) );
	}

	/**
	 * Ruoli WordPress di tutte le tipologie.
	 *
	 * @return array<int,string>
	 */
	public function reserved_roles(): array {
		return array_values( array_map( static fn( UserType $type ): string => $type->role(), $this->user_types() ) );
	}

	/**
	 * Tutti i tipi di contenuto, per slug.
	 *
	 * @return array<string,ContentType>
	 */
	public function content_types(): array {
		if ( null === $this->content_types ) {
			$this->content_types = array();

			foreach ( $this->read_list( self::OPTION_CONTENT_TYPES ) as $data ) {
				$type = ContentType::from_array( $this->translate_content_type( $data ) );

				if ( '' !== $type->slug ) {
					$this->content_types[ $type->slug ] = $type;
				}
			}
		}

		return $this->content_types;
	}

	/**
	 * Tipo di contenuto per slug.
	 *
	 * @param string $slug Slug del tipo.
	 * @return ContentType|null
	 */
	public function content_type( string $slug ): ?ContentType {
		return $this->content_types()[ $slug ] ?? null;
	}

	/**
	 * Tipo di contenuto associato a un post type.
	 *
	 * @param string $post_type Nome del post type.
	 * @return ContentType|null
	 */
	public function content_type_for_post_type( string $post_type ): ?ContentType {
		if ( ! str_starts_with( $post_type, ContentType::POST_TYPE_PREFIX ) ) {
			return null;
		}

		return $this->content_type( substr( $post_type, strlen( ContentType::POST_TYPE_PREFIX ) ) );
	}

	/**
	 * Nomi dei post type di tutti i tipi di contenuto.
	 *
	 * @return array<int,string>
	 */
	public function post_types(): array {
		return array_values( array_map( static fn( ContentType $type ): string => $type->post_type(), $this->content_types() ) );
	}

	/**
	 * Configurazione completa nel formato di export (e della REST API).
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'format'        => self::EXPORT_FORMAT,
			'version'       => self::EXPORT_VERSION,
			'general'       => $this->general(),
			// Dati originali, mai tradotti: sono quelli che l'amministratore modifica ed esporta.
			'user_types'    => array_values( array_map( static fn( array $data ): array => UserType::from_array( $data )->to_array(), $this->read_list( self::OPTION_USER_TYPES ) ) ),
			'content_types' => array_values( array_map( static fn( array $data ): array => ContentType::from_array( $data )->to_array(), $this->read_list( self::OPTION_CONTENT_TYPES ) ) ),
			'emails'        => $this->emails(),
		);
	}

	/**
	 * Salva una configurazione già validata da ConfigSanitizer.
	 *
	 * @param array{general: array<string,mixed>, user_types: array<int,array<string,mixed>>, content_types: array<int,array<string,mixed>>, emails: array<string,mixed>} $config Configurazione validata.
	 * @return void
	 */
	public function save( array $config ): void {
		$previous = $this->to_array();

		update_option( self::OPTION_GENERAL, $config['general'] );
		update_option( self::OPTION_USER_TYPES, $config['user_types'] );
		update_option( self::OPTION_CONTENT_TYPES, $config['content_types'] );
		update_option( self::OPTION_EMAILS, $config['emails'] );

		$this->user_types    = null;
		$this->content_types = null;

		/**
		 * Dopo il salvataggio della configurazione dell'area riservata.
		 *
		 * Lo usano la gestione dei ruoli (creazione e rimozione) e la registrazione dei CPT
		 * (rigenerazione delle regole di rewrite).
		 *
		 * @param array<string,mixed> $current  Configurazione salvata (formato di export).
		 * @param array<string,mixed> $previous Configurazione precedente (formato di export).
		 */
		do_action( 'wpsac_reserved_area_config_saved', $this->to_array(), $previous );
	}

	/**
	 * Indica se le etichette vanno tradotte: solo sul frontend.
	 *
	 * In amministrazione e nella REST servono i testi originali (sono quelli che si modificano,
	 * e i ruoli prendono il nome dalla tipologia).
	 *
	 * @return bool
	 */
	private function should_translate(): bool {
		return ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! wp_doing_cron();
	}

	/**
	 * Traduce un'etichetta della configurazione (filtro `wpsac_config_string`).
	 *
	 * @param string $value Testo originale.
	 * @param string $name  Nome univoco della stringa (es. `user_type_press_label`).
	 * @return string
	 */
	private function translate( string $value, string $name ): string {
		/**
		 * Filtra un'etichetta della configurazione dell'area riservata mostrata sul frontend.
		 *
		 * Lo usa l'integrazione WPML. Le opzioni dei campi select e radio non passano da qui:
		 * sono anche i valori salvati, e tradurle romperebbe la validazione.
		 *
		 * @param string $value Testo originale.
		 * @param string $name  Nome univoco della stringa.
		 */
		return (string) apply_filters( 'wpsac_config_string', $value, $name );
	}

	/**
	 * Etichette tradotte di una tipologia (dati grezzi).
	 *
	 * @param array<string,mixed> $data Dati della tipologia.
	 * @return array<string,mixed>
	 */
	private function translate_user_type( array $data ): array {
		if ( ! $this->should_translate() ) {
			return $data;
		}

		$slug          = (string) ( $data['slug'] ?? '' );
		$data['label'] = $this->translate( (string) ( $data['label'] ?? '' ), 'user_type_' . $slug . '_label' );

		foreach ( is_array( $data['fields'] ?? null ) ? $data['fields'] : array() as $index => $field ) {
			if ( is_array( $field ) ) {
				$data['fields'][ $index ]['label'] = $this->translate( (string) ( $field['label'] ?? '' ), 'user_type_' . $slug . '_field_' . ( $field['key'] ?? '' ) . '_label' );
			}
		}

		return $data;
	}

	/**
	 * Etichette tradotte di un tipo di contenuto (dati grezzi).
	 *
	 * @param array<string,mixed> $data Dati del tipo.
	 * @return array<string,mixed>
	 */
	private function translate_content_type( array $data ): array {
		if ( ! $this->should_translate() ) {
			return $data;
		}

		$slug = (string) ( $data['slug'] ?? '' );

		foreach ( array( 'singular', 'plural' ) as $key ) {
			$data[ $key ] = $this->translate( (string) ( $data[ $key ] ?? '' ), 'content_type_' . $slug . '_' . $key );
		}

		return $data;
	}

	/**
	 * Legge un'opzione che contiene un elenco di array.
	 *
	 * @param string $option Nome dell'opzione.
	 * @return array<int,array<string,mixed>>
	 */
	private function read_list( string $option ): array {
		$value = get_option( $option, array() );

		return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : array();
	}
}
