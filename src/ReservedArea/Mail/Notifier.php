<?php
/**
 * Email di notifica dell'area riservata.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Mail;

use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Config\UserType;
use WPSimpleAccessControl\ReservedArea\Support\PageLink;
use WPSimpleAccessControl\ReservedArea\Users\UserStatus;

/**
 * Invia le email in risposta agli eventi del modulo:
 * - `wpsac_user_registered`: all'amministratore e all'utente (ricevuta o benvenuto);
 * - `wpsac_user_approved` / `wpsac_user_rejected`: all'utente.
 *
 * Le email sono in testo semplice; oggetto e testo sono modificabili dalla configurazione.
 */
class Notifier {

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
		add_action( 'wpsac_user_registered', array( $this, 'on_registered' ), 10, 3 );
		add_action( 'wpsac_user_approved', array( $this, 'on_approved' ), 10, 2 );
		add_action( 'wpsac_user_rejected', array( $this, 'on_rejected' ), 10, 2 );
	}

	/**
	 * Nuova registrazione: avvisa gli amministratori e conferma all'utente.
	 *
	 * @param mixed $user_id ID del nuovo utente.
	 * @param mixed $type    Tipologia (UserType).
	 * @param mixed $status  Stato iniziale.
	 * @return void
	 */
	public function on_registered( $user_id, $type, $status ): void {
		$user = get_userdata( (int) $user_id );

		if ( ! $user instanceof \WP_User || ! $type instanceof UserType ) {
			return;
		}

		$this->send( EmailTemplates::ADMIN_NEW_REGISTRATION, $this->admin_recipients(), $user, $type );
		$this->send( UserStatus::PENDING === $status ? EmailTemplates::USER_PENDING : EmailTemplates::USER_WELCOME, array( $user->user_email ), $user, $type );
	}

	/**
	 * Registrazione approvata.
	 *
	 * @param mixed $user_id ID utente.
	 * @param mixed $type    Tipologia (UserType o null).
	 * @return void
	 */
	public function on_approved( $user_id, $type ): void {
		$user = get_userdata( (int) $user_id );

		if ( $user instanceof \WP_User ) {
			$this->send( EmailTemplates::USER_APPROVED, array( $user->user_email ), $user, $type instanceof UserType ? $type : null );
		}
	}

	/**
	 * Registrazione rifiutata.
	 *
	 * @param mixed $user_id ID utente.
	 * @param mixed $type    Tipologia (UserType o null).
	 * @return void
	 */
	public function on_rejected( $user_id, $type ): void {
		$user = get_userdata( (int) $user_id );

		if ( $user instanceof \WP_User ) {
			$this->send( EmailTemplates::USER_REJECTED, array( $user->user_email ), $user, $type instanceof UserType ? $type : null );
		}
	}

	/**
	 * Compone e invia un'email, se è attiva.
	 *
	 * @param string            $key        Chiave dell'email (vedi EmailTemplates).
	 * @param array<int,string> $recipients Destinatari.
	 * @param \WP_User          $user       Utente a cui si riferisce l'email.
	 * @param UserType|null     $type       Tipologia dell'utente.
	 * @return bool True se l'email è stata passata a wp_mail().
	 */
	public function send( string $key, array $recipients, \WP_User $user, ?UserType $type ): bool {
		$settings = $this->config->emails()['templates'][ $key ] ?? null;

		if ( null === $settings || ! $settings['enabled'] || array() === $recipients ) {
			return false;
		}

		// Le email all'utente sono nella sua lingua (quella della pagina in cui si è registrato).
		$switched = EmailTemplates::ADMIN_NEW_REGISTRATION !== $key && switch_to_user_locale( $user->ID );

		try {
			return $this->compose_and_send( $key, $settings, $recipients, $user, $type );
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * Compone e invia un'email nella lingua corrente.
	 *
	 * @param string                                              $key        Chiave dell'email.
	 * @param array{enabled: bool, subject: string, body: string} $settings   Configurazione dell'email.
	 * @param array<int,string>                                   $recipients Destinatari.
	 * @param \WP_User                                            $user       Utente a cui si riferisce l'email.
	 * @param UserType|null                                       $type       Tipologia dell'utente.
	 * @return bool
	 */
	private function compose_and_send( string $key, array $settings, array $recipients, \WP_User $user, ?UserType $type ): bool {
		$default = EmailTemplates::defaults()[ $key ] ?? null;

		if ( null === $default ) {
			return false;
		}

		$subject = '' !== $settings['subject'] ? $settings['subject'] : $default['subject'];
		$body    = '' !== $settings['body'] ? $settings['body'] : $default['body'];

		/**
		 * Filtra testo, oggetto e testo di un'email dell'area riservata.
		 *
		 * Lo usa l'integrazione WPML per tradurre i testi personalizzati.
		 *
		 * @param array{subject: string, body: string} $texts  Oggetto e testo con i segnaposto.
		 * @param string                              $key    Chiave dell'email.
		 * @param bool                                $custom True se i testi sono quelli personalizzati (non i predefiniti).
		 * @param \WP_User                            $user   Utente a cui si riferisce l'email.
		 */
		$texts = (array) apply_filters(
			'wpsac_email_texts',
			array(
				'subject' => $subject,
				'body'    => $body,
			),
			$key,
			'' !== $settings['subject'] || '' !== $settings['body'],
			$user
		);

		$values  = $this->placeholders( $user, $type );
		$subject = str_replace( array_keys( $values ), array_values( $values ), (string) $texts['subject'] );
		$body    = str_replace( array_keys( $values ), array_values( $values ), (string) $texts['body'] );

		// Nell'oggetto niente a capo (evita header injection e oggetti spezzati).
		$subject = trim( (string) preg_replace( '/[\r\n]+/', ' ', $subject ) );

		/**
		 * Filtra un'email dell'area riservata prima dell'invio.
		 *
		 * @param array{to: array<int,string>, subject: string, body: string, headers: array<int,string>} $email Email.
		 * @param string                                                                                    $key   Chiave dell'email.
		 * @param \WP_User                                                                                  $user  Utente a cui si riferisce.
		 */
		$email = (array) apply_filters(
			'wpsac_email',
			array(
				'to'      => $recipients,
				'subject' => $subject,
				'body'    => $body,
				'headers' => array( 'Content-Type: text/plain; charset=UTF-8' ),
			),
			$key,
			$user
		);

		return wp_mail( $email['to'], (string) $email['subject'], (string) $email['body'], $email['headers'] );
	}

	/**
	 * Valori dei segnaposto per un utente.
	 *
	 * @param \WP_User      $user Utente.
	 * @param UserType|null $type Tipologia.
	 * @return array<string,string>
	 */
	private function placeholders( \WP_User $user, ?UserType $type ): array {
		$fields = array();

		foreach ( null === $type ? array() : $type->fields as $field ) {
			$value = get_user_meta( $user->ID, $field->meta_key(), true );

			if ( 'checkbox' === $field->type ) {
				$value = '1' === $value ? __( 'Yes', 'wp-simple-access-control' ) : __( 'No', 'wp-simple-access-control' );
			}

			$fields[] = $field->label . ': ' . ( is_scalar( $value ) ? (string) $value : '' );
		}

		$login_page = PageLink::url( (int) $this->config->general()['login_page_id'] );

		return array(
			'{site_name}'   => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'{site_url}'    => home_url( '/' ),
			'{first_name}'  => (string) $user->first_name,
			'{last_name}'   => (string) $user->last_name,
			'{email}'       => (string) $user->user_email,
			'{user_type}'   => null === $type ? '' : $type->label,
			'{fields}'      => implode( "\n", $fields ),
			'{login_url}'   => '' !== $login_page ? $login_page : wp_login_url(),
			'{pending_url}' => admin_url( 'users.php?wpsac_status=' . UserStatus::PENDING ),
		);
	}

	/**
	 * Destinatari delle email agli amministratori: email del sito più quelli configurati.
	 *
	 * @return array<int,string>
	 */
	private function admin_recipients(): array {
		$extra = array_map( 'trim', explode( ',', $this->config->emails()['admin_recipients'] ) );

		return array_values( array_unique( array_filter( array_merge( array( (string) get_option( 'admin_email' ) ), $extra ), 'is_email' ) ) );
	}
}
