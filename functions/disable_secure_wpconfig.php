<?php
// Standard WP check if direct
if ( ! function_exists( 'add_action' ) ) {
	exit();
}

// Set up delete to file rule function
function inspry_toolkit_delete_config_rule() {
	inspry_toolkit_htaccess_remove_config_rule();
}

// Set up function to check for the rule
function inspry_toolkit_check_config_rule() {
	return strpos( inspry_toolkit_htaccess_read(), '# AGENCY TOOLKIT - SECURE WP CONFIG' ) !== false;
}

// Remove the rule once the setting is off
function inspry_toolkit_run_config_rule() {

	if ( inspry_toolkit_check_config_rule() ) {
		inspry_toolkit_delete_config_rule();
	}
}
add_action( 'init', 'inspry_toolkit_run_config_rule' );
