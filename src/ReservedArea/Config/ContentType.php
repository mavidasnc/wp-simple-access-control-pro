<?php
/**
 * Tipo di contenuto riservato.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Config;

/**
 * Tipo di contenuto riservato (es. Cataloghi, Listini): valore immutabile.
 *
 * Ogni tipo diventa un custom post type `wpsac_{slug}`; titolo e immagine in evidenza
 * ci sono sempre, gli altri campi si attivano per tipo.
 */
final class ContentType {

	/**
	 * Prefisso del post type: con 6 caratteri lascia 14 caratteri allo slug (limite WP: 20).
	 */
	public const POST_TYPE_PREFIX = 'wpsac_';

	/**
	 * Lunghezza massima dello slug (20 - prefisso).
	 */
	public const MAX_SLUG_LENGTH = 14;

	/**
	 * Suffisso della tassonomia del tipo.
	 */
	public const TAXONOMY_SUFFIX = '_cat';

	/**
	 * Campi attivabili per tipo, con il loro default.
	 */
	public const FIELDS = array(
		'file'        => true,
		'files'       => false,
		'video'       => false,
		'description' => false,
		'taxonomy'    => false,
	);

	/**
	 * Icona di default nel menu di amministrazione.
	 */
	public const DEFAULT_ICON = 'dashicons-media-document';

	/**
	 * Costruttore.
	 *
	 * @param string             $slug               Slug del tipo (≤ 14 caratteri).
	 * @param string             $singular           Nome singolare.
	 * @param string             $plural             Nome plurale.
	 * @param string             $rewrite_slug       Slug negli URL.
	 * @param string             $icon               Dashicon del menu.
	 * @param array<string,bool> $fields            Campi attivi (vedi FIELDS).
	 * @param array<int,string>  $default_user_types Tipologie che vedono il tipo per default; vuoto = tutte.
	 */
	public function __construct(
		public readonly string $slug,
		public readonly string $singular,
		public readonly string $plural,
		public readonly string $rewrite_slug,
		public readonly string $icon = self::DEFAULT_ICON,
		public readonly array $fields = self::FIELDS,
		public readonly array $default_user_types = array()
	) {}

	/**
	 * Nome del custom post type.
	 *
	 * @return string
	 */
	public function post_type(): string {
		return self::POST_TYPE_PREFIX . $this->slug;
	}

	/**
	 * Nome della tassonomia del tipo.
	 *
	 * @return string
	 */
	public function taxonomy(): string {
		return $this->post_type() . self::TAXONOMY_SUFFIX;
	}

	/**
	 * Indica se un campo è attivo per questo tipo.
	 *
	 * @param string $field Chiave del campo (vedi FIELDS).
	 * @return bool
	 */
	public function has_field( string $field ): bool {
		return ! empty( $this->fields[ $field ] );
	}

	/**
	 * Crea il tipo da un array già sanitizzato (vedi ConfigSanitizer).
	 *
	 * @param array<string,mixed> $data Dati del tipo.
	 * @return self
	 */
	public static function from_array( array $data ): self {
		$raw_fields = is_array( $data['fields'] ?? null ) ? $data['fields'] : array();
		$fields     = array();

		foreach ( self::FIELDS as $key => $default ) {
			$fields[ $key ] = array_key_exists( $key, $raw_fields ) ? (bool) $raw_fields[ $key ] : $default;
		}

		$slug = (string) ( $data['slug'] ?? '' );

		return new self(
			$slug,
			(string) ( $data['singular'] ?? '' ),
			(string) ( $data['plural'] ?? '' ),
			(string) ( $data['rewrite_slug'] ?? $slug ),
			(string) ( $data['icon'] ?? self::DEFAULT_ICON ),
			$fields,
			array_values( array_map( 'strval', is_array( $data['default_user_types'] ?? null ) ? $data['default_user_types'] : array() ) )
		);
	}

	/**
	 * Rappresentazione come array (formato di salvataggio ed export).
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'slug'               => $this->slug,
			'singular'           => $this->singular,
			'plural'             => $this->plural,
			'rewrite_slug'       => $this->rewrite_slug,
			'icon'               => $this->icon,
			'fields'             => $this->fields,
			'default_user_types' => $this->default_user_types,
		);
	}
}
