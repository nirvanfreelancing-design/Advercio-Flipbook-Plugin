<?php
/**
 * Thumbnail storage. Every image is decoded and re-encoded server-side so
 * client-supplied bytes are never stored or served verbatim.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * Thumbnails.
 */
final class Thumbnails {

	const MAX_BYTES = 4194304;

	/**
	 * Save a page thumbnail (page 0 = cover).
	 *
	 * @param int    $post_id Post ID.
	 * @param int    $page    Page number, 0 for cover.
	 * @param string $tmp     Uploaded temp file.
	 * @return array|\WP_Error
	 */
	public static function save( int $post_id, int $page, string $tmp ) {
		if ( ! is_file( $tmp ) || filesize( $tmp ) > self::MAX_BYTES || filesize( $tmp ) < 16 ) {
			return new \WP_Error( 'afb_thumb_size', __( 'Invalid thumbnail file.', 'advercio-flipbook' ), array( 'status' => 400 ) );
		}
		$info = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $info || ! in_array( $info[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP ), true ) || $info[0] > 4000 || $info[1] > 6000 || $info[0] < 8 || $info[1] < 8 ) {
			return new \WP_Error( 'afb_thumb_type', __( 'Thumbnail must be a JPEG, PNG or WebP image.', 'advercio-flipbook' ), array( 'status' => 415 ) );
		}
		$doc = Flipbook::document( $post_id );
		if ( empty( $doc['thumb_token'] ) ) {
			$doc['thumb_token'] = Storage::token( 12 );
		}
		if ( empty( $doc['thumb_ext'] ) ) {
			$doc['thumb_ext'] = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ? 'webp' : 'jpg';
		}
		update_post_meta( $post_id, '_afb_document', $doc );

		$loc = Storage::thumb_location( $post_id, $doc['thumb_token'] );
		if ( ! is_dir( $loc['dir'] ) ) {
			Storage::ensure();
			if ( ! wp_mkdir_p( $loc['dir'] ) ) {
				return new \WP_Error( 'afb_storage', __( 'Thumbnail directory is not writable.', 'advercio-flipbook' ), array( 'status' => 500 ) );
			}
			file_put_contents( $loc['dir'] . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$editor = wp_get_image_editor( $tmp );
		if ( is_wp_error( $editor ) ) {
			return new \WP_Error( 'afb_thumb_decode', __( 'Thumbnail could not be processed.', 'advercio-flipbook' ), array( 'status' => 422 ) );
		}
		$width = (int) Settings::get( 'thumb_width' ) * ( 0 === $page ? 2 : 1 );
		$size  = $editor->get_size();
		if ( $size['width'] > $width ) {
			$editor->resize( $width, null, false );
		}
		$editor->set_quality( 0 === $page ? 85 : 78 );
		$name   = 0 === $page ? 'cover' : sprintf( 'p-%05d', $page );
		$target = $loc['dir'] . '/' . $name . '.' . $doc['thumb_ext'];
		if ( ! Storage::contained( $target, Storage::public_dir() ) ) {
			return new \WP_Error( 'afb_storage', __( 'Invalid thumbnail path.', 'advercio-flipbook' ), array( 'status' => 500 ) );
		}
		$saved = $editor->save( $target, 'webp' === $doc['thumb_ext'] ? 'image/webp' : 'image/jpeg' );
		if ( is_wp_error( $saved ) ) {
			return new \WP_Error( 'afb_thumb_save', __( 'Thumbnail could not be saved.', 'advercio-flipbook' ), array( 'status' => 500 ) );
		}
		if ( 0 === $page ) {
			$t          = Flipbook::thumbs( $post_id );
			$t['cover'] = true;
			update_post_meta( $post_id, '_afb_thumbs', $t );
			Categories::sync_cover_image( $post_id );
		}
		return array(
			'page' => $page,
			'url'  => $loc['url'] . '/' . $name . '.' . $doc['thumb_ext'],
		);
	}

	/**
	 * Rebuild the list of generated page thumbnails from disk (race-free).
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function rescan( int $post_id ): array {
		$doc = Flipbook::document( $post_id );
		$t   = Flipbook::thumbs( $post_id );
		if ( empty( $doc['thumb_token'] ) ) {
			return $t;
		}
		$loc   = Storage::thumb_location( $post_id, $doc['thumb_token'] );
		$pages = array();
		$cover = false;
		foreach ( (array) glob( $loc['dir'] . '/*' ) as $file ) {
			$base = basename( (string) $file );
			if ( preg_match( '/^p-(\d{5})\.(webp|jpg)$/', $base, $m ) ) {
				$pages[] = (int) $m[1];
			} elseif ( preg_match( '/^cover\.(webp|jpg)$/', $base ) ) {
				$cover = true;
			}
		}
		sort( $pages );
		$t['pages'] = $pages;
		$t['cover'] = $cover;
		update_post_meta( $post_id, '_afb_thumbs', $t );
		return $t;
	}

	/**
	 * Remove all thumbnails (on PDF replace) and bump the cache-buster.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function reset( int $post_id ): void {
		$doc = Flipbook::document( $post_id );
		if ( ! empty( $doc['thumb_token'] ) ) {
			Storage::delete_dir( Storage::thumb_location( $post_id, $doc['thumb_token'] )['dir'] );
		}
		$t = Flipbook::thumbs( $post_id );
		update_post_meta(
			$post_id,
			'_afb_thumbs',
			array(
				'pages' => array(),
				'cover' => false,
				'ver'   => $t['ver'] + 1,
			)
		);
	}
}
