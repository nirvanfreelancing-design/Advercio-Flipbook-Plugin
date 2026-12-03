<?php
/**
 * Optional Elementor integration. Loaded only when Elementor is active.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor bootstrap.
 */
final class Elementor {

	/**
	 * Hooks (no-ops without Elementor).
	 */
	public static function init(): void {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widget' ) );
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'register_category' ) );
	}

	/**
	 * Category.
	 *
	 * @param object $manager Elements manager.
	 */
	public static function register_category( $manager ): void {
		if ( method_exists( $manager, 'add_category' ) ) {
			$manager->add_category(
				'advercio',
				array(
					'title' => __( 'Advercio', 'advercio-flipbook' ),
					'icon'  => 'eicon-flip-box',
				)
			);
		}
	}

	/**
	 * Register widget.
	 *
	 * @param object $widgets_manager Widgets manager.
	 */
	public static function register_widget( $widgets_manager ): void {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		require_once __DIR__ . '/class-elementor-widget.php';
		$widgets_manager->register( new Elementor_Widget() );
	}
}
