<?php

// Standard WP check if direct

if ( ! function_exists( 'add_action' ) ) {

    exit();

}


// Enable debugger

define( 'WP_DEBUG', true );

// Enable log if set

if ( get_option( 'inspry_toolkit_enable_wp_debugger_log' ) == 1 ) {

    define( 'WP_DEBUG_LOG', true );

}



// Enable display if set

if ( get_option( 'inspry_toolkit_enable_wp_debugger_display' ) == 1 ) {

    define( 'WP_DEBUG_DISPLAY', true );

}

?>

