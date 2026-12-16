<?php
/**
 * Disinstallazione del plugin.
 *
 * Per default i dati vengono conservati: tabelle, impostazioni e meta si rimuovono solo
 * se nelle impostazioni è attiva l'opzione `wpsac_drop_data_on_uninstall`. In multisite
 * l'opzione è per sito, quindi ogni sito decide per sé.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

// Eseguibile solo da WordPress durante la disinstallazione.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$wpsac_autoload = __DIR__ . '/vendor/autoload.php';

// Senza l'autoload non si può usare Schema: meglio non toccare nulla che farlo a metà.
if ( ! is_readable( $wpsac_autoload ) ) {
	return;
}

require_once $wpsac_autoload;

// Rimuove i dati del sito corrente, se ha scelto di farlo.
$wpsac_cleanup_site = static function (): void {
	global $wpdb;

	if ( ! get_option( 'wpsac_drop_data_on_uninstall' ) ) {
		return;
	}

	// Tabelle delle regole e del registro, più la versione dello schema.
	\WPSimpleAccessControl\Infrastructure\Database\Schema::uninstall();

	// Impostazioni.
	delete_option( 'wpsac_settings' );
	delete_option( 'wpsac_drop_data_on_uninstall' );

	// Meta del pannello dell'editor e bandiera "shadow"; meta dei file degli elementi riservati.
	foreach ( array( '_wpsac_protected', '_wpsac_enabled', '_wpsac_roles', '_wpsac_login_message', '_wpsac_file', '_wpsac_files', '_wpsac_video' ) as $wpsac_meta_key ) {
		delete_post_meta_by_key( $wpsac_meta_key );
	}

	// Area riservata: ruoli delle tipologie, poi la configurazione.
	$wpsac_user_types = get_option( 'wpsac_user_types', array() );

	foreach ( is_array( $wpsac_user_types ) ? $wpsac_user_types : array() as $wpsac_user_type ) {
		if ( is_array( $wpsac_user_type ) && ! empty( $wpsac_user_type['slug'] ) ) {
			remove_role( 'wpsac_' . sanitize_key( (string) $wpsac_user_type['slug'] ) );
		}
	}

	$wpsac_content_types = get_option( 'wpsac_content_types', array() );

	// Cache della gerarchia delle tassonomie dei tipi (opzione `{tassonomia}_children` del core).
	foreach ( is_array( $wpsac_content_types ) ? $wpsac_content_types : array() as $wpsac_content_type ) {
		if ( is_array( $wpsac_content_type ) && ! empty( $wpsac_content_type['slug'] ) ) {
			delete_option( 'wpsac_' . sanitize_key( (string) $wpsac_content_type['slug'] ) . '_cat_children' );
		}
	}

	foreach ( array( 'wpsac_user_types', 'wpsac_content_types', 'wpsac_ra_general', 'wpsac_ra_emails', 'wpsac_ra_rewrite_hash' ) as $wpsac_option ) {
		delete_option( $wpsac_option );
	}

	/*
	 * Gli elementi riservati (post dei CPT) e i file nella cartella uploads/wpsac-protected
	 * restano: sono contenuti dell'utente. Gli allegati protetti mantengono il percorso
	 * nella cartella protetta.
	 */

	// Rate limiter, esiti dei form di registrazione, download registrati e controllo della cartella protetta.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name IN (%s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nome tabella di WordPress.
			$wpdb->esc_like( '_transient_wpsac_rl_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_wpsac_rl_' ) . '%',
			$wpdb->esc_like( '_transient_wpsac_reg_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_wpsac_reg_' ) . '%',
			$wpdb->esc_like( '_transient_wpsac_dl_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_wpsac_dl_' ) . '%',
			'_transient_wpsac_protected_check',
			'_transient_timeout_wpsac_protected_check'
		)
	);

	// Evento di pulizia periodica del registro.
	wp_clear_scheduled_hook( 'wpsac_purge_logs' );
};

// Meta utente dell'area riservata (stato, tipologia, consenso privacy, campi extra).
$wpsac_cleanup_users = static function (): void {
	global $wpdb;

	foreach ( array( '_wpsac_status', '_wpsac_user_type', '_wpsac_status_changed', '_wpsac_status_by', '_wpsac_privacy_consent' ) as $wpsac_meta_key ) {
		delete_metadata( 'user', 0, $wpsac_meta_key, '', true );
	}

	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nome tabella di WordPress.
			$wpdb->esc_like( 'wpsac_field_' ) . '%'
		)
	);
};

if ( is_multisite() ) {
	// I meta utente sono di rete: si cancellano solo se lo ha scelto il sito principale.
	if ( get_blog_option( get_main_site_id(), 'wpsac_drop_data_on_uninstall' ) ) {
		$wpsac_cleanup_users();
	}

	$wpsac_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $wpsac_site_ids as $wpsac_site_id ) {
		switch_to_blog( (int) $wpsac_site_id );
		$wpsac_cleanup_site();
		restore_current_blog();
	}
} else {
	if ( get_option( 'wpsac_drop_data_on_uninstall' ) ) {
		$wpsac_cleanup_users();
	}

	$wpsac_cleanup_site();
}
