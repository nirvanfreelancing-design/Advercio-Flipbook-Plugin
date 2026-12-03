<?php
/**
 * Gutenberg block "advercio/flipbook" (server-rendered).
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook\Integrations;

use Advercio\Flipbook\Assets;
use Advercio\Flipbook\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Block.
 */
final class Block {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register block + editor assets.
	 */
	public static function register(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'advercio-flipbook-block',
			ADVERCIO_FLIPBOOK_URL . 'assets/js/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-api-fetch', 'wp-i18n' ),
			Assets::ver( 'assets/js/block.js' ),
			true
		);
		wp_add_inline_script(
			'advercio-flipbook-block',
			'window.AdvercioFlipbookBlock = ' . wp_json_encode(
				array(
					'adminUrl' => admin_url( 'admin.php?page=advercio-flipbook-create' ),
					'canEdit'  => current_user_can( 'edit_afb_flipbooks' ),
				)
			) . ';',
			'before'
		);
		wp_set_script_translations( 'advercio-flipbook-block', 'advercio-flipbook', ADVERCIO_FLIPBOOK_DIR . 'languages' );
		wp_register_style( 'advercio-flipbook-block', ADVERCIO_FLIPBOOK_URL . 'assets/css/block.css', array(), Assets::ver( 'assets/css/block.css' ) );

		register_block_type(
			ADVERCIO_FLIPBOOK_DIR . 'blocks/flipbook',
			array( 'render_callback' => array( __CLASS__, 'render' ) )
		);
	}

	/**
	 * Server render.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	public static function render( $attributes ): string {
		$id = isset( $attributes['id'] ) ? absint( $attributes['id'] ) : 0;
		if ( ! $id ) {
			return '';
		}
		$html = Renderer::render(
			$id,
			array(
				'height' => $attributes['height'] ?? '',
				'width'  => $attributes['width'] ?? '',
				'layout' => $attributes['layout'] ?? '',
				'fit'    => $attributes['fit'] ?? '',
				'theme'  => $attributes['theme'] ?? '',
			)
		);
		if ( '' === $html ) {
			return '';
		}
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes( array( 'class' => 'afb-block' ) ) : 'class="afb-block"';
		return '<div ' . $wrapper . '>' . $html . '</div>';
	}
}
