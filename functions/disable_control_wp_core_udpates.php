<?php
// Standard WP check if direct
if ( ! function_exists( 'add_action' ) ) {
    exit();
}

// Disable Control WordPress Core Updates
function inspry_toolkit_disable_control_wp_core_updates() {

    if ( is_admin() && is_user_logged_in() ) {

        //$config_file = ABSPATH . 'wp-config.php';
        $config_file = inspry_get_wp_config();     

        if ( defined ( 'WP_AUTO_UPDATE_CORE' ) ) {

            if ( !empty ( $config_file ) ) {
                
                $content = file_get_contents( $config_file );

                $pattern = "/define\(\s*'WP_AUTO_UPDATE_CORE',\s*[^\)]+\);\s*/";

                $content = preg_replace( $pattern, '', $content );

                if ( inspry_write_wp_config( $config_file, $content ) === false ) {

                    add_action( 'admin_notices', 'inspry_toolkit_show_wp_config_write_error_disabling_core_updates' );
                }
            }

        }       
    }
}
add_action( 'admin_init', 'inspry_toolkit_disable_control_wp_core_updates' );

// Display error if we can't write to file
function inspry_toolkit_show_wp_config_write_error_disabling_core_updates() {
    ?>
    <div class="notice notice-error">

        <p style="font-weight: bold;"><?php esc_html_e('ERROR: Agency Toolkit', 'inspry-toolkit'); ?></p>

        <p><?php esc_html_e('Please check the wp-config.php permissions on your web server.', 'inspry-toolkit'); ?></p>

    </div>
    <?php
}



