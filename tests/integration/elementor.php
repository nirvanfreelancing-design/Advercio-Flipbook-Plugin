<?php
/**
 * Elementor widget test against a minimal stub of Elementor's widget API
 * (Elementor itself is not loaded). Usage: wp eval-file tests/integration/elementor.php <flipbook-id>
 *
 * @package Advercio\Flipbook
 */

// phpcs:disable

namespace Elementor {
	if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
		class Controls_Manager { const SELECT = 'select'; const NUMBER = 'number'; }
		class Plugin { public static $instance; public $editor; }
		class Editor_Stub { public $edit = false; public function is_edit_mode() { return $this->edit; } }
		abstract class Widget_Base {
			public $controls = array();
			public $settings = array();
			protected function start_controls_section( $id, $args ) {}
			protected function end_controls_section() {}
			protected function add_control( $id, $args ) { $this->controls[ $id ] = $args; }
			public function get_settings_for_display() { return $this->settings; }
			protected function is_dynamic_content(): bool { return false; }
			public function dyn() { return $this->is_dynamic_content(); }
			public function run_controls() { $this->register_controls(); }
			public function run_render() { ob_start(); $this->render(); return ob_get_clean(); }
		}
		Plugin::$instance         = new Plugin();
		Plugin::$instance->editor = new Editor_Stub();
	}
}

namespace {
	$pass = 0; $fail = 0;
	$ok = function ( $c, $n ) use ( &$pass, &$fail ) { if ( $c ) { $pass++; } else { $fail++; echo "FAIL $n\n"; } };
	$id = (int) ( $args[0] ?? 0 );

	// Registration through the plugin's hook.
	$reg = new class() { public $w = array(); public function register( $w ) { $this->w[] = $w; } };
	do_action( 'elementor/widgets/register', $reg );
	$w = $reg->w[0] ?? null;
	$ok( $w instanceof \Advercio\Flipbook\Integrations\Elementor_Widget, 'widget registered via elementor/widgets/register' );
	$ok( 'advercio_flipbook' === $w->get_name(), 'widget name' );
	$ok( $w->dyn(), 'output excluded from Elementor element cache' );
	$ok( array( 'advercio-flipbook-viewer' ) === $w->get_script_depends() && wp_script_is( 'advercio-flipbook-viewer', 'registered' ), 'viewer script declared and registered for the editor preview' );
	$ok( wp_style_is( 'advercio-flipbook-viewer', 'registered' ), 'viewer style registered' );

	$w->run_controls();
	$ok( isset( $w->controls['flipbook_id']['options'][ (string) $id ] ), 'flipbook selectable in widget' );
	foreach ( array( 'height_mode', 'height_value', 'layout', 'fit', 'theme' ) as $c ) {
		$ok( isset( $w->controls[ $c ] ), "control $c" );
	}

	$w->settings = array( 'flipbook_id' => '0' );
	$ok( '' === $w->run_render(), 'nothing rendered for visitors when no flipbook selected' );
	\Elementor\Plugin::$instance->editor->edit = true;
	$ok( false !== strpos( $w->run_render(), 'afb-notice' ), 'hint shown in editor when no flipbook selected' );
	\Elementor\Plugin::$instance->editor->edit = false;

	$w->settings = array( 'flipbook_id' => (string) $id, 'height_mode' => 'px', 'height_value' => 520, 'layout' => 'single', 'fit' => 'width', 'theme' => 'dark' );
	$html = $w->run_render();
	$ok( false !== strpos( $html, 'class="afb-viewer' ), 'viewer rendered' );
	$ok( false !== strpos( $html, 'height:520px' ), 'fixed height applied' );
	$ok( false !== strpos( $html, 'afb-theme-dark' ), 'theme override applied' );
	preg_match( '/data-afb-config="([^"]+)"/', $html, $m );
	$cfg = json_decode( html_entity_decode( $m[1] ?? '' ), true );
	$ok( 'single' === ( $cfg['settings']['layout'] ?? '' ) && 'width' === ( $cfg['settings']['fit_mode'] ?? '' ), 'layout/fit overrides in config' );

	$w->settings = array( 'flipbook_id' => (string) $id, 'height_mode' => 'vh', 'height_value' => 400 );
	$ok( false !== strpos( $w->run_render(), 'height:100vh' ), 'viewport height clamped to 100vh' );

	$w->settings = array( 'flipbook_id' => '999999' );
	$ok( '' === $w->run_render() || false !== strpos( $w->run_render(), 'afb-notice' ), 'unknown flipbook renders no viewer' );

	echo "Elementor widget: $pass passed, $fail failed\n";
}
