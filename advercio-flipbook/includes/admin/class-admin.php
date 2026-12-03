<?php
/**
 * Admin menus, screens and assets. Screens are rendered by assets/js/admin.js
 * inside a PHP shell; all data flows through the capability-checked REST API.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook\Admin;

use Advercio\Flipbook\Assets;
use Advercio\Flipbook\Categories;
use Advercio\Flipbook\Flipbook;
use Advercio\Flipbook\Post_Type;
use Advercio\Flipbook\Renderer;
use Advercio\Flipbook\Rest_Controller;
use Advercio\Flipbook\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
final class Admin {

	const SLUG = 'advercio-flipbook';

	/**
	 * Screen hook suffixes.
	 *
	 * @var string[]
	 */
	private static $hooks = array();

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_head', array( __CLASS__, 'hide_edit_submenu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Page definitions: slug => [title, cap, js page].
	 *
	 * @return array
	 */
	public static function pages(): array {
		return array(
			self::SLUG                => array( __( 'Dashboard', 'advercio-flipbook' ), 'edit_afb_flipbooks', 'dashboard' ),
			self::SLUG . '-library'   => array( __( 'Flipbook Library', 'advercio-flipbook' ), 'edit_afb_flipbooks', 'library' ),
			self::SLUG . '-create'    => array( __( 'Create Flipbook', 'advercio-flipbook' ), 'edit_afb_flipbooks', 'create' ),
			self::SLUG . '-edit'      => array( __( 'Customize', 'advercio-flipbook' ), 'edit_afb_flipbooks', 'edit' ),
			self::SLUG . '-analytics' => array( __( 'Analytics', 'advercio-flipbook' ), 'edit_afb_flipbooks', 'analytics' ),
			self::SLUG . '-settings'  => array( __( 'Settings', 'advercio-flipbook' ), Post_Type::SETTINGS_CAP, 'settings' ),
		);
	}

	/**
	 * Register menus.
	 */
	public static function menu(): void {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4h7a3 3 0 0 1 3 3v13a2 2 0 0 0-2-2H2zM22 4h-7a3 3 0 0 0-3 3v13a2 2 0 0 1 2-2h8z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		add_menu_page( __( 'Advercio Flipbook', 'advercio-flipbook' ), __( 'Flipbooks', 'advercio-flipbook' ), 'edit_afb_flipbooks', self::SLUG, array( __CLASS__, 'render' ), $icon, 26 );
		foreach ( self::pages() as $slug => $p ) {
			self::$hooks[ $slug ] = (string) add_submenu_page( self::SLUG, $p[0], $p[0], $p[1], $slug, array( __CLASS__, 'render' ) );
		}
	}

	/**
	 * The Customize screen needs an ID; keep it out of the menu.
	 */
	public static function hide_edit_submenu(): void {
		remove_submenu_page( self::SLUG, self::SLUG . '-edit' );
	}

	/**
	 * Is the current request one of our screens?
	 *
	 * @param string $hook Hook suffix.
	 * @return string JS page key or ''.
	 */
	private static function current_page( string $hook ): string {
		foreach ( self::$hooks as $slug => $h ) {
			if ( $h === $hook ) {
				return self::pages()[ $slug ][2];
			}
		}
		return '';
	}

	/**
	 * Body class.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = get_current_screen();
		if ( $screen && self::current_page( (string) $screen->id ) ) {
			$classes .= ' afb-admin-screen';
		}
		return $classes;
	}

	/**
	 * Admin assets for our screens only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function enqueue( $hook ): void {
		$page = self::current_page( (string) $hook );
		if ( ! $page ) {
			return;
		}
		Assets::register();
		wp_enqueue_media();
		wp_enqueue_style( 'advercio-flipbook-viewer' );
		wp_enqueue_style( 'advercio-flipbook-admin', ADVERCIO_FLIPBOOK_URL . 'assets/css/admin.css', array( 'advercio-flipbook-viewer' ), Assets::ver( 'assets/css/admin.css' ) );
		wp_enqueue_script( 'advercio-flipbook-admin', ADVERCIO_FLIPBOOK_URL . 'assets/js/admin.js', array( 'advercio-flipbook-viewer', 'wp-i18n' ), Assets::ver( 'assets/js/admin.js' ), true );
		wp_set_script_translations( 'advercio-flipbook-admin', 'advercio-flipbook', ADVERCIO_FLIPBOOK_DIR . 'languages' );

		$data = array(
			'page'     => $page,
			'restUrl'  => esc_url_raw( rest_url( Rest_Controller::NS . '/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'adminUrl' => admin_url( 'admin.php' ),
			'version'  => ADVERCIO_FLIPBOOK_VERSION,
			'user'     => wp_get_current_user()->display_name,
			'caps'     => array(
				'settings' => current_user_can( Post_Type::SETTINGS_CAP ),
				'upload'   => current_user_can( 'upload_files' ),
				'publish'  => current_user_can( 'publish_afb_flipbooks' ),
				'others'   => current_user_can( 'edit_others_afb_flipbooks' ),
			),
			'options'  => array(
				'maxUploadMb' => (int) Settings::get( 'max_upload_mb' ),
				'serverMaxMb' => (int) floor( wp_max_upload_size() / MB_IN_BYTES ),
				'thumbWidth'  => (int) Settings::get( 'thumb_width' ),
				'generateAll' => (bool) Settings::get( 'generate_all_thumbs' ),
				'analytics'   => (bool) Settings::get( 'analytics' ),
				'sharePage'   => (bool) Settings::get( 'share_page' ),
				'catLinks'    => Categories::links_enabled(),
			),
			'defaults' => Settings::all()['viewer'],
			'schema'   => Settings::viewer_schema(),
		);
		if ( 'edit' === $page ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing parameter; access checked below.
			$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
			$post = Flipbook::get( $id );
			if ( $post && current_user_can( 'edit_post', $post->ID ) ) {
				$data['id']         = $post->ID;
				$data['preview']    = Renderer::config( $post );
				$data['categories'] = self::category_choices();
			}
		}
		wp_add_inline_script( 'advercio-flipbook-admin', 'window.AdvercioFlipbookAdmin = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Render the app shell.
	 */
	public static function render(): void {
		$screen = get_current_screen();
		$page   = $screen ? self::current_page( (string) $screen->id ) : '';
		if ( ! $page ) {
			$page = 'dashboard';
		}
		include ADVERCIO_FLIPBOOK_DIR . 'templates/admin/shell.php';
	}

	/**
	 * Categories the current user may assign, in tree order with depth.
	 *
	 * @return array|null Null when the user cannot assign categories.
	 */
	private static function category_choices(): ?array {
		$tax = get_taxonomy( Categories::TAX );
		if ( ! $tax || ! current_user_can( $tax->cap->assign_terms ) ) {
			return null;
		}
		$terms = get_terms(
			array(
				'taxonomy'   => Categories::TAX,
				'hide_empty' => false,
				'number'     => 2000,
				'orderby'    => 'name',
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$children = array();
		foreach ( $terms as $t ) {
			$children[ (int) $t->parent ][] = $t;
		}
		$out  = array();
		$walk = static function ( int $parent_id, int $depth ) use ( &$walk, &$out, $children ) {
			foreach ( $children[ $parent_id ] ?? array() as $t ) {
				$out[] = array(
					'id'    => (int) $t->term_id,
					'name'  => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ),
					'path'  => Categories::path( $t ),
					'depth' => $depth,
				);
				if ( $depth < 10 ) {
					$walk( (int) $t->term_id, $depth + 1 );
				}
			}
		};
		$walk( 0, 0 );
		return $out;
	}
}
