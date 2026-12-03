<?php
/**
 * Test-only mu-plugin imitating a theme / page builder that prints a fixed
 * header and floating social buttons through wp_body_open and wp_footer.
 *
 * @package Advercio\Flipbook
 */

// phpcs:disable
add_action( 'wp_body_open', function () {
	echo '<header id="mock-theme-header" style="position:fixed;top:0;left:0;right:0;height:180px;z-index:99999;background:#f80">THEME HEADER</header>';
} );
add_action( 'wp_footer', function () {
	echo '<div id="mock-social" style="position:fixed;top:300px;left:40%;width:200px;height:60px;z-index:999999;background:#00f">SOCIAL</div>';
} );
