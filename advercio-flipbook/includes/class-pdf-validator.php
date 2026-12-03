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

		// Streaming scan of PDF object syntax only: stream payloads (images, fonts,
		// compressed content) are skipped, otherwise random binary data produces
		// false positives. Bounded memory: 1 MB chunks + small carry-over.
		rewind( $fh );
		$state     = array(
			'active'    => array(),
			'encrypted' => false,
			'count'     => 0,
		);
		$in_stream = false;
		$carry     = '';
		while ( ! feof( $fh ) ) {
			$buf   = $carry . (string) fread( $fh, 1048576 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$len   = strlen( $buf );
			$eof   = feof( $fh );
			$pos   = 0;
			$carry = '';
			while ( $pos < $len ) {
				if ( $in_stream ) {
					$end = strpos( $buf, 'endstream', $pos );
					if ( false === $end ) {
						$carry = $eof ? '' : substr( $buf, max( $pos, $len - 9 ) );
						break;
					}
					$pos       = $end + 9;
					$in_stream = false;
					continue;
				}
				$start = self::find_stream_start( $buf, $pos );
				if ( false === $start ) {
					// Keep a tail so tokens split across chunks are seen next round.
					$keep = $eof ? $len : max( $pos, $len - 8192 );
					self::scan_syntax( substr( $buf, $pos, $keep - $pos ), $state );
					$carry = substr( $buf, $keep );
					break;
				}
				self::scan_syntax( substr( $buf, $pos, $start - $pos ), $state );
				$pos       = $start + 6;
				$in_stream = true;
			}
		}
		$active    = $state['active'];
		$encrypted = $state['encrypted'];
		$count     = $state['count'];
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$active = array_values( $active );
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

	/**
	 * Find the next "stream" keyword that starts a stream payload.
	 *
	 * @param string $buf Buffer.
	 * @param int    $pos Offset.
	 * @return int|false Offset of the keyword.
	 */
	private static function find_stream_start( string $buf, int $pos ) {
		while ( false !== ( $i = strpos( $buf, 'stream', $pos ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$next = substr( $buf, $i + 6, 1 );
			if ( ( $i < 3 || 'end' !== substr( $buf, $i - 3, 3 ) ) && ( "\r" === $next || "\n" === $next ) ) {
				return $i;
			}
			$pos = $i + 6;
		}
		return false;
	}

	/**
	 * Inspect a fragment of PDF object syntax.
	 *
	 * @param string $text  Fragment.
	 * @param array  $state Accumulated state.
	 */
	private static function scan_syntax( string $text, array &$state ): void {
		if ( '' === $text ) {
			return;
		}
		if ( preg_match_all( '#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|XFA|SubmitForm|ImportData)(?=[\s/<>\[\]\(\)]|$)#', $text, $mm ) ) {
			foreach ( $mm[1] as $key ) {
				$state['active'][ '/' . $key ] = '/' . $key;
			}
		}
		if ( ! $state['encrypted'] && preg_match( '#/Encrypt[\s/<\d]#', $text ) ) {
			$state['encrypted'] = true;
		}
		// Anchored match, then confirm "/Type /Pages" nearby (one regex spanning
		// large fragments can exhaust PCRE's backtrack limit).
		if ( preg_match_all( '#/Count\s+(\d+)#', $text, $cm, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $cm[1] as $c ) {
				if ( preg_match( '#/Type\s*/Pages\b#', substr( $text, max( 0, $c[1] - 4096 ), 8192 ) ) ) {
					$state['count'] = max( $state['count'], (int) $c[0] );
				}
			}
		}
	}
}
