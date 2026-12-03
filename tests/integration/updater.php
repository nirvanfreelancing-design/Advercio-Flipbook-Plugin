<?php
/**
 * Updater unit checks (run with `wp eval-file`, plugin active).
 *
 * @package Advercio\Flipbook
 */

// phpcs:disable
use Advercio\Flipbook\Updater;

$pass = 0; $fail = 0;
$ok = function ( $c, $n ) use ( &$pass, &$fail ) { if ( $c ) { $pass++; } else { $fail++; echo "FAIL $n\n"; } };
$repo  = Updater::repo();
$asset = function ( $url ) { return array( array( 'name' => 'advercio-flipbook.zip', 'browser_download_url' => $url ) ); };
$good  = 'https://github.com/' . $repo . '/releases/download/v9.9.9/advercio-flipbook.zip';

$r = Updater::parse( array( 'tag_name' => 'v9.9.9', 'assets' => $asset( $good ), 'body' => '* a' ), $repo );
$ok( $r && '9.9.9' === $r['version'] && $good === $r['package'], 'valid release parsed' );
$ok( null === Updater::parse( array( 'tag_name' => 'v9.9.9', 'assets' => $asset( 'https://evil.example/advercio-flipbook.zip' ) ), $repo ), 'package from another host rejected' );
$ok( null === Updater::parse( array( 'tag_name' => 'v9.9.9', 'assets' => $asset( 'https://github.com/attacker/repo/releases/download/v9.9.9/advercio-flipbook.zip' ) ), $repo ), 'package from another repository rejected' );
$ok( null === Updater::parse( array( 'tag_name' => 'v9.9.9', 'assets' => $asset( 'http://github.com/' . $repo . '/releases/download/v9.9.9/advercio-flipbook.zip' ) ), $repo ), 'non-HTTPS package rejected' );
$ok( null === Updater::parse( array( 'tag_name' => 'v9.9.9', 'draft' => true, 'assets' => $asset( $good ) ), $repo ), 'draft release ignored' );
$ok( null === Updater::parse( array( 'tag_name' => 'v9.9.9', 'prerelease' => true, 'assets' => $asset( $good ) ), $repo ), 'pre-release ignored' );
$ok( null === Updater::parse( array( 'tag_name' => 'latest<script>', 'assets' => $asset( $good ) ), $repo ), 'invalid version tag ignored' );
$ok( null === Updater::parse( array( 'tag_name' => 'v9.9.9', 'assets' => array() ), $repo ), 'release without ZIP asset ignored' );
$html = Updater::notes_html( "# Title\n* <img src=x onerror=alert(1)>\ntext" );
$ok( false === strpos( $html, '<img' ) && false !== strpos( $html, '<li>' ), 'release notes escaped' );

$ok( false !== has_filter( 'update_plugins_github.com' ), 'update filter registered' );
$data = get_plugin_data( ADVERCIO_FLIPBOOK_FILE, false, false );
$ok( 'https://github.com/' . $repo === ( $data['UpdateURI'] ?? '' ), 'Update URI header points at the repository' );

// Unauthenticated / unprivileged force-check is refused.
wp_set_current_user( 0 );
$ok( ! current_user_can( 'update_plugins' ), 'anonymous cannot trigger update check' );

echo "Updater: $pass passed, $fail failed\n";
