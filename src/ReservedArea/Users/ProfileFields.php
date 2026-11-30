<?php
/**
 * Campi dell'area riservata nel profilo utente (wp-admin).
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Users;

use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Config\ExtraField;

/**
 * Sezione "Reserved area" nelle schermate Profilo e Modifica utente:
 * - tipologia e stato (solo per chi può promuovere l'utente);
 * - campi extra della tipologia dell'utente.
 */
class ProfileFields {

	/**
	 * Azione del nonce della sezione.
	 */
	private const NONCE_ACTION = 'wpsac_profile_fields';

	/**
	 * Configurazione dell'area riservata.
	 *
	 * @var ConfigRepository
	 */
	private ConfigRepository $config;

	/**
	 * Ruoli e cambi di stato.
	 *
	 * @var RoleManager
	 */
	private RoleManager $roles;

	/**
	 * Costruttore.
	 *
	 * @param ConfigRepository $config Configurazione dell'area riservata.
	 * @param RoleManager      $roles  Ruoli e cambi di stato.
	 */
	public function __construct( ConfigRepository $config, RoleManager $roles ) {
		$this->config = $config;
		$this->roles  = $roles;
	}

	/**
	 * Aggancia gli hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'show_user_profile', array( $this, 'render' ) );
		add_action( 'edit_user_profile', array( $this, 'render' ) );
		add_action( 'personal_options_update', array( $this, 'save' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save' ) );
	}

	/**
	 * Stampa la sezione.
	 *
	 * @param mixed $user Utente del profilo.
	 * @return void
	 */
	public function render( $user ): void {
		if ( ! $user instanceof \WP_User ) {
			return;
		}

		$can_manage = current_user_can( 'promote_user', $user->ID );
		$type       = $this->roles->type_of( $user );

		// Utenti estranei all'area riservata: la sezione serve solo a chi può assegnare una tipologia.
		if ( null === $type && ! $can_manage ) {
			return;
		}

		echo '<h2>' . esc_html__( 'Reserved area', 'wp-simple-access-control' ) . '</h2>';
		wp_nonce_field( self::NONCE_ACTION, 'wpsac_profile_nonce' );
		echo '<table class="form-table" role="presentation">';

		if ( $can_manage ) {
			$this->render_type_and_status( $user, $type->slug ?? '' );
		}

		foreach ( null === $type ? array() : $type->fields as $field ) {
			$this->render_field( $field, get_user_meta( $user->ID, $field->meta_key(), true ) );
		}

		echo '</table>';
	}

	/**
	 * Prepara il salvataggio della sezione.
	 *
	 * Queste azioni scattano prima di edit_user(), che poi riassegna il ruolo scelto nel
	 * menu "Ruolo" e cancellerebbe quello aggiunto dall'approvazione: il salvataggio vero
	 * avviene quindi su `profile_update`, a profilo già aggiornato.
	 *
	 * @param mixed $user_id ID dell'utente modificato.
	 * @return void
	 */
	public function save( $user_id ): void {
		$user_id = (int) $user_id;
		$nonce   = isset( $_POST['wpsac_profile_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['wpsac_profile_nonce'] ) ) : '';

		if ( false === wp_verify_nonce( $nonce, self::NONCE_ACTION ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}

		$handler = function ( $updated_id ) use ( $user_id, &$handler ): void {
			if ( (int) $updated_id !== $user_id ) {
				return;
			}

			remove_action( 'profile_update', $handler, 20 );
			$this->apply( $user_id );
		};

		add_action( 'profile_update', $handler, 20 );
	}

	/**
	 * Salva tipologia, stato e campi extra (nonce già verificato in save()).
	 *
	 * @param int $user_id ID utente.
	 * @return void
	 */
	private function apply( int $user_id ): void {
		if ( current_user_can( 'promote_user', $user_id ) ) {
			$this->save_type_and_status( $user_id );
		}

		$user = get_userdata( $user_id );
		$type = $user instanceof \WP_User ? $this->roles->type_of( $user ) : null;

		foreach ( null === $type ? array() : $type->fields as $field ) {
			$raw = $_POST['wpsac_field'][ $field->key ] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.NonceVerification.Missing -- unslash subito sotto; sanitizzato da ExtraField::sanitize_value(); nonce verificato in save().
			$raw = is_string( $raw ) ? wp_unslash( $raw ) : $raw;

			update_user_meta( $user_id, $field->meta_key(), $field->sanitize_value( $raw ) );
		}
	}

	/**
	 * Righe "tipologia" e "stato".
	 *
	 * @param \WP_User $user    Utente.
	 * @param string   $current Slug della tipologia corrente.
	 * @return void
	 */
	private function render_type_and_status( \WP_User $user, string $current ): void {
		echo '<tr><th scope="row"><label for="wpsac-user-type">' . esc_html__( 'User type', 'wp-simple-access-control' ) . '</label></th><td>';
		echo '<select id="wpsac-user-type" name="wpsac_user_type">';
		printf( '<option value="">%s</option>', esc_html__( '— None —', 'wp-simple-access-control' ) );

		foreach ( $this->config->user_types() as $slug => $type ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $slug ), selected( $current, $slug, false ), esc_html( $type->label ) );
		}

		echo '</select></td></tr>';

		$status = UserStatus::get( $user->ID );

		echo '<tr><th scope="row"><label for="wpsac-status">' . esc_html__( 'Approval', 'wp-simple-access-control' ) . '</label></th><td>';
		echo '<select id="wpsac-status" name="wpsac_status">';

		foreach ( UserStatus::ALL as $option ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $option ), selected( $status, $option, false ), esc_html( UserStatus::label( $option ) ) );
		}

		echo '</select>';

		$changed = (string) get_user_meta( $user->ID, UserStatus::META_CHANGED, true );

		if ( '' !== $changed ) {
			/* translators: %s: date and time. */
			printf( '<p class="description">%s</p>', esc_html( sprintf( __( 'Last change: %s', 'wp-simple-access-control' ), get_date_from_gmt( $changed, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) ) );
		}

		echo '</td></tr>';
	}

	/**
	 * Applica tipologia e stato scelti nel profilo.
	 *
	 * @param int $user_id ID utente.
	 * @return void
	 */
	private function save_type_and_status( int $user_id ): void {
		// Nonce verificato in save().
		$slug   = isset( $_POST['wpsac_user_type'] ) ? sanitize_key( wp_unslash( $_POST['wpsac_user_type'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$status = isset( $_POST['wpsac_status'] ) ? sanitize_key( wp_unslash( $_POST['wpsac_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( null !== $slug && UserStatus::user_type( $user_id ) !== $slug ) {
			$this->roles->change_type( $user_id, $slug );
		}

		if ( UserStatus::get( $user_id ) === $status ) {
			return;
		}

		if ( UserStatus::APPROVED === $status ) {
			$this->roles->approve( $user_id );
		} elseif ( UserStatus::REJECTED === $status ) {
			$this->roles->reject( $user_id );
		} elseif ( UserStatus::PENDING === $status ) {
			UserStatus::set( $user_id, UserStatus::PENDING );
		}
	}

	/**
	 * Riga di un campo extra.
	 *
	 * @param ExtraField $field Campo.
	 * @param mixed      $value Valore salvato.
	 * @return void
	 */
	private function render_field( ExtraField $field, mixed $value ): void {
		$value = is_scalar( $value ) ? (string) $value : '';
		$id    = 'wpsac-field-' . $field->key;
		$name  = 'wpsac_field[' . $field->key . ']';

		printf( '<tr><th scope="row"><label for="%s">%s</label></th><td>', esc_attr( $id ), esc_html( $field->label ) );

		switch ( $field->type ) {
			case 'textarea':
				printf( '<textarea id="%s" name="%s" rows="3" class="regular-text">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
				break;

			case 'checkbox':
				printf( '<input type="checkbox" id="%s" name="%s" value="1"%s />', esc_attr( $id ), esc_attr( $name ), checked( '1', $value, false ) );
				break;

			case 'select':
			case 'radio':
				printf( '<select id="%s" name="%s"><option value="">—</option>', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $field->options as $option ) {
					printf( '<option value="%1$s"%2$s>%1$s</option>', esc_attr( $option ), selected( $value, $option, false ) );
				}
				echo '</select>';
				break;

			default:
				$type = in_array( $field->type, array( 'email', 'url', 'tel', 'number' ), true ) ? $field->type : 'text';
				printf( '<input type="%s" id="%s" name="%s" value="%s" class="regular-text" />', esc_attr( $type ), esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
		}

		echo '</td></tr>';
	}
}
