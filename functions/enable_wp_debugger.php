<?php
// Standard WP check if direct
if ( !function_exists( "add_action" ) ) {
    exit();
}

add_action( 'init', 'inspry_toolkit_enable_wp_debugger' );

function inspry_toolkit_enable_wp_debugger(){

    
    // Enable debugger
    if ( get_option( "inspry_toolkit_enable_wp_debugger" ) == 1 ) {

        inspry_toolkit_add_wp_debug_constant( "WP_DEBUG", 'true' );
    }

    // Enable log if set
    if ( get_option( "inspry_toolkit_enable_wp_debugger_log" ) == 1 ) {
        
        inspry_toolkit_add_wp_debug_constant("WP_DEBUG_LOG", 'true');   
    }

    // Enable display if set
    if ( get_option( "inspry_toolkit_enable_wp_debugger_display" ) == 1 ) {
        
        inspry_toolkit_add_wp_debug_constant("WP_DEBUG_DISPLAY", 'true');
    }

  
}


function inspry_toolkit_add_wp_debug_constant( $constant_name, $value ) {

    // Check if this site is on WPEngine
    if ( function_exists( 'is_wpe' ) ) {

        if ( is_wpe() ) {

            $wp_config_file = ABSPATH . 'wp-config.php';

            if ( ! is_writable( $wp_config_file ) ) {
                add_action( 'admin_notices', 'inspry_toolkit_show_wp_config_debug_write_disable_error' );
                return;
            }
        
            if ( strtolower( $value ) === 'true' ) {
                $constant_value = 'true';
            } elseif ( strtolower( $value ) === 'false' ) {
                $constant_value = 'false';
            } else {
                return;
            }
        
            $constant_definition = "define('$constant_name', $constant_value);";
        
            $wp_config_content = file_get_contents( $wp_config_file );
        
            $pattern = "/define\s*\(\s*['\"]{$constant_name}['\"]\s*,\s*(true|false)\s*\)\s*;/";
        
            $replace = $constant_definition;
        
            if ( preg_match( $pattern, $wp_config_content ) ) {
                $wp_config_content = preg_replace( $pattern, $replace, $wp_config_content );
            } else {
                $wp_config_content .= "\n$constant_definition\n";
            }
        
            if ( ! file_put_contents( $wp_config_file, $wp_config_content ) ) {
                add_action( 'admin_notices', 'inspry_toolkit_show_wp_config_debug_write_error' );
            }
        }

    } else {

        if ( defined( $constant_name ) ) {

            if ( ! constant( $constant_name ) ) {

                define( $constant_name, $constant_name );
            }
        }
    }
}

// Display error if we can't write to file
function inspry_toolkit_show_wp_config_debug_write_error() {  ?>

    <div class="notice notice-error">
        <p style="font-weight: bold;"><?php esc_html_e('ERROR: Agency Toolkit', 'inspry-toolkit'); ?></p>
        <p><?php esc_html_e('Failed to save settings for', 'inspry-toolkit'); ?> <b><?php esc_html_e('Enable the WordPress debugger', 'inspry-toolkit'); ?></b>.<?php esc_html_e('Please check the wp-config.php permissions on your web server.', 'inspry-toolkit'); ?></p>
    </div>
    <?php
}