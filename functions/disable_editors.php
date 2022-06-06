<?php
// Standard WP check if direct
if ( ! function_exists( 'add_action' ) ) {
    exit();
}

// Disable theme and plugin editors
define( 'DISALLOW_FILE_EDIT', true );
?>
