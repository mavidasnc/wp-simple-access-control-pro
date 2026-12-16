<?php
/**
 * Invio di un file al browser.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Download;

/**
 * Invia un file con gli header corretti, in quattro modi:
 * - `php`: lettura a blocchi da PHP, con supporto a HEAD e a un singolo intervallo Range
 *   (serve ai lettori video per spostarsi nel file);
 * - `xsendfile`: header `X-Sendfile` per Apache con mod_xsendfile;
 * - `xaccel`: header `X-Accel-Redirect` verso una location `internal` di nginx;
 * - `litespeed`: header `X-LiteSpeed-Location` con l'indirizzo del file (LiteSpeed tronca a
 *   2 GB le risposte di PHP). La cartella lo accetta solo dall'endpoint: vedi ProtectedStorage.
 *
 * La risposta non va mai in una cache condivisa: il permesso dipende dall'utente.
 */
class FileStreamer {

	/**
	 * Dimensione dei blocchi letti da PHP.
	 */
	private const CHUNK = 1048576;

	/**
	 * Indica se la richiesta chiede il file dall'inizio (download nuovo e non un pezzo successivo).
	 *
	 * Serve a registrare un solo download quando un lettore video chiede molti intervalli.
	 *
	 * @return bool
	 */
	public static function is_first_request(): bool {
		$range = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';

		return '' === $range || 1 === preg_match( '/^bytes=0-/', $range );
	}

	/**
	 * Invia il file e termina la richiesta.
	 *
	 * @param string $path     Percorso assoluto del file.
	 * @param string $filename Nome proposto al browser.
	 * @param string $mime     Tipo MIME.
	 * @param bool   $inline   True per mostrarlo nel browser (video), false per scaricarlo.
	 * @param string $delivery `php`, `xsendfile`, `xaccel` o `litespeed`.
	 * @param string $accel    Prefisso della location interna di nginx (per `xaccel`).
	 * @return never
	 */
	public function send( string $path, string $filename, string $mime, bool $inline, string $delivery = 'php', string $accel = '' ): never {
		// Nessun output precedente (spazi, avvisi) deve finire dentro il file.
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		$size = (int) filesize( $path );

		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0', true );
		header( 'Content-Type: ' . ( '' !== $mime ? $mime : 'application/octet-stream' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Disposition: ' . $this->disposition( $filename, $inline ) );
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', (int) filemtime( $path ) ) . ' GMT' );

		if ( 'xsendfile' === $delivery ) {
			header( 'X-Sendfile: ' . $path );
			exit;
		}

		if ( 'xaccel' === $delivery && '' !== $accel ) {
			header( 'X-Accel-Redirect: ' . rtrim( $accel, '/' ) . '/' . ltrim( ProtectedStorage::relative_to_directory( $path ), '/' ) );
			exit;
		}

		if ( 'litespeed' === $delivery ) {
			header( 'X-LiteSpeed-Location: ' . ProtectedStorage::uri( $path ) );
			exit;
		}

		header( 'Accept-Ranges: bytes' );

		list( $start, $end ) = $this->range( $size );

		if ( $start > 0 || $end < $size - 1 ) {
			status_header( 206 );
			header( sprintf( 'Content-Range: bytes %d-%d/%d', $start, $end, $size ) );
		} else {
			status_header( 200 );
		}

		header( 'Content-Length: ' . ( $end - $start + 1 ) );

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === $_SERVER['REQUEST_METHOD'] ) {
			exit;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		// Lettura a blocchi: WP_Filesystem leggerebbe tutto il file in memoria.
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		if ( false === $handle ) {
			exit;
		}

		fseek( $handle, $start );
		$left = $end - $start + 1;

		while ( $left > 0 && ! feof( $handle ) && ! connection_aborted() ) {
			$chunk = fread( $handle, min( self::CHUNK, $left ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread

			if ( false === $chunk || '' === $chunk ) {
				break;
			}

			echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- contenuto binario del file.
			$left -= strlen( $chunk );
			flush();
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Intervallo richiesto con l'header Range (un solo intervallo).
	 *
	 * Un intervallo non soddisfacibile chiude la richiesta con 416.
	 *
	 * @param int $size Dimensione del file.
	 * @return array{0: int, 1: int} Primo e ultimo byte.
	 */
	private function range( int $size ): array {
		$header = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';
		$last   = max( 0, $size - 1 );

		if ( 1 !== preg_match( '/^bytes=(\d*)-(\d*)$/', $header, $match ) || ( '' === $match[1] && '' === $match[2] ) ) {
			return array( 0, $last );
		}

		if ( '' === $match[1] ) {
			// "bytes=-500": gli ultimi 500 byte.
			$start = max( 0, $size - (int) $match[2] );
			$end   = $last;
		} else {
			$start = (int) $match[1];
			$end   = '' === $match[2] ? $last : min( (int) $match[2], $last );
		}

		if ( $start > $end || $start >= $size ) {
			status_header( 416 );
			header( 'Content-Range: bytes */' . $size );
			exit;
		}

		return array( $start, $end );
	}

	/**
	 * Header Content-Disposition con il nome del file (anche non ASCII, RFC 6266).
	 *
	 * @param string $filename Nome del file.
	 * @param bool   $inline   True per `inline`.
	 * @return string
	 */
	private function disposition( string $filename, bool $inline ): string {
		$ascii = (string) preg_replace( '/[^A-Za-z0-9._-]+/', '_', remove_accents( $filename ) );
		$ascii = '' !== trim( $ascii, '_' ) ? $ascii : 'download';

		return sprintf( '%s; filename="%s"; filename*=UTF-8\'\'%s', $inline ? 'inline' : 'attachment', $ascii, rawurlencode( $filename ) );
	}
}
