<?php
/**
 * Viewer markup + configuration. Used by the shortcode, the block, the
 * Elementor widget, the share page and the admin preview.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * Renderer.
 */
final class Renderer {

	/**
	 * Instance counter for unique IDs.
	 *
	 * @var int
	 */
	private static $count = 0;

	/**
	 * Normalize embed overrides (shortcode/block/widget attributes).
	 *
	 * @param array $atts Raw attributes.
	 * @return array Viewer setting overrides + 'class'.
	 */
	public static function normalize_atts( array $atts ): array {
		$out = array();
		$map = array(
			'layout'     => 'layout',
			'fit'        => 'fit_mode',
			'theme'      => 'theme',
			'start'      => 'start_page',
			'start_page' => 'start_page',
			'max_width'  => 'max_width',
			'width'      => 'width_mode',
		);
		foreach ( $map as $att => $key ) {
			if ( isset( $atts[ $att ] ) && '' !== $atts[ $att ] && null !== $atts[ $att ] ) {
				$out[ $key ] = $atts[ $att ];
			}
		}
		if ( ! empty( $atts['height'] ) && is_scalar( $atts['height'] ) ) {
			$h = strtolower( trim( (string) $atts['height'] ) );
			if ( 'auto' === $h ) {
				$out['height_mode'] = 'auto';
			} elseif ( preg_match( '/^(\d{2,4})\s*(px)?$/', $h, $m ) ) {
				$out['height_mode'] = 'fixed';
				$out['height']      = (int) $m[1];
			} elseif ( preg_match( '/^(\d{2,3})\s*(vh|dvh|%)$/', $h, $m ) ) {
				$out['height_mode'] = 'viewport';
				$out['height_vh']   = (int) $m[1];
			}
		}
		$out = Settings::sanitize( $out, Settings::viewer_schema(), false );
		if ( ! empty( $atts['class'] ) && is_string( $atts['class'] ) ) {
			$out['class'] = implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', $atts['class'] ) ) );
		}
		return $out;
	}

	/**
	 * Build viewer config.
	 *
	 * @param \WP_Post $post      Flipbook.
	 * @param array    $overrides Setting overrides.
	 * @return array
	 */
	public static function config( \WP_Post $post, array $overrides = array() ): array {
		$id       = $post->ID;
		$settings = array_merge( Flipbook::settings( $id ), Settings::sanitize( $overrides, Settings::viewer_schema(), false ) );
		$meta     = Flipbook::meta( $id );
		$thumbs   = Flipbook::thumbs( $id );
		$can_edit = current_user_can( 'edit_post', $id );

		$logo = $settings['logo'] ? wp_get_attachment_image_url( $settings['logo'], 'medium' ) : '';
		$bg   = ( 'image' === $settings['background_type'] && $settings['background_image'] ) ? wp_get_attachment_image_url( $settings['background_image'], 'full' ) : '';

		$share = '';
		if ( $settings['tb_share'] && 'publish' === $post->post_status && Settings::get( 'share_page' ) ) {
			$share = get_permalink( $post );
		}
		$track = ( Settings::get( 'analytics' ) && 'publish' === $post->post_status && ! $can_edit ) ? rest_url( Rest_Controller::NS . '/flipbooks/' . $id . '/track' ) : '';

		return array(
			'id'       => $id,
			'title'    => get_the_title( $post ),
			'pdf'      => Document_Endpoint::url( $id ),
			'download' => $settings['allow_download'] ? Document_Endpoint::url( $id, true ) : '',
			'print'    => (bool) $settings['allow_print'],
			'pages'    => (int) $meta['pages'],
			'width'    => (float) $meta['width'],
			'height'   => (float) $meta['height'],
			'thumbs'   => array(
				'base'  => Flipbook::thumb_base_url( $id ),
				'ext'   => Flipbook::thumb_ext( $id ),
				'pages' => $thumbs['pages'],
				'ver'   => $thumbs['ver'],
			),
			'cover'    => Flipbook::cover_url( $id ),
			'logo'     => $logo ? $logo : '',
			'bgImage'  => $bg ? $bg : '',
			'share'    => $share,
			'track'    => $track,
			'settings' => $settings,
		);
	}

	/**
	 * Inline CSS custom properties for theming.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	public static function style_vars( array $s ): string {
		$schema = Settings::viewer_schema();
		$vars   = array( '--afb-accent' => $s['accent_color'] );
		// Custom background colors only; defaults let the light/dark theme choose.
		if ( strtolower( $s['background_color'] ) !== strtolower( $schema['background_color']['default'] ) ) {
			$vars['--afb-bg1'] = $s['background_color'];
		}
		if ( strtolower( $s['background_color2'] ) !== strtolower( $schema['background_color2']['default'] ) ) {
			$vars['--afb-bg2'] = $s['background_color2'];
		}
		$css = '';
		foreach ( $vars as $k => $v ) {
			$css .= $k . ':' . $v . ';';
		}
		if ( 'fixed' === $s['height_mode'] ) {
			$css .= 'height:' . (int) $s['height'] . 'px;';
		} elseif ( 'viewport' === $s['height_mode'] ) {
			$css .= 'height:' . (int) $s['height_vh'] . 'vh;height:' . (int) $s['height_vh'] . 'dvh;';
		}
		if ( $s['max_width'] > 0 && 'full' !== $s['width_mode'] ) {
			$css .= 'max-width:' . (int) $s['max_width'] . 'px;';
		}
		return $css;
	}

	/**
	 * Render the viewer for a flipbook ID.
	 *
	 * @param int   $id   Flipbook ID.
	 * @param array $atts Embed attributes.
	 * @return string HTML.
	 */
	public static function render( int $id, array $atts = array() ): string {
		$post = Flipbook::get( $id );
		if ( ! $post || ( 'publish' !== $post->post_status && ! current_user_can( 'read_post', $post->ID ) ) ) {
			return current_user_can( 'edit_afb_flipbooks' ) ? self::notice( __( 'Advercio Flipbook: flipbook not found or not published.', 'advercio-flipbook' ) ) : '';
		}
		if ( post_password_required( $post ) ) {
			return '<div class="afb-gate">' . get_the_password_form( $post ) . '</div>';
		}
		if ( ! Flipbook::can_view( $post ) ) {
			if ( 'logged_in' === Flipbook::access( $post->ID ) && ! is_user_logged_in() ) {
				return self::notice(
					sprintf(
						/* translators: %s: login URL */
						__( 'Please <a href="%s">log in</a> to view this flipbook.', 'advercio-flipbook' ),
						esc_url( wp_login_url( get_permalink() ? get_permalink() : home_url( '/' ) ) )
					),
					true
				);
			}
			return '';
		}
		if ( '' === Storage::document_path( Flipbook::document( $post->ID ) ) ) {
			return current_user_can( 'edit_post', $post->ID ) ? self::notice( __( 'Advercio Flipbook: this flipbook has no PDF yet.', 'advercio-flipbook' ) ) : '';
		}

		$atts   = self::normalize_atts( $atts );
		$class  = $atts['class'] ?? '';
		$config = self::config( $post, $atts );
		Assets::enqueue_viewer();

		++self::$count;
		$s     = $config['settings'];
		$ratio = $config['height'] > 0 ? $config['width'] / $config['height'] : 0.707;
		// Placeholder ratio before JS: a spread for portrait pages, single page for landscape.
		$placeholder = $ratio < 1 ? $ratio * 2 : $ratio;
		$style       = self::style_vars( $s ) . ( 'auto' === $s['height_mode'] ? '--afb-ratio:' . round( $placeholder, 4 ) . ';' : '' );
		$classes     = array( 'afb-viewer', 'afb-theme-' . $s['theme'], 'afb-bg-' . $s['background_type'], 'afb-h-' . $s['height_mode'], 'afb-tb-' . $s['toolbar_position'], 'afb-tbs-' . $s['toolbar_style'] );
		if ( 'full' === $s['width_mode'] ) {
			// "alignfull" lets block themes' constrained layouts release the width.
			$classes[] = 'afb-w-full';
			$classes[] = 'alignfull';
		}
		if ( $class ) {
			$classes[] = $class;
		}

		ob_start();
		include ADVERCIO_FLIPBOOK_DIR . 'templates/viewer.php';
		return (string) ob_get_clean();
	}

	/**
	 * Small notice box.
	 *
	 * @param string $message Message.
	 * @param bool   $html    Message contains safe HTML.
	 * @return string
	 */
	private static function notice( string $message, bool $html = false ): string {
		return '<div class="afb-notice">' . ( $html ? wp_kses( $message, array( 'a' => array( 'href' => array() ) ) ) : esc_html( $message ) ) . '</div>';
	}
}
