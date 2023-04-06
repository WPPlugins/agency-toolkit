<?php

// Standard WP check if direct
if ( ! function_exists( 'add_action' ) ) {
    exit();
}

// Manage Environment Indicator
function inspry_toolkit_manage_environment_indicator() {
    if ( /* is_admin() && */ is_user_logged_in() ) {
        // Provided host name
        $devServerHost = get_option('inspry_toolkit_development_environment_host_name');

        $devServerHost = str_replace("http://", "", $devServerHost);
        $devServerHost = str_replace("https://", "", $devServerHost);

        // Provided color of notify
        $getAlertColor = get_option('inspry_toolkit_manage_development_environment_banner_color');

        // Selected User List
        $selectedUserList = get_option('inspry_toolkit_development_environment_user_list');

        $is_development_server = inspry_toolkit_check_server_is_development_or_user_selected( $devServerHost, $selectedUserList );

        $environment_indicator_css = '';
        ob_start();
        if ( $is_development_server ) {
        
            add_action( 'wp_before_admin_bar_render', 'inspry_toolkit_remove_environment_indicatior_menu_if_exists' );
            function inspry_toolkit_remove_environment_indicatior_menu_if_exists() {
                global $wp_admin_bar;
                $menu_id = 'production-environment-indicator'; // the menu id which you want to remove
                $wp_admin_bar->remove_menu($menu_id);
            }

            // DISPLAY ENVIRONMENT ON ADMIN BAR ITEMS
            add_action( 'admin_bar_menu', 'inspry_toolkit_display_staging_environment_on_admin_bar', 9999 );
            if (!function_exists('inspry_toolkit_display_staging_environment_on_admin_bar')) {
                function inspry_toolkit_display_staging_environment_on_admin_bar ( WP_Admin_Bar $admin_bar ) {
                    
                    if ( ! current_user_can( 'manage_options' ) ) {
                        return;
                    }
    
                    $admin_bar->add_menu( array(
                        'id'    => 'staging-environment-indicator',
                        'parent' => null,
                        'group'  => null,
                        'title' => 'Staging', //you can use img tag with image link. it will show the image icon Instead of the title.
                        'href'  => admin_url('admin.php?page=inspry-agency-toolkit'),
                        'meta' => [
                            'title' => __( 'Staging', 'inspry-toolkit' ), //This title will show on hover
                        ]
                    ) );
                }
            }


            if ( in_array( 'red', $getAlertColor ) ) { ?>
                        #wpadminbar:before {
                            width: 100%;
                            height: 4px;
                            background: url(<?php echo plugin_dir_url(__DIR__).'assets/images/dev-mode-red.svg'; ?>) 25px 0px repeat-x;
                            content: '';
                            display: block;
                        }

                        #wp-admin-bar-staging-environment-indicator {
                            background-color: #ce3333 !important;
                        }
                <?php 
            } else if ( in_array( 'yellow', $getAlertColor ) ) { ?>
                        #wpadminbar:before {
                            width: 100%;
                            height: 4px;
                            background: url(<?php echo plugin_dir_url(__DIR__).'assets/images/dev-mode-yellow.svg'; ?>) 25px 0px repeat-x;
                            content: '';
                            display: block;
                        }

                        #wp-admin-bar-staging-environment-indicator {
                            background-color: #bb9a18 !important;
                        }
                <?php 
            }
        } else { ?>
                #wp-admin-bar-production-environment-indicator {
                    background-color: #008000 !important;
               
        <?php }
        // set hite for indicator (Staging / Production)
        ?>
            #wp-admin-bar-production-environment-indicator a,
            #wp-admin-bar-staging-environment-indicator a{
                height: 28px !important;
                line-height: 28px !important;
            }

            #adminmenu li.current .wp-menu-image img{
                opacity: 1 !important;
            }
        <?php

        $environment_indicator_css = "<style>".ob_get_clean()."</style>";

        if ($environment_indicator_css) {
            add_action('admin_head', function () use ($environment_indicator_css) {
                echo $environment_indicator_css;
            });
            add_action('wp_head', function () use ($environment_indicator_css) {
                echo $environment_indicator_css;
            });
        }
    }    
}
add_action( 'init', 'inspry_toolkit_manage_environment_indicator' );

if ( !function_exists('inspry_toolkit_check_server_is_development_or_user_selected') ) {
    function inspry_toolkit_check_server_is_development_or_user_selected( $hostName, $selectedUserList ) {
        
        $currentUserID = get_current_user_id();
        if ( !$selectedUserList || ( !empty($selectedUserList) && !in_array( $currentUserID, $selectedUserList )) ) {
            return false;
        }
        
        if (isset($_SERVER['HTTP_HOST'])) {
            $currentHost = $_SERVER['HTTP_HOST'];
        } elseif (isset($_SERVER['SERVER_NAME'])) {
            $currentHost = $_SERVER['SERVER_NAME'];
        } else {
            $currentHost = $_SERVER['VIRTUAL_HOST'];
        }

        if ( $hostName != '' ){
            $modifyHostName = str_replace("*", "", $hostName);
            
            if ( (strpos($hostName, '*') === FALSE && $currentHost === $hostName) 
                || (strpos($hostName, '*') !== FALSE && strpos( $currentHost, $modifyHostName) !== FALSE)
            ) {
                return true;
            }
        } 

        if ( $currentHost == 'localhost' 
            || strpos( $currentHost, '.dev') 
            || strpos( $currentHost, '.wpengine.com')
            || strpos( $currentHost, '.local')
            || ( strpos( $currentHost, 'dev.') !== FALSE )
            || ( strpos( $currentHost, 'staging.') !== FALSE )
            || ( strpos( $currentHost, 'staging-') !== FALSE  )
            || $currentHost == '10.0.0.0'
            || $currentHost == '172.16.0.0'
            || $currentHost == '192.168.0.0'
        ) {
            return true;
        }
    }
}
?>