<?php
/**
 * Main plugin bootstrap.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin.
 */
final class Plugin {

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Wire up components.
	 */
	private function boot(): void {
		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		add_action( 'init', array( '\Advercio\Flipbook\Activator', 'maybe_upgrade' ), 30 );
		add_action( 'init', array( $this, 'maybe_flush' ), 99 );
		add_action( Activator::CRON, array( '\Advercio\Flipbook\Upload_Manager', 'cleanup' ) );

		Post_Type::init();
		Categories::init();
		Rest_Controller::init();
		Document_Endpoint::init();
		Assets::init();
		Shortcode::init();
		Integrations\Block::init();
		Integrations\Elementor::init();
		Updater::init();

		if ( is_admin() ) {
			Admin\Admin::init();
		}
		add_filter( 'plugin_action_links_' . plugin_basename( ADVERCIO_FLIPBOOK_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Translations.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'advercio-flipbook', false, dirname( plugin_basename( ADVERCIO_FLIPBOOK_FILE ) ) . '/languages' );
	}

	/**
	 * Flush rewrite rules once after the share-page option changed.
	 */
	public function maybe_flush(): void {
		if ( get_option( 'advercio_flipbook_flush' ) ) {
			delete_option( 'advercio_flipbook_flush' );
			flush_rewrite_rules();
		}
	}

	/**
	 * Plugins screen links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=advercio-flipbook' ) ) . '">' . esc_html__( 'Dashboard', 'advercio-flipbook' ) . '</a>' );
		return $links;
	}
}
