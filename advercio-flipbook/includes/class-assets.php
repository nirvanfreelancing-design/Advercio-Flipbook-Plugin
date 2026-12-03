<?php
/**
 * Asset registration. Front-end assets are only enqueued when a flipbook is
 * actually rendered.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * Assets.
 */
final class Assets {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ), 5 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'register' ), 5 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'register' ), 5 );
		add_action( 'elementor/frontend/after_register_scripts', array( __CLASS__, 'register' ) );
	}

	/**
	 * Version string for an asset (filemtime in debug for cache busting).
	 *
	 * @param string $rel Relative path.
	 * @return string
	 */
	public static function ver( string $rel ): string {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && file_exists( ADVERCIO_FLIPBOOK_DIR . $rel ) ) {
			return ADVERCIO_FLIPBOOK_VERSION . '.' . filemtime( ADVERCIO_FLIPBOOK_DIR . $rel );
		}
		return ADVERCIO_FLIPBOOK_VERSION;
	}

	/**
	 * Register shared assets.
	 */
	public static function register(): void {
		if ( wp_script_is( 'advercio-flipbook-viewer', 'registered' ) ) {
			return;
		}
		$u = ADVERCIO_FLIPBOOK_URL;
		wp_register_script( 'advercio-page-flip', $u . 'assets/vendor/page-flip/page-flip.browser.js', array(), '2.0.7', true );
		wp_register_script( 'advercio-flipbook-viewer', $u . 'assets/js/viewer.js', array( 'advercio-page-flip' ), self::ver( 'assets/js/viewer.js' ), true );
		wp_register_style( 'advercio-flipbook-viewer', $u . 'assets/css/viewer.css', array(), self::ver( 'assets/css/viewer.css' ) );

		wp_add_inline_script(
			'advercio-flipbook-viewer',
			'window.AdvercioFlipbookAssets = ' . wp_json_encode( self::viewer_globals() ) . ';',
			'before'
		);
	}

	/**
	 * Global data for the viewer.
	 *
	 * @return array
	 */
	public static function viewer_globals(): array {
		$v = ADVERCIO_FLIPBOOK_URL . 'assets/vendor/pdfjs/';
		return array(
			'pdfjs'   => $v . 'pdf.min.js?ver=4.10.38',
			'worker'  => $v . 'pdf.worker.min.js?ver=4.10.38',
			'cMapUrl' => $v . 'cmaps/',
			'fontUrl' => $v . 'standard_fonts/',
			'restUrl' => esc_url_raw( rest_url( Rest_Controller::NS . '/' ) ),
			'i18n'    => array(
				'loading'      => __( 'Loading flipbook…', 'advercio-flipbook' ),
				'error'        => __( 'This flipbook could not be loaded.', 'advercio-flipbook' ),
				'password'     => __( 'This PDF is password protected and cannot be displayed.', 'advercio-flipbook' ),
				'prev'         => __( 'Previous page', 'advercio-flipbook' ),
				'next'         => __( 'Next page', 'advercio-flipbook' ),
				'first'        => __( 'First page', 'advercio-flipbook' ),
				'last'         => __( 'Last page', 'advercio-flipbook' ),
				'zoomIn'       => __( 'Zoom in', 'advercio-flipbook' ),
				'zoomOut'      => __( 'Zoom out', 'advercio-flipbook' ),
				'fit'          => __( 'Fit mode', 'advercio-flipbook' ),
				'fitContainer' => __( 'Fit to container', 'advercio-flipbook' ),
				'fitWidth'     => __( 'Fit width', 'advercio-flipbook' ),
				'fitHeight'    => __( 'Fit height', 'advercio-flipbook' ),
				'actualSize'   => __( 'Actual size', 'advercio-flipbook' ),
				'fullscreen'   => __( 'Fullscreen', 'advercio-flipbook' ),
				'exitFull'     => __( 'Exit fullscreen', 'advercio-flipbook' ),
				'thumbnails'   => __( 'Thumbnails', 'advercio-flipbook' ),
				'toc'          => __( 'Table of contents', 'advercio-flipbook' ),
				'noToc'        => __( 'This document has no table of contents.', 'advercio-flipbook' ),
				'search'       => __( 'Search', 'advercio-flipbook' ),
				'searchPh'     => __( 'Search in document…', 'advercio-flipbook' ),
				'noResults'    => __( 'No results found.', 'advercio-flipbook' ),
				/* translators: %d: number of search results */
				'results'      => __( '%d results', 'advercio-flipbook' ),
				/* translators: 1: current page, 2: total pages */
				'searching'    => __( 'Searching… page %1$d of %2$d', 'advercio-flipbook' ),
				'download'     => __( 'Download PDF', 'advercio-flipbook' ),
				'print'        => __( 'Print', 'advercio-flipbook' ),
				'share'        => __( 'Share', 'advercio-flipbook' ),
				'copied'       => __( 'Link copied to clipboard', 'advercio-flipbook' ),
				'sound'        => __( 'Page-flip sound', 'advercio-flipbook' ),
				'more'         => __( 'More', 'advercio-flipbook' ),
				'close'        => __( 'Close', 'advercio-flipbook' ),
				'page'         => __( 'Page', 'advercio-flipbook' ),
				/* translators: 1: current page label, 2: total pages */
				'pageOf'       => __( 'Page %1$s of %2$d', 'advercio-flipbook' ),
				'goToPage'     => __( 'Go to page', 'advercio-flipbook' ),
				'single'       => __( 'Single page', 'advercio-flipbook' ),
				'double'       => __( 'Two-page spread', 'advercio-flipbook' ),
				'viewer'       => __( 'Flipbook viewer', 'advercio-flipbook' ),
			),
		);
	}

	/**
	 * Enqueue viewer assets.
	 */
	public static function enqueue_viewer(): void {
		self::register();
		wp_enqueue_style( 'advercio-flipbook-viewer' );
		wp_enqueue_script( 'advercio-flipbook-viewer' );
	}
}
