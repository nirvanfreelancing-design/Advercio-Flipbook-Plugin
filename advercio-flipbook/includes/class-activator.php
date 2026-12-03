<?php
/**
 * Activation / deactivation.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * Activator.
 */
final class Activator {

	const CRON = 'advercio_flipbook_cleanup';

	/**
	 * Activate.
	 */
	public static function activate(): void {
		Analytics::install();
		Storage::ensure();
		Post_Type::add_caps();
		Post_Type::register();
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'twicedaily', self::CRON );
		}
		update_option( 'advercio_flipbook_version', ADVERCIO_FLIPBOOK_VERSION, false );
		flush_rewrite_rules();
	}

	/**
	 * Deactivate.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON );
		flush_rewrite_rules();
	}

	/**
	 * Run upgrades when the stored version differs (e.g. plugin updated by
	 * replacing files, which does not fire the activation hook).
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'advercio_flipbook_version' ) !== ADVERCIO_FLIPBOOK_VERSION ) {
			self::activate();
		}
	}
}
