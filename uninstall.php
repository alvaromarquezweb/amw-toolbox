<?php
/**
 * Uninstall AMW Toolbox.
 *
 * Deletes the plugin options so no residue is left in the database.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete the options on one site.
 */
function amw_toolbox_uninstall_site() {
	delete_option( 'amw_toolbox_options' );
	delete_option( 'amw_toolbox_dashboard_seen' );
}

if ( is_multisite() ) {
	$sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $sites as $site_id ) {
		switch_to_blog( $site_id );
		amw_toolbox_uninstall_site();
		restore_current_blog();
	}
} else {
	amw_toolbox_uninstall_site();
}
