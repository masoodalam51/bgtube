<?php
/**
 * Remove plugin data when the plugin is deleted.
 *
 * @package BGTube
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete the option and cached thumbnails of the current site.
 */
function bgtube_uninstall_current_site() {
	delete_option( 'bgtube_options' );
	wp_clear_scheduled_hook( 'bgtube_refresh_thumbnails' );

	$uploads = wp_get_upload_dir();
	if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
		return;
	}

	$dir = trailingslashit( $uploads['basedir'] ) . 'bgtube/';
	if ( ! is_dir( $dir ) ) {
		return;
	}

	foreach ( (array) glob( $dir . '*' ) as $file ) {
		$name = basename( $file );
		if ( is_file( $file ) && ( 'index.php' === $name || 1 === preg_match( '/\A(?:[A-Za-z0-9_-]{11}|[A-Za-z0-9_-]{11}-custom|tmp-[A-Za-z0-9]+)\.jpg\z/', $name ) ) ) {
			wp_delete_file( $file );
		}
	}

	// Removes the folder only when nothing else is left in it.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	@rmdir( $dir );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $bgtube_site_id ) {
		switch_to_blog( $bgtube_site_id );
		bgtube_uninstall_current_site();
		restore_current_blog();
	}
} else {
	bgtube_uninstall_current_site();
}
