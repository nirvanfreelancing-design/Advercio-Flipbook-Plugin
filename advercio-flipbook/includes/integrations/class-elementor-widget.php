<?php
/**
 * Elementor widget. Only required after Elementor\Widget_Base exists.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook\Integrations;

use Advercio\Flipbook\Assets;
use Advercio\Flipbook\Post_Type;
use Advercio\Flipbook\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Widget.
 */
class Elementor_Widget extends \Elementor\Widget_Base {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'advercio_flipbook';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Advercio Flipbook', 'advercio-flipbook' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-flip-box';
	}

	/**
	 * Categories.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'advercio', 'basic' );
	}

	/**
	 * Keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'pdf', 'flipbook', 'magazine', 'catalog', 'brochure' );
	}

	/**
	 * Output depends on the visitor (password, login-only access, analytics for
	 * editors), so Elementor's element cache must not store it.
	 *
	 * @return bool
	 */
	protected function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * Scripts.
	 *
	 * @return array
	 */
	public function get_script_depends() {
		Assets::register();
		return array( 'advercio-flipbook-viewer' );
	}

	/**
	 * Styles.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		Assets::register();
		return array( 'advercio-flipbook-viewer' );
	}

	/**
	 * Flipbook options.
	 *
	 * @return array
	 */
	private function flipbook_options(): array {
		$posts = get_posts(
			array(
				'post_type'      => Post_Type::NAME,
				'post_status'    => array( 'publish', 'private', 'draft' ),
				'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- bounded list for the editor control.
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
		$out   = array( '0' => __( '— Select a flipbook —', 'advercio-flipbook' ) );
		foreach ( $posts as $p ) {
			$out[ (string) $p->ID ] = get_the_title( $p ) . ' (#' . $p->ID . ')';
		}
		return $out;
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Flipbook', 'advercio-flipbook' ) ) );
		$this->add_control(
			'flipbook_id',
			array(
				'label'   => __( 'Flipbook', 'advercio-flipbook' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => $this->flipbook_options(),
				'default' => '0',
			)
		);
		$this->add_control(
			'height_mode',
			array(
				'label'   => __( 'Height', 'advercio-flipbook' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					''     => __( 'Flipbook default', 'advercio-flipbook' ),
					'auto' => __( 'Automatic (fits content)', 'advercio-flipbook' ),
					'px'   => __( 'Fixed (px)', 'advercio-flipbook' ),
					'vh'   => __( 'Viewport (vh)', 'advercio-flipbook' ),
				),
				'default' => '',
			)
		);
		$this->add_control(
			'height_value',
			array(
				'label'     => __( 'Height value', 'advercio-flipbook' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'min'       => 30,
				'max'       => 3000,
				'default'   => 600,
				'condition' => array( 'height_mode' => array( 'px', 'vh' ) ),
			)
		);
		$this->add_control(
			'width_mode',
			array(
				'label'   => __( 'Width', 'advercio-flipbook' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					''        => __( 'Flipbook default', 'advercio-flipbook' ),
					'content' => __( 'Column width', 'advercio-flipbook' ),
					'full'    => __( 'Full screen width', 'advercio-flipbook' ),
				),
				'default' => '',
			)
		);
		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Page layout', 'advercio-flipbook' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					''       => __( 'Flipbook default', 'advercio-flipbook' ),
					'auto'   => __( 'Adaptive', 'advercio-flipbook' ),
					'single' => __( 'Single page', 'advercio-flipbook' ),
					'double' => __( 'Two-page spread', 'advercio-flipbook' ),
				),
				'default' => '',
			)
		);
		$this->add_control(
			'fit',
			array(
				'label'   => __( 'Fit mode', 'advercio-flipbook' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					''          => __( 'Flipbook default', 'advercio-flipbook' ),
					'container' => __( 'Fit container', 'advercio-flipbook' ),
					'width'     => __( 'Fit width', 'advercio-flipbook' ),
					'height'    => __( 'Fit height', 'advercio-flipbook' ),
					'actual'    => __( 'Actual size', 'advercio-flipbook' ),
				),
				'default' => '',
			)
		);
		$this->add_control(
			'theme',
			array(
				'label'   => __( 'Theme', 'advercio-flipbook' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					''      => __( 'Flipbook default', 'advercio-flipbook' ),
					'light' => __( 'Light', 'advercio-flipbook' ),
					'dark'  => __( 'Dark', 'advercio-flipbook' ),
					'auto'  => __( 'Follow system', 'advercio-flipbook' ),
				),
				'default' => '',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Render.
	 */
	protected function render() {
		$s  = $this->get_settings_for_display();
		$id = absint( $s['flipbook_id'] ?? 0 );
		if ( ! $id ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<div class="afb-notice">' . esc_html__( 'Select a flipbook in the widget settings.', 'advercio-flipbook' ) . '</div>';
			}
			return;
		}
		$height = '';
		$mode   = $s['height_mode'] ?? '';
		$value  = absint( $s['height_value'] ?? 0 );
		if ( 'auto' === $mode ) {
			$height = 'auto';
		} elseif ( 'px' === $mode && $value ) {
			$height = $value . 'px';
		} elseif ( 'vh' === $mode && $value ) {
			$height = min( 100, $value ) . 'vh';
		}
		$html = Renderer::render(
			$id,
			array(
				'height' => $height,
				'width'  => $s['width_mode'] ?? '',
				'layout' => $s['layout'] ?? '',
				'fit'    => $s['fit'] ?? '',
				'theme'  => $s['theme'] ?? '',
			)
		);
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped template output.
	}
}
