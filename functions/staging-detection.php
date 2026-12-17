<?php
/**
 * Staging detection.
 *
 * Decides whether this site is a staging copy, a site on its host's temporary
 * address, or the live site. Always loaded (not tied to a settings toggle) so the
 * staging protection feature, the payment test-mode check and the WP-CLI command
 * all ask the same question and get the same answer.
 *
 * The answer is based on the address the site is configured with (home_url), never
 * on the address a visitor typed, so a launched site that is reached through its
 * host's internal address is still treated as the live site. (A wp-config that sets
 * WP_HOME from the request's Host header makes home_url follow the visitor's address;
 * a visitor on the host's platform alias then sees "temporary", which is true.)
 *
 * Known limit: a live site whose own address is a dev./qa./staging. subdomain (for
 * example a developer portal at dev.client.com) is treated as staging. Set its
 * "Live site domain" setting to fix it.
 *
 * Order, first match wins:
 *
 * 1. No usable address: production.
 * 2. The address matches the "Live site domain" setting: production.
 * 3. WordPress's environment type is staging, development or local: staging.
 *    Pressable, Kinsta, Pantheon, WordPress.com and LocalWP set it themselves.
 * 4. The address is in the "Addresses marked as staging" setting: staging.
 *    This is how hosts that do not mark their staging sites (WP Engine) are covered.
 * 5. The address matches a known staging pattern: staging.
 * 6. The address is a host's temporary or platform address: temporary.
 *    Production sites use these too until their domain is connected, so they are
 *    never called "staging", only "not the live site".
 * 7. Otherwise: production.
 *
 * Patterns were checked against each host's documentation and against Inspry's own
 * sites on 2026-12-03. Both lists can be extended with the
 * agency_toolkit_staging_host_patterns and agency_toolkit_temporary_host_patterns
 * filters (arrays of PCRE patterns matched against the lowercase host).
 *
 * @package Agency_Toolkit
 */

// Standard WP check if direct.
defined( 'ABSPATH' ) || exit;

/**
 * Host patterns that only ever belong to staging or development copies.
 *
 * @return string[] PCRE patterns, matched against a lowercase host without port.
 */
function inspry_toolkit_staging_host_patterns() {
	$patterns = array(
		'/\.bigscoots-staging\.com$/',                      // BigScoots staging.
		'/^[a-z0-9-]+-staging\.wpdns\.site$/',              // Rocket.net staging.
		'/^(stg|env|staging)-[a-z0-9-]+\.kinsta\.(cloud|com)$/', // Kinsta staging and premium environments.
		'/^(dev|test)-[a-z0-9-]+\.pantheonsite\.io$/',      // Pantheon dev and test (live- is production).
		'/^staging-[a-z0-9]{4}-[a-z0-9-]+\.wpcomstaging\.com$/', // WordPress.com staging copies.
		// staging., SiteGround staging1., prelaunch., dev. and qa. subdomains. At least two
		// more labels are required, so a whole domain such as dev.to, qa.com or dev.co.uk never matches.
		'/^(staging[0-9]*|prelaunch|dev|qa)\.(?!(co|com|org|net|gov|edu|ac)\.[a-z]{2}$)[a-z0-9-]+\.[a-z0-9.-]+$/',
		'/\.instawp\.(xyz|link|co)$/',                      // InstaWP sandboxes.
		'/\.(local|test)$/',                                // Local development.
		'/^localhost$/',
		'/^127\./',                                         // Loopback.
	);

	/**
	 * Filters the host patterns treated as staging.
	 *
	 * @param string[] $patterns PCRE patterns matched against the lowercase host.
	 */
	return (array) apply_filters( 'agency_toolkit_staging_host_patterns', $patterns );
}

/**
 * Host patterns for a host's temporary or platform address. Unlaunched production
 * sites use these as well, so a match means "not the live site", not "staging".
 *
 * @return string[] PCRE patterns, matched against a lowercase host without port.
 */
function inspry_toolkit_temporary_host_patterns() {
	$patterns = array(
		'/\.mystagingwebsite\.com$/',       // Pressable (new sites start here too).
		'/\.wpengine(powered)?\.com$/',     // WP Engine, every environment.
		'/\.servebolt\.cloud$/',            // Servebolt internal address, every environment.
		'/\.cloudwaysapps\.com$/',          // Cloudways.
		'/\.onrocket\.site$/',              // Rocket.net default address.
		'/\.wpdns\.site$/',                 // Rocket.net platform address.
		'/\.kinsta\.cloud$/',               // Kinsta temporary address.
		'/\.myftpupload\.com$/',            // GoDaddy Managed WordPress.
		'/\.(flywheelsites\.com|mysites\.io|flywheelstaging\.com)$/', // Flywheel.
		'/\.sg-host\.com$/',                // SiteGround temporary domain.
		'/\.hostingersite\.com$/',          // Hostinger temporary domain.
		'/\.nxcli\.(net|io)$/',             // Nexcess.
		'/\.dream\.press$/',                // DreamPress.
		'/\.wpcomstaging\.com$/',           // WordPress.com.
		'/\.pantheonsite\.io$/',            // Pantheon live- address.
	);

	/**
	 * Filters the host patterns treated as a temporary (not yet live) address.
	 *
	 * @param string[] $patterns PCRE patterns matched against the lowercase host.
	 */
	return (array) apply_filters( 'agency_toolkit_temporary_host_patterns', $patterns );
}

/**
 * Normalize a URL or bare host to a lowercase host without port or trailing dot.
 *
 * @param string $value URL or host.
 * @return string Host, or '' when none can be read.
 */
function inspry_toolkit_staging_normalize_host( $value ) {
	$value = strtolower( trim( (string) $value ) );

	if ( '' === $value ) {
		return '';
	}

	if ( false === strpos( $value, '://' ) ) {
		$value = 'http://' . $value;
	}

	$host = wp_parse_url( $value, PHP_URL_HOST );

	return is_string( $host ) ? rtrim( $host, '.' ) : '';
}

/**
 * Split a comma, space or newline separated list of addresses into hosts.
 *
 * @param mixed $value Stored setting value.
 * @return string[] Unique non-empty hosts.
 */
function inspry_toolkit_staging_host_list( $value ) {
	if ( is_array( $value ) ) {
		$value = implode( ',', array_filter( $value, 'is_scalar' ) );
	}

	if ( ! is_scalar( $value ) ) {
		return array();
	}

	$hosts = array();

	foreach ( preg_split( '/[\s,]+/', (string) $value ) as $item ) {
		$host = inspry_toolkit_staging_normalize_host( $item );
		if ( '' !== $host ) {
			$hosts[] = $host;
		}
	}

	return array_values( array_unique( $hosts ) );
}

/**
 * Whether two hosts are the same site, treating a leading "www." as equal.
 *
 * @param string $a Host.
 * @param string $b Host.
 * @return bool
 */
function inspry_toolkit_staging_same_host( $a, $b ) {
	$strip = static function ( $host ) {
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	};

	return '' !== $a && $strip( $a ) === $strip( $b );
}

/**
 * Whether a host matches any pattern in a list.
 *
 * @param string   $host     Lowercase host.
 * @param string[] $patterns PCRE patterns.
 * @return string The matching pattern, or '' when none matches.
 */
function inspry_toolkit_staging_match( $host, $patterns ) {
	foreach ( $patterns as $pattern ) {
		if ( is_string( $pattern ) && '' !== $pattern && @preg_match( $pattern, $host ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a bad filtered pattern must not break the site.
			return $pattern;
		}
	}

	return '';
}

/**
 * Classify a host. Pure function of its inputs, so it can be tested without WordPress.
 *
 * @param string   $host             Lowercase host of home_url.
 * @param string   $environment_type Result of wp_get_environment_type().
 * @param string[] $live_hosts       Hosts from the "Live site domain" setting.
 * @param string[] $marked_hosts     Hosts from the "Addresses marked as staging" setting.
 * @param string[] $staging_patterns Staging host patterns.
 * @param string[] $temp_patterns    Temporary host patterns.
 * @return array{state: string, reason: string, host: string}
 */
function inspry_toolkit_staging_classify( $host, $environment_type, $live_hosts, $marked_hosts, $staging_patterns, $temp_patterns ) {
	if ( '' === $host ) {
		return array( 'state' => 'production', 'reason' => 'No site address could be read.', 'host' => '' );
	}

	foreach ( $live_hosts as $live_host ) {
		if ( inspry_toolkit_staging_same_host( $host, $live_host ) ) {
			return array( 'state' => 'production', 'reason' => 'The site address matches the Live site domain setting.', 'host' => $host );
		}
	}

	if ( in_array( $environment_type, array( 'staging', 'development', 'local' ), true ) ) {
		return array( 'state' => 'staging', 'reason' => 'WordPress environment type is "' . $environment_type . '".', 'host' => $host );
	}

	foreach ( $marked_hosts as $marked_host ) {
		if ( $marked_host === $host ) {
			return array( 'state' => 'staging', 'reason' => 'The site address is marked as staging in the Inspry Toolkit settings.', 'host' => $host );
		}
	}

	$pattern = inspry_toolkit_staging_match( $host, $staging_patterns );
	if ( '' !== $pattern ) {
		return array( 'state' => 'staging', 'reason' => 'The site address matches the staging pattern ' . $pattern . '.', 'host' => $host );
	}

	$pattern = inspry_toolkit_staging_match( $host, $temp_patterns );
	if ( '' !== $pattern ) {
		return array( 'state' => 'temporary', 'reason' => 'The site address is a host temporary address (' . $pattern . ').', 'host' => $host );
	}

	return array( 'state' => 'production', 'reason' => 'No staging signal found.', 'host' => $host );
}

/**
 * This site's staging state, worked out once per request.
 *
 * @param bool $refresh Recompute instead of using the cached answer.
 * @return array{state: string, reason: string, host: string}
 */
function inspry_toolkit_staging_detect( $refresh = false ) {
	static $results = array();

	// Keyed by site so a multisite loop with switch_to_blog() gets each site's own answer.
	$blog_id = function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : 0;

	if ( isset( $results[ $blog_id ] ) && ! $refresh ) {
		return $results[ $blog_id ];
	}

	$environment_type = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';

	$results[ $blog_id ] = inspry_toolkit_staging_classify(
		inspry_toolkit_staging_normalize_host( home_url() ),
		$environment_type,
		inspry_toolkit_staging_host_list( get_option( 'inspry_toolkit_staging_protection_live_domain', '' ) ),
		inspry_toolkit_staging_host_list( get_option( 'inspry_toolkit_staging_protection_marked_hosts', '' ) ),
		inspry_toolkit_staging_host_patterns(),
		inspry_toolkit_temporary_host_patterns()
	);

	return $results[ $blog_id ];
}

/**
 * Whether this site is a staging or development copy.
 *
 * @return bool
 */
function inspry_toolkit_is_staging() {
	$detected = inspry_toolkit_staging_detect();
	return 'staging' === $detected['state'];
}

/**
 * Whether this site is not the live site: a staging copy or a temporary address.
 *
 * @return bool
 */
function inspry_toolkit_is_not_live() {
	$detected = inspry_toolkit_staging_detect();
	return 'production' !== $detected['state'];
}
