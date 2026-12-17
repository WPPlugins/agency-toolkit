<?php
/**
 * WP-CLI: `wp inspry-toolkit env`.
 *
 * Shows what staging detection decided and why, and lets an operator mark this
 * site's address as staging (for hosts that do not mark their staging sites, such
 * as WP Engine) or set the live site domain. Marks are stored against the address,
 * so a database copied to another address does not carry them over.
 *
 * @package Agency_Toolkit
 */

// Standard WP check if direct.
defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( 'WP_CLI_Command' ) ) {
	return;
}

/**
 * Staging detection for this site.
 */
class Inspry_Toolkit_Env_Command extends WP_CLI_Command {

	/**
	 * Show whether this site is treated as staging, a temporary address, or live.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp inspry-toolkit env status
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		$detected = inspry_toolkit_staging_detect( true );

		$row = array(
			'state'            => $detected['state'],
			'reason'           => $detected['reason'],
			'site_address'     => $detected['host'],
			'environment_type' => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : '',
			'live_domain'      => (string) get_option( 'inspry_toolkit_staging_protection_live_domain', '' ),
			'marked_hosts'     => (string) get_option( 'inspry_toolkit_staging_protection_marked_hosts', '' ),
			'protection_on'    => 1 == get_option( 'inspry_toolkit_staging_protection' ) ? 'yes' : 'no', // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- stored as "1" or 1.
		);

		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';

		if ( 'table' === $format ) {
			$items = array();
			foreach ( $row as $key => $value ) {
				$items[] = array( 'field' => $key, 'value' => $value );
			}
			WP_CLI\Utils\format_items( 'table', $items, array( 'field', 'value' ) );
			return;
		}

		WP_CLI\Utils\format_items( $format, array( $row ), array_keys( $row ) );
	}

	/**
	 * Mark this site's address as staging.
	 *
	 * Refuses when the address is the live site domain.
	 *
	 * ## EXAMPLES
	 *
	 *     wp inspry-toolkit env mark-staging
	 *
	 * @subcommand mark-staging
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function mark_staging( $args, $assoc_args ) {
		$host = inspry_toolkit_staging_normalize_host( home_url() );

		if ( '' === $host ) {
			WP_CLI::error( 'Could not read this site\'s address.' );
		}

		foreach ( inspry_toolkit_staging_host_list( get_option( 'inspry_toolkit_staging_protection_live_domain', '' ) ) as $live_host ) {
			if ( inspry_toolkit_staging_same_host( $host, $live_host ) ) {
				WP_CLI::error( $host . ' is set as the live site domain, so it was not marked as staging.' );
			}
		}

		$hosts = inspry_toolkit_staging_host_list( get_option( 'inspry_toolkit_staging_protection_marked_hosts', '' ) );

		if ( in_array( $host, $hosts, true ) ) {
			WP_CLI::success( $host . ' is already marked as staging.' );
			return;
		}

		$hosts[] = $host;
		update_option( 'inspry_toolkit_staging_protection_marked_hosts', implode( ', ', $hosts ) );
		WP_CLI::success( $host . ' is now marked as staging.' );
	}

	/**
	 * Remove this site's address from the staging marks.
	 *
	 * ## EXAMPLES
	 *
	 *     wp inspry-toolkit env unmark-staging
	 *
	 * @subcommand unmark-staging
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function unmark_staging( $args, $assoc_args ) {
		$host  = inspry_toolkit_staging_normalize_host( home_url() );
		$hosts = inspry_toolkit_staging_host_list( get_option( 'inspry_toolkit_staging_protection_marked_hosts', '' ) );
		$kept  = array_values( array_diff( $hosts, array( $host ) ) );

		update_option( 'inspry_toolkit_staging_protection_marked_hosts', implode( ', ', $kept ) );
		WP_CLI::success( count( $kept ) === count( $hosts ) ? $host . ' was not marked.' : $host . ' is no longer marked as staging.' );
	}

	/**
	 * Set the live site domain. That address is never treated as staging.
	 *
	 * ## OPTIONS
	 *
	 * <domain>
	 * : The live site's domain, for example www.example.com.
	 *
	 * ## EXAMPLES
	 *
	 *     wp inspry-toolkit env set-live-domain www.example.com
	 *
	 * @subcommand set-live-domain
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function set_live_domain( $args, $assoc_args ) {
		$host = inspry_toolkit_staging_normalize_host( isset( $args[0] ) ? $args[0] : '' );

		if ( '' === $host ) {
			WP_CLI::error( 'Give a domain, for example www.example.com.' );
		}

		$looks = inspry_toolkit_staging_classify(
			$host,
			'production',
			array(),
			inspry_toolkit_staging_host_list( get_option( 'inspry_toolkit_staging_protection_marked_hosts', '' ) ),
			inspry_toolkit_staging_host_patterns(),
			inspry_toolkit_temporary_host_patterns()
		);

		if ( 'production' !== $looks['state'] ) {
			WP_CLI::warning( $host . ' looks like a staging or temporary address (' . rtrim( $looks['reason'], '.' ) . '). Setting it as the live domain means this site will never be treated as staging.' );
		}

		update_option( 'inspry_toolkit_staging_protection_live_domain', $host );
		WP_CLI::success( 'Live site domain set to ' . $host . '.' );
	}
}

WP_CLI::add_command( 'inspry-toolkit env', 'Inspry_Toolkit_Env_Command' );
