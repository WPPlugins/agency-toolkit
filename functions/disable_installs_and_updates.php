<?php
// Standard WP check if direct
if ( ! function_exists( 'add_action' ) ) {
    exit();
}

// Disable any file modifications; installs and updates for plugins/themes
define( 'DISALLOW_FILE_MODS', true );
?>
