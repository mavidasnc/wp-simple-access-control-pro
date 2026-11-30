<?php
/**
 * Integrazione con WPML.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\I18n;

use WPSimpleAccessControl\Admin\BlockEditor\PanelRegistrar;
use WPSimpleAccessControl\Admin\BlockEditor\RuleSynchronizer;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;

/**
 * Rende l'area riservata multilingua con WPML (si attiva solo se WPML è presente):
 * - pagine scelte nella configurazione (ringraziamento, login, privacy, sezioni) nella lingua corrente;
 * - etichette della configurazione e testi personalizzati delle email registrati in
 *   String Translation e tradotti sul frontend;
 * - CPT e tassonomie dei tipi di contenuto traducibili;
 * - regole di accesso riallineate quando WPML copia i meta `_wpsac_*` sulle traduzioni.
 *
 * I meta da copiare sulle traduzioni sono dichiarati in `wpml-config.xml`.
 */
class WpmlIntegration {

	/**
	 * Contesto delle stringhe in WPML String Translation.
	 */
	public const CONTEXT = 'wp-simple-access-control';

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Sincronizzazione delle regole con la tabella.
	 *
	 * @var RuleSynchronizer
	 */
	private RuleSynchronizer $rules;

	/**
	 * Contenuti già risincronizzati in questa richiesta.
	 *
	 * @var array<int,bool>
	 */
	private array $synced = array();

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository $config Configurazione dell'area riservata.
	 * @param RuleSynchronizer $rules  Sincronizzazione delle regole con la tabella.
	 */
	public function __construct( ConfigRepository $config, RuleSynchronizer $rules ) {
		$this->config = $config;
		$this->rules  = $rules;
	}

	/**
	 * Indica se WPML è attivo.
	 *
	 * @return bool
	 */
	public static function is_active(): bool {
		return defined( 'ICL_SITEPRESS_VERSION' );
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wpsac_page_id', array( $this, 'translate_page_id' ) );
		add_filter( 'wpsac_config_string', array( $this, 'translate_string' ), 10, 2 );
		add_filter( 'wpsac_email_texts', array( $this, 'translate_email' ), 10, 4 );
		add_action( 'wpsac_reserved_area_config_saved', array( $this, 'on_config_saved' ) );
		add_action( 'added_post_meta', array( $this, 'maybe_resync_rule' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'maybe_resync_rule' ), 10, 3 );
	}

	/**
	 * Pagina nella lingua corrente (o quella originale se non è tradotta).
	 *
	 * @param mixed $page_id ID della pagina.
	 * @return int
	 */
	public function translate_page_id( $page_id ): int {
		return (int) apply_filters( 'wpml_object_id', (int) $page_id, 'page', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook di WPML.
	}

	/**
	 * Etichetta della configurazione nella lingua corrente.
	 *
	 * @param mixed $value Testo originale.
	 * @param mixed $name  Nome della stringa.
	 * @return string
	 */
	public function translate_string( $value, $name ): string {
		return (string) apply_filters( 'wpml_translate_single_string', (string) $value, self::CONTEXT, (string) $name ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook di WPML.
	}

	/**
	 * Testi personalizzati di un'email nella lingua dell'utente.
	 *
	 * I testi predefiniti sono già tradotti con gettext.
	 *
	 * @param mixed $texts  Oggetto e testo.
	 * @param mixed $key    Chiave dell'email.
	 * @param mixed $custom True se i testi sono personalizzati.
	 * @param mixed $user   Utente destinatario.
	 * @return mixed
	 */
	public function translate_email( $texts, $key, $custom, $user ) {
		if ( ! $custom || ! is_array( $texts ) ) {
			return $texts;
		}

		$language = $user instanceof \WP_User ? $this->language_of_locale( get_user_locale( $user ) ) : null;

		foreach ( array( 'subject', 'body' ) as $part ) {
			$texts[ $part ] = (string) apply_filters( 'wpml_translate_single_string', (string) ( $texts[ $part ] ?? '' ), self::CONTEXT, 'email_' . $key . '_' . $part, $language ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook di WPML.
		}

		return $texts;
	}

	/**
	 * Registra le stringhe in String Translation e rende traducibili CPT e tassonomie.
	 *
	 * @return void
	 */
	public function on_config_saved(): void {
		$data = $this->config->to_array();

		foreach ( $data['user_types'] as $type ) {
			$this->register_string( 'user_type_' . $type['slug'] . '_label', (string) $type['label'] );

			foreach ( $type['fields'] as $field ) {
				$this->register_string( 'user_type_' . $type['slug'] . '_field_' . $field['key'] . '_label', (string) $field['label'] );
			}
		}

		foreach ( $data['content_types'] as $type ) {
			$this->register_string( 'content_type_' . $type['slug'] . '_singular', (string) $type['singular'] );
			$this->register_string( 'content_type_' . $type['slug'] . '_plural', (string) $type['plural'] );

			do_action( 'wpml_set_translation_mode_for_post_type', 'wpsac_' . $type['slug'], 'translate' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook di WPML.
		}

		foreach ( $data['emails']['templates'] as $key => $template ) {
			foreach ( array( 'subject', 'body' ) as $part ) {
				if ( '' !== $template[ $part ] ) {
					$this->register_string( 'email_' . $key . '_' . $part, (string) $template[ $part ] );
				}
			}
		}
	}

	/**
	 * Riallinea la regola di un contenuto quando WPML ne copia i meta sulla traduzione.
	 *
	 * WPML scrive i meta dopo aver creato la traduzione, quando `wp_after_insert_post`
	 * (che di solito sincronizza la tabella) è già passato.
	 *
	 * @param mixed $meta_id  ID del meta.
	 * @param mixed $post_id  ID del contenuto.
	 * @param mixed $meta_key Chiave del meta.
	 * @return void
	 */
	public function maybe_resync_rule( $meta_id, $post_id, $meta_key ): void {
		$post_id = (int) $post_id;

		if ( ! in_array( $meta_key, array( PanelRegistrar::META_ENABLED, PanelRegistrar::META_ROLES, PanelRegistrar::META_LOGIN_MESSAGE ), true ) || isset( $this->synced[ $post_id ] ) ) {
			return;
		}

		$this->synced[ $post_id ] = true;

		// La sincronizzazione legge tutti i meta: si fa a fine richiesta, quando WPML li ha copiati tutti.
		add_action(
			'shutdown',
			function () use ( $post_id ): void {
				$post = get_post( $post_id );

				if ( $post instanceof \WP_Post ) {
					$this->rules->sync( $post_id, $post );
				}
			}
		);
	}

	/**
	 * Registra una stringa in WPML String Translation.
	 *
	 * @param string $name  Nome univoco.
	 * @param string $value Testo originale.
	 * @return void
	 */
	private function register_string( string $name, string $value ): void {
		if ( '' !== $value ) {
			do_action( 'wpml_register_single_string', self::CONTEXT, $name, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook di WPML.
		}
	}

	/**
	 * Codice della lingua WPML che usa un locale (null se nessuna).
	 *
	 * @param string $locale Locale (es. en_US).
	 * @return string|null
	 */
	private function language_of_locale( string $locale ): ?string {
		$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook di WPML.

		foreach ( is_array( $languages ) ? $languages : array() as $code => $language ) {
			if ( is_array( $language ) && ( $language['default_locale'] ?? '' ) === $locale ) {
				return (string) $code;
			}
		}

		return null;
	}
}
