<?php
// Standard WP check if direct
if ( ! function_exists( 'add_action' ) ) {
    exit();
}

// Disable update notifications - plugins
add_filter( 'auto_plugin_update_send_email', '__return_false' );

// Disable update notifications - themes
add_filter( 'auto_theme_update_send_email', '__return_false' );

// Disable update notifications - WP Core
add_filter( 'auto_core_update_send_email', 'inspry_toolkit_stop_update_emails', 10, 4 );
function inspry_toolkit_stop_update_emails( $send, $type, $core_update, $result ) {
    if ( ! empty( $type ) && $type == 'success' ) {
        return false;
    }
    return true;
}
?>
