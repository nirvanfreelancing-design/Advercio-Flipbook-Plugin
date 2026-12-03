<?php
/**
 * [advercio_flipbook id="123" height="auto|600px|80vh" layout="auto|single|double" fit="container|width|height|actual" theme="light|dark|auto" start="1"]
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode.
 */
final class Shortcode {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_shortcode( 'advercio_flipbook', array( __CLASS__, 'render' ) );
	}

	/**
	 * Render.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'        => 0,
				'height'    => '',
				'layout'    => '',
				'fit'       => '',
				'theme'     => '',
				'start'     => '',
				'max_width' => '',
				'width'     => '',
				'class'     => '',
			),
			is_array( $atts ) ? $atts : array(),
			'advercio_flipbook'
		);
		$id   = absint( $atts['id'] );
		if ( ! $id ) {
			return '';
		}
		unset( $atts['id'] );
		return Renderer::render( $id, $atts );
	}
}
