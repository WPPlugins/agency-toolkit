<?php
// Standard WP check if direct
if (!function_exists('add_action')) {
    exit();
}

//Control WordPress Core Updates
add_action( 'admin_init' , 'inspry_toolkit_config_wp_core_updates' );

function inspry_toolkit_config_wp_core_updates() {
       
    $wp_core_update_option_chk = get_option( 'inspry_toolkit_control_wp_core_updates' );
    $wp_core_update_option = get_option( 'inspry_toolkit_wp_core_updates_option' );
  
    //$config_file = ABSPATH . 'wp-config.php'; 
    $config_file = inspry_get_wp_config();       

    if ( !empty($config_file) ) {

        if ( isset( $wp_core_update_option_chk ) ) {

            $content = file_get_contents ( $config_file );

            $pattern = "/define\(\s*'WP_AUTO_UPDATE_CORE',\s*[^\)]+\);\s*/";

            $update_config='';
            switch ( $wp_core_update_option ) {

                case 'minor':

                    $update_config = "'minor'";
                    break;

                case 'disable':
                    
                    $update_config = 'false';
                    break;

                case 'all':
                    
                    $update_config = 'true';
                    break;
                    
                default:
                    break;
            }
            if ( ! empty( $update_config ) ) {
                
                if ( preg_match( $pattern, $content ) ) {

                    $content = preg_replace( $pattern, "define( 'WP_AUTO_UPDATE_CORE', $update_config );", $content );
                
                } else {
                    
                    $content .= "\n\ndefine( 'WP_AUTO_UPDATE_CORE', $update_config );\n";
                }
                if ( inspry_write_wp_config( $config_file, $content ) === false ) {

                    add_action( 'admin_notices', 'inspry_toolkit_show_wp_config_write_error' );

                    update_option( 'inspry_toolkit_control_wp_core_updates', 0 );
                }
            }
        
        } 

    } else {

        add_action( 'admin_notices', 'inspry_toolkit_config_file_path_not_found_error' );

        update_option( 'inspry_toolkit_control_wp_core_updates', 0 );
    }
    
}

// Display error if we can't write to file
function inspry_toolkit_show_wp_config_write_error() {  ?>

    <div class="notice notice-error">

        <p style="font-weight: bold;"><?php esc_html_e('ERROR: Agency Toolkit', 'inspry-toolkit'); ?></p>

        <p><?php esc_html_e('Failed to save settings for', 'inspry-toolkit'); ?> <b><?php esc_html_e('WordPress Core Updates', 'inspry-toolkit'); ?></b>. 

        <?php esc_html_e('Please check the wp-config.php permissions on your web server.', 'inspry-toolkit'); ?></p>
        
    </div>
    <?php
}

// Display error if we can't find wp-config.php file path
function inspry_toolkit_config_file_path_not_found_error() {
    ?>
    <div class="notice notice-error">

        <p style="font-weight: bold;"><?php esc_html_e('ERROR: Agency Toolkit', 'inspry-toolkit'); ?></p>

        <p><?php esc_html_e("Cannot find wp-config.php file path on root DIR.", 'inspry-toolkit'); ?></p>

    </div>
    <?php
}
