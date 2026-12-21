<?php
/**
 * Site health for the agency's monitoring: whether WP-Cron still runs, and
 * whether outgoing email is failing.
 *
 * Two failures went unnoticed on client sites in 2026: WP-Cron that had not
 * run for five months (the host's runner stopped reaching the site), and every
 * outgoing email failing after a key change. Neither shows on the front end.
 *
 * Cron: the plugin schedules one hourly heartbeat event that only records the
 * time it ran. Whichever runner executes events (wp-cron.php, WP-CLI, a host's
 * system cron), a working cron runs it within the hour. The monitor grades the
 * age of that stamp, never the backlog: on a site that only runs cron when
 * visited, the monitor's own nightly request would otherwise always find a
 * day-old backlog. A wp-cron.php request alone is not a run (it may time out
 * before reaching any event), so it does not stamp.
 *
 * Mail: when FluentSMTP is active, its own email log. FluentSMTP writes every
 * failed send to its log even with logging off, and with a failure logged it
 * fires wp_mail_succeeded instead of wp_mail_failed, so its hooks cannot be
 * trusted. Sent emails are only in the log with logging on, so the sent count
 * is reported only then. Without FluentSMTP (or with FLUENTMAIL_LOG_OFF, when
 * FluentSMTP does throw on failure), WordPress's mail hooks, kept as three
 * numbers in one option (wp_mail_succeeded needs WordPress 5.9).
 *
 * The REST route reports counts and timestamps only: no address, subject or
 * body, and hook names are reduced to a safe character set.
 *
 * @package Agency_Toolkit
 */

// Standard WP check if direct.
defined( 'ABSPATH' ) || exit;

/** Hook of the heartbeat event. */
const INSPRY_TOOLKIT_CRON_HEARTBEAT = 'inspry_toolkit_cron_heartbeat';

/** Seconds between stamps of the last cron run, so busy sites do not write on every run. */
const INSPRY_TOOLKIT_CRON_STAMP_EVERY = 300;

/** Seconds between success writes of the mail counters, for the same reason. */
const INSPRY_TOOLKIT_MAIL_STAMP_EVERY = 300;

/** Hours of FluentSMTP log the route counts. */
const INSPRY_TOOLKIT_MAIL_WINDOW_HOURS = 48;

/**
 * Record when health observation started, once.
 *
 * add_option() refuses to overwrite, so two first requests cannot move it.
 *
 * @return void
 */
function inspry_toolkit_site_health_mark_since() {
	// Autoloaded: it is read on every request, and it is one integer.
	if ( ! get_option( 'inspry_toolkit_health_since' ) ) {
		add_option( 'inspry_toolkit_health_since', time() );
	}
}

/**
 * Stamp the last cron run, at most once per INSPRY_TOOLKIT_CRON_STAMP_EVERY.
 *
 * @param int|null $now Current time; for tests.
 * @return bool Whether a new stamp was written.
 */
function inspry_toolkit_site_health_stamp_cron( $now = null ) {
	$now  = null === $now ? time() : (int) $now;
	$last = (int) get_option( 'inspry_toolkit_cron_last_ran', 0 );
	if ( $last > 0 && $now - $last < INSPRY_TOOLKIT_CRON_STAMP_EVERY && $now >= $last ) {
		return false;
	}
	update_option( 'inspry_toolkit_cron_last_ran', $now, false );
	return true;
}

add_action( 'init', 'inspry_toolkit_site_health_init', 1 );

/**
 * On every request: note when observation started and keep the heartbeat
 * scheduled. Two first requests at the same moment can each schedule one; a
 * second hourly heartbeat only stamps the same option, so it is left alone.
 *
 * @return void
 */
function inspry_toolkit_site_health_init() {
	if ( function_exists( 'wp_installing' ) && wp_installing() ) {
		return;
	}

	inspry_toolkit_site_health_mark_since();

	if ( ! wp_next_scheduled( INSPRY_TOOLKIT_CRON_HEARTBEAT ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', INSPRY_TOOLKIT_CRON_HEARTBEAT );
	}
}

add_action( INSPRY_TOOLKIT_CRON_HEARTBEAT, 'inspry_toolkit_site_health_stamp_cron' );

/**
 * The mail counters, with every key present.
 *
 * @return array{since:int,last_success:int,last_failure:int,consecutive_failures:int}
 */
function inspry_toolkit_site_health_mail_counters() {
	$stored = get_option( 'inspry_toolkit_mail_health' );
	$stored = is_array( $stored ) ? $stored : array();
	return array(
		'since'                => isset( $stored['since'] ) ? (int) $stored['since'] : 0,
		'last_success'         => isset( $stored['last_success'] ) ? (int) $stored['last_success'] : 0,
		'last_failure'         => isset( $stored['last_failure'] ) ? (int) $stored['last_failure'] : 0,
		'consecutive_failures' => isset( $stored['consecutive_failures'] ) ? max( 0, (int) $stored['consecutive_failures'] ) : 0,
	);
}

/**
 * Save the mail counters, starting the count on first use.
 *
 * @param array $counters Counters from inspry_toolkit_site_health_mail_counters().
 * @param int   $now      Current time.
 * @return void
 */
function inspry_toolkit_site_health_mail_save( $counters, $now ) {
	if ( $counters['since'] <= 0 ) {
		$counters['since'] = $now;
	}
	update_option( 'inspry_toolkit_mail_health', $counters, false );
}

add_action( 'wp_mail_succeeded', 'inspry_toolkit_site_health_mail_succeeded' );

/**
 * Count a sent email. Writes only to clear a failure run or once per
 * INSPRY_TOOLKIT_MAIL_STAMP_EVERY, so a bulk send does not write per email.
 *
 * @param mixed    $mail_data Unused; WordPress passes the email's data.
 * @param int|null $now       Current time; for tests.
 * @return void
 */
function inspry_toolkit_site_health_mail_succeeded( $mail_data = null, $now = null ) {
	unset( $mail_data );
	if ( 'log' === inspry_toolkit_site_health_fluent_state() ) {
		return; // FluentSMTP's log is the source there, and this hook fires for failures too.
	}
	$now = null === $now ? time() : (int) $now;
	$c   = inspry_toolkit_site_health_mail_counters();
	if ( 0 === $c['consecutive_failures'] && $c['last_success'] > 0 && $now - $c['last_success'] < INSPRY_TOOLKIT_MAIL_STAMP_EVERY && $now >= $c['last_success'] ) {
		return;
	}
	$c['last_success']         = $now;
	$c['consecutive_failures'] = 0;
	inspry_toolkit_site_health_mail_save( $c, $now );
}

add_action( 'wp_mail_failed', 'inspry_toolkit_site_health_mail_failed' );

/**
 * Count a failed email. Every failure is written until a run reaches 10; after
 * that at most once per INSPRY_TOOLKIT_MAIL_STAMP_EVERY, so a bulk send that
 * fails does not write per email.
 *
 * @param mixed    $error Unused; WordPress passes a WP_Error.
 * @param int|null $now   Current time; for tests.
 * @return void
 */
function inspry_toolkit_site_health_mail_failed( $error = null, $now = null ) {
	unset( $error );
	if ( 'log' === inspry_toolkit_site_health_fluent_state() ) {
		return;
	}
	$now = null === $now ? time() : (int) $now;
	$c   = inspry_toolkit_site_health_mail_counters();
	if ( $c['consecutive_failures'] >= 10 && $now >= $c['last_failure'] && $now - $c['last_failure'] < INSPRY_TOOLKIT_MAIL_STAMP_EVERY ) {
		return;
	}
	++$c['consecutive_failures'];
	$c['last_failure'] = $now;
	inspry_toolkit_site_health_mail_save( $c, $now );
}

/**
 * Reduce a hook name to a safe, short label.
 *
 * @param mixed $hook Hook name from the cron array.
 * @return string|null
 */
function inspry_toolkit_site_health_hook_label( $hook ) {
	if ( ! is_string( $hook ) ) {
		return null;
	}
	$label = substr( preg_replace( '/[^A-Za-z0-9_.\-]/', '', $hook ), 0, 80 );
	return '' === $label ? null : $label;
}

/**
 * Summarise WP-Cron.
 *
 * @param array    $cron      The cron array, as _get_cron_array() returns it.
 * @param int      $now       Current time.
 * @param int|null $last_ran  Last recorded cron run, or null.
 * @param int|null $since     When observation started, or null.
 * @return array
 */
function inspry_toolkit_site_health_cron_summary( $cron, $now, $last_ran, $since ) {
	$events        = 0;
	$overdue       = 0;
	$oldest        = null;
	$oldest_hook   = null;
	$overdue_after = 15 * MINUTE_IN_SECONDS;

	foreach ( is_array( $cron ) ? $cron : array() as $timestamp => $hooks ) {
		if ( ! is_numeric( $timestamp ) || ! is_array( $hooks ) ) {
			continue;
		}
		foreach ( $hooks as $hook => $instances ) {
			$n       = is_array( $instances ) ? count( $instances ) : 0;
			$events += $n;
			if ( $n > 0 && (int) $timestamp < $now - $overdue_after ) {
				$overdue += $n;
				if ( null === $oldest || (int) $timestamp < $oldest ) {
					$oldest      = (int) $timestamp;
					$oldest_hook = $hook;
				}
			}
		}
	}

	return array(
		'disable_wp_cron'     => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
		'alternate_wp_cron'   => defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON,
		'last_ran'            => $last_ran > 0 ? (int) $last_ran : null,
		'observing_since'     => $since > 0 ? (int) $since : null,
		'events'              => $events,
		'overdue'             => $overdue,
		'oldest_overdue_age'  => null === $oldest ? null : max( 0, $now - $oldest ),
		'oldest_overdue_hook' => null === $oldest ? null : inspry_toolkit_site_health_hook_label( $oldest_hook ),
	);
}

/**
 * How FluentSMTP handles mail here.
 *
 * @return string|null 'log' when FluentSMTP is active and logs failed sends (its
 *                     default, logging setting on or off); 'off' when
 *                     FLUENTMAIL_LOG_OFF stops all logging (it then throws on
 *                     failure, so the WordPress hooks are reliable); null when
 *                     FluentSMTP is not active.
 */
function inspry_toolkit_site_health_fluent_state() {
	if ( ! function_exists( 'fluentMailEncryptDecrypt' ) ) {
		return null;
	}
	return ( defined( 'FLUENTMAIL_LOG_OFF' ) && FLUENTMAIL_LOG_OFF ) ? 'off' : 'log';
}

/**
 * Whether FluentSMTP also logs sent email (its "log emails" setting).
 *
 * @return bool
 */
function inspry_toolkit_site_health_fluent_logs_sent() {
	$settings = get_option( 'fluentmail-settings' );
	return is_array( $settings ) && isset( $settings['misc']['log_emails'] ) && 'yes' === $settings['misc']['log_emails'];
}

/**
 * FluentSMTP's email log table.
 *
 * @return string|false Table name, or false when it is missing.
 */
function inspry_toolkit_site_health_fluent_log_table() {
	global $wpdb;

	$prefix = defined( 'FLUENT_MAIL_DB_PREFIX' ) ? FLUENT_MAIL_DB_PREFIX : 'fsmpt_';
	$table  = $wpdb->prefix . $prefix . 'email_logs';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- existence check of another plugin's table.
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	return $found === $table ? $table : false;
}

/**
 * Summarise outgoing mail.
 *
 * @param int $now Current time.
 * @return array
 */
function inspry_toolkit_site_health_mail_summary( $now ) {
	global $wpdb, $wp_version;

	$out = array(
		'source'               => null,
		'window_hours'         => INSPRY_TOOLKIT_MAIL_WINDOW_HOURS,
		'sent'                 => null,
		'failed'               => null,
		'last_sent'            => null,
		'last_failed'          => null,
		'consecutive_failures' => null,
		'since'                => null,
	);

	if ( 'log' === inspry_toolkit_site_health_fluent_state() ) {
		$table = inspry_toolkit_site_health_fluent_log_table();
		if ( false === $table ) {
			return $out; // FluentSMTP logs but its table is gone: its hooks cannot be trusted either.
		}
		$logs_sent = inspry_toolkit_site_health_fluent_logs_sent();
		// FluentSMTP writes created_at in the site's time zone.
		$from = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $now - INSPRY_TOOLKIT_MAIL_WINDOW_HOURS * HOUR_IN_SECONDS ) );
		// Counts from another plugin's log, served by its (created_at, status) index. The table
		// name comes from $wpdb->prefix and a constant, never from input; %i needs WordPress 6.2.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n, MAX(created_at) AS latest FROM `' . esc_sql( $table ) . '` WHERE created_at >= %s GROUP BY status', $from ) );

		$sent        = 0;
		$failed      = 0;
		$last_sent   = null;
		$last_failed = null;
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$latest = $row->latest ? strtotime( get_gmt_from_date( $row->latest ) . ' UTC' ) : false;
			if ( 'failed' === $row->status ) {
				$failed     += (int) $row->n;
				$last_failed = false === $latest ? $last_failed : max( (int) $last_failed, $latest );
			} elseif ( in_array( $row->status, array( 'sent', 'resent' ), true ) ) {
				$sent     += (int) $row->n;
				$last_sent = false === $latest ? $last_sent : max( (int) $last_sent, $latest );
			}
		}

		$out['source']      = 'fluent-smtp-log';
		$out['failed']      = $failed;
		$out['last_failed'] = $last_failed;
		// Sent mail is only logged with the setting on; otherwise "0 sent" would be a lie.
		$out['sent']      = $logs_sent ? $sent : null;
		$out['last_sent'] = $logs_sent ? $last_sent : null;
		return $out;
	}

	if ( version_compare( (string) $wp_version, '5.9', '<' ) ) {
		return $out; // No wp_mail_succeeded: failures would count, sends would not.
	}

	$c                           = inspry_toolkit_site_health_mail_counters();
	$out['source']               = 'hooks';
	$out['last_sent']            = $c['last_success'] > 0 ? $c['last_success'] : null;
	$out['last_failed']          = $c['last_failure'] > 0 ? $c['last_failure'] : null;
	$out['consecutive_failures'] = $c['consecutive_failures'];
	$out['since']                = $c['since'] > 0 ? $c['since'] : (int) get_option( 'inspry_toolkit_health_since', 0 );
	if ( $out['since'] <= 0 ) {
		$out['since'] = null;
	}
	return $out;
}

/**
 * Build the whole report.
 *
 * @return array
 */
function inspry_toolkit_site_health_build() {
	$now   = time();
	$since = (int) get_option( 'inspry_toolkit_health_since', 0 );

	return array(
		'version' => defined( 'INSPRY_TOOLKIT_CURRENT_VERSION' ) ? INSPRY_TOOLKIT_CURRENT_VERSION : null,
		'now'     => $now,
		'staging' => function_exists( 'inspry_toolkit_is_not_live' ) ? (bool) inspry_toolkit_is_not_live() : null,
		'cron'    => inspry_toolkit_site_health_cron_summary(
			_get_cron_array(),
			$now,
			(int) get_option( 'inspry_toolkit_cron_last_ran', 0 ),
			$since
		),
		'mail'    => inspry_toolkit_site_health_mail_summary( $now ),
	);
}

add_action( 'rest_api_init', 'inspry_toolkit_site_health_register_route' );

/**
 * Register the route.
 *
 * @return void
 */
function inspry_toolkit_site_health_register_route() {
	register_rest_route(
		'agency-toolkit/v1',
		'/site-health',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'inspry_toolkit_site_health_rest',
			'permission_callback' => 'inspry_toolkit_site_health_rest_permission',
		)
	);
}

/**
 * Restrict the report to administrators.
 *
 * @return bool
 */
function inspry_toolkit_site_health_rest_permission() {
	return current_user_can( 'manage_options' );
}

/**
 * Serve the report, never from a cache.
 *
 * @return WP_REST_Response
 */
function inspry_toolkit_site_health_rest() {
	$response = rest_ensure_response( inspry_toolkit_site_health_build() );

	// wp_get_nocache_headers() marks Last-Modified as false ("unset"), which must not be sent.
	foreach ( wp_get_nocache_headers() as $name => $value ) {
		if ( false === $value ) {
			continue;
		}
		$response->header( $name, $value );
	}

	return $response;
}
