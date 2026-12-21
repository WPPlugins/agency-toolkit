<?php
// Standard WP check if direct
defined( 'ABSPATH' ) || exit;

// Send users email notification on both plugin activation and deactivation or deactivation
function inspry_toolkit_plugin_activations_admin_notifications( $plugin, $status ) {
    // Get the list of plugin that we are sending notifications for
    $plugin_notifications = get_option( 'inspry_toolkit_enable_plugin_activations_admin_notifications_plugin_list' );

    // Check through the plugin notifications list and check if the activated plugin is in the list
    if ( is_array( $plugin_notifications ) && in_array( $plugin, $plugin_notifications ) ) {
        // Get plugin name and version number
        $plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin );
        $plugin_name = $plugin_data['Name'];
        $plugin_version = $plugin_data['Version'];

        // Get the user who activated or deactivated the plugin
        $current_user = wp_get_current_user();
        $user_email   = $current_user->user_email;
        $user_name    = $current_user->display_name;

        $to = inspry_toolkit_alert_recipients( array( 'inspry_toolkit_enable_plugin_activations_admin_notifications_list' ) );

        // Set up and send the email
        $subject = '⚠️ Plugin ' . ucfirst( $status );
        $body = "Attention:\n\nThe " . $plugin_name . " v" . $plugin_version . " plugin has been " . $status . " on your site (" . home_url() . ") by " . $user_name . " <" . $user_email . ">.\n";
        $body .= "Please log in to ensure this is intentional.";

        wp_mail( $to, $subject, $body );
    }
}

// Plugin activation hook
add_action('activated_plugin', 'inspry_toolkit_plugin_activation_notification', 10, 2);
function inspry_toolkit_plugin_activation_notification( $plugin, $network_wide ) {
    inspry_toolkit_plugin_activations_admin_notifications( $plugin, 'activated' );
}

// Plugin deactivation hook
add_action('deactivated_plugin', 'inspry_toolkit_plugin_deactivation_notification', 10, 2);
function inspry_toolkit_plugin_deactivation_notification( $plugin, $network_wide ) {
    inspry_toolkit_plugin_activations_admin_notifications( $plugin, 'deactivated' );
}
