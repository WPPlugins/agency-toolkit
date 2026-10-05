<?php
// Standard WP check if direct
defined( 'ABSPATH' ) || exit;

// Disable XML RPC
add_filter( 'xmlrpc_enabled', '__return_false' );
