<?php
/**
 * Server-side PDF validation. Streams the file in bounded chunks so memory
 * stays flat for large PDFs.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * PDF validator.
 */
final class Pdf_Validator {

	/**
	 * Names that indicate active content.
	 *
	 * @var string[]
	 */
	const ACTIVE_KEYS = array( '/JavaScript', '/JS', '/Launch', '/EmbeddedFile', '/RichMedia', '/XFA', '/SubmitForm', '/ImportData' );

	/**
	 * Validate a PDF file.
	 *
	 * @param string $path      Path to file.
	 * @param array  $options   max_bytes, reject_active.
	 * @return array|\WP_Error  { pages:int, encrypted:bool, active:string[], version:string, size:int }
	 */
	public static function validate( string $path, array $options = array() ) {
		$options = array_merge(
			array(
				'max_bytes'     => (int) Settings::get( 'max_upload_mb' ) * MB_IN_BYTES,
				'reject_active' => (bool) Settings::get( 'reject_active_pdf' ),
			),
			$options
		);
		if ( ! is_file( $path ) || ! is_readable( $path ) || is_link( $path ) ) {
			return new \WP_Error( 'afb_file_missing', __( 'Uploaded file could not be read.', 'advercio-flipbook' ) );
		}
		$size = (int) filesize( $path );
		if ( $size < 67 ) {
			return new \WP_Error( 'afb_file_small', __( 'The file is empty or too small to be a PDF.', 'advercio-flipbook' ) );
		}
		if ( $size > $options['max_bytes'] ) {
			return new \WP_Error( 'afb_file_large', __( 'The file exceeds the maximum allowed size.', 'advercio-flipbook' ) );
		}

		$fh = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return new \WP_Error( 'afb_file_missing', __( 'Uploaded file could not be read.', 'advercio-flipbook' ) );
		}
		$head = (string) fread( $fh, 1024 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		// Signature must appear in the first 1024 bytes (PDF spec allows leading junk), but we
		// additionally require it at offset 0 to block polyglots (e.g. HTML/ZIP with embedded PDF header).
		if ( 0 !== strpos( $head, '%PDF-' ) || ! preg_match( '/^%PDF-(\d\.\d)/', $head, $m ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new \WP_Error( 'afb_not_pdf', __( 'The file is not a valid PDF (missing PDF signature).', 'advercio-flipbook' ) );
		}
		$version = $m[1];

		// MIME sniffing.
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			$mime  = $finfo ? finfo_file( $finfo, $path ) : '';
			if ( $finfo ) {
				finfo_close( $finfo );
			}
			if ( $mime && ! in_array( $mime, array( 'application/pdf', 'application/x-pdf', 'application/acrobat', 'application/octet-stream' ), true ) ) {
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				/* translators: %s: detected MIME type */
				return new \WP_Error( 'afb_bad_mime', sprintf( __( 'The file content type (%s) is not PDF.', 'advercio-flipbook' ), $mime ) );
			}
		}

		// EOF marker within the last 2 KB.
		fseek( $fh, max( 0, $size - 2048 ) );
		$tail = (string) fread( $fh, 2048 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( false === strpos( $tail, '%%EOF' ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new \WP_Error( 'afb_truncated', __( 'The PDF appears to be truncated or corrupted (no end-of-file marker).', 'advercio-flipbook' ) );
		}

		// Streaming scan with overlap for keys split across chunk boundaries.
		rewind( $fh );
		$active    = array();
		$encrypted = false;
		$count     = 0;
		$carry     = '';
		$chunk     = 1048576;
		$pattern   = '#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|XFA|SubmitForm|ImportData)(?=[\s/<>\[\]\(\)]|$)#';
		while ( ! feof( $fh ) ) {
			$buf = $carry . (string) fread( $fh, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( preg_match_all( $pattern, $buf, $mm ) ) {
				foreach ( $mm[1] as $key ) {
					$active[ '/' . $key ] = true;
				}
			}
			if ( ! $encrypted && preg_match( '#/Encrypt[\s/<\d]#', $buf ) ) {
				$encrypted = true;
			}
			if ( preg_match_all( '#/Type\s*/Pages\b[^>]*?/Count\s+(\d+)|/Count\s+(\d+)[^>]*?/Type\s*/Pages\b#s', $buf, $cm, PREG_SET_ORDER ) ) {
				foreach ( $cm as $c ) {
					$n     = (int) ( '' !== $c[1] ? $c[1] : ( $c[2] ?? 0 ) );
					$count = max( $count, $n );
				}
			}
			$carry = substr( $buf, -256 );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$active = array_keys( $active );
		if ( $options['reject_active'] && $active ) {
			return new \WP_Error(
				'afb_active_content',
				/* translators: %s: list of PDF keys */
				sprintf( __( 'This PDF contains active content (%s) and was rejected by your security settings.', 'advercio-flipbook' ), implode( ', ', $active ) )
			);
		}

		return array(
			'pages'     => $count,
			'encrypted' => $encrypted,
			'active'    => $active,
			'version'   => $version,
			'size'      => $size,
		);
	}
}
