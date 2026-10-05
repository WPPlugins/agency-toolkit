<?php
// Standard WP check if direct
defined( 'ABSPATH' ) || exit;

// Remove RSD links
remove_action( 'wp_head', 'rsd_link' );
