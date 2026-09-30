<?php
// Standard WP check if direct
if ( ! function_exists( 'add_action' ) ) {
	exit();
}

// Set up delete to user enum rule function
function inspry_toolkit_delete_stop_user_enumeration_rule() {
	inspry_toolkit_htaccess_remove_user_enum_rule();
}

function inspry_toolkit_check_user_enum_rule() {
	return strpos( inspry_toolkit_htaccess_read(), '# AGENCY TOOLKIT - STOP USER ENUM' ) !== false;
}

/*
 * With the setting off this file only removes the .htaccess rule. It used to
 * carry the same ?author= die() as the enabled module, so author URLs stayed
 * blank with the setting switched off.
 */
function inspry_toolkit_run_stop_user_emun_rule() {

	if ( inspry_toolkit_check_user_enum_rule() ) {
		inspry_toolkit_delete_stop_user_enumeration_rule();
	}
}
add_action( 'init', 'inspry_toolkit_run_stop_user_emun_rule' );
