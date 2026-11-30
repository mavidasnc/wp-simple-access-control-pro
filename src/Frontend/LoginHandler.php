<?php
/**
 * Gestione del POST del form di login.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\Frontend;

use WPSimpleAccessControl\Domain\AccessOutcome;
use WPSimpleAccessControl\Logging\AccessLogger;
use WPSimpleAccessControl\ReservedArea\Users\StatusGuard;
use WPSimpleAccessControl\Security\Authenticator;
use WPSimpleAccessControl\Security\LoginRateLimiter;
use WPSimpleAccessControl\Support\Settings;

/**
 * Elabora l'azione `wpsac_do_login` (via admin-post.php).
 *
 * In caso di errore ritorna alla pagina protetta con un codice nella query
 * (pattern Post/Redirect/Get), così il form si ricarica e il refresh non
 * rinvia le credenziali.
 */
class LoginHandler {

	/**
	 * Nome dell'azione di admin-post.php.
	 */
	public const ACTION = 'wpsac_do_login';

	/**
	 * Azione del nonce del form.
	 */
	public const NONCE_ACTION = 'wpsac_login';

	/**
	 * Impostazioni globali.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Registro accessi.
	 *
	 * @var AccessLogger
	 */
	private AccessLogger $logger;

	/**
	 * Limitazione dei tentativi di login.
	 *
	 * @var LoginRateLimiter
	 */
	private LoginRateLimiter $limiter;

	/**
	 * Autenticazione.
	 *
	 * @var Authenticator
	 */
	private Authenticator $authenticator;

	/**
	 * Costruttore.
	 *
	 * @param Settings         $settings      Impostazioni globali.
	 * @param AccessLogger     $logger        Registro accessi.
	 * @param LoginRateLimiter $limiter       Limitazione dei tentativi di login.
	 * @param Authenticator    $authenticator Autenticazione.
	 */
	public function __construct( Settings $settings, AccessLogger $logger, LoginRateLimiter $limiter, Authenticator $authenticator ) {
		$this->settings      = $settings;
		$this->logger        = $logger;
		$this->limiter       = $limiter;
		$this->authenticator = $authenticator;
	}

	/**
	 * Aggancia gli hook (utenti anonimi e già loggati che cambiano account).
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Elabora il login e reindirizza.
	 *
	 * @return void
	 */
	public function handle(): void {
		$redirect_to = $this->requested_redirect();

		// Pagina del form, per tornarci in caso di errore (può essere diversa dalla destinazione).
		$back_to = $this->requested_redirect( 'wpsac_back' );
		$back_to = '' !== $back_to ? $back_to : $redirect_to;

		// Contenuto da cui arriva il login: serve solo al registro accessi.
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce viene verificato subito sotto, prima di agire sui dati.

		// 1. Nonce.
		$nonce = isset( $_POST['wpsac_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['wpsac_nonce'] ) ) : '';

		if ( false === wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			$this->back_with_error( $back_to, 'nonce' );
		}

		// 2. Credenziali. La password non va sanitizzata: qualsiasi alterazione la renderebbe errata.
		$login    = isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '';
		$password = isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( '' === $login || '' === $password ) {
			$this->back_with_error( $back_to, 'empty' );
		}

		// 3. Rate limit: dopo troppi errori l'IP è bloccato e le credenziali non vengono nemmeno provate.
		if ( $this->limiter->is_limited() ) {
			$this->logger->log( $post_id, AccessOutcome::LOGIN_RATE_LIMITED, 0 );
			$this->back_with_error( $back_to, 'rate_limited' );
		}

		// 4. Autenticazione: imposta i cookie e fa scattare `wp_login` (e quindi il 2FA, se attivo).
		$result = $this->authenticator->sign_on(
			$login,
			$password,
			! empty( $_POST['rememberme'] ) && (bool) $this->settings->get( 'enable_remember_me' )
		);

		// Credenziali giuste ma account in attesa o rifiutato: non è un tentativo fallito (StatusGuard lo registra già).
		if ( StatusGuard::ERROR_PENDING === $result->error_code ) {
			$this->back_with_error( $back_to, 'pending' );
		}

		if ( StatusGuard::ERROR_REJECTED === $result->error_code ) {
			$this->back_with_error( $back_to, 'rejected' );
		}

		if ( null === $result->user ) {
			$this->limiter->record_failure();
			$this->logger->log( $post_id, AccessOutcome::LOGIN_FAILED, 0 );
			$this->back_with_error( $back_to, 'failed' );
		}

		$user = $result->user;

		$this->limiter->clear();
		$this->logger->log( $post_id, AccessOutcome::LOGIN_SUCCESS, $user->ID );

		/**
		 * Filtra la pagina a cui torna l'utente dopo il login dal form del plugin.
		 *
		 * @param string   $redirect_to URL di ritorno (già validato).
		 * @param \WP_User $user        Utente autenticato.
		 * @param bool     $by_type     True se il form chiede la pagina della tipologia utente.
		 */
		$redirect_to = (string) apply_filters( 'wpsac_login_redirect', $redirect_to, $user, ! empty( $_POST['wpsac_redirect_by_type'] ) );

		// 5. Torna al contenuto originale (o alla pagina scelta dal filtro, purché del sito).
		wp_safe_redirect( wp_validate_redirect( $redirect_to, home_url( '/' ) ) );
		exit;
	}

	/**
	 * URL ricevuto dal form, validato (solo URL del sito).
	 *
	 * @param string $field Campo del form: `redirect_to` (destinazione) o `wpsac_back` (pagina del form).
	 * @return string Per `redirect_to` la home se manca; per gli altri campi stringa vuota.
	 */
	private function requested_redirect( string $field = 'redirect_to' ): string {
		$raw = isset( $_POST[ $field ] ) ? esc_url_raw( wp_unslash( $_POST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce viene verificato in handle(), prima di agire sui dati.

		if ( 'redirect_to' !== $field && '' === $raw ) {
			return '';
		}

		return wp_validate_redirect( $raw, 'redirect_to' === $field ? home_url( '/' ) : '' );
	}

	/**
	 * Torna alla pagina protetta con un codice d'errore.
	 *
	 * @param string $redirect_to URL di ritorno.
	 * @param string $code        Codice dell'errore (vedi LoginRenderer::resolve_error()).
	 * @return never
	 */
	private function back_with_error( string $redirect_to, string $code ): never {
		wp_safe_redirect( add_query_arg( LoginRenderer::ERROR_QUERY_ARG, $code, $redirect_to ) );
		exit;
	}
}
