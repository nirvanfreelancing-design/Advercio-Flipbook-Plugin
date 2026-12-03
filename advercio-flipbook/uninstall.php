<?php
/**
 * Uninstall. Data is only removed when "Delete all data on uninstall" is on.
 *
 * @package Advercio\Flipbook
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$afb_opts = get_option( 'advercio_flipbook_settings', array() );

if ( is_array( $afb_opts ) && ! empty( $afb_opts['delete_data'] ) ) {
	global $wpdb;

	$afb_ids = get_posts(
		array(
			'post_type'      => 'afb_flipbook',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $afb_ids as $afb_id ) {
		wp_delete_post( $afb_id, true );
	}

	// Remove the whole storage tree (private + public), contained in uploads.
	$afb_uploads = wp_upload_dir( null, false );
	$afb_base    = trailingslashit( $afb_uploads['basedir'] ) . 'advercio-flipbook';
	$afb_real    = realpath( $afb_base );
	$afb_root    = realpath( $afb_uploads['basedir'] );
	if ( $afb_real && $afb_root && 0 === strpos( $afb_real, $afb_root . DIRECTORY_SEPARATOR ) && ! is_link( $afb_base ) ) {
		$afb_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $afb_real, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $afb_it as $afb_file ) {
			if ( $afb_file->isDir() && ! $afb_file->isLink() ) {
				@rmdir( $afb_file->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			} else {
				wp_delete_file( $afb_file->getPathname() );
			}
		}
		@rmdir( $afb_real ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}afb_stats" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	delete_option( 'advercio_flipbook_settings' );
	delete_option( 'advercio_flipbook_version' );
	delete_option( 'advercio_flipbook_db' );
	delete_option( 'advercio_flipbook_flush' );

	$afb_caps = array( 'edit_afb_flipbooks', 'edit_others_afb_flipbooks', 'edit_private_afb_flipbooks', 'edit_published_afb_flipbooks', 'publish_afb_flipbooks', 'read_private_afb_flipbooks', 'delete_afb_flipbooks', 'delete_others_afb_flipbooks', 'delete_private_afb_flipbooks', 'delete_published_afb_flipbooks', 'manage_afb_settings' );
	foreach ( wp_roles()->role_objects as $afb_role ) {
		foreach ( $afb_caps as $afb_cap ) {
			$afb_role->remove_cap( $afb_cap );
		}
	}
}
wp_clear_scheduled_hook( 'advercio_flipbook_cleanup' );
