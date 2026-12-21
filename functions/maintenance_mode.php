<?php
// Standard WP check if direct
defined( 'ABSPATH' ) || exit;

/*
 * Whether this request IS wp-cron.php. That script defines DOING_CRON before
 * plugins load, so reading it now, at load, is exact. Reading it later is not:
 * with ALTERNATE_WP_CRON, WordPress defines DOING_CRON part-way through an
 * ordinary visitor's page request, and that visitor must still get the screen.
 */
if ( ! defined( 'INSPRY_TOOLKIT_IS_CRON_REQUEST' ) ) {
    define( 'INSPRY_TOOLKIT_IS_CRON_REQUEST', defined( 'DOING_CRON' ) && DOING_CRON );
}

// Turn on maintenance mode
function inspry_toolkit_maintenance_mode(  )
{
    if ( is_admin() ) {
        return;
    }

    // The screen is for visitors. WP-CLI and WP-Cron are not visitors: without this,
    // every `wp` command died with the maintenance message, and scheduled tasks
    // (backups, scheduled posts, this plugin's own checks) stopped for as long as
    // maintenance mode was on.
    if ( ( defined( 'WP_CLI' ) && WP_CLI ) || INSPRY_TOOLKIT_IS_CRON_REQUEST ) {
        return;
    }

    // Get maintenance mode heading if set in options, otherwise, set a default
    if ( !empty( get_option( "inspry_toolkit_maintenance_mode_heading" ) ) ) {
        $maintenance_mode_heading = get_option(
            "inspry_toolkit_maintenance_mode_heading"
         );
    } else {
        $maintenance_mode_heading = "Under Maintenance";
    }

    // Get maintenance mode sentence if set in options, otherwise, set a default
    if ( !empty( get_option( "inspry_toolkit_maintenance_mode_sentence" ) ) ) {
        $maintenance_mode_sentence = get_option(
            "inspry_toolkit_maintenance_mode_sentence"
         );
    } else {
        $maintenance_mode_sentence =
            get_bloginfo( "name" ) .
            " is under maintenance. Please check back later.";
    }

    // Kill WP and set message if user is not logged in and doesn't have editing access
    global $pagenow;

    if ( $pagenow != "wp-login.php" && ( !current_user_can( "edit_themes" ) || !is_user_logged_in() ) ) {

        // 503 with Retry-After is what tells search engines and monitors "temporarily
        // down, come back": wp_die() answers 500 by default, which reads as a broken site.
        if ( ! headers_sent() ) {
            header( 'Retry-After: 3600' );
        }

        wp_die(
            wp_kses( "<h1>" . $maintenance_mode_heading . "</h1><p> " . $maintenance_mode_sentence . "</p>", "post" ),
            esc_html( wp_strip_all_tags( $maintenance_mode_heading ) ),
            array( 'response' => 503 )
        );
    }
}

add_action( "init", "inspry_toolkit_maintenance_mode" );
