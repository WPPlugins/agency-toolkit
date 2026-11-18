<?php

// Standard WP check if direct

defined( 'ABSPATH' ) || exit;

// Change User Notifications Email
function inspry_toolkit_change_email_address_change( $email_change, $user, $userdata ) {

	$sender_email_address = get_option( 'inspry_toolkit_change_user_notifications_email_sender' );
	$sender_email_address = is_scalar( $sender_email_address ) ? trim( (string) $sender_email_address ) : '';

	// With no valid address stored, leave the placeholder to WordPress (it fills in
	// admin_email) rather than send a notice that says "contact the administrator at ."
	if ( ! is_email( $sender_email_address ) ) {
		return $email_change;
	}

	$email_change[ 'message' ] = str_replace( '###ADMIN_EMAIL###',  $sender_email_address ,  $email_change['message'] );

	return $email_change;
}

add_filter( 'email_change_email', 'inspry_toolkit_change_email_address_change', 10, 3  );
add_filter( 'password_change_email', 'inspry_toolkit_change_email_address_change', 10, 3  );
