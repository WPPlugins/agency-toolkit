<?php
// Standard WP check if direct
defined( 'ABSPATH' ) || exit;

/**
 * Email the chosen users when a WooCommerce payment gateway is switched off.
 *
 * Listens to every option update rather than only in wp-admin, so a gateway turned
 * off through the REST API or WP-CLI is reported too.
 *
 * @param string $option    Option name.
 * @param mixed  $old_value Value before the update.
 * @param mixed  $value     Value after the update.
 */
function inspry_toolkit_check_disabled_payment_gateway( $option, $old_value, $value ) {
    if ( ! is_string( $option ) || ! preg_match( '/^woocommerce_(.+)_settings$/', $option, $matches ) ) {
        return;
    }
    if ( ! is_array( $old_value ) || ! is_array( $value ) ) {
        return;
    }

    $old_enabled = $old_value['enabled'] ?? 'no';
    $new_enabled = $value['enabled'] ?? 'no';
    if ( 'yes' !== $old_enabled || 'yes' === $new_enabled ) {
        return;
    }

    // Building the gateway list before init would freeze it without gateways registered later.
    if ( ! did_action( 'init' ) ) {
        return;
    }

    // As the test mode alert: switching gateways off on a staging copy is expected.
    if ( function_exists( 'inspry_toolkit_is_not_live' ) && inspry_toolkit_settings_is_on( get_option( 'inspry_toolkit_staging_protection' ) ) && inspry_toolkit_is_not_live() ) {
        return;
    }

    // Email settings use the same option pattern, so only known gateways count.
    if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
        return;
    }
    $gateways = WC()->payment_gateways()->payment_gateways();
    if ( ! isset( $gateways[ $matches[1] ] ) ) {
        return;
    }
    $gateway_name = $gateways[ $matches[1] ]->get_method_title();

    $current_user = wp_get_current_user();
    if ( $current_user && $current_user->exists() ) {
        $by = 'while ' . $current_user->display_name . ' <' . $current_user->user_email . '> was logged in';
    } else {
        $by = 'with no user logged in (for example WP-CLI, cron, the REST API or the gateway plugin itself)';
    }

    // Before 1.0.48 this alert used the test mode list, so that list is the fallback.
    $to = inspry_toolkit_alert_recipients( array(
        'inspry_toolkit_payments_disable_check_admin_notifications_list',
        'inspry_toolkit_payments_test_mode_check_admin_notifications_list',
    ) );

    $subject = '⚠️ WooCommerce Gateway Disabled';
    $body    = "Attention:\n\nThe " . $gateway_name . " payment gateway has been disabled on your site (" . home_url() . ") " . $by . ".\n";
    $body   .= "Please log in to ensure this is intentional.";

    wp_mail( $to, $subject, $body );
}
add_action( 'updated_option', 'inspry_toolkit_check_disabled_payment_gateway', 10, 3 );
