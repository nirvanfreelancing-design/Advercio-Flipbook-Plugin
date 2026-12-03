<?php
/**
 * Protected PDF streaming with HTTP Range support (lets pdf.js fetch only
 * the bytes it needs for the visible pages).
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * PDF delivery.
 */
final class Pdf_Delivery {

	/**
	 * Parse a Range header. Supports a single "bytes=a-b" / "bytes=a-" / "bytes=-n".
	 *
	 * @param string $header Header.
	 * @param int    $size   File size.
	 * @return array{0:int,1:int}|null|false  [start,end], null when absent, false when unsatisfiable.
	 */
	public static function parse_range( string $header, int $size ) {
		$header = trim( $header );
		if ( '' === $header ) {
			return null;
		}
		if ( ! preg_match( '/^bytes=(\d*)-(\d*)$/', $header, $m ) ) {
			return null; // Multi-range or malformed: ignore and send full content (RFC 7233 allows).
		}
		if ( '' === $m[1] && '' === $m[2] ) {
			return false;
		}
		if ( '' === $m[1] ) {
			$len = (int) $m[2];
			if ( 0 === $len ) {
				return false;
			}
			return array( max( 0, $size - $len ), $size - 1 );
		}
		$start = (int) $m[1];
		$end   = '' === $m[2] ? $size - 1 : min( (int) $m[2], $size - 1 );
		if ( $start >= $size || $start > $end ) {
			return false;
		}
		return array( $start, $end );
	}

	/**
	 * Stream the file and exit.
	 *
	 * @param string $path     Absolute path (already access-checked and contained).
	 * @param string $filename Download filename.
	 * @param bool   $download Attachment disposition.
	 */
	public static function stream( string $path, string $filename, bool $download ): void {
		$size  = (int) filesize( $path );
		$range = self::parse_range( isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '', $size );
		$mtime = (int) filemtime( $path );
		$etag  = '"' . md5( $path . '|' . $size . '|' . $mtime ) . '"';

		// Avoid buffering large files in memory.
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		if ( function_exists( 'apache_setenv' ) ) {
			@apache_setenv( 'no-gzip', '1' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_apache_setenv -- streaming large files must bypass gzip buffering.
		}
		@ini_set( 'zlib.output_compression', 'Off' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.IniSet.Risky
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$safe_name = preg_replace( '/[^A-Za-z0-9 ._\-]/', '', $filename );
		$safe_name = $safe_name ? $safe_name : 'document.pdf';

		header( 'Content-Type: application/pdf' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Accept-Ranges: bytes' );
		header( 'Cache-Control: private, max-age=3600' );
		header( 'ETag: ' . $etag );
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $mtime ) . ' GMT' );
		header( 'Content-Disposition: ' . ( $download ? 'attachment' : 'inline' ) . '; filename="' . $safe_name . '"' );
		header( 'X-Robots-Tag: noindex, nofollow' );

		if ( false === $range ) {
			status_header( 416 );
			header( 'Content-Range: bytes */' . $size );
			exit;
		}

		$if_none = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) ) : '';
		if ( null === $range && $if_none === $etag ) {
			status_header( 304 );
			exit;
		}

		$start = 0;
		$end   = $size - 1;
		if ( is_array( $range ) ) {
			list( $start, $end ) = $range;
			status_header( 206 );
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
		} else {
			status_header( 200 );
		}
		header( 'Content-Length: ' . ( $end - $start + 1 ) );

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === $_SERVER['REQUEST_METHOD'] ) {
			exit;
		}

		$fh = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			exit;
		}
		fseek( $fh, $start );
		$remaining = $end - $start + 1;
		while ( $remaining > 0 && ! feof( $fh ) && ! connection_aborted() ) {
			$buf = fread( $fh, (int) min( 262144, $remaining ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( false === $buf ) {
				break;
			}
			echo $buf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF stream.
			$remaining -= strlen( $buf );
			flush();
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
