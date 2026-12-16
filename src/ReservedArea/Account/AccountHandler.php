<?php
/**
 * Gestione dei form "Il mio account".
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Account;

use WPSimpleAccessControl\ReservedArea\Registration\FormDefinition;
use WPSimpleAccessControl\ReservedArea\Users\RoleManager;

/**
 * Elabora i tre form del blocco "My account" (via admin-post.php, Post/Redirect/Get):
 * - `wpsac_account_profile`: nome, cognome, email (con la password attuale) e campi extra;
 * - `wpsac_account_password`: cambio password, chiudendo le altre sessioni;
 * - `wpsac_account_delete`: cancellazione dell'account (diritto all'oblio, GDPR).
 *
 * L'esito torna nella pagina del blocco come codice nel parametro RESULT_ARG.
 */
class AccountHandler {

	/**
	 * Parametro di query con l'esito.
	 */
	public const RESULT_ARG = 'wpsac_account';

	/**
	 * Azioni gestite (azione => metodo).
	 */
	public const ACTIONS = array(
		'wpsac_account_profile'  => 'save_profile',
		'wpsac_account_password' => 'change_password',
		'wpsac_account_delete'   => 'delete_account',
	);

	/**
	 * Tipologie degli utenti.
	 *
	 * @var RoleManager
	 */
	private RoleManager $roles;

	/**
	 * Costruttore.
	 *
	 * @param RoleManager $roles Tipologie degli utenti.
	 */
	public function __construct( RoleManager $roles ) {
		$this->roles = $roles;
	}

	/**
	 * Aggancia gli hook (anche per gli ospiti: a sessione scaduta handle() riporta alla pagina con un avviso).
	 *
	 * @return void
	 */
	public function register(): void {
		foreach ( array_keys( self::ACTIONS ) as $action ) {
			add_action( 'admin_post_' . $action, array( $this, 'handle' ) );
			add_action( 'admin_post_nopriv_' . $action, array( $this, 'handle' ) );
		}
	}

	/**
	 * Verifica nonce e utente, poi esegue l'azione richiesta.
	 *
	 * @return void
	 */
	public function handle(): void {
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce dipende dall'azione e viene verificato subito sotto.
		$back   = $this->requested_back();

		if ( ! isset( self::ACTIONS[ $action ] ) || ! is_user_logged_in() ) {
			$this->back( $back, 'error-session' );
		}

		$nonce = isset( $_POST['wpsac_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['wpsac_nonce'] ) ) : '';

		if ( false === wp_verify_nonce( $nonce, $action ) ) {
			$this->back( $back, 'error-nonce' );
		}

		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ogni campo viene sanitizzato dal metodo che lo usa.
		$code = $this->{self::ACTIONS[ $action ]}( wp_get_current_user(), $post );

		// Dopo la cancellazione la pagina del blocco non ha più senso: si torna alla home.
		$this->back( 'deleted' === $code ? home_url( '/' ) : $back, $code );
	}

	/**
	 * Salva nome, cognome, email e campi extra.
	 *
	 * @param \WP_User            $user Utente corrente.
	 * @param array<string,mixed> $post Dati del form.
	 * @return string Codice dell'esito.
	 */
	public function save_profile( \WP_User $user, array $post ): string {
		$first = sanitize_text_field( (string) ( $post['first_name'] ?? '' ) );
		$last  = sanitize_text_field( (string) ( $post['last_name'] ?? '' ) );
		$email = sanitize_email( (string) ( $post['email'] ?? '' ) );

		if ( '' === $first || '' === $last ) {
			return 'error-name';
		}

		$data = array(
			'ID'           => $user->ID,
			'first_name'   => $first,
			'last_name'    => $last,
			'display_name' => trim( $first . ' ' . $last ),
		);

		// Cambiare email richiede la password attuale: l'email serve a recuperare l'account.
		if ( strtolower( $email ) !== strtolower( $user->user_email ) ) {
			if ( ! is_email( $email ) ) {
				return 'error-email';
			}

			$owner = email_exists( $email );

			if ( false !== $owner && $owner !== $user->ID ) {
				return 'error-email-taken';
			}

			if ( ! $this->password_matches( $user, $post['current_password'] ?? '' ) ) {
				return 'error-password';
			}

			$data['user_email'] = $email;
		}

		$type   = $this->roles->type_of( $user );
		$extra  = is_array( $post[ FormDefinition::EXTRA_NAME ] ?? null ) ? $post[ FormDefinition::EXTRA_NAME ] : array();
		$values = array();

		foreach ( null === $type ? array() : $type->fields as $field ) {
			$raw   = $extra[ $field->key ] ?? null;
			$value = $field->sanitize_value( $raw );

			if ( null !== $field->validation_error( $value, $raw ) ) {
				return 'error-fields';
			}

			$values[ $field->meta_key() ] = $value;
		}

		$result = wp_update_user( $data );

		if ( is_wp_error( $result ) ) {
			return 'error-save';
		}

		foreach ( $values as $key => $value ) {
			update_user_meta( $user->ID, $key, $value );
		}

		return 'profile-saved';
	}

	/**
	 * Cambia la password e chiude le altre sessioni dell'utente.
	 *
	 * @param \WP_User            $user Utente corrente.
	 * @param array<string,mixed> $post Dati del form.
	 * @return string Codice dell'esito.
	 */
	public function change_password( \WP_User $user, array $post ): string {
		$new     = is_string( $post['new_password'] ?? null ) ? $post['new_password'] : '';
		$confirm = is_string( $post['new_password_confirm'] ?? null ) ? $post['new_password_confirm'] : '';

		if ( ! $this->password_matches( $user, $post['current_password'] ?? '' ) ) {
			return 'error-password';
		}

		if ( strlen( $new ) < FormDefinition::MIN_PASSWORD_LENGTH ) {
			return 'error-password-short';
		}

		if ( $new !== $confirm ) {
			return 'error-password-mismatch';
		}

		// wp_update_user() rinnova anche il cookie della sessione corrente.
		$result = wp_update_user(
			array(
				'ID'        => $user->ID,
				'user_pass' => $new,
			)
		);

		if ( is_wp_error( $result ) ) {
			return 'error-save';
		}

		\WP_Session_Tokens::get_instance( $user->ID )->destroy_others( wp_get_session_token() );

		return 'password-changed';
	}

	/**
	 * Cancella l'account dell'utente corrente.
	 *
	 * Non è disponibile per chi gestisce contenuti o il sito: il loro account si chiude dal back office.
	 *
	 * @param \WP_User            $user Utente corrente.
	 * @param array<string,mixed> $post Dati del form.
	 * @return string Codice dell'esito.
	 */
	public function delete_account( \WP_User $user, array $post ): string {
		if ( ! self::can_delete( $user ) ) {
			return 'error-delete-not-allowed';
		}

		if ( empty( $post['confirm_delete'] ) ) {
			return 'error-delete-confirm';
		}

		if ( ! $this->password_matches( $user, $post['current_password'] ?? '' ) ) {
			return 'error-password';
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';

		/**
		 * Prima che un utente cancelli il proprio account dall'area riservata.
		 *
		 * @param int $user_id ID utente.
		 */
		do_action( 'wpsac_account_deleted', $user->ID );

		\WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
		wp_clear_auth_cookie();

		// In multisite toglie l'utente da questo sito: l'account di rete può servire ad altri siti.
		wp_delete_user( $user->ID );

		return 'deleted';
	}

	/**
	 * Indica se l'utente può cancellare da sé il proprio account.
	 *
	 * @param \WP_User $user Utente.
	 * @return bool
	 */
	public static function can_delete( \WP_User $user ): bool {
		return $user->ID > 0 && ! user_can( $user, 'edit_posts' ) && ! user_can( $user, 'manage_options' );
	}

	/**
	 * Verifica la password attuale.
	 *
	 * @param \WP_User $user     Utente.
	 * @param mixed    $password Password inviata (non sanitizzata).
	 * @return bool
	 */
	private function password_matches( \WP_User $user, mixed $password ): bool {
		return is_string( $password ) && '' !== $password && wp_check_password( $password, $user->user_pass, $user->ID );
	}

	/**
	 * Pagina del blocco, ricevuta dal form e validata.
	 *
	 * @return string
	 */
	private function requested_back(): string {
		$raw = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce viene verificato in handle().

		return remove_query_arg( self::RESULT_ARG, wp_validate_redirect( $raw, home_url( '/' ) ) );
	}

	/**
	 * Torna alla pagina con il codice dell'esito.
	 *
	 * @param string $back URL.
	 * @param string $code Codice.
	 * @return never
	 */
	private function back( string $back, string $code ): never {
		wp_safe_redirect( add_query_arg( self::RESULT_ARG, $code, $back ) . ( 'deleted' === $code ? '' : '#wpsac-account' ) );
		exit;
	}
}
