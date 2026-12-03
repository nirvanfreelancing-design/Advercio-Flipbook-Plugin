<?php
/**
 * File storage: private PDF area, public thumbnail area, path containment and
 * safe deletion.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * Storage.
 */
final class Storage {

	/**
	 * Base dir in uploads.
	 *
	 * @return array{dir:string,url:string}
	 */
	public static function base(): array {
		$uploads = wp_upload_dir( null, false );
		return array(
			'dir' => trailingslashit( $uploads['basedir'] ) . 'advercio-flipbook',
			'url' => trailingslashit( $uploads['baseurl'] ) . 'advercio-flipbook',
		);
	}

	/**
	 * Private dir (PDFs, temp chunks). Can be moved outside the web root with
	 * the ADVERCIO_FLIPBOOK_PRIVATE_DIR constant.
	 *
	 * @return string
	 */
	public static function private_dir(): string {
		if ( defined( 'ADVERCIO_FLIPBOOK_PRIVATE_DIR' ) && is_string( ADVERCIO_FLIPBOOK_PRIVATE_DIR ) && '' !== ADVERCIO_FLIPBOOK_PRIVATE_DIR ) {
			return untrailingslashit( ADVERCIO_FLIPBOOK_PRIVATE_DIR );
		}
		return self::base()['dir'] . '/private';
	}

	/**
	 * Temp dir for chunked uploads.
	 *
	 * @return string
	 */
	public static function tmp_dir(): string {
		return self::private_dir() . '/tmp';
	}

	/**
	 * Public dir (thumbnails).
	 *
	 * @return string
	 */
	public static function public_dir(): string {
		return self::base()['dir'] . '/public';
	}

	/**
	 * Create directories and protection files. Idempotent.
	 *
	 * @return bool
	 */
	public static function ensure(): bool {
		$ok = true;
		foreach ( array( self::private_dir(), self::tmp_dir(), self::public_dir() ) as $dir ) {
			if ( ! is_dir( $dir ) ) {
				$ok = wp_mkdir_p( $dir ) && $ok;
			}
			self::write_if_missing( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
		}
		$deny = "# Advercio Flipbook – private files. Never served directly.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n";
		self::write_if_missing( self::private_dir() . '/.htaccess', $deny );
		self::write_if_missing( self::private_dir() . '/web.config', "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n" );

		$public = "# Advercio Flipbook – thumbnails only.\nOptions -Indexes -ExecCGI\n<FilesMatch \"\\.(?i:php|phtml|phar|pl|py|cgi|sh|shtml|html?|svg|js)$\">\n\t<IfModule mod_authz_core.c>\n\t\tRequire all denied\n\t</IfModule>\n</FilesMatch>\n<IfModule mod_php.c>\n\tphp_flag engine off\n</IfModule>\n";
		self::write_if_missing( self::public_dir() . '/.htaccess', $public );
		return $ok;
	}

	/**
	 * Write a file if it does not exist.
	 *
	 * @param string $path    Path.
	 * @param string $content Content.
	 */
	private static function write_if_missing( string $path, string $content ): void {
		if ( ! file_exists( $path ) && is_dir( dirname( $path ) ) ) {
			file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	/**
	 * Cryptographically random token (hex).
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public static function token( int $bytes = 16 ): string {
		return bin2hex( random_bytes( $bytes ) );
	}

	/**
	 * Validate a storage token.
	 *
	 * @param mixed $token Token.
	 * @return bool
	 */
	public static function valid_token( $token ): bool {
		return is_string( $token ) && (bool) preg_match( '/^[a-f0-9]{16,64}$/', $token );
	}

	/**
	 * Absolute path to a flipbook's PDF, or '' if invalid.
	 *
	 * @param array $doc Document meta (token, file).
	 * @return string
	 */
	public static function document_path( array $doc ): string {
		if ( empty( $doc['token'] ) || ! self::valid_token( $doc['token'] ) || empty( $doc['file'] ) || ! preg_match( '/^[a-z0-9\-]+\.pdf$/', (string) $doc['file'] ) ) {
			return '';
		}
		$path = self::private_dir() . '/' . $doc['token'] . '/' . $doc['file'];
		return self::contained( $path, self::private_dir() ) ? $path : '';
	}

	/**
	 * Public thumbnail directory for a flipbook. Uses a token that is
	 * independent from the private document token so public URLs never
	 * disclose the private path.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $token   Token.
	 * @return array{dir:string,url:string}
	 */
	public static function thumb_location( int $post_id, string $token ): array {
		$name = absint( $post_id ) . '-' . ( self::valid_token( $token ) ? $token : 'invalid' );
		return array(
			'dir' => self::public_dir() . '/' . $name,
			'url' => self::base()['url'] . '/public/' . $name,
		);
	}

	/**
	 * Check that $path resolves inside $root (directory traversal / symlink guard).
	 * Works for not-yet-existing files by resolving the parent directory.
	 *
	 * @param string $path Path.
	 * @param string $root Root.
	 * @return bool
	 */
	public static function contained( string $path, string $root ): bool {
		$real_root = realpath( $root );
		if ( false === $real_root ) {
			return false;
		}
		if ( false !== strpos( $path, "\0" ) || preg_match( '#(^|[\\\\/])\.\.([\\\\/]|$)#', $path ) ) {
			return false;
		}
		$real = file_exists( $path ) ? realpath( $path ) : realpath( dirname( $path ) );
		if ( false === $real ) {
			return false;
		}
		$real_root = rtrim( wp_normalize_path( $real_root ), '/' ) . '/';
		$real      = rtrim( wp_normalize_path( $real ), '/' ) . '/';
		return 0 === strpos( $real, $real_root );
	}

	/**
	 * Recursively delete a directory, only if it is inside one of our roots.
	 *
	 * @param string $dir Directory.
	 * @return bool
	 */
	public static function delete_dir( string $dir ): bool {
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return true;
		}
		$inside = self::contained( $dir, self::private_dir() ) || self::contained( $dir, self::public_dir() );
		$real   = realpath( $dir );
		// Never delete a root itself.
		$roots = array_filter( array( realpath( self::private_dir() ), realpath( self::public_dir() ), realpath( self::tmp_dir() ) ) );
		if ( ! $inside || false === $real || in_array( $real, $roots, true ) || is_link( $dir ) ) {
			return false;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $real, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			if ( $item->isDir() && ! $item->isLink() ) {
				@rmdir( $item->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			} else {
				wp_delete_file( $item->getPathname() );
			}
		}
		return @rmdir( $real ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	/**
	 * Delete all files of a flipbook.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function delete_flipbook_files( int $post_id ): void {
		$doc = get_post_meta( $post_id, '_afb_document', true );
		if ( is_array( $doc ) && ! empty( $doc['token'] ) && self::valid_token( $doc['token'] ) ) {
			self::delete_dir( self::private_dir() . '/' . $doc['token'] );
		}
		if ( is_array( $doc ) && ! empty( $doc['thumb_token'] ) && self::valid_token( $doc['thumb_token'] ) ) {
			self::delete_dir( self::thumb_location( $post_id, $doc['thumb_token'] )['dir'] );
		}
	}
}
