<?php
/**
 * WordPress categories for flipbooks: category links (/category/name/),
 * listing on category pages, and the cover as featured image.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * Categories.
 */
final class Categories {

	const TAX = 'category';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ), 11 );
		add_filter( 'post_type_link', array( __CLASS__, 'permalink' ), 10, 2 );
		add_filter( 'request', array( __CLASS__, 'route' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'canonical_redirect' ), 1 );
		add_action( 'pre_get_posts', array( __CLASS__, 'archives' ) );
	}

	/**
	 * Attach the core "category" taxonomy to flipbooks.
	 */
	public static function register(): void {
		register_taxonomy_for_object_type( self::TAX, Post_Type::NAME );
	}

	/**
	 * Are category links on? (needs share pages and pretty permalinks)
	 *
	 * @return bool
	 */
	public static function links_enabled(): bool {
		return Settings::get( 'share_page' ) && 'category' === Settings::get( 'share_url' ) && '' !== (string) get_option( 'permalink_structure' );
	}

	/**
	 * Main category used in the link: the lowest term ID, as WordPress does for
	 * %category% in post links (filterable the same way).
	 *
	 * @param \WP_Post $post Flipbook.
	 * @return \WP_Term|null
	 */
	public static function primary( \WP_Post $post ): ?\WP_Term {
		$terms = get_the_terms( $post, self::TAX );
		if ( ! is_array( $terms ) || ! $terms ) {
			return null;
		}
		usort(
			$terms,
			static function ( $a, $b ) {
				return $a->term_id <=> $b->term_id;
			}
		);
		$term = apply_filters( 'post_link_category', $terms[0], $terms, $post ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter, same meaning as for posts.
		$term = apply_filters( 'advercio_flipbook_link_category', $term, $terms, $post );
		return $term instanceof \WP_Term ? $term : null;
	}

	/**
	 * Category path of a term: "parent/child".
	 *
	 * @param \WP_Term $term Term.
	 * @return string
	 */
	public static function path( \WP_Term $term ): string {
		$path = get_category_parents( $term->term_id, false, '/', true );
		return is_string( $path ) ? trim( $path, '/' ) : $term->slug;
	}

	/**
	 * Flipbook link: /category/name/ when it has a category.
	 *
	 * @param string   $link Link.
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function permalink( $link, $post ) {
		if ( ! $post instanceof \WP_Post || Post_Type::NAME !== $post->post_type || '' === $post->post_name || ! self::links_enabled() ) {
			return $link;
		}
		if ( in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft', 'future' ), true ) ) {
			return $link;
		}
		$term = self::primary( $post );
		if ( ! $term ) {
			return $link;
		}
		return home_url( user_trailingslashit( self::path( $term ) . '/' . $post->post_name ) );
	}

	/**
	 * Request path relative to the site root, decoded.
	 *
	 * @return string
	 */
	private static function request_path(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared with slugs.
		$path = (string) wp_parse_url( (string) $uri, PHP_URL_PATH );
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		$path = trim( rawurldecode( $path ), '/' );
		if ( '' !== $home ) {
			$home = rawurldecode( $home );
			if ( $path === $home ) {
				return '';
			}
			if ( 0 === strpos( $path, $home . '/' ) ) {
				$path = substr( $path, strlen( $home ) + 1 );
			}
		}
		return preg_replace( '#^index\.php/#', '', $path );
	}

	/**
	 * Does the request WordPress matched already point at real content?
	 *
	 * @param array $qv Query vars.
	 * @return bool
	 */
	private static function matches_content( array $qv ): bool {
		if ( ! empty( $qv['pagename'] ) && get_page_by_path( $qv['pagename'] ) ) {
			return true;
		}
		// Rules like "%postname%" also match "a/b" as a post or an attachment
		// name: only real content counts.
		$checks = array(
			'name'       => 'post',
			'attachment' => 'attachment',
		);
		foreach ( $checks as $var => $type ) {
			if ( empty( $qv[ $var ] ) || ( 'name' === $var && ! empty( $qv['post_type'] ) ) ) {
				continue;
			}
			$found = get_posts(
				array(
					'name'             => (string) $qv[ $var ],
					'post_type'        => $type,
					'post_status'      => array( 'publish', 'inherit', 'private', 'draft', 'future', 'pending' ),
					'numberposts'      => 1,
					'fields'           => 'ids',
					'suppress_filters' => true,
				)
			);
			if ( $found ) {
				return true;
			}
		}
		return ! empty( $qv['p'] ) || ! empty( $qv['page_id'] );
	}

	/**
	 * Resolve /category-path/name/ to a flipbook in that category.
	 *
	 * @param array $qv Query vars.
	 * @return array
	 */
	public static function route( $qv ) {
		$qv = (array) $qv;
		if ( is_admin() || ! self::links_enabled() || ! empty( $qv[ Post_Type::NAME ] ) ) {
			return $qv;
		}
		$path = self::request_path();
		if ( '' === $path || false === strpos( $path, '/' ) || strlen( $path ) > 1000 ) {
			return $qv;
		}
		$parts = explode( '/', $path );
		$slug  = array_pop( $parts );
		$term  = get_category_by_path( implode( '/', $parts ), true );
		if ( ! $term instanceof \WP_Term || '' === $slug ) {
			return $qv;
		}
		$post = get_page_by_path( $slug, 'OBJECT', Post_Type::NAME );
		if ( ! $post instanceof \WP_Post || ! has_term( $term->term_id, self::TAX, $post ) || self::matches_content( $qv ) ) {
			return $qv;
		}
		return array(
			Post_Type::NAME => $post->post_name,
			'post_type'     => Post_Type::NAME,
			'name'          => $post->post_name,
		);
	}

	/**
	 * Old /flipbook/name/ links (and other categories) → the current link.
	 */
	public static function canonical_redirect(): void {
		if ( ! is_singular( Post_Type::NAME ) || is_preview() || ! self::links_enabled() ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
			return;
		}
		$target = get_permalink( $post );
		$want   = trim( rawurldecode( (string) wp_parse_url( (string) $target, PHP_URL_PATH ) ), '/' );
		$home   = trim( rawurldecode( (string) wp_parse_url( home_url(), PHP_URL_PATH ) ), '/' );
		$have   = self::request_path();
		$have   = '' !== $home ? $home . ( '' !== $have ? '/' . $have : '' ) : $have;
		if ( ! $target || $want === $have ) {
			return;
		}
		// Keep other query arguments (tracking codes), drop the ones naming the post.
		$args = array();
		parse_str( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_QUERY ), $args ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- re-encoded by add_query_arg.
		unset( $args[ Post_Type::NAME ], $args['post_type'], $args['p'], $args['name'] );
		if ( $args ) {
			$target = add_query_arg( array_map( 'rawurlencode_deep', $args ), $target );
		}
		wp_safe_redirect( $target, 301 );
		exit;
	}

	/**
	 * List flipbooks on category pages (and their feeds) with the posts.
	 *
	 * @param \WP_Query $q Query.
	 */
	public static function archives( $q ): void {
		if ( is_admin() || ! $q->is_main_query() || ! $q->is_category() || ! Settings::get( 'share_page' ) || ! Settings::get( 'category_archives' ) ) {
			return;
		}
		$types = $q->get( 'post_type' );
		if ( empty( $types ) ) {
			$types = array( 'post' );
		} elseif ( 'any' === $types ) {
			return;
		}
		$types = array_unique( array_merge( (array) $types, array( Post_Type::NAME ) ) );
		$q->set( 'post_type', $types );
		if ( ! is_user_logged_in() ) {
			// Flipbooks for logged-in users only are not advertised to visitors.
			$hidden = get_posts(
				array(
					'post_type'        => Post_Type::NAME,
					'post_status'      => 'publish',
					'numberposts'      => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- bounded ID list.
					'fields'           => 'ids',
					'meta_key'         => '_afb_access', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'       => 'logged_in', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'suppress_filters' => true,
				)
			);
			if ( $hidden ) {
				$q->set( 'post__not_in', array_merge( (array) $q->get( 'post__not_in' ), $hidden ) );
			}
		}
	}

	/**
	 * Use the flipbook cover as featured image (a normal media item, so themes
	 * and page builders show it in category lists). A featured image the user
	 * chose themselves is never replaced.
	 *
	 * @param int $post_id Flipbook ID.
	 */
	public static function sync_cover_image( int $post_id ): void {
		$post = Flipbook::get( $post_id );
		if ( ! $post ) {
			return;
		}
		$current = (int) get_post_thumbnail_id( $post );
		$auto    = (int) get_post_meta( $post_id, '_afb_cover_attachment', true );
		if ( $current && $current !== $auto ) {
			return; // Chosen by the user.
		}
		$doc = Flipbook::document( $post_id );
		$t   = Flipbook::thumbs( $post_id );
		if ( empty( $doc['thumb_token'] ) || ! $t['cover'] ) {
			return;
		}
		$ext  = Flipbook::thumb_ext( $post_id );
		$file = Storage::thumb_location( $post_id, $doc['thumb_token'] )['dir'] . '/cover.' . $ext;
		if ( ! is_file( $file ) || ! Storage::contained( $file, Storage::public_dir() ) ) {
			return;
		}
		$hash = md5_file( $file );
		if ( $auto && get_post( $auto ) && get_post_meta( $auto, '_afb_cover_hash', true ) === $hash ) {
			if ( ! $current ) {
				set_post_thumbnail( $post_id, $auto );
			}
			return;
		}
		$name = sanitize_file_name( ( $post->post_name ? rawurldecode( $post->post_name ) : 'flipbook-' . $post_id ) . '-cover.' . $ext );
		$bits = wp_upload_bits( $name, null, (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		if ( ! empty( $bits['error'] ) ) {
			return;
		}
		$att = wp_insert_attachment(
			array(
				'post_mime_type' => 'webp' === $ext ? 'image/webp' : 'image/jpeg',
				'post_title'     => $post->post_title,
				'post_status'    => 'inherit',
			),
			$bits['file'],
			$post_id
		);
		if ( ! $att ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $bits['file'] ) );
		update_post_meta( $att, '_afb_cover_hash', $hash );
		set_post_thumbnail( $post_id, $att );
		update_post_meta( $post_id, '_afb_cover_attachment', $att );
		if ( $auto && $auto !== $att ) {
			wp_delete_attachment( $auto, true );
		}
	}

	/**
	 * Remove the generated cover image (flipbook deleted).
	 *
	 * @param int $post_id Flipbook ID.
	 */
	public static function delete_cover_image( int $post_id ): void {
		$auto = (int) get_post_meta( $post_id, '_afb_cover_attachment', true );
		if ( $auto && get_post_meta( $auto, '_afb_cover_hash', true ) ) {
			wp_delete_attachment( $auto, true );
		}
	}
}
