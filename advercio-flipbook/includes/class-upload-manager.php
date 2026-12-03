<?php
/**
 * Resumable chunked uploads into private temp storage. Bypasses
 * upload_max_filesize limits while keeping each request small.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * Upload manager.
 */
final class Upload_Manager {

	const MAX_CHUNK = 8388608; // 8 MB hard cap per request.

	const TTL = DAY_IN_SECONDS;

	/**
	 * Path of a session file.
	 *
	 * @param string $id  Upload ID.
	 * @param string $ext Extension (json|part).
	 * @return string
	 */
	private static function path( string $id, string $ext ): string {
		return Storage::tmp_dir() . '/' . $id . '.' . $ext;
	}

	/**
	 * Start an upload session.
	 *
	 * @param int    $size     Declared total size.
	 * @param string $filename Original name.
	 * @return array|\WP_Error
	 */
	public static function init( int $size, string $filename ) {
		$max = (int) Settings::get( 'max_upload_mb' ) * MB_IN_BYTES;
		if ( $size <= 0 ) {
			return new \WP_Error( 'afb_bad_size', __( 'Invalid file size.', 'advercio-flipbook' ), array( 'status' => 400 ) );
		}
		if ( $size > $max ) {
			return new \WP_Error( 'afb_file_large', __( 'The file exceeds the maximum allowed size.', 'advercio-flipbook' ), array( 'status' => 413 ) );
		}
		$original = Pdf_Delivery::clean_name( $filename );
		$filename = sanitize_file_name( $filename );
		if ( ! preg_match( '/\.pdf$/i', $filename ) ) {
			return new \WP_Error( 'afb_bad_ext', __( 'Only PDF files are allowed.', 'advercio-flipbook' ), array( 'status' => 415 ) );
		}
		if ( ! Storage::ensure() || ! is_writable( Storage::tmp_dir() ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- direct stream I/O on private storage.
			return new \WP_Error( 'afb_storage', __( 'Upload directory is not writable.', 'advercio-flipbook' ), array( 'status' => 500 ) );
		}
		// Rough free-space guard.
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( Storage::tmp_dir() ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false !== $free && $free < $size * 2 ) {
			return new \WP_Error( 'afb_disk', __( 'Not enough disk space for this upload.', 'advercio-flipbook' ), array( 'status' => 507 ) );
		}
		$id      = Storage::token( 16 );
		$session = array(
			'user'     => get_current_user_id(),
			'size'     => $size,
			'received' => 0,
			'name'     => $filename,
			'original' => $original,
			'created'  => time(),
		);
		file_put_contents( self::path( $id, 'json' ), wp_json_encode( $session ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		touch( self::path( $id, 'part' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- direct stream I/O on private storage.
		return array(
			'upload_id'  => $id,
			'chunk_size' => (int) apply_filters( 'advercio_flipbook_chunk_size', 2 * MB_IN_BYTES ),
		);
	}

	/**
	 * Load a session owned by the current user.
	 *
	 * @param string $id Upload ID.
	 * @return array|\WP_Error
	 */
	public static function session( string $id ) {
		if ( ! Storage::valid_token( $id ) ) {
			return new \WP_Error( 'afb_upload_invalid', __( 'Invalid upload session.', 'advercio-flipbook' ), array( 'status' => 400 ) );
		}
		$file = self::path( $id, 'json' );
		if ( ! is_file( $file ) ) {
			return new \WP_Error( 'afb_upload_missing', __( 'Upload session expired or not found.', 'advercio-flipbook' ), array( 'status' => 404 ) );
		}
		$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $data ) || (int) ( $data['user'] ?? -1 ) !== get_current_user_id() ) {
			// Do not reveal that another user's session exists.
			return new \WP_Error( 'afb_upload_missing', __( 'Upload session expired or not found.', 'advercio-flipbook' ), array( 'status' => 404 ) );
		}
		if ( time() - (int) $data['created'] > self::TTL ) {
			self::discard( $id );
			return new \WP_Error( 'afb_upload_missing', __( 'Upload session expired or not found.', 'advercio-flipbook' ), array( 'status' => 404 ) );
		}
		$data['received'] = (int) filesize( self::path( $id, 'part' ) );
		return $data;
	}

	/**
	 * Append a chunk.
	 *
	 * @param string $id     Upload ID.
	 * @param int    $offset Byte offset of this chunk.
	 * @param string $bytes  Chunk bytes.
	 * @return array|\WP_Error
	 */
	public static function append( string $id, int $offset, string $bytes ) {
		$session = self::session( $id );
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		$len = strlen( $bytes );
		if ( 0 === $len || $len > self::MAX_CHUNK ) {
			return new \WP_Error( 'afb_chunk_size', __( 'Invalid chunk size.', 'advercio-flipbook' ), array( 'status' => 400 ) );
		}
		if ( $offset !== $session['received'] ) {
			// Client can resume from the returned offset.
			return new \WP_Error(
				'afb_chunk_offset',
				__( 'Unexpected chunk offset.', 'advercio-flipbook' ),
				array(
					'status'   => 409,
					'received' => $session['received'],
				)
			);
		}
		if ( $offset + $len > $session['size'] ) {
			return new \WP_Error( 'afb_chunk_overflow', __( 'Chunk exceeds declared file size.', 'advercio-flipbook' ), array( 'status' => 400 ) );
		}
		if ( 0 === $offset && 0 !== strpos( $bytes, '%PDF-' ) ) {
			self::discard( $id );
			return new \WP_Error( 'afb_not_pdf', __( 'The file is not a valid PDF (missing PDF signature).', 'advercio-flipbook' ), array( 'status' => 415 ) );
		}
		$written = file_put_contents( self::path( $id, 'part' ), $bytes, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( $written !== $len ) {
			return new \WP_Error( 'afb_write', __( 'Could not write upload chunk.', 'advercio-flipbook' ), array( 'status' => 500 ) );
		}
		clearstatcache( true, self::path( $id, 'part' ) );
		return array(
			'received' => $offset + $len,
			'size'     => $session['size'],
		);
	}

	/**
	 * Finish: validate and move into private storage.
	 *
	 * @param string $id Upload ID.
	 * @return array|\WP_Error { token, file, validation, name }
	 */
	public static function finalize( string $id ) {
		$session = self::session( $id );
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		if ( $session['received'] !== (int) $session['size'] ) {
			return new \WP_Error( 'afb_incomplete', __( 'Upload is incomplete.', 'advercio-flipbook' ), array( 'status' => 400 ) );
		}
		$part   = self::path( $id, 'part' );
		$result = Pdf_Validator::validate( $part );
		if ( is_wp_error( $result ) ) {
			self::discard( $id );
			$result->add_data( array( 'status' => 422 ) );
			return $result;
		}
		$token = Storage::token( 16 );
		$dir   = Storage::private_dir() . '/' . $token;
		if ( ! wp_mkdir_p( $dir ) ) {
			return new \WP_Error( 'afb_storage', __( 'Upload directory is not writable.', 'advercio-flipbook' ), array( 'status' => 500 ) );
		}
		file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$file = 'doc-' . Storage::token( 6 ) . '.pdf';
		if ( ! @rename( $part, $dir . '/' . $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			Storage::delete_dir( $dir );
			return new \WP_Error( 'afb_storage', __( 'Could not store the PDF.', 'advercio-flipbook' ), array( 'status' => 500 ) );
		}
		chmod( $dir . '/' . $file, 0640 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		self::discard( $id );
		return array(
			'token'      => $token,
			'file'       => $file,
			'validation' => $result,
			'name'       => $session['name'],
			'original'   => (string) ( $session['original'] ?? '' ),
		);
	}

	/**
	 * Remove session files.
	 *
	 * @param string $id Upload ID.
	 */
	public static function discard( string $id ): void {
		if ( ! Storage::valid_token( $id ) ) {
			return;
		}
		foreach ( array( 'json', 'part' ) as $ext ) {
			$p = self::path( $id, $ext );
			if ( is_file( $p ) ) {
				wp_delete_file( $p );
			}
		}
	}

	/**
	 * Cron: purge stale sessions.
	 */
	public static function cleanup(): void {
		$dir = Storage::tmp_dir();
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			if ( is_string( $file ) && preg_match( '/\/[a-f0-9]{32}\.(json|part)$/', $file ) && is_file( $file ) && time() - (int) filemtime( $file ) > self::TTL ) {
				wp_delete_file( $file );
			}
		}
	}
}
