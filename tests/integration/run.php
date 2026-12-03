<?php
/**
 * Integration + security tests against a real WordPress install.
 *
 * Usage: wp eval-file tests/integration/run.php <base-url> <pdf-fixtures-dir>
 * Requires users: admin/admin (administrator), editor/editor, author/author, sub/sub.
 *
 * phpcs:ignoreFile -- test harness.
 */

use Advercio\Flipbook\Flipbook;
use Advercio\Flipbook\Settings;
use Advercio\Flipbook\Storage;
use Advercio\Flipbook\Post_Type;

$base     = rtrim( $args[0] ?? 'http://127.0.0.1:8080', '/' );
$fixtures = rtrim( $args[1] ?? __DIR__ . '/../fixtures', '/' );
$GLOBALS['afb_pass'] = 0;
$GLOBALS['afb_fail'] = 0;
$t_start             = time();

function ok( $cond, $name ) {
	if ( $cond ) {
		$GLOBALS['afb_pass']++;
		echo "  \033[32mPASS\033[0m $name\n";
	} else {
		$GLOBALS['afb_fail']++;
		echo "  \033[31mFAIL\033[0m $name\n";
	}
}
function as_user( $login ) {
	$u = $login ? get_user_by( 'login', $login ) : null;
	wp_set_current_user( $u ? $u->ID : 0 );
	Settings::flush_cache();
}
function rq( $m, $route, $params = array(), $body = null, $headers = array() ) {
	$q = new WP_REST_Request( $m, '/advercio-flipbook/v1' . $route );
	foreach ( $params as $k => $v ) {
		$q->set_param( $k, $v );
	}
	if ( null !== $body ) {
		$q->set_body( $body );
	}
	foreach ( $headers as $k => $v ) {
		$q->set_header( $k, $v );
	}
	$r = rest_do_request( $q );
	return array( $r->get_status(), $r->get_data() );
}
function upload_file( $path, $name = null, $chunk = 65536 ) {
	$data = file_get_contents( $path );
	list( $s, $d ) = rq( 'POST', '/uploads', array( 'size' => strlen( $data ), 'filename' => $name ?: basename( $path ) ) );
	if ( 200 !== $s ) {
		return array( $s, $d );
	}
	$id  = $d['upload_id'];
	$off = 0;
	while ( $off < strlen( $data ) ) {
		list( $s, $r ) = rq( 'POST', "/uploads/$id", array( 'offset' => $off ), substr( $data, $off, $chunk ) );
		if ( 200 !== $s ) {
			return array( $s, $r );
		}
		$off = $r['received'];
	}
	return rq( 'POST', '/flipbooks', array( 'upload_id' => $id ) );
}
function http( $method, $url, $opts = array() ) {
	$ch = curl_init( $url );
	curl_setopt_array(
		$ch,
		array(
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADER         => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_HTTPHEADER     => $opts['headers'] ?? array(),
			CURLOPT_COOKIEFILE     => $opts['jar'] ?? '',
			CURLOPT_COOKIEJAR      => $opts['jar'] ?? '',
		)
	);
	if ( isset( $opts['body'] ) ) {
		curl_setopt( $ch, CURLOPT_POSTFIELDS, $opts['body'] );
	}
	$raw  = (string) curl_exec( $ch );
	$code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	$hs   = (int) curl_getinfo( $ch, CURLINFO_HEADER_SIZE );
	curl_close( $ch );
	return array( $code, substr( $raw, 0, $hs ), substr( $raw, $hs ) );
}
function login_jar( $base, $user, $pass ) {
	$jar = tempnam( sys_get_temp_dir(), 'afbjar' );
	http( 'GET', "$base/wp-login.php", array( 'jar' => $jar ) );
	http( 'POST', "$base/wp-login.php", array( 'jar' => $jar, 'body' => http_build_query( array( 'log' => $user, 'pwd' => $pass, 'wp-submit' => 'Log In', 'testcookie' => 1 ) ), 'headers' => array( 'Cookie: wordpress_test_cookie=WP%20Cookie%20check' ) ) );
	return $jar;
}

// Fresh, known state.
Post_Type::add_caps();
Post_Type::set_role_access( 'author', 'none' );
Settings::save( array( 'reject_active_pdf' => true, 'max_upload_mb' => 256, 'analytics' => true, 'share_page' => true ) );

echo "\n== Authorization ==\n";
as_user( null );
ok( 401 === rq( 'GET', '/flipbooks' )[0], 'anonymous cannot list flipbooks (401)' );
ok( 401 === rq( 'POST', '/uploads', array( 'size' => 10, 'filename' => 'a.pdf' ) )[0], 'anonymous cannot start upload' );
ok( 401 === rq( 'GET', '/settings' )[0], 'anonymous cannot read settings' );
ok( 401 === rq( 'GET', '/stats' )[0], 'anonymous cannot read stats' );
as_user( 'sub' );
ok( 403 === rq( 'GET', '/flipbooks' )[0], 'subscriber forbidden (403)' );
ok( 403 === rq( 'POST', '/uploads', array( 'size' => 10, 'filename' => 'a.pdf' ) )[0], 'subscriber cannot upload' );
as_user( 'author' );
ok( 403 === rq( 'GET', '/flipbooks' )[0], 'author without granted access forbidden' );
as_user( 'editor' );
ok( 200 === rq( 'GET', '/flipbooks' )[0], 'editor can list' );
ok( 403 === rq( 'GET', '/settings' )[0], 'editor cannot read plugin settings' );
ok( 403 === rq( 'POST', '/settings', array( 'options' => array( 'max_upload_mb' => 5 ) ) )[0], 'editor cannot change settings' );

echo "\n== Upload validation ==\n";
as_user( 'editor' );
list( $s, $ed_fb ) = upload_file( "$fixtures/portrait-a4.pdf" );
ok( 201 === $s && ! empty( $ed_fb['id'] ), 'valid PDF accepted (201)' );
list( $s, $d ) = upload_file( "$fixtures/js.pdf" );
ok( 422 === $s && 'afb_active_content' === ( $d['code'] ?? '' ), 'PDF with /JavaScript rejected' );
list( $s, $d ) = upload_file( "$fixtures/polyglot.pdf" );
ok( 415 === $s && 'afb_not_pdf' === ( $d['code'] ?? '' ), 'HTML/PDF polyglot rejected at first chunk' );
list( $s, $d ) = upload_file( "$fixtures/php.pdf" );
ok( 415 === $s, 'PHP payload renamed .pdf rejected' );
list( $s, $d ) = upload_file( "$fixtures/truncated.pdf" );
ok( 422 === $s && 'afb_truncated' === ( $d['code'] ?? '' ), 'truncated PDF rejected' );
list( $s, $d ) = rq( 'POST', '/uploads', array( 'size' => 100, 'filename' => 'shell.php' ) );
ok( 415 === $s, 'non-.pdf filename rejected at init' );
list( $s, $d ) = rq( 'POST', '/uploads', array( 'size' => 300 * MB_IN_BYTES, 'filename' => 'big.pdf' ) );
ok( 413 === $s, 'oversize declared upload rejected' );
list( $s, $d ) = rq( 'POST', '/uploads', array( 'size' => 1000, 'filename' => 'x.pdf' ) );
$sess = $d['upload_id'];
list( $s, $d ) = rq( 'POST', "/uploads/$sess", array( 'offset' => 500 ), '%PDF-1.4 xxx' );
ok( 409 === $s, 'out-of-order chunk rejected (409)' );
list( $s, $d ) = rq( 'POST', "/uploads/$sess", array( 'offset' => 0 ), '%PDF-' . str_repeat( 'a', 2000 ) );
ok( 400 === $s, 'chunk exceeding declared size rejected' );
as_user( 'admin' );
ok( 404 === rq( 'GET', "/uploads/$sess" )[0], "another user's upload session is invisible (404)" );
ok( 400 === rq( 'POST', '/flipbooks', array( 'upload_id' => '../../etc/passwd' ) )[0], 'traversal in upload_id rejected' );
as_user( 'editor' );
rq( 'DELETE', "/uploads/$sess" );
ok( ! file_exists( Storage::tmp_dir() . "/$sess.part" ), 'aborted upload temp files removed' );
$orphans = array_filter( (array) glob( Storage::tmp_dir() . '/*.part' ), function ( $f ) use ( $t_start ) {
	return filemtime( $f ) >= $t_start;
} );
ok( 0 === count( $orphans ), 'rejected uploads leave no temp files' );

echo "\n== Object-level authorization ==\n";
Post_Type::set_role_access( 'author', 'own' );
as_user( 'author' );
list( $s, $au_fb ) = upload_file( "$fixtures/square.pdf" );
ok( 201 === $s, 'author with "own" access can create' );
ok( 403 === rq( 'POST', '/flipbooks/' . $ed_fb['id'], array( 'title' => 'hacked' ) )[0], "author cannot edit editor's flipbook" );
ok( 403 === rq( 'DELETE', '/flipbooks/' . $ed_fb['id'] )[0], "author cannot delete editor's flipbook" );
list( $s, $list ) = rq( 'GET', '/flipbooks' );
ok( 200 === $s && 1 === count( $list ) && $list[0]['id'] === $au_fb['id'], 'author only lists own flipbooks' );
ok( 403 === rq( 'GET', '/stats', array( 'flipbook' => $ed_fb['id'] ) )[0], "author cannot read stats of others' flipbook" );
ok( 404 === rq( 'GET', '/flipbooks/999999' )[0], 'unknown flipbook 404' );

echo "\n== Input sanitization / XSS ==\n";
as_user( 'editor' );
list( $s, $d ) = rq( 'POST', '/flipbooks/' . $ed_fb['id'], array( 'settings' => array( 'theme' => 'evil' ) ) );
ok( 400 === $s, 'invalid enum rejected by schema' );
list( $s, $d ) = rq( 'POST', '/flipbooks/' . $ed_fb['id'], array( 'settings' => array( 'accent_color' => '"><script>alert(1)</script>', 'logo_url' => 'javascript:alert(1)', 'height' => 999999 ) ) );
ok( 200 === $s && '#7047EB' === $d['resolved']['accent_color'], 'malicious color replaced by default' );
ok( '' === $d['resolved']['logo_url'], 'javascript: URL stripped' );
ok( 3000 === $d['resolved']['height'], 'numeric range clamped' );
rq( 'POST', '/flipbooks/' . $ed_fb['id'], array( 'title' => '<script>alert("x")</script>Brochure', 'settings' => array() ) );
$html = do_shortcode( '[advercio_flipbook id="' . $ed_fb['id'] . '" class="x&quot; onload=&quot;alert(1)" height="<b>"]' );
ok( false === strpos( $html, '<script>' ), 'shortcode output contains no raw <script>' );
ok( false === stripos( $html, 'onload="' ), 'class attribute injection neutralized' );
$doc = Flipbook::document( $ed_fb['id'] );
ok( false === strpos( $html, $doc['token'] ), 'embed markup never contains the private storage token' );
ok( false === strpos( wp_json_encode( Flipbook::to_array( get_post( $ed_fb['id'] ) ) ), $doc['token'] ), 'REST payload never contains the private storage token' );

echo "\n== Storage containment ==\n";
ok( '' === Storage::document_path( array( 'token' => '../../../etc', 'file' => 'passwd' ) ), 'document_path rejects traversal token' );
ok( '' === Storage::document_path( array( 'token' => $doc['token'], 'file' => '../../wp-config.php' ) ), 'document_path rejects traversal filename' );
ok( false === Storage::contained( Storage::private_dir() . '/../../../wp-config.php', Storage::private_dir() ), 'contained() rejects ../' );
ok( false === Storage::delete_dir( ABSPATH ), 'delete_dir refuses paths outside storage' );
ok( false === Storage::delete_dir( Storage::private_dir() ), 'delete_dir refuses storage root' );

echo "\n== Document delivery (HTTP) ==\n";
$id  = $ed_fb['id'];
$url = Flipbook::document_url( $id );
list( $c, $h, $b ) = http( 'GET', $url );
ok( 200 === $c && 0 === strpos( $b, '%PDF-' ), 'published flipbook PDF served' );
ok( false !== stripos( $h, 'X-Content-Type-Options: nosniff' ) && false !== stripos( $h, 'application/pdf' ), 'nosniff + application/pdf headers' );
list( $c, $h, $b ) = http( 'GET', $url, array( 'headers' => array( 'Range: bytes=0-99' ) ) );
ok( 206 === $c && 100 === strlen( $b ), 'HTTP Range returns 206 with exact length' );
list( $c ) = http( 'GET', $url, array( 'headers' => array( 'Range: bytes=99999999-' ) ) );
ok( 416 === $c, 'unsatisfiable range 416' );
list( $c ) = http( 'GET', "$base/?afb_pdf=999999" );
ok( 404 === $c, 'unknown document 404' );
wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
list( $c ) = http( 'GET', $url );
ok( 404 === $c, 'draft flipbook PDF hidden from visitors' );
$jar = login_jar( $base, 'editor', 'editor' );
list( $c ) = http( 'GET', $url, array( 'jar' => $jar ) );
ok( 200 === $c, 'editor (owner) can fetch draft PDF' );
wp_update_post( array( 'ID' => $id, 'post_status' => 'publish', 'post_password' => 'secret' ) );
list( $c ) = http( 'GET', $url );
ok( 404 === $c, 'password-protected PDF hidden without password' );
wp_update_post( array( 'ID' => $id, 'post_password' => '' ) );
update_post_meta( $id, '_afb_access', 'logged_in' );
list( $c ) = http( 'GET', $url );
ok( 404 === $c, 'logged-in-only PDF hidden from anonymous' );
$subjar = login_jar( $base, 'sub', 'sub' );
list( $c ) = http( 'GET', $url, array( 'jar' => $subjar ) );
ok( 200 === $c, 'logged-in-only PDF served to logged-in subscriber' );
update_post_meta( $id, '_afb_access', 'public' );
update_post_meta( $id, '_afb_settings', array( 'allow_download' => false ) );
list( $c ) = http( 'GET', Flipbook::document_url( $id, true ) );
ok( 404 === $c, 'download disabled → download URL refused' );
delete_post_meta( $id, '_afb_settings' );
list( $c, $h ) = http( 'GET', Flipbook::document_url( $id, true ) );
ok( 200 === $c && false !== stripos( $h, 'attachment' ), 'download allowed → attachment disposition' );
$priv = Storage::private_dir();
ok( file_exists( "$priv/.htaccess" ) && false !== strpos( file_get_contents( "$priv/.htaccess" ), 'Require all denied' ), 'private dir has deny-all .htaccess' );
ok( file_exists( Storage::public_dir() . '/.htaccess' ) && false !== strpos( file_get_contents( Storage::public_dir() . '/.htaccess' ), 'php_flag engine off' ), 'public dir disables PHP execution' );

echo "\n== REST over HTTP: CSRF / nonce ==\n";
list( $c ) = http( 'GET', "$base/?rest_route=/advercio-flipbook/v1/flipbooks", array( 'jar' => $jar ) );
ok( 401 === $c, 'logged-in cookie without nonce is NOT authenticated (CSRF protection)' );
list( $c, $h, $b ) = http( 'GET', "$base/wp-admin/admin.php?page=advercio-flipbook", array( 'jar' => $jar ) );
preg_match( '/AdvercioFlipbookAdmin = \{.*?"nonce":"([a-f0-9]+)"/s', $b, $m );
$nonce = $m[1] ?? '';
ok( '' !== $nonce, 'admin screen exposes REST nonce to editor' );
list( $c ) = http( 'GET', "$base/?rest_route=/advercio-flipbook/v1/flipbooks", array( 'jar' => $jar, 'headers' => array( "X-WP-Nonce: $nonce" ) ) );
ok( 200 === $c, 'cookie + valid nonce authenticated' );
list( $c ) = http( 'GET', "$base/?rest_route=/advercio-flipbook/v1/settings", array( 'jar' => $jar, 'headers' => array( "X-WP-Nonce: $nonce" ) ) );
ok( 403 === $c, 'valid nonce does not grant missing capability (settings 403)' );

echo "\n== Thumbnail upload (HTTP multipart) ==\n";
$thumb_ep = "$base/?rest_route=/advercio-flipbook/v1/flipbooks/$id/thumbnails&page=1";
$evil     = tempnam( sys_get_temp_dir(), 'afb' ) . '.jpg';
file_put_contents( $evil, "<?php echo 'pwned'; ?>" . str_repeat( 'A', 100 ) );
list( $c ) = http( 'POST', $thumb_ep, array( 'jar' => $jar, 'headers' => array( "X-WP-Nonce: $nonce" ), 'body' => array( 'image' => new CURLFile( $evil, 'image/jpeg', 't.jpg' ) ) ) );
ok( 415 === $c, 'PHP disguised as JPEG rejected' );
$png = tempnam( sys_get_temp_dir(), 'afb' ) . '.png';
$im  = imagecreatetruecolor( 400, 560 );
imagefill( $im, 0, 0, imagecolorallocate( $im, 112, 71, 235 ) );
imagepng( $im, $png );
// Append a payload after the image data: re-encoding must drop it.
file_put_contents( $png, '<?php echo 1; ?>', FILE_APPEND );
list( $c, $h, $b ) = http( 'POST', $thumb_ep, array( 'jar' => $jar, 'headers' => array( "X-WP-Nonce: $nonce" ), 'body' => array( 'image' => new CURLFile( $png, 'image/png', 't.png' ) ) ) );
$res = json_decode( $b, true );
ok( 200 === $c && ! empty( $res['url'] ), 'valid image accepted' );
$loc = Storage::thumb_location( $id, Flipbook::document( $id )['thumb_token'] );
$saved = glob( $loc['dir'] . '/p-00001.*' );
ok( $saved && false === strpos( file_get_contents( $saved[0] ), '<?php' ), 'stored thumbnail re-encoded (payload stripped)' );
ok( $saved && getimagesize( $saved[0] )[0] <= (int) Settings::get( 'thumb_width' ), 'thumbnail resized to configured width' );
list( $c ) = http( 'POST', "$base/?rest_route=/advercio-flipbook/v1/flipbooks/$id/thumbnails&page=99999", array( 'jar' => $jar, 'headers' => array( "X-WP-Nonce: $nonce" ), 'body' => array( 'image' => new CURLFile( $png, 'image/png', 't.png' ) ) ) );
ok( 400 === $c, 'thumbnail page beyond page count rejected' );
$aujar = login_jar( $base, 'author', 'author' );
list( $c, $h, $b ) = http( 'GET', "$base/wp-admin/admin.php?page=advercio-flipbook", array( 'jar' => $aujar ) );
preg_match( '/AdvercioFlipbookAdmin = \{.*?"nonce":"([a-f0-9]+)"/s', $b, $m );
list( $c ) = http( 'POST', $thumb_ep, array( 'jar' => $aujar, 'headers' => array( 'X-WP-Nonce: ' . ( $m[1] ?? '' ) ), 'body' => array( 'image' => new CURLFile( $png, 'image/png', 't.png' ) ) ) );
ok( 403 === $c, "author cannot upload thumbnails to others' flipbook" );

echo "\n== Analytics endpoint ==\n";
as_user( null );
global $wpdb;
$before = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(value),0) FROM {$wpdb->prefix}afb_stats WHERE flipbook_id=%d AND metric='view'", $id ) );
list( $c ) = http( 'POST', "$base/?rest_route=/advercio-flipbook/v1/flipbooks/$id/track&event=view" );
list( $c2 ) = http( 'POST', "$base/?rest_route=/advercio-flipbook/v1/flipbooks/$id/track&event=view" );
$after = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(value),0) FROM {$wpdb->prefix}afb_stats WHERE flipbook_id=%d AND metric='view'", $id ) );
ok( 200 === $c && 1 === $after - $before, 'view tracked once; repeat throttled' );
list( $c ) = http( 'POST', "$base/?rest_route=/advercio-flipbook/v1/flipbooks/$id/track&event=hack" );
ok( 400 === $c, 'unknown event rejected' );
wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
list( $c ) = http( 'POST', "$base/?rest_route=/advercio-flipbook/v1/flipbooks/$id/track&event=page" );
ok( 404 === $c, 'cannot track draft flipbooks' );
wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );

echo "\n== Replace & delete ==\n";
as_user( 'editor' );
$old_doc = Flipbook::document( $id );
$data    = file_get_contents( "$fixtures/landscape.pdf" );
list( $s, $d ) = rq( 'POST', '/uploads', array( 'size' => strlen( $data ), 'filename' => 'landscape.pdf' ) );
$up = $d['upload_id'];
rq( 'POST', "/uploads/$up", array( 'offset' => 0 ), $data );
list( $s, $d ) = rq( 'POST', "/flipbooks/$id/replace", array( 'upload_id' => $up ) );
$new_doc = Flipbook::document( $id );
ok( 200 === $s && $new_doc['token'] !== $old_doc['token'], 'replace stores new document' );
ok( ! is_dir( Storage::private_dir() . '/' . $old_doc['token'] ), 'replace deletes the old PDF' );
ok( array() === Flipbook::thumbs( $id )['pages'], 'replace resets thumbnails' );
$tdir = Storage::thumb_location( $id, $new_doc['thumb_token'] )['dir'];
list( $s ) = rq( 'DELETE', "/flipbooks/$id" );
ok( 200 === $s && null === get_post( $id ), 'delete removes post' );
ok( ! is_dir( Storage::private_dir() . '/' . $new_doc['token'] ) && ! is_dir( $tdir ), 'delete removes PDF and thumbnails' );
as_user( 'author' );
rq( 'DELETE', '/flipbooks/' . $au_fb['id'] );
Post_Type::set_role_access( 'author', 'none' );

echo "\n== Large-file streaming memory ==\n";
$big = $fixtures . '/big.pdf';
if ( file_exists( $big ) ) {
	as_user( 'admin' );
	$m0 = memory_get_peak_usage( true );
	$res = \Advercio\Flipbook\Pdf_Validator::validate( $big );
	$m1 = memory_get_peak_usage( true );
	ok( is_array( $res ) && $res['pages'] > 0, sprintf( 'validated %.1f MB PDF (%d pages)', filesize( $big ) / 1048576, is_array( $res ) ? $res['pages'] : 0 ) );
	ok( ( $m1 - $m0 ) < 16 * MB_IN_BYTES, sprintf( 'validation memory growth %.1f MB (< 16 MB)', ( $m1 - $m0 ) / 1048576 ) );
}

echo "\nResult: {$GLOBALS['afb_pass']} passed, {$GLOBALS['afb_fail']} failed\n";
if ( $GLOBALS['afb_fail'] ) {
	exit( 1 );
}
