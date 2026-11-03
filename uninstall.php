<?php
/**
 * Global Upload Policy Controller Uninstall Handler.
 *
 * Cleans up options without modifying or deleting uploaded media files.
 *
 * @package GlobalUploadPolicyController
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// 1. Delete options for the current site.
delete_option( 'gupc_settings' );
delete_option( 'gupc_extension_rules' );

// 2. Multisite: remove the options from every other site in the network.
if ( is_multisite() ) {
	$gupc_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $gupc_site_ids as $gupc_site_id ) {
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.switch_to_blog_switch_to_blog -- Required for multisite options cleanup on uninstall.
		switch_to_blog( (int) $gupc_site_id );
		delete_option( 'gupc_settings' );
		delete_option( 'gupc_extension_rules' );
		restore_current_blog();
	}
}
