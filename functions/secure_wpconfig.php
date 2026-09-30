<?php
// Standard WP check if direct
if ( ! function_exists( 'add_action' ) ) {
    exit();
}

// Display error if we can't write to file
function inspry_toolkit_show_file_error() {
    ?>
    <div class="notice notice-error">
        <p style="font-weight: bold;"><?php esc_html_e('ERROR: Agency Toolkit', 'agency-toolkit'); ?></p>
        <p><?php esc_html_e('Failed to save settings for', 'agency-toolkit'); ?> <b><?php esc_html_e('Secure the wp-config.php file using .htaccess', 'agency-toolkit'); ?></b>. <?php esc_html_e("Please check the wp-config.php and .htaccess permissions on your web server'", 'agency-toolkit'); ?>.</p>
    </div>
    <?php
}


// Set up write to file rule function
function inspry_toolkit_write_config_rule() {

    // Apache 2.4 syntax where mod_authz_core is loaded, the 2.2 syntax otherwise. The old
    // rule used the 2.2 directives alone, which on Apache 2.4 without mod_access_compat
    // is a 500 for the whole site (verified on Apache 2.4.67).
    $deny = '<IfModule mod_authz_core.c>' . "\n" . 'Require all denied' . "\n" . '</IfModule>' . "\n"
        . '<IfModule !mod_authz_core.c>' . "\n" . 'order allow,deny' . "\n" . 'deny from all' . "\n" . '</IfModule>';
    // LiteSpeed keeps the original directives: they are known to work there, and how it
    // evaluates <IfModule mod_authz_core.c> is not something this plugin can verify.
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only, never stored or output.
    if ( isset( $_SERVER['SERVER_SOFTWARE'] ) && false !== stripos( $_SERVER['SERVER_SOFTWARE'], 'LiteSpeed' ) ) {
        $deny = 'order allow,deny' . "\n" . 'deny from all';
    }
    $rule = PHP_EOL . '# AGENCY TOOLKIT - SECURE WP CONFIG' . "\n" . '<files wp-config.php>' . "\n" . $deny . "\n" . '</files>';

    if ( ! inspry_toolkit_htaccess_append( $rule ) ) {
        add_action( 'admin_notices', 'inspry_toolkit_show_file_error' );
    }
}

// Set up function to check for the rule
function inspry_toolkit_check_for_config_rule() {
    $htaccess_search_for = '# AGENCY TOOLKIT - SECURE WP CONFIG';
    $htaccess_file = inspry_toolkit_htaccess_read();

    if ( strpos( $htaccess_file, $htaccess_search_for ) !== false ) {
        return true;
    } else {
        return false;
    }
}

// Make sure we haven't already written the rule
function inspry_toolkit_run_custom_config_rule() {
    // nginx hosts and WP-CLI ignore .htaccess: writing there is useless and the
    // permissions error it raised could never be fixed.
    if ( ! inspry_toolkit_htaccess_applies() ) {
        return;
    }
    if ( ! inspry_toolkit_check_for_config_rule() ) {
        // Write the rule
        inspry_toolkit_write_config_rule();
    }
}
add_action( 'init', 'inspry_toolkit_run_custom_config_rule' );
