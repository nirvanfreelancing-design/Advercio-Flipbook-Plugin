<?php
/**
 * Categories, category links and category pages.
 * Usage: wp eval-file tests/integration/categories.php <base-url> <flipbook-id-with-cover>
 * Needs pretty permalinks; restores the flipbook's categories afterwards.
 *
 * @package Advercio\Flipbook
 */

// phpcs:disable
use Advercio\Flipbook\Categories;
use Advercio\Flipbook\Flipbook;
use Advercio\Flipbook\Post_Type;
use Advercio\Flipbook\Settings;

$base = rtrim( $args[0] ?? 'http://127.0.0.1:8080', '/' );
$fid  = (int) ( $args[1] ?? 18 );
$pass = 0;
$fail = 0;
$ok   = function ( $c, $n ) use ( &$pass, &$fail ) {
	if ( $c ) {
		$pass++;
	} else {
		$fail++;
		echo "FAIL $n\n";
	}
};
$user = function ( $login ) {
	$u = $login ? get_user_by( 'login', $login ) : null;
	wp_set_current_user( $u ? $u->ID : 0 );
};
$rq = function ( $route, $body ) {
	$q = new WP_REST_Request( 'POST', '/advercio-flipbook/v1' . $route );
	foreach ( $body as $k => $v ) {
		$q->set_param( $k, $v );
	}
	$r = rest_do_request( $q );
	return array( $r->get_status(), $r->get_data() );
};
$get = function ( $url ) {
	$r = wp_remote_get( $url, array( 'redirection' => 0, 'timeout' => 30 ) );
	return array( (int) wp_remote_retrieve_response_code( $r ), (string) wp_remote_retrieve_header( $r, 'location' ), (string) wp_remote_retrieve_body( $r ) );
};
$path = function ( $url ) {
	return rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
};

$ok( '' !== get_option( 'permalink_structure' ), 'pretty permalinks are on' );
$post = Flipbook::get( $fid );
$ok( $post && Flipbook::thumbs( $fid )['cover'], 'test flipbook has a cover' );
$orig_cats  = Flipbook::category_ids( $fid );
$orig_thumb = (int) get_post_thumbnail_id( $fid );
delete_post_thumbnail( $fid );
wp_set_object_terms( $fid, array(), 'category' );

// Categories used by the test.
$mk = function ( $name, $slug, $parent = 0 ) {
	$t = get_term_by( 'slug', $slug, 'category' );
	if ( $t ) {
		return (int) $t->term_id;
	}
	$r = wp_insert_term( $name, 'category', array( 'slug' => $slug, 'parent' => $parent ) );
	return (int) $r['term_id'];
};
$c_news  = $mk( 'ई-पेपर', 'ई-पेपर' );
$c_mag   = $mk( 'AFB Mag', 'afb-mag' );
$c_child = $mk( 'AFB Weekly', 'afb-weekly', $c_mag );

// ---- REST: who may set categories, and validation.
$user( '' );
$ok( 401 === $rq( '/flipbooks/' . $fid, array( 'categories' => array( $c_mag ) ) )[0], 'anonymous cannot set categories (401)' );
$user( 'sub' );
$ok( 403 === $rq( '/flipbooks/' . $fid, array( 'categories' => array( $c_mag ) ) )[0], 'subscriber cannot set categories (403)' );
// A role that may edit flipbooks but not assign categories (no edit_posts).
add_role( 'afb_test_role', 'AFB test', array( 'read' => true ) );
Post_Type::set_role_access( 'afb_test_role', 'all' );
$tu = wp_insert_user( array( 'user_login' => 'afb_cat_tester', 'user_pass' => wp_generate_password(), 'role' => 'afb_test_role' ) );
$user( 'afb_cat_tester' );
list( $s ) = $rq( '/flipbooks/' . $fid, array( 'categories' => array( $c_mag ) ) );
$ok( 403 === $s, 'flipbook editor without "assign categories" is refused (403)' );
$ok( array() === Flipbook::category_ids( $fid ), '...and nothing was assigned' );
$user( 'editor' );
$ok( 400 === $rq( '/flipbooks/' . $fid, array( 'categories' => array( 999999 ) ) )[0], 'unknown category rejected (400)' );
$ok( 400 === $rq( '/flipbooks/' . $fid, array( 'categories' => 'abc' ) )[0], 'malformed categories rejected (400)' );
$tag = wp_insert_term( 'afb-tag-' . wp_rand(), 'post_tag' );
$ok( 400 === $rq( '/flipbooks/' . $fid, array( 'categories' => array( (int) $tag['term_id'] ) ) )[0], 'a tag ID is not accepted as category (400)' );
list( $s, $d ) = $rq( '/flipbooks/' . $fid, array( 'categories' => array( $c_child, $c_mag ) ) );
$ok( 200 === $s && array( $c_mag, $c_child ) === array_values( array_intersect( array( $c_mag, $c_child ), $d['categories'] ) ) && 2 === count( $d['categories'] ), 'editor sets two categories; REST returns them' );

// ---- Cover as featured image.
$thumb = (int) get_post_thumbnail_id( $fid );
$ok( $thumb > 0 && wp_attachment_is_image( $thumb ), 'cover became the featured image (a media item)' );
$ok( $thumb && get_post_meta( $thumb, '_afb_cover_hash', true ), 'generated image is marked as the flipbook cover' );
$rq( '/flipbooks/' . $fid, array( 'categories' => array( $c_child, $c_mag ) ) );
$ok( (int) get_post_thumbnail_id( $fid ) === $thumb, 'saving again reuses the same image (no duplicates)' );
$own = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'own', 'post_status' => 'inherit' ), '' );
update_post_meta( $fid, '_thumbnail_id', $own );
Categories::sync_cover_image( $fid );
$ok( (int) get_post_thumbnail_id( $fid ) === $own, 'a featured image chosen by the user is never replaced' );
update_post_meta( $fid, '_thumbnail_id', $thumb );
wp_delete_attachment( $own, true );

// ---- Links.
clean_post_cache( $fid );
$link = get_permalink( $fid );
$ok( '/afb-mag/' . rawurldecode( $post->post_name ) . '/' === $path( $link ), 'link uses the main category: ' . $path( $link ) );
$ok( false === strpos( $link, '/flipbook/' ), 'link has no /flipbook/' );
list( $c, , $body ) = $get( $link );
$ok( 200 === $c && false !== strpos( $body, 'afb-viewer ' ), 'category link opens the flipbook (200)' );
list( $c, $loc ) = $get( $base . '/flipbook/' . $post->post_name . '/' );
$ok( 301 === $c && $path( $loc ) === $path( $link ), 'old /flipbook/ link redirects (301) to the category link' );
list( $c, $loc ) = $get( $base . '/?' . Post_Type::NAME . '=' . $post->post_name . '&utm_source=news' );
$ok( 301 === $c && $path( $loc ) === $path( $link ) && false !== strpos( $loc, 'utm_source=news' ) && false === strpos( $loc, Post_Type::NAME ), '?afb_flipbook= link redirects and keeps other query arguments' );
list( $c, $loc ) = $get( $base . '/afb-mag/afb-weekly/' . $post->post_name . '/' );
$ok( 301 === $c && $path( $loc ) === $path( $link ), 'other assigned category redirects to the main link' );
list( $c ) = $get( $base . '/' . rawurlencode( 'ई-पेपर' ) . '/' . $post->post_name . '/' );
$ok( 404 === $c, 'category the flipbook is not in → 404' );
list( $c ) = $get( $base . '/no-such-category-x/' . $post->post_name . '/' );
$ok( 404 === $c, 'unknown category → 404' );
list( $c ) = $get( $base . '/afb-mag/no-such-flipbook-x/' );
$ok( 404 === $c, 'unknown flipbook in a real category → 404' );
list( $c, , $body ) = $get( $base . '/afb-mag/%2e%2e%2fwp-config.php/' );
$ok( false === strpos( $body, 'afb-viewer ' ) && false === strpos( $body, 'DB_PASSWORD' ), 'path traversal attempt is not routed to a flipbook and leaks nothing' );

// Non-ASCII category and title (as on Hindi sites).
wp_set_object_terms( $fid, array( $c_news ), 'category' );
clean_post_cache( $fid );
$link2 = get_permalink( $fid );
$ok( 0 === strpos( $path( $link2 ), '/ई-पेपर/' ), 'Hindi category in the link: ' . $path( $link2 ) );
list( $c, , $body ) = $get( $link2 );
$ok( 200 === $c && false !== strpos( $body, 'afb-viewer ' ), 'Hindi category link opens the flipbook' );

// ---- Category page.
list( $c, , $body ) = $get( get_category_link( $c_news ) );
$ok( 200 === $c && false !== strpos( $body, esc_url( $link2 ) ), 'flipbook listed on its category page' );
$ok( false !== strpos( $body, wp_basename( (string) wp_get_attachment_url( $thumb ) ) ) || false !== strpos( $body, pathinfo( (string) get_attached_file( $thumb ), PATHINFO_FILENAME ) ), 'category page shows the cover image' );
list( , , $other ) = $get( get_category_link( $c_mag ) );
$ok( false === strpos( $other, esc_url( $link2 ) ), 'not listed on a category it is not in' );
update_post_meta( $fid, '_afb_access', 'logged_in' );
list( , , $body ) = $get( get_category_link( $c_news ) );
$ok( false === strpos( $body, esc_url( $link2 ) ), 'logged-in-only flipbook not listed for visitors' );
delete_post_meta( $fid, '_afb_access' );
wp_update_post( array( 'ID' => $fid, 'post_status' => 'draft' ) );
list( , , $body ) = $get( get_category_link( $c_news ) );
$ok( false === strpos( $body, $post->post_name ), 'draft flipbook not listed' );
list( $c ) = $get( $base . '/' . rawurlencode( 'ई-पेपर' ) . '/' . $post->post_name . '/' );
$ok( 404 === $c, 'draft flipbook link → 404 for visitors' );
wp_update_post( array( 'ID' => $fid, 'post_status' => 'publish' ) );
$s = Settings::all();
Settings::save( array( 'category_archives' => false ) );
list( , , $body ) = $get( get_category_link( $c_news ) );
$ok( false === strpos( $body, esc_url( $link2 ) ), 'setting off: not listed on category pages' );
Settings::save( array( 'category_archives' => true ) );

// ---- /flipbook/ address setting and flipbooks without category.
Settings::save( array( 'share_url' => 'flipbook' ) );
clean_post_cache( $fid );
$ok( 0 === strpos( $path( get_permalink( $fid ) ), '/flipbook/' ), 'setting "/flipbook/name/": links use /flipbook/' );
list( $c ) = $get( $link2 );
$ok( 404 === $c, '...and category links are not routed' );
Settings::save( array( 'share_url' => 'category' ) );
wp_set_object_terms( $fid, array(), 'category' );
clean_post_cache( $fid );
$ok( 0 === strpos( $path( get_permalink( $fid ) ), '/flipbook/' ), 'flipbook without category keeps /flipbook/name/' );
list( $c ) = $get( get_permalink( $fid ) );
$ok( 200 === $c, '...and it opens (200)' );

// ---- Clean-up of the generated image on delete.
$tmp = wp_insert_post( array( 'post_type' => Post_Type::NAME, 'post_status' => 'publish', 'post_title' => 'afb cat temp' ) );
$att = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'c', 'post_status' => 'inherit' ), '', $tmp );
update_post_meta( $att, '_afb_cover_hash', 'x' );
update_post_meta( $tmp, '_afb_cover_attachment', $att );
wp_delete_post( $tmp, true );
$ok( null === get_post( $att ), 'deleting a flipbook deletes its generated cover image' );

// Restore.
wp_delete_attachment( $thumb, true );
delete_post_meta( $fid, '_afb_cover_attachment' );
delete_post_thumbnail( $fid );
wp_set_object_terms( $fid, $orig_cats, 'category' );
if ( $orig_thumb ) {
	set_post_thumbnail( $fid, $orig_thumb );
}
wp_delete_user( $tu );
remove_role( 'afb_test_role' );
echo "Categories: $pass passed, $fail failed\n";
