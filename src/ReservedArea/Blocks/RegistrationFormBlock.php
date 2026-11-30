<?php
/**
 * Blocco "Registration form".
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Blocks;

use WPSimpleAccessControl\Frontend\Assets;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Registration\FormDefinition;
use WPSimpleAccessControl\ReservedArea\Registration\RegistrationHandler;
use WPSimpleAccessControl\ReservedArea\Registration\SpamGuard;
use WPSimpleAccessControl\ReservedArea\Support\PageLink;
use WPSimpleAccessControl\ReservedArea\Users\UserStatus;
use WPSimpleAccessControl\Support\Template;

/**
 * Render del blocco `wpsac/registration-form`: il form di registrazione di una tipologia.
 *
 * Attributi: userType (slug), showLoginLink, loginPageId.
 */
class RegistrationFormBlock {

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Anti-spam (per il token del form).
	 *
	 * @var SpamGuard
	 */
	private SpamGuard $spam;

	/**
	 * Gestione dell'invio (per l'URL della privacy).
	 *
	 * @var RegistrationHandler
	 */
	private RegistrationHandler $handler;

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository    $config  Configurazione dell'area riservata.
	 * @param SpamGuard           $spam    Anti-spam.
	 * @param RegistrationHandler $handler Gestione dell'invio.
	 */
	public function __construct( ConfigRepository $config, SpamGuard $spam, RegistrationHandler $handler ) {
		$this->config  = $config;
		$this->spam    = $spam;
		$this->handler = $handler;
	}

	/**
	 * HTML del blocco.
	 *
	 * @param mixed $attributes Attributi del blocco.
	 * @return string
	 */
	public function render( $attributes ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$preview    = self::is_editor_preview();
		$type       = $this->config->user_type( (string) ( $attributes['userType'] ?? '' ) );

		Assets::enqueue();

		if ( null === $type ) {
			return $preview ? self::notice( __( 'Choose the user type of this registration form in the block settings.', 'wp-simple-access-control' ), 'info' ) : '';
		}

		if ( is_user_logged_in() && ! $preview ) {
			return self::notice( __( 'You already have an account on this site, so you do not need to register again.', 'wp-simple-access-control' ), 'info' );
		}

		$state      = RegistrationHandler::read_state( $type->slug );
		$login_page = (int) ( $attributes['loginPageId'] ?? 0 );
		$login_url  = PageLink::url( $login_page > 0 ? $login_page : (int) $this->config->general()['login_page_id'] );
		$login_url  = '' !== $login_url ? $login_url : wp_login_url();

		if ( 'done-' . UserStatus::PENDING === $state['code'] ) {
			return self::notice( __( 'Thank you! We received your registration. You will receive an email as soon as your account is approved.', 'wp-simple-access-control' ), 'success' );
		}

		if ( 'done-' . UserStatus::APPROVED === $state['code'] ) {
			return self::notice( __( 'Thank you! Your account is active: you can log in now.', 'wp-simple-access-control' ), 'success', $login_url, __( 'Log in', 'wp-simple-access-control' ) );
		}

		$uid  = 'wpsac-register-' . $type->slug;
		$form = new FormDefinition( $type );

		return Template::render(
			'reserved-registration-form',
			array(
				'uid'            => $uid,
				'user_type'      => $type->slug,
				'user_type_name' => $type->label,
				'action_url'     => admin_url( 'admin-post.php' ),
				'action'         => RegistrationHandler::ACTION,
				'nonce_action'   => RegistrationHandler::NONCE_ACTION,
				'page_id'        => (int) get_queried_object_id(),
				'redirect_to'    => self::current_url(),
				'fields'         => $form->template_fields( $state['values'], $state['errors'], $uid, $this->handler->privacy_url() ),
				'error'          => $this->general_error( $state['code'], $state['errors'] ),
				'honeypot'       => SpamGuard::HONEYPOT,
				'token_name'     => SpamGuard::TOKEN,
				'token'          => $this->spam->token(),
				'locale'         => determine_locale(),
				'login_url'      => ! empty( $attributes['showLoginLink'] ) ? $login_url : '',
			)
		);
	}

	/**
	 * Messaggio d'errore generale (non legato a un campo).
	 *
	 * @param string               $code   Codice dell'esito.
	 * @param array<string,string> $errors Errori dei campi.
	 * @return string
	 */
	private function general_error( string $code, array $errors ): string {
		$messages = array(
			'error-nonce'        => __( 'The form has expired. Please try again.', 'wp-simple-access-control' ),
			'error-type'         => __( 'This registration form is not available.', 'wp-simple-access-control' ),
			'error-logged-in'    => __( 'You are already logged in.', 'wp-simple-access-control' ),
			'error-rate-limited' => __( 'Too many registrations from your connection. Please try again later.', 'wp-simple-access-control' ),
			'error-spam'         => __( 'Your request could not be processed. Please wait a few seconds and send the form again.', 'wp-simple-access-control' ),
		);

		if ( isset( $messages[ $code ] ) ) {
			return $messages[ $code ];
		}

		if ( isset( $errors['general'] ) ) {
			return $errors['general'];
		}

		return array() !== $errors ? __( 'Please correct the highlighted fields.', 'wp-simple-access-control' ) : '';
	}

	/**
	 * Indica se il blocco viene disegnato per l'anteprima dell'editor (endpoint block-renderer).
	 *
	 * @return bool
	 */
	public static function is_editor_preview(): bool {
		return defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' );
	}

	/**
	 * URL della pagina corrente (dove tornare dopo un invio).
	 *
	 * @return string
	 */
	public static function current_url(): string {
		$id  = (int) get_queried_object_id();
		$url = $id > 0 ? get_permalink( $id ) : false;

		return is_string( $url ) ? $url : home_url( '/' );
	}

	/**
	 * Avviso semplice (template `reserved-notice`).
	 *
	 * @param string $message    Testo.
	 * @param string $kind       info, success o error.
	 * @param string $link_url   Link facoltativo.
	 * @param string $link_label Testo del link.
	 * @return string
	 */
	public static function notice( string $message, string $kind = 'info', string $link_url = '', string $link_label = '' ): string {
		Assets::enqueue();

		return Template::render(
			'reserved-notice',
			array(
				'message'    => $message,
				'kind'       => $kind,
				'link_url'   => $link_url,
				'link_label' => $link_label,
			)
		);
	}
}
