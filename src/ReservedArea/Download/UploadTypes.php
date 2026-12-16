<?php
/**
 * Formati di file aggiuntivi per l'area riservata.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Download;

use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;

/**
 * Permette di caricare nella Media Library i formati scelti nella configurazione
 * (es. installer) che WordPress non accetta.
 *
 * Vale solo per chi può modificare i contenuti altrui (editor e amministratori): un file
 * resta pubblico finché non viene scelto in un elemento, e un autore non deve poter
 * ospitare eseguibili sul sito.
 */
class UploadTypes {

	/**
	 * Formati mai ammessi: il server potrebbe eseguirli, o il browser aprirli come pagina del sito.
	 */
	private const BLOCKED = '/^(php\d*|phtml|phtm|pht|phps|phar|inc|cgi|fcgi|pl|py|rb|lua|asp|aspx|ashx|asmx|cer|cfm|jsp|jspx|shtml?|stm|html?|xht|xhtml|xml|xsl|xslt|js|mjs|svgz?|swf|htaccess|htpasswd)$/';

	/**
	 * Tipo MIME dei formati aggiuntivi: un file binario da scaricare.
	 */
	private const MIME = 'application/octet-stream';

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
		// Priorità 5: in multisite l'elenco deciso dall'amministratore di rete (priorità 10) resta l'ultima parola.
		add_filter( 'upload_mimes', array( $this, 'add_mimes' ), 5 );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'accept_detected_type' ), 10, 3 );
	}

	/**
	 * Indica se un'estensione si può aggiungere ai formati ammessi.
	 *
	 * @param string $extension Estensione senza punto, minuscola.
	 * @return bool
	 */
	public static function is_safe( string $extension ): bool {
		return 1 === preg_match( '/^[a-z0-9_-]{1,12}$/', $extension ) && 1 !== preg_match( self::BLOCKED, $extension );
	}

	/**
	 * Aggiunge i formati scelti a quelli ammessi da WordPress.
	 *
	 * @param mixed $mimes Formati ammessi (estensioni => tipo MIME).
	 * @return array<string,string>
	 */
	public function add_mimes( $mimes ): array {
		$mimes = is_array( $mimes ) ? $mimes : array();

		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return $mimes;
		}

		foreach ( $this->extensions() as $extension ) {
			// Un formato che WordPress conosce già mantiene il suo tipo e i suoi controlli.
			if ( false === wp_check_filetype( 'file.' . $extension, $mimes )['ext'] ) {
				$mimes[ $extension ] = self::MIME;
			}
		}

		return $mimes;
	}

	/**
	 * Accetta i formati aggiuntivi anche se il tipo rilevato dal contenuto è un altro.
	 *
	 * WordPress rifiuta un file se il tipo rilevato non coincide con quello dichiarato: per
	 * un .exe o un .cab il sistema rileva tipi diversi da un server all'altro.
	 *
	 * @param mixed $data     Esito del controllo (ext, type, proper_filename).
	 * @param mixed $file     Percorso del file.
	 * @param mixed $filename Nome del file.
	 * @return mixed
	 */
	public function accept_detected_type( $data, $file, $filename ) {
		$extension = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );

		if ( ! is_array( $data ) || ! empty( $data['ext'] ) || ! in_array( $extension, $this->extensions(), true ) || self::MIME !== ( get_allowed_mime_types()[ $extension ] ?? '' ) ) {
			return $data;
		}

		$data['ext']  = $extension;
		$data['type'] = self::MIME;

		return $data;
	}

	/**
	 * Estensioni scelte nella configurazione.
	 *
	 * @return array<int,string>
	 */
	private function extensions(): array {
		return array_values( array_filter( (array) $this->config->general()['upload_extensions'], static fn( $extension ): bool => is_string( $extension ) && self::is_safe( $extension ) ) );
	}
}
