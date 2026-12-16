<?php
/**
 * Gestione dell'invio del form di registrazione.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Registration;

use WPSimpleAccessControl\Domain\AccessOutcome;
use WPSimpleAccessControl\Logging\AccessLogger;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Config\UserType;
use WPSimpleAccessControl\ReservedArea\Support\PageLink;
use WPSimpleAccessControl\ReservedArea\Users\UserStatus;
use WPSimpleAccessControl\Security\RequestRateLimiter;

/**
 * Elabora l'azione `wpsac_register` (via admin-post.php), con il pattern Post/Redirect/Get.
 *
 * Ordine dei controlli: nonce, tipologia valida, rate limit per IP, anti-spam, validazione
 * dei campi. Con approvazione manuale l'utente nasce senza ruolo e in attesa; con quella
 * automatica riceve subito il ruolo della tipologia. Non usa register_new_user(): le email
 * le invia il Notifier del plugin, non quelle standard di WordPress.
 */
class RegistrationHandler {

	/**
	 * Nome dell'azione di admin-post.php.
	 */
	public const ACTION = 'wpsac_register';

	/**
	 * Azione del nonce del form.
	 */
	public const NONCE_ACTION = 'wpsac_register';

	/**
	 * Parametro di query con l'esito dell'invio.
	 */
	public const RESULT_ARG = 'wpsac_reg';

	/**
	 * Prefisso del transient che conserva errori e valori tra il POST e il GET.
	 */
	private const STATE_PREFIX = 'wpsac_reg_';

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Anti-spam.
	 *
	 * @var SpamGuard
	 */
	private SpamGuard $spam;

	/**
	 * Limite delle registrazioni per IP.
	 *
	 * @var RequestRateLimiter
	 */
	private RequestRateLimiter $limiter;

	/**
	 * Registro accessi.
	 *
	 * @var AccessLogger
	 */
	private AccessLogger $logger;

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository   $config  Configurazione dell'area riservata.
	 * @param SpamGuard          $spam    Anti-spam.
	 * @param RequestRateLimiter $limiter Limite delle registrazioni per IP.
	 * @param AccessLogger       $logger  Registro accessi.
	 */
	public function __construct( ConfigRepository $config, SpamGuard $spam, RequestRateLimiter $limiter, AccessLogger $logger ) {
		$this->config  = $config;
		$this->spam    = $spam;
		$this->limiter = $limiter;
		$this->logger  = $logger;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Elabora l'invio e reindirizza.
	 *
	 * @return void
	 */
	public function handle(): void {
		$back    = $this->requested_redirect();
		$page_id = isset( $_POST['page_id'] ) ? absint( $_POST['page_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verificato subito sotto.
		$nonce   = isset( $_POST['wpsac_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['wpsac_nonce'] ) ) : '';

		if ( false === wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			$this->back( $back, 'error-nonce' );
		}

		$type = $this->config->user_type( isset( $_POST['user_type'] ) ? sanitize_key( wp_unslash( $_POST['user_type'] ) ) : '' );

		if ( null === $type ) {
			$this->back( $back, 'error-type' );
		}

		if ( is_user_logged_in() ) {
			$this->back( $back, 'error-logged-in' );
		}

		if ( $this->limiter->is_limited() ) {
			$this->logger->log( $page_id, AccessOutcome::REGISTRATION_BLOCKED, 0 );
			$this->back( $back, 'error-rate-limited' );
		}

		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ogni campo viene sanitizzato da FormDefinition e SpamGuard.

		if ( ! $this->spam->passes( $post ) ) {
			$this->limiter->record_failure();
			$this->logger->log( $page_id, AccessOutcome::REGISTRATION_BLOCKED, 0 );
			$this->back( $back, 'error-spam' );
		}

		$form   = new FormDefinition( $type );
		$result = $form->validate( $post );

		if ( array() !== $result['errors'] ) {
			// Conta solo l'errore che rivela un'email già registrata: chi sbaglia a compilare non si blocca.
			if ( false !== email_exists( (string) $result['values']['email'] ) ) {
				$this->limiter->record_failure();
			}

			$this->back_with_state( $back, $type, $result['values'], $result['errors'] );
		}

		$user_id = $this->create_user( $type, $result['values'] );

		if ( is_wp_error( $user_id ) ) {
			$this->back_with_state( $back, $type, $result['values'], array( 'general' => $user_id->get_error_message() ) );
		}

		// Ogni registrazione riuscita conta per il limite: frena la creazione di account in serie.
		$this->limiter->record_failure();
		$this->logger->log( $page_id, AccessOutcome::REGISTRATION_CREATED, $user_id );

		$status = UserStatus::get( $user_id );

		/**
		 * Dopo una registrazione dall'area riservata.
		 *
		 * @param int      $user_id ID del nuovo utente.
		 * @param UserType $type    Tipologia scelta.
		 * @param string   $status  Stato iniziale (pending o approved).
		 */
		do_action( 'wpsac_user_registered', $user_id, $type, $status );

		$thank_you = PageLink::url( $type->thank_you_page_id );

		if ( '' !== $thank_you ) {
			wp_safe_redirect( $thank_you );
			exit;
		}

		$this->back( $back, 'done-' . $status );
	}

	/**
	 * Legge l'esito di un invio per mostrarlo nel form.
	 *
	 * @param string $user_type Slug della tipologia del form che chiede lo stato.
	 * @return array{code: string, values: array<string,mixed>, errors: array<string,string>}
	 */
	public static function read_state( string $user_type ): array {
		$empty = array(
			'code'   => '',
			'values' => array(),
			'errors' => array(),
		);

		// Lettura di un esito appena prodotto dal POST: il token è casuale e monouso.
		$token = isset( $_GET[ self::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::RESULT_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' === $token ) {
			return $empty;
		}

		// Esiti senza dati (errori generici o registrazione riuscita): valgono per tutti i form della pagina.
		if ( str_starts_with( $token, 'done-' ) || str_starts_with( $token, 'error-' ) ) {
			return array( 'code' => $token ) + $empty;
		}

		$state = get_transient( self::STATE_PREFIX . $token );

		if ( ! is_array( $state ) || ( $state['type'] ?? '' ) !== $user_type ) {
			return $empty;
		}

		return array(
			'code'   => 'invalid',
			'values' => is_array( $state['values'] ?? null ) ? $state['values'] : array(),
			'errors' => is_array( $state['errors'] ?? null ) ? $state['errors'] : array(),
		);
	}

	/**
	 * Crea l'utente con i dati validati.
	 *
	 * @param UserType            $type   Tipologia.
	 * @param array<string,mixed> $values Valori validati.
	 * @return int|\WP_Error ID del nuovo utente.
	 */
	private function create_user( UserType $type, array $values ): int|\WP_Error {
		$first = (string) $values['first_name'];
		$last  = (string) $values['last_name'];

		$user_id = wp_insert_user(
			array(
				'user_login'   => $this->unique_login( (string) $values['email'] ),
				'user_email'   => (string) $values['email'],
				'user_pass'    => (string) $values['password'],
				'first_name'   => $first,
				'last_name'    => $last,
				'display_name' => trim( $first . ' ' . $last ),
				// Nessun ruolo finché la registrazione non è approvata.
				'role'         => $type->requires_approval() ? '' : $type->role(),
				// Lingua della pagina del form: le email all'utente useranno questa.
				'locale'       => $this->requested_locale(),
			)
		);

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		update_user_meta( $user_id, UserStatus::META_USER_TYPE, $type->slug );
		UserStatus::set( $user_id, $type->requires_approval() ? UserStatus::PENDING : UserStatus::APPROVED );

		update_user_meta(
			$user_id,
			UserStatus::META_PRIVACY,
			array(
				'date' => gmdate( 'Y-m-d H:i:s' ),
				'url'  => $this->privacy_url(),
			)
		);

		foreach ( $type->fields as $field ) {
			update_user_meta( $user_id, $field->meta_key(), (string) ( $values['fields'][ $field->key ] ?? '' ) );
		}

		return $user_id;
	}

	/**
	 * Lingua della pagina del form, se installata sul sito ('' = lingua del sito).
	 *
	 * @return string
	 */
	private function requested_locale(): string {
		$locale = isset( $_POST['wpsac_locale'] ) ? sanitize_text_field( wp_unslash( $_POST['wpsac_locale'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verificato in handle().

		if ( '' === $locale || get_locale() === $locale ) {
			return '';
		}

		return in_array( $locale, array_merge( array( 'en_US' ), get_available_languages() ), true ) ? $locale : '';
	}

	/**
	 * Nome utente univoco ricavato dall'email.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	private function unique_login( string $email ): string {
		$base = sanitize_user( (string) strstr( $email, '@', true ), true );
		$base = '' !== $base ? substr( $base, 0, 50 ) : 'user';
		$name = $base;
		$i    = 1;

		while ( false !== username_exists( $name ) ) {
			$name = $base . '-' . ( ++$i );
		}

		return $name;
	}

	/**
	 * URL dell'informativa privacy: pagina configurata, altrimenti quella di WordPress.
	 *
	 * @return string
	 */
	public function privacy_url(): string {
		$url = PageLink::url( (int) $this->config->general()['privacy_page_id'] );

		return '' !== $url ? $url : get_privacy_policy_url();
	}

	/**
	 * URL di ritorno ricevuto dal form, validato (solo URL del sito).
	 *
	 * @return string
	 */
	private function requested_redirect(): string {
		$raw = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce viene verificato in handle().

		return remove_query_arg( self::RESULT_ARG, wp_validate_redirect( $raw, home_url( '/' ) ) );
	}

	/**
	 * Torna al form con errori e valori (senza password), conservati per 10 minuti.
	 *
	 * @param string               $back   URL del form.
	 * @param UserType             $type   Tipologia.
	 * @param array<string,mixed>  $values Valori inviati.
	 * @param array<string,string> $errors Errori.
	 * @return never
	 */
	private function back_with_state( string $back, UserType $type, array $values, array $errors ): never {
		unset( $values['password'] );

		$token = strtolower( wp_generate_password( 20, false ) );

		set_transient(
			self::STATE_PREFIX . $token,
			array(
				'type'   => $type->slug,
				'values' => $values,
				'errors' => $errors,
			),
			10 * MINUTE_IN_SECONDS
		);

		$this->back( $back, $token );
	}

	/**
	 * Reindirizza al form con un codice d'esito.
	 *
	 * @param string $back URL del form.
	 * @param string $code Codice o token.
	 * @return never
	 */
	private function back( string $back, string $code ): never {
		wp_safe_redirect( add_query_arg( self::RESULT_ARG, $code, $back ) . '#wpsac-register' );
		exit;
	}
}
