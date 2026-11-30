<?php
/**
 * Tipologia di utente dell'area riservata.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Config;

/**
 * Tipologia di utente (es. Press, Professionista): valore immutabile.
 *
 * Ogni tipologia corrisponde a un ruolo WordPress `wpsac_{slug}`, creato dal plugin
 * e assegnato all'utente solo quando la registrazione viene approvata.
 */
final class UserType {

	/**
	 * Prefisso del ruolo WordPress associato alla tipologia.
	 */
	public const ROLE_PREFIX = 'wpsac_';

	/**
	 * Lunghezza massima dello slug.
	 */
	public const MAX_SLUG_LENGTH = 26;

	/**
	 * Modalità di approvazione ammesse.
	 */
	public const APPROVALS = array( 'manual', 'auto' );

	/**
	 * Costruttore.
	 *
	 * @param string                $slug                   Slug della tipologia.
	 * @param string                $label                  Nome della tipologia (anche nome del ruolo).
	 * @param string                $approval               `manual` oppure `auto`.
	 * @param int                   $thank_you_page_id      Pagina mostrata dopo la registrazione (0 = stessa pagina).
	 * @param int                   $login_redirect_page_id Pagina dopo il login (0 = pagina di partenza).
	 * @param bool                  $block_admin            True se gli utenti non accedono a wp-admin.
	 * @param array<int,ExtraField> $fields                 Campi extra del form di registrazione.
	 */
	public function __construct(
		public readonly string $slug,
		public readonly string $label,
		public readonly string $approval = 'manual',
		public readonly int $thank_you_page_id = 0,
		public readonly int $login_redirect_page_id = 0,
		public readonly bool $block_admin = true,
		public readonly array $fields = array()
	) {}

	/**
	 * Slug del ruolo WordPress associato.
	 *
	 * @return string
	 */
	public function role(): string {
		return self::ROLE_PREFIX . $this->slug;
	}

	/**
	 * Indica se le registrazioni richiedono l'approvazione di un amministratore.
	 *
	 * @return bool
	 */
	public function requires_approval(): bool {
		return 'manual' === $this->approval;
	}

	/**
	 * Crea la tipologia da un array già sanitizzato (vedi ConfigSanitizer).
	 *
	 * @param array<string,mixed> $data Dati della tipologia.
	 * @return self
	 */
	public static function from_array( array $data ): self {
		$fields = array();

		foreach ( is_array( $data['fields'] ?? null ) ? $data['fields'] : array() as $field ) {
			if ( is_array( $field ) ) {
				$fields[] = ExtraField::from_array( $field );
			}
		}

		return new self(
			(string) ( $data['slug'] ?? '' ),
			(string) ( $data['label'] ?? '' ),
			in_array( $data['approval'] ?? '', self::APPROVALS, true ) ? (string) $data['approval'] : 'manual',
			(int) ( $data['thank_you_page_id'] ?? 0 ),
			(int) ( $data['login_redirect_page_id'] ?? 0 ),
			! array_key_exists( 'block_admin', $data ) || ! empty( $data['block_admin'] ),
			$fields
		);
	}

	/**
	 * Rappresentazione come array (formato di salvataggio ed export).
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'slug'                   => $this->slug,
			'label'                  => $this->label,
			'approval'               => $this->approval,
			'thank_you_page_id'      => $this->thank_you_page_id,
			'login_redirect_page_id' => $this->login_redirect_page_id,
			'block_admin'            => $this->block_admin,
			'fields'                 => array_map( static fn( ExtraField $field ): array => $field->to_array(), $this->fields ),
		);
	}
}
