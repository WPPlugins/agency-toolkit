<?php
// Standard WP check if direct
defined( 'ABSPATH' ) || exit;

// Functions to change email sender address and name
function inspry_toolkit_sender_from_email( $old ) {

    $sender_email_address = get_option( 'inspry_toolkit_change_email_sender_address' );
	return $sender_email_address;
}

function inspry_toolkit_sender_from_email_name( $old ) {

    $sender_email_name = get_option( 'inspry_toolkit_change_email_sender_name' );
	return $sender_email_name;
}

// Only a valid address: an invalid From makes every wp_mail() call fail.
if ( is_email( trim( (string) get_option( 'inspry_toolkit_change_email_sender_address' ) ) ) ) {

    // Change sender email address
    add_filter( 'wp_mail_from', 'inspry_toolkit_sender_from_email' );
}

if ( ! empty( get_option( 'inspry_toolkit_change_email_sender_name' ) ) ){

    // Change sender email name
    add_filter( 'wp_mail_from_name', 'inspry_toolkit_sender_from_email_name' );
}
