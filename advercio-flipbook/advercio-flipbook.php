<?php
/**
 * Plugin Name:       Advercio Flipbook
 * Plugin URI:        https://advercio.com/flipbook
 * Description:       Turn PDFs into responsive, realistic page-flip flipbooks. Self-hosted, secure and adaptive on every screen.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Advercio
 * Author URI:        https://advercio.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       advercio-flipbook
 * Domain Path:       /languages
 * Update URI:        https://github.com/nirvanfreelancing-design/Advercio-Flipbook-Plugin
 *
 * @package Advercio\Flipbook
 */

defined( 'ABSPATH' ) || exit;

define( 'ADVERCIO_FLIPBOOK_VERSION', '1.1.0' );
define( 'ADVERCIO_FLIPBOOK_FILE', __FILE__ );
define( 'ADVERCIO_FLIPBOOK_DIR', plugin_dir_path( __FILE__ ) );
define( 'ADVERCIO_FLIPBOOK_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Advercio Flipbook requires PHP 7.4 or newer.', 'advercio-flipbook' ) . '</p></div>';
		}
	);
	return;
}

require_once ADVERCIO_FLIPBOOK_DIR . 'includes/class-autoloader.php';
\Advercio\Flipbook\Autoloader::register();

register_activation_hook( __FILE__, array( '\Advercio\Flipbook\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\Advercio\Flipbook\Activator', 'deactivate' ) );

add_action( 'plugins_loaded', array( '\Advercio\Flipbook\Plugin', 'instance' ) );
