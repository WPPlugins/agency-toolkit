<?php
/**
 * Uninstall: remove the personal data the backend users summary recorded.
 *
 * Only the last-seen timestamps (user meta) and the observation start date are
 * removed, plus any .htaccess rules still in place (deactivation normally
 * removed them already). Settings are kept, as they always have been, so a
 * reinstall keeps the site's choices, including a declined users summary.
 *
 * @package Agency_Toolkit
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit();
}

// The plugin is not loaded during uninstall; the helpers have no side effects.
require_once __DIR__ . '/common_functions.php';
inspry_toolkit_htaccess_remove_rules();

// User meta is network-wide, so one call covers every site.
delete_metadata( 'user', 0, 'inspry_toolkit_last_seen', '', true );

if ( is_multisite() ) {
	$inspry_toolkit_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0, // No limit.
		)
	);

	foreach ( $inspry_toolkit_site_ids as $inspry_toolkit_site_id ) {
		switch_to_blog( $inspry_toolkit_site_id );
		delete_option( 'inspry_toolkit_last_seen_since' );
		restore_current_blog();
	}
} else {
	delete_option( 'inspry_toolkit_last_seen_since' );
}
