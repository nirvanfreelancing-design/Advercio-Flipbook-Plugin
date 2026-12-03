<?php
/**
 * Flipbook model helpers.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * Flipbook.
 */
final class Flipbook {

	const STATUS_UPLOADED   = 'uploaded';
	const STATUS_PROCESSING = 'processing';
	const STATUS_READY      = 'ready';
	const STATUS_ERROR      = 'error';

	/**
	 * Get a flipbook post or null.
	 *
	 * @param mixed $id ID.
	 * @return \WP_Post|null
	 */
	public static function get( $id ): ?\WP_Post {
		$post = get_post( absint( $id ) );
		return ( $post && Post_Type::NAME === $post->post_type ) ? $post : null;
	}

	/**
	 * Document info.
	 *
	 * @param int $id ID.
	 * @return array
	 */
	public static function document( int $id ): array {
		$doc = get_post_meta( $id, '_afb_document', true );
		return is_array( $doc ) ? $doc : array();
	}

	/**
	 * PDF metadata (pages, width, height, info).
	 *
	 * @param int $id ID.
	 * @return array
	 */
	public static function meta( int $id ): array {
		$meta = get_post_meta( $id, '_afb_meta', true );
		return array_merge(
			array(
				'pages'  => 0,
				'width'  => 595.0,
				'height' => 842.0,
				'size'   => 0,
				'info'   => array(),
			),
			is_array( $meta ) ? $meta : array()
		);
	}

	/**
	 * Processing status.
	 *
	 * @param int $id ID.
	 * @return string
	 */
	public static function status( int $id ): string {
		$s = (string) get_post_meta( $id, '_afb_status', true );
		return $s ? $s : self::STATUS_UPLOADED;
	}

	/**
	 * Access level: public | logged_in.
	 *
	 * @param int $id ID.
	 * @return string
	 */
	public static function access( int $id ): string {
		return 'logged_in' === get_post_meta( $id, '_afb_access', true ) ? 'logged_in' : 'public';
	}

	/**
	 * Raw stored per-flipbook overrides.
	 *
	 * @param int $id ID.
	 * @return array
	 */
	public static function overrides( int $id ): array {
		$s = get_post_meta( $id, '_afb_settings', true );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Resolved viewer settings.
	 *
	 * @param int $id ID.
	 * @return array
	 */
	public static function settings( int $id ): array {
		return Settings::resolve_viewer( self::overrides( $id ) );
	}

	/**
	 * Generated thumbnail pages (1-based page numbers) + cover flag.
	 *
	 * @param int $id ID.
	 * @return array{pages:int[],cover:bool,ver:int}
	 */
	public static function thumbs( int $id ): array {
		$t = get_post_meta( $id, '_afb_thumbs', true );
		$t = is_array( $t ) ? $t : array();
		return array(
			'pages' => isset( $t['pages'] ) && is_array( $t['pages'] ) ? array_values( array_map( 'absint', $t['pages'] ) ) : array(),
			'cover' => ! empty( $t['cover'] ),
			'ver'   => isset( $t['ver'] ) ? absint( $t['ver'] ) : 1,
		);
	}

	/**
	 * Base URL of thumbnails, or ''.
	 *
	 * @param int $id ID.
	 * @return string
	 */
	public static function thumb_base_url( int $id ): string {
		$doc = self::document( $id );
		if ( empty( $doc['thumb_token'] ) ) {
			return '';
		}
		return Storage::thumb_location( $id, $doc['thumb_token'] )['url'];
	}

	/**
	 * Cover thumbnail URL or ''.
	 *
	 * @param int $id ID.
	 * @return string
	 */
	public static function cover_url( int $id ): string {
		$t    = self::thumbs( $id );
		$base = self::thumb_base_url( $id );
		if ( ! $t['cover'] || ! $base ) {
			return '';
		}
		return $base . '/cover.' . self::thumb_ext( $id ) . '?v=' . $t['ver'];
	}

	/**
	 * Thumbnail extension.
	 *
	 * @param int $id ID.
	 * @return string
	 */
	public static function thumb_ext( int $id ): string {
		$doc = self::document( $id );
		return ( isset( $doc['thumb_ext'] ) && 'webp' === $doc['thumb_ext'] ) ? 'webp' : 'jpg';
	}

	/**
	 * Can the current visitor view this flipbook (and download its PDF)?
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public static function can_view( \WP_Post $post ): bool {
		if ( Post_Type::NAME !== $post->post_type ) {
			return false;
		}
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			return true;
		}
		if ( 'publish' === $post->post_status ) {
			if ( post_password_required( $post ) ) {
				return false;
			}
		} elseif ( 'private' !== $post->post_status || ! current_user_can( 'read_post', $post->ID ) ) {
			return false;
		}
		if ( 'logged_in' === self::access( $post->ID ) && ! is_user_logged_in() ) {
			return false;
		}
		return (bool) apply_filters( 'advercio_flipbook_can_view', true, $post );
	}

	/**
	 * File name used when the PDF is downloaded: the name it was uploaded with.
	 *
	 * @param \WP_Post $post Flipbook.
	 * @return string
	 */
	public static function download_name( \WP_Post $post ): string {
		$doc  = self::document( $post->ID );
		$name = Pdf_Delivery::clean_name( (string) ( $doc['original'] ?? '' ) );
		if ( '' === $name ) {
			// Flipbooks uploaded before 1.1.1 only have a sanitized name: use the title.
			$name = Pdf_Delivery::clean_name( html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) );
		}
		return '' !== $name ? $name : 'flipbook-' . $post->ID . '.pdf';
	}

	/**
	 * Category IDs.
	 *
	 * @param int $id ID.
	 * @return int[]
	 */
	public static function category_ids( int $id ): array {
		$ids = wp_get_object_terms( $id, Categories::TAX, array( 'fields' => 'ids' ) );
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Document URL (access-checked endpoint).
	 *
	 * @param int  $id       ID.
	 * @param bool $download Download.
	 * @return string
	 */
	public static function document_url( int $id, bool $download = false ): string {
		return Document_Endpoint::url( $id, $download );
	}

	/**
	 * Data for admin/REST.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	public static function to_array( \WP_Post $post ): array {
		$id    = $post->ID;
		$meta  = self::meta( $id );
		$thumb = self::thumbs( $id );
		return array(
			'id'         => $id,
			'title'      => get_the_title( $post ),
			'status'     => $post->post_status,
			'processing' => self::status( $id ),
			'access'     => self::access( $id ),
			'pages'      => (int) $meta['pages'],
			'width'      => (float) $meta['width'],
			'height'     => (float) $meta['height'],
			'size'       => (int) $meta['size'],
			'cover'      => self::cover_url( $id ),
			'thumb_base' => self::thumb_base_url( $id ),
			'thumb_ext'  => self::thumb_ext( $id ),
			'thumbs'     => $thumb['pages'],
			'thumbs_ver' => $thumb['ver'],
			'settings'   => self::overrides( $id ),
			'categories' => self::category_ids( $id ),
			'shortcode'  => '[advercio_flipbook id="' . $id . '"]',
			'link'       => ( Settings::get( 'share_page' ) && 'publish' === $post->post_status ) ? get_permalink( $post ) : '',
			'modified'   => get_post_modified_time( 'c', true, $post ),
			'date'       => get_post_time( 'c', true, $post ),
			'can_edit'   => current_user_can( 'edit_post', $id ),
			'can_delete' => current_user_can( 'delete_post', $id ),
			'document'   => current_user_can( 'edit_post', $id ) ? self::document_url( $id ) : '',
		);
	}
}
