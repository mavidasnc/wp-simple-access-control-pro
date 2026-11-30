<?php
/**
 * Utenti dell'area riservata fuori da wp-admin.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Users;

use WPSimpleAccessControl\ReservedArea\Support\PageLink;

/**
 * Tiene gli utenti delle tipologie con "Keep these users out of the dashboard" fuori
 * da wp-admin (reindirizzati al sito) e senza admin bar.
 *
 * Restano raggiungibili admin-post.php e admin-ajax.php, usati dai form del plugin,
 * e la REST API (non passa da wp-admin). Chi può modificare contenuti non viene mai bloccato.
 */
class AdminLockout {

	/**
	 * Ruoli e tipologie.
	 *
	 * @var RoleManager
	 */
	private RoleManager $roles;

	/**
	 * Costruttore.
	 *
	 * @param RoleManager $roles Ruoli e tipologie.
	 */
	public function __construct( RoleManager $roles ) {
		$this->roles = $roles;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_redirect' ), 1 );
		add_filter( 'show_admin_bar', array( $this, 'filter_admin_bar' ) );
		add_filter( 'login_redirect', array( $this, 'filter_login_redirect' ), 20, 3 );
		add_filter( 'wpsac_login_redirect', array( $this, 'filter_form_login_redirect' ), 10, 3 );
	}

	/**
	 * Form di login del plugin: se richiesto, porta alla pagina della tipologia dell'utente.
	 *
	 * @param mixed $redirect_to URL di ritorno.
	 * @param mixed $user        Utente autenticato.
	 * @param mixed $by_type     True se il form chiede la pagina della tipologia.
	 * @return string
	 */
	public function filter_form_login_redirect( $redirect_to, $user, $by_type ): string {
		$redirect_to = (string) $redirect_to;

		if ( ! $by_type || ! $user instanceof \WP_User ) {
			return $redirect_to;
		}

		$type = $this->roles->type_of( $user );
		$page = null === $type ? '' : PageLink::url( $type->login_redirect_page_id );

		return '' !== $page ? $page : $redirect_to;
	}

	/**
	 * Dopo il login da wp-login.php non manda in wp-admin chi ne è tenuto fuori.
	 *
	 * Destinazione: la pagina "dopo il login" della tipologia, altrimenti la home.
	 *
	 * @param mixed $redirect_to URL di destinazione calcolato.
	 * @param mixed $requested   URL richiesto con `redirect_to`.
	 * @param mixed $user        Utente autenticato o WP_Error.
	 * @return string
	 */
	public function filter_login_redirect( $redirect_to, $requested, $user ): string {
		$redirect_to = (string) $redirect_to;

		if ( ! $user instanceof \WP_User || ! $this->is_locked_out( $user ) || ! str_starts_with( $redirect_to, admin_url() ) ) {
			return $redirect_to;
		}

		$type = $this->roles->type_of( $user );
		$page = null === $type ? '' : PageLink::url( $type->login_redirect_page_id );

		return '' !== $page ? $page : home_url( '/' );
	}

	/**
	 * Reindirizza al sito chi non deve stare in wp-admin.
	 *
	 * @return void
	 */
	public function maybe_redirect(): void {
		global $pagenow;

		if ( wp_doing_ajax() || wp_doing_cron() || in_array( $pagenow, array( 'admin-post.php', 'admin-ajax.php' ), true ) ) {
			return;
		}

		if ( ! $this->is_locked_out( wp_get_current_user() ) ) {
			return;
		}

		/**
		 * Filtra la pagina a cui vengono mandati gli utenti tenuti fuori da wp-admin.
		 *
		 * @param string   $url  URL di destinazione (default: home del sito).
		 * @param \WP_User $user Utente corrente.
		 */
		$url = (string) apply_filters( 'wpsac_admin_lockout_redirect', home_url( '/' ), wp_get_current_user() );

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Nasconde l'admin bar agli utenti tenuti fuori da wp-admin.
	 *
	 * @param mixed $show Valore corrente.
	 * @return bool
	 */
	public function filter_admin_bar( $show ): bool {
		return (bool) $show && ! $this->is_locked_out( wp_get_current_user() );
	}

	/**
	 * Indica se l'utente va tenuto fuori da wp-admin.
	 *
	 * @param \WP_User $user Utente.
	 * @return bool
	 */
	public function is_locked_out( \WP_User $user ): bool {
		if ( 0 === $user->ID || user_can( $user, 'edit_posts' ) ) {
			return false;
		}

		$type = $this->roles->type_of( $user );

		return null !== $type && $type->block_admin;
	}
}
