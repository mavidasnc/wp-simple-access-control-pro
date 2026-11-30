<?php
/**
 * Archivio ZIP con tutti i file di un elemento.
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea\Download;

/**
 * Crea al volo lo ZIP per "Scarica tutto", in un file temporaneo che il chiamante
 * cancella dopo l'invio.
 *
 * I file sono già compressi nella maggior parte dei casi (PDF, immagini): si archiviano
 * senza ricomprimerli, per non pesare sul server.
 */
class ZipBuilder {

	/**
	 * Indica se il server può creare archivi ZIP.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		return class_exists( \ZipArchive::class );
	}

	/**
	 * Dimensione complessiva dei file.
	 *
	 * @param array<int,string> $paths Percorsi assoluti.
	 * @return int Byte.
	 */
	public static function total_size( array $paths ): int {
		$total = 0;

		foreach ( $paths as $path ) {
			$total += is_readable( $path ) ? (int) filesize( $path ) : 0;
		}

		return $total;
	}

	/**
	 * Crea l'archivio.
	 *
	 * @param array<int,string> $paths Percorsi assoluti dei file.
	 * @return string|\WP_Error Percorso del file temporaneo.
	 */
	public function build( array $paths ): string|\WP_Error {
		if ( ! self::is_available() ) {
			return new \WP_Error( 'wpsac_zip_unavailable', __( 'The server cannot create ZIP archives.', 'wp-simple-access-control' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';

		$temp = wp_tempnam( 'wpsac-download.zip' );
		$zip  = new \ZipArchive();

		if ( true !== $zip->open( $temp, \ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $temp );
			return new \WP_Error( 'wpsac_zip_failed', __( 'The archive could not be created.', 'wp-simple-access-control' ) );
		}

		$names = array();

		foreach ( $paths as $path ) {
			if ( ! is_readable( $path ) ) {
				continue;
			}

			$name = $this->unique_name( wp_basename( $path ), $names );

			$zip->addFile( $path, $name );
			$zip->setCompressionName( $name, \ZipArchive::CM_STORE );
		}

		if ( true !== $zip->close() ) {
			wp_delete_file( $temp );
			return new \WP_Error( 'wpsac_zip_failed', __( 'The archive could not be created.', 'wp-simple-access-control' ) );
		}

		return $temp;
	}

	/**
	 * Nome univoco dentro l'archivio (`file.pdf`, `file-2.pdf`, ...).
	 *
	 * @param string             $name  Nome originale.
	 * @param array<string,bool> $names Nomi già usati (aggiornato per riferimento).
	 * @return string
	 */
	private function unique_name( string $name, array &$names ): string {
		$base      = pathinfo( $name, PATHINFO_FILENAME );
		$extension = pathinfo( $name, PATHINFO_EXTENSION );
		$candidate = $name;
		$i         = 1;

		while ( isset( $names[ strtolower( $candidate ) ] ) ) {
			$candidate = $base . '-' . ( ++$i ) . ( '' !== $extension ? '.' . $extension : '' );
		}

		$names[ strtolower( $candidate ) ] = true;

		return $candidate;
	}
}
