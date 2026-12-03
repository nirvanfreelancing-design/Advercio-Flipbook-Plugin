<?php
/**
 * Test-only mu-plugin: answers GitHub release requests from local files.
 * Env: AFB_MOCK_RELEASE (JSON file of the release), AFB_MOCK_ZIP (package file).
 *
 * @package Advercio\Flipbook
 */

// phpcs:disable
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		$GLOBALS['afb_mock_requests'][] = $url;
		// The sandbox cannot reach WordPress.org; core aborts the whole update check without it.
		if ( false !== strpos( $url, 'api.wordpress.org/plugins/update-check' ) ) {
			return array( 'headers' => array(), 'body' => '{"plugins":[],"translations":[],"no_update":[]}', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
		}
		if ( 0 === strpos( $url, 'https://api.github.com/repos/' ) && getenv( 'AFB_MOCK_RELEASE' ) ) {
			return array( 'headers' => array(), 'body' => file_get_contents( getenv( 'AFB_MOCK_RELEASE' ) ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
		}
		if ( 0 === strpos( $url, 'https://github.com/' ) && getenv( 'AFB_MOCK_ZIP' ) && ! empty( $args['filename'] ) ) {
			copy( getenv( 'AFB_MOCK_ZIP' ), $args['filename'] );
			return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => $args['filename'] );
		}
		return $pre;
	},
	1,
	3
);
