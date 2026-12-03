<?php
/**
 * Front-end PDF endpoint: /?afb_pdf={id}. Uses normal cookie auth (read-only
 * GET), so it works even when the REST API is restricted for visitors.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * Document endpoint.
 */
final class Document_Endpoint {

	const QUERY_VAR = 'afb_pdf';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'maybe_serve' ), 20 );
	}

	/**
	 * Build the URL.
	 *
	 * @param int  $id       Flipbook ID.
	 * @param bool $download Download disposition.
	 * @return string
	 */
	public static function url( int $id, bool $download = false ): string {
		$args = array( self::QUERY_VAR => $id );
		$doc  = Flipbook::document( $id );
		if ( ! empty( $doc['ver'] ) ) {
			$args['v'] = $doc['ver'];
		}
		if ( $download ) {
			$args['download'] = 1;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Serve the PDF if requested.
	 */
	public static function maybe_serve(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only, access is authorization-checked below.
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) ) {
			return;
		}
		$id       = absint( wp_unslash( $_GET[ self::QUERY_VAR ] ) );
		$download = ! empty( $_GET['download'] );
		// phpcs:enable

		$post = $id ? Flipbook::get( $id ) : null;
		// Same response for missing and forbidden: no enumeration.
		if ( ! $post || ! Flipbook::can_view( $post ) ) {
			self::deny();
		}
		if ( $download && ! current_user_can( 'edit_post', $post->ID ) && ! Flipbook::settings( $post->ID )['allow_download'] ) {
			self::deny();
		}
		$doc  = Flipbook::document( $post->ID );
		$path = Storage::document_path( $doc );
		if ( '' === $path || ! is_file( $path ) ) {
			self::deny();
		}
		if ( $download ) {
			Analytics::record( $post->ID, 'download' );
		}
		$name = sanitize_title( get_the_title( $post ) );
		Pdf_Delivery::stream( $path, ( $name ? $name : 'flipbook' ) . '.pdf', $download );
	}

	/**
	 * 404 and stop.
	 */
	private static function deny(): void {
		status_header( 404 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo esc_html__( 'Document not found.', 'advercio-flipbook' );
		exit;
	}
}
