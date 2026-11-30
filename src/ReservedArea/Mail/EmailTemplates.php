<?php
/**
 * Modelli delle email dell'area riservata.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Mail;

/**
 * Elenco delle email, testi predefiniti e segnaposto disponibili.
 *
 * I testi salvati nella configurazione sostituiscono quelli predefiniti solo se non
 * sono vuoti: lasciando il campo vuoto si usa il testo predefinito, tradotto nella
 * lingua del sito.
 */
final class EmailTemplates {

	/**
	 * All'amministratore: nuova registrazione.
	 */
	public const ADMIN_NEW_REGISTRATION = 'admin_new_registration';

	/**
	 * All'utente: registrazione ricevuta, in attesa di approvazione.
	 */
	public const USER_PENDING = 'user_pending';

	/**
	 * All'utente: account attivo subito (approvazione automatica).
	 */
	public const USER_WELCOME = 'user_welcome';

	/**
	 * All'utente: registrazione approvata.
	 */
	public const USER_APPROVED = 'user_approved';

	/**
	 * All'utente: registrazione rifiutata.
	 */
	public const USER_REJECTED = 'user_rejected';

	/**
	 * Segnaposto sostituiti in oggetto e testo.
	 */
	public const PLACEHOLDERS = array( '{site_name}', '{site_url}', '{first_name}', '{last_name}', '{email}', '{user_type}', '{fields}', '{login_url}', '{pending_url}' );

	/**
	 * Chiavi delle email, nell'ordine in cui compaiono nella configurazione.
	 *
	 * @return array<int,string>
	 */
	public static function keys(): array {
		return array( self::ADMIN_NEW_REGISTRATION, self::USER_PENDING, self::USER_WELCOME, self::USER_APPROVED, self::USER_REJECTED );
	}

	/**
	 * Testi predefiniti di tutte le email.
	 *
	 * @return array<string,array{label: string, enabled: bool, subject: string, body: string}>
	 */
	public static function defaults(): array {
		return array(
			self::ADMIN_NEW_REGISTRATION => array(
				'label'   => __( 'To the administrators: new registration', 'wp-simple-access-control' ),
				'enabled' => true,
				/* translators: Email subject. Keep the {placeholders} untranslated. */
				'subject' => __( '[{site_name}] New registration: {first_name} {last_name}', 'wp-simple-access-control' ),
				/* translators: Email body. Keep the {placeholders} untranslated. */
				'body'    => __( "A new user registered to the reserved area.\n\nName: {first_name} {last_name}\nEmail: {email}\nUser type: {user_type}\n{fields}\n\nReview the registrations waiting for approval:\n{pending_url}", 'wp-simple-access-control' ),
			),
			self::USER_PENDING           => array(
				'label'   => __( 'To the user: registration received (manual approval)', 'wp-simple-access-control' ),
				'enabled' => true,
				/* translators: Email subject. Keep the {placeholders} untranslated. */
				'subject' => __( '[{site_name}] We received your registration', 'wp-simple-access-control' ),
				/* translators: Email body. Keep the {placeholders} untranslated. */
				'body'    => __( "Hello {first_name},\n\nthank you for registering as {user_type}. Our staff will review your request: you will receive an email as soon as your account is active.\n\n{site_name}", 'wp-simple-access-control' ),
			),
			self::USER_WELCOME           => array(
				'label'   => __( 'To the user: account active (automatic approval)', 'wp-simple-access-control' ),
				'enabled' => true,
				/* translators: Email subject. Keep the {placeholders} untranslated. */
				'subject' => __( '[{site_name}] Your account is active', 'wp-simple-access-control' ),
				/* translators: Email body. Keep the {placeholders} untranslated. */
				'body'    => __( "Hello {first_name},\n\nyour account is active. Log in here:\n{login_url}\n\n{site_name}", 'wp-simple-access-control' ),
			),
			self::USER_APPROVED          => array(
				'label'   => __( 'To the user: registration approved', 'wp-simple-access-control' ),
				'enabled' => true,
				/* translators: Email subject. Keep the {placeholders} untranslated. */
				'subject' => __( '[{site_name}] Your account has been approved', 'wp-simple-access-control' ),
				/* translators: Email body. Keep the {placeholders} untranslated. */
				'body'    => __( "Hello {first_name},\n\nyour registration has been approved. Log in here:\n{login_url}\n\n{site_name}", 'wp-simple-access-control' ),
			),
			self::USER_REJECTED          => array(
				'label'   => __( 'To the user: registration rejected', 'wp-simple-access-control' ),
				'enabled' => false,
				/* translators: Email subject. Keep the {placeholders} untranslated. */
				'subject' => __( '[{site_name}] About your registration', 'wp-simple-access-control' ),
				/* translators: Email body. Keep the {placeholders} untranslated. */
				'body'    => __( "Hello {first_name},\n\nwe are sorry, but your registration could not be approved. You can reply to this email for more information.\n\n{site_name}", 'wp-simple-access-control' ),
			),
		);
	}
}
