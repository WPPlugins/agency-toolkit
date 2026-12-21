<?php
/**
 * AI readiness: the hooks that publish.
 *
 * Included by main.php only while the setting is on. Everything that decides what is
 * published, and when nothing is, lives in functions/ai-readiness-core.php.
 *
 * Written for PHP 7.2.
 *
 * @package Agency_Toolkit
 */

// Standard WP check if direct.
defined( 'ABSPATH' ) || exit;

/*
 * robots.txt.
 *
 * Core's do_robots() lets plugins echo lines on `do_robotstxt`, then builds its own
 * text and passes it through the `robots_txt` filter. A filter callback never sees
 * the echoed lines, so they are read through an output buffer opened before every
 * other callback and closed after them all, and passed on unchanged.
 */

/**
 * What the wrapper read during this request.
 *
 * @param array|null $set New state, or null to read.
 * @return array array( 'depth' => int, 'flushed' => bool, 'text' => string|null )
 */
function inspry_toolkit_ai_robots_state( $set = null ) {
	static $state = array(
		'depth'   => -1,
		'flushed' => false,
		'text'    => null,
	);

	if ( null !== $set ) {
		$state = array_merge( $state, $set );
	}

	return $state;
}

/**
 * Whether this is a real robots.txt request, and not another plugin calling the same
 * hooks. Rank Math's robots.txt editor, for one, runs the filter in wp-admin to fill
 * its text box: adding the lines there would save them into that plugin's settings.
 *
 * @return bool
 */
function inspry_toolkit_ai_is_robots_request() {
	return (bool) doing_action( 'do_robots' );
}

/**
 * Open the buffer, before any other callback.
 *
 * @return void
 */
function inspry_toolkit_ai_robots_open() {
	if ( ! inspry_toolkit_ai_is_robots_request() || '' !== inspry_toolkit_ai_site_stand_down() ) {
		return;
	}

	inspry_toolkit_ai_robots_state( array( 'depth' => ob_get_level() ) );

	ob_start(
		static function ( $buffer, $phase ) {
			// A flush before our own close means part of the text has already gone out.
			if ( ( $phase & PHP_OUTPUT_HANDLER_FLUSH ) && ! ( $phase & PHP_OUTPUT_HANDLER_FINAL ) ) {
				inspry_toolkit_ai_robots_state( array( 'flushed' => true ) );
			}
			return $buffer;
		}
	);
}
// A callback registered at these very priorities, and earlier or later than this file,
// echoes outside the buffer and is not seen. Nothing known does that.
add_action( 'do_robotstxt', 'inspry_toolkit_ai_robots_open', PHP_INT_MIN );

/**
 * Close it, after every other callback.
 *
 * Only when the depth is exactly one more than at the start. Otherwise another
 * callback opened or closed a buffer of its own; the buffers are left exactly as they
 * are (PHP sends them at the end of the request) and the lines are not added.
 *
 * @return void
 */
function inspry_toolkit_ai_robots_close() {
	$state = inspry_toolkit_ai_robots_state();

	if ( $state['depth'] < 0 || ob_get_level() !== $state['depth'] + 1 ) {
		return;
	}

	$text    = (string) ob_get_contents();
	$flushed = $state['flushed'];

	ob_end_flush();

	inspry_toolkit_ai_robots_state( array( 'text' => $flushed ? null : $text ) );
}
add_action( 'do_robotstxt', 'inspry_toolkit_ai_robots_close', PHP_INT_MAX );

/**
 * Add the lines to the robots.txt WordPress is about to print.
 *
 * @param string $output The text so far.
 * @return string
 */
function inspry_toolkit_ai_robots_filter( $output ) {
	if ( ! inspry_toolkit_ai_is_robots_request() || '' !== inspry_toolkit_ai_site_stand_down() ) {
		return $output;
	}

	$state = inspry_toolkit_ai_robots_state();

	if ( '' !== inspry_toolkit_ai_robots_stand_down( $state['text'], (string) $output ) ) {
		return $output;
	}

	return $output . inspry_toolkit_ai_robots_block();
}
// After the SEO plugins' robots.txt editors, which replace the whole text (Yoast runs
// at 99999), and short of the maximum so that a site can still have the last word.
add_filter( 'robots_txt', 'inspry_toolkit_ai_robots_filter', PHP_INT_MAX - 10 );

/**
 * Serve /llms.txt, only when nothing else does.
 *
 * WordPress has already decided the address leads nowhere: a file on disk never
 * reaches PHP, and an address another plugin registered is not a 404. Before priority
 * 10, where core guesses a similar address to redirect to.
 *
 * @return void
 */
function inspry_toolkit_ai_serve_llms_txt() {
	if ( ! is_404() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared with one fixed string, never stored or output.
	if ( '/llms.txt' !== wp_parse_url( 'http://localhost' . wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) ) {
		return;
	}

	if ( ! inspry_toolkit_settings_is_on( get_option( 'inspry_toolkit_ai_readiness_llms_txt' ) ) || '' !== inspry_toolkit_ai_site_stand_down() ) {
		return;
	}

	if ( '' !== inspry_toolkit_ai_llms_plugin( inspry_toolkit_ai_active_plugin_folders() ) ) {
		return;
	}

	$summary = get_option( 'inspry_toolkit_ai_readiness_summary' );
	$llms    = inspry_toolkit_ai_llms_build( is_scalar( $summary ) ? (string) $summary : '' );

	if ( headers_sent() ) {
		return;
	}

	// The 404 path has already sent its status and "never cache this".
	status_header( 200 );
	header_remove( 'Expires' );
	header_remove( 'Pragma' );
	header( 'Cache-Control: public, max-age=300' );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Robots-Tag: noindex' );

	echo $llms['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain; every part was stripped to one plain line.
	exit;
}
add_action( 'template_redirect', 'inspry_toolkit_ai_serve_llms_txt', 0 );

/*
 * The business basics.
 *
 * With any other SEO or schema plugin nothing is printed (see
 * inspry_toolkit_ai_identity_rival()).
 *
 * Yoast and Rank Math print their structured data at wp_head priority 1. What they are
 * about to print is watched on its way out, so this knows whether the page already
 * names a business or a person instead of guessing from their settings. (Yoast, for
 * example, is set to "organization" by default and prints none until a logo is chosen.)
 */

/**
 * Whether another plugin has put a business or a person on this page.
 *
 * @param bool|null $set True to record one, null to read.
 * @return bool
 */
function inspry_toolkit_ai_entity_seen( $set = null ) {
	static $seen = false;

	if ( null !== $set ) {
		$seen = $seen || (bool) $set;
	}

	return $seen;
}

/**
 * Watch another plugin's structured data and pass it on unchanged.
 *
 * @param mixed $pieces Structured data pieces.
 * @return mixed
 */
function inspry_toolkit_ai_watch_entities( $pieces ) {
	inspry_toolkit_ai_entity_seen( inspry_toolkit_ai_has_entity( $pieces ) );

	return $pieces;
}
add_filter( 'wpseo_schema_graph', 'inspry_toolkit_ai_watch_entities', PHP_INT_MAX );
add_filter( 'rank_math/json_ld', 'inspry_toolkit_ai_watch_entities', PHP_INT_MAX );

/**
 * Print the business basics on the front page.
 *
 * @return void
 */
function inspry_toolkit_ai_print_identity() {
	if ( ! is_front_page() || is_paged() || inspry_toolkit_ai_entity_seen() ) {
		return;
	}

	if ( ! inspry_toolkit_settings_is_on( get_option( 'inspry_toolkit_ai_readiness_identity' ) ) || '' !== inspry_toolkit_ai_site_stand_down() ) {
		return;
	}

	$folders = inspry_toolkit_ai_active_plugin_folders();

	if ( '' !== inspry_toolkit_ai_identity_rival( $folders, inspry_toolkit_ai_seo_plugin( $folders ) ) ) {
		return;
	}

	$name = get_option( 'inspry_toolkit_ai_readiness_business_name' );
	$data = inspry_toolkit_ai_identity_data( is_scalar( $name ) ? (string) $name : '' );

	if ( $data ) {
		echo inspry_toolkit_ai_identity_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with <, > and & escaped.
	}
}
add_action( 'wp_head', 'inspry_toolkit_ai_print_identity', 2 );
