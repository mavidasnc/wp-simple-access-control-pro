<?php
/**
 * Cartella protetta dei file dell'area riservata.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Download;

use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Content\ItemMeta;

/**
 * Sposta i file degli elementi riservati in `uploads/wpsac-protected/`, dove il web server
 * non li serve direttamente: si scaricano solo dall'endpoint del plugin.
 *
 * - Su Apache la cartella è chiusa da un `.htaccess`; su nginx serve una regola nel server
 *   (vedi README). Un controllo periodico avvisa l'amministratore se i file sono raggiungibili.
 * - Si spostano anche le dimensioni generate (anteprime di immagini e PDF) e l'originale
 *   delle immagini ridimensionate; l'allegato resta nella Media Library.
 */
class ProtectedStorage {

	/**
	 * Nome della cartella dentro uploads.
	 */
	public const DIR = 'wpsac-protected';

	/**
	 * Meta sull'allegato: file protetto.
	 */
	public const META_PROTECTED = '_wpsac_protected_file';

	/**
	 * Meta sull'allegato: elemento riservato che lo usa (un valore per elemento).
	 */
	public const META_ITEM = '_wpsac_protected_item';

	/**
	 * File sentinella per il controllo di raggiungibilità.
	 */
	private const SENTINEL = 'wpsac-check.txt';

	/**
	 * Transient con l'esito del controllo di raggiungibilità.
	 */
	private const CHECK_TRANSIENT = 'wpsac_protected_check';

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository $config Configurazione dell'area riservata.
	 */
	public function __construct( ConfigRepository $config ) {
		$this->config = $config;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		// Dopo il salvataggio dei meta (con il block editor arrivano prima di wp_after_insert_post).
		add_action( 'wp_after_insert_post', array( $this, 'protect_item_files' ), 20, 2 );
		add_action( 'admin_notices', array( $this, 'maybe_warn_exposed' ) );
	}

	/**
	 * Protegge i file a cui dà accesso un elemento riservato appena salvato.
	 *
	 * @param mixed $post_id ID del contenuto.
	 * @param mixed $post    Contenuto.
	 * @return void
	 */
	public function protect_item_files( $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || null === $this->config->content_type_for_post_type( $post->post_type ) || wp_is_post_revision( $post ) ) {
			return;
		}

		foreach ( ItemMeta::attachment_ids( (int) $post_id ) as $attachment_id ) {
			$this->protect( $attachment_id, (int) $post_id );
		}
	}

	/**
	 * Indica se un allegato è nella cartella protetta.
	 *
	 * @param int $attachment_id ID dell'allegato.
	 * @return bool
	 */
	public static function is_protected( int $attachment_id ): bool {
		return '1' === (string) get_post_meta( $attachment_id, self::META_PROTECTED, true );
	}

	/**
	 * Elemento da cui si scarica un allegato: uno di quelli che lo usano ancora, meglio se pubblicato.
	 *
	 * @param int $attachment_id ID dell'allegato.
	 * @return int 0 se nessun elemento lo usa più.
	 */
	public static function item_for( int $attachment_id ): int {
		$found = 0;

		foreach ( array_map( 'intval', get_post_meta( $attachment_id, self::META_ITEM, false ) ) as $item_id ) {
			if ( ! in_array( $attachment_id, ItemMeta::attachment_ids( $item_id ), true ) ) {
				continue;
			}

			if ( 'publish' === get_post_status( $item_id ) ) {
				return $item_id;
			}

			$found = 0 === $found ? $item_id : $found;
		}

		return $found;
	}

	/**
	 * Sposta un allegato (e le sue dimensioni generate) nella cartella protetta.
	 *
	 * @param int $attachment_id ID dell'allegato.
	 * @param int $item_id       Elemento riservato che lo usa.
	 * @return bool True se il file è (o era già) protetto.
	 */
	public function protect( int $attachment_id, int $item_id ): bool {
		if ( ! in_array( $item_id, array_map( 'intval', get_post_meta( $attachment_id, self::META_ITEM, false ) ), true ) ) {
			add_post_meta( $attachment_id, self::META_ITEM, $item_id );
		}

		if ( self::is_protected( $attachment_id ) ) {
			return true;
		}

		$file = get_attached_file( $attachment_id, true );

		if ( ! is_string( $file ) || '' === $file || ! file_exists( $file ) ) {
			return false;
		}

		$relative = _wp_relative_upload_path( $file );

		// Un file fuori da uploads (percorso assoluto) non si può spostare in modo sicuro.
		if ( '' === $relative || str_starts_with( $relative, '/' ) || 1 === preg_match( '#^[a-z]:#i', $relative ) ) {
			return false;
		}

		$basedir    = trailingslashit( wp_get_upload_dir()['basedir'] );
		$target_rel = self::DIR . '/' . ltrim( $relative, '/' );
		$target     = $basedir . $target_rel;

		$this->ensure_directory();

		$fs = self::filesystem();

		if ( ! wp_mkdir_p( dirname( $target ) ) || ! $fs->move( $file, $target, true ) ) {
			return false;
		}

		// Dimensioni generate e originale delle immagini ridimensionate stanno accanto al file.
		$meta = $this->metadata( $attachment_id );
		$from = trailingslashit( dirname( $file ) );
		$to   = trailingslashit( dirname( $target ) );

		$extra = array_column( is_array( $meta['sizes'] ?? null ) ? $meta['sizes'] : array(), 'file' );

		if ( ! empty( $meta['original_image'] ) ) {
			$extra[] = (string) $meta['original_image'];
		}

		foreach ( array_unique( array_map( 'wp_basename', $extra ) ) as $name ) {
			if ( file_exists( $from . $name ) ) {
				$fs->move( $from . $name, $to . $name, true );
			}
		}

		update_attached_file( $attachment_id, $target );

		if ( isset( $meta['file'] ) ) {
			$meta['file'] = $target_rel;
			wp_update_attachment_metadata( $attachment_id, $meta );
		}

		update_post_meta( $attachment_id, self::META_PROTECTED, '1' );

		return true;
	}

	/**
	 * Metadati di un allegato come array generico (le chiavi variano per tipo di file).
	 *
	 * @param int $attachment_id ID dell'allegato.
	 * @return array<string,mixed>
	 */
	private function metadata( int $attachment_id ): array {
		$meta = get_post_meta( $attachment_id, '_wp_attachment_metadata', true );

		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * Percorso relativo di un file rispetto alla cartella protetta (per X-Accel-Redirect).
	 *
	 * @param string $path Percorso assoluto.
	 * @return string
	 */
	public static function relative_to_directory( string $path ): string {
		$dir = trailingslashit( wp_get_upload_dir()['basedir'] ) . self::DIR . '/';

		return str_starts_with( $path, $dir ) ? substr( $path, strlen( $dir ) ) : wp_basename( $path );
	}

	/**
	 * Crea la cartella protetta con `.htaccess`, `index.php` e il file sentinella.
	 *
	 * @return void
	 */
	public function ensure_directory(): void {
		$dir = trailingslashit( wp_get_upload_dir()['basedir'] ) . self::DIR;

		if ( ! wp_mkdir_p( $dir ) ) {
			return;
		}

		$fs    = self::filesystem();
		$files = array(
			'.htaccess'    => "# WP Simple Access Control: files are served only by the plugin download endpoint.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n",
			'index.php'    => "<?php\n// Silence is golden.\n",
			self::SENTINEL => "If you can read this file from a browser, the protected folder is exposed.\n",
		);

		foreach ( $files as $name => $content ) {
			if ( ! file_exists( $dir . '/' . $name ) ) {
				$fs->put_contents( $dir . '/' . $name, $content, 0644 );
			}
		}
	}

	/**
	 * Avvisa l'amministratore se i file protetti sono raggiungibili direttamente.
	 *
	 * Il controllo (una richiesta HEAD al file sentinella) si ripete ogni 12 ore e solo
	 * nelle schermate dell'area riservata e della Media Library.
	 *
	 * @return void
	 */
	public function maybe_warn_exposed(): void {
		$screen = get_current_screen();

		if ( ! current_user_can( 'manage_options' ) || null === $screen || ! ( 'upload' === $screen->id || str_contains( (string) $screen->id, 'wpsac' ) ) ) {
			return;
		}

		$status = get_transient( self::CHECK_TRANSIENT );

		if ( false === $status ) {
			$this->ensure_directory();

			$response = wp_remote_head(
				trailingslashit( wp_get_upload_dir()['baseurl'] ) . self::DIR . '/' . self::SENTINEL,
				array(
					'timeout'     => 5,
					'redirection' => 0,
					'sslverify'   => false,
				)
			);

			// Un errore di rete non dice nulla: si ritenta più tardi senza avvisare.
			$status = is_wp_error( $response ) ? 'unknown' : ( 200 === (int) wp_remote_retrieve_response_code( $response ) ? 'exposed' : 'ok' );

			set_transient( self::CHECK_TRANSIENT, $status, 12 * HOUR_IN_SECONDS );
		}

		if ( 'exposed' !== $status ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
			esc_html__( 'Reserved area: protected files are reachable without logging in.', 'wp-simple-access-control' ),
			esc_html(
				sprintf(
					/* translators: %s: folder name. */
					__( 'The web server ignores the .htaccess file of the "%s" folder (for example on nginx). Deny the access to that folder in the server configuration: see the plugin README.', 'wp-simple-access-control' ),
					'uploads/' . self::DIR
				)
			)
		);
	}

	/**
	 * Accesso diretto al filesystem (i file stanno nella cartella uploads, scrivibile da PHP).
	 *
	 * @return \WP_Filesystem_Direct
	 */
	private static function filesystem(): \WP_Filesystem_Direct {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

		return new \WP_Filesystem_Direct( null );
	}
}
