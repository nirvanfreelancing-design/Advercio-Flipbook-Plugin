<?php
/**
 * Uninstall. Data is only removed when "Delete all data on uninstall" is on.
 *
 * @package Advercio\Flipbook
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$advercio_fb_opts = get_option( 'advercio_flipbook_settings', array() );

if ( is_array( $advercio_fb_opts ) && ! empty( $advercio_fb_opts['delete_data'] ) ) {
	global $wpdb;

	$advercio_fb_ids = get_posts(
		array(
			'post_type'      => 'afb_flipbook',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $advercio_fb_ids as $advercio_fb_id ) {
		wp_delete_post( $advercio_fb_id, true );
	}

	// Remove the whole storage tree (private + public), contained in uploads.
	$advercio_fb_uploads = wp_upload_dir( null, false );
	$advercio_fb_base    = trailingslashit( $advercio_fb_uploads['basedir'] ) . 'advercio-flipbook';
	$advercio_fb_real    = realpath( $advercio_fb_base );
	$advercio_fb_root    = realpath( $advercio_fb_uploads['basedir'] );
	if ( $advercio_fb_real && $advercio_fb_root && 0 === strpos( $advercio_fb_real, $advercio_fb_root . DIRECTORY_SEPARATOR ) && ! is_link( $advercio_fb_base ) ) {
		$advercio_fb_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $advercio_fb_real, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $advercio_fb_it as $advercio_fb_file ) {
			if ( $advercio_fb_file->isDir() && ! $advercio_fb_file->isLink() ) {
				@rmdir( $advercio_fb_file->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			} else {
				wp_delete_file( $advercio_fb_file->getPathname() );
			}
		}
		@rmdir( $advercio_fb_real ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}afb_stats" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	delete_option( 'advercio_flipbook_settings' );
	delete_option( 'advercio_flipbook_version' );
	delete_option( 'advercio_flipbook_db' );
	delete_option( 'advercio_flipbook_flush' );

	$advercio_fb_caps = array( 'edit_afb_flipbooks', 'edit_others_afb_flipbooks', 'edit_private_afb_flipbooks', 'edit_published_afb_flipbooks', 'publish_afb_flipbooks', 'read_private_afb_flipbooks', 'delete_afb_flipbooks', 'delete_others_afb_flipbooks', 'delete_private_afb_flipbooks', 'delete_published_afb_flipbooks', 'manage_afb_settings' );
	foreach ( wp_roles()->role_objects as $advercio_fb_role ) {
		foreach ( $advercio_fb_caps as $advercio_fb_cap ) {
			$advercio_fb_role->remove_cap( $advercio_fb_cap );
		}
	}
}
wp_clear_scheduled_hook( 'advercio_flipbook_cleanup' );
