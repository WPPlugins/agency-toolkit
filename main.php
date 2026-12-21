<?php
/*
Plugin Name: Inspry Toolkit
Plugin URI: https://wordpress.org/plugins/agency-toolkit/
Description: Security hardening, admin clean-up, notifications and maintenance settings for WordPress sites, built and used by Inspry.
Version: 1.0.48
Requires at least: 5.7
Requires PHP: 7.2
Author: Inspry
Author URI: https://www.inspry.com/
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: agency-toolkit
*/

// Standard WP check if direct
defined( 'ABSPATH' ) || exit;

// Register activation hook
register_activation_hook( __FILE__, 'inspry_toolkit_activation' );

function inspry_toolkit_activation() {
	// Set transient
	set_transient( 'inspry_toolkit_activation_notification', true, 5 );
}

// Clear our scheduled events and .htaccess rules on deactivation so nothing is left behind
register_deactivation_hook( __FILE__, 'inspry_toolkit_deactivation' );

function inspry_toolkit_deactivation() {
	wp_clear_scheduled_hook( 'cron_called' );
	wp_clear_scheduled_hook( 'check_gateway_test_mode_event' );
	wp_clear_scheduled_hook( 'inspry_toolkit_cron_heartbeat' );
	inspry_toolkit_htaccess_remove_rules();
}

// Add the activation notificaton
add_action( 'admin_notices', 'inspry_toolkit_activation_notification_notice' );

function inspry_toolkit_activation_notification_notice() {
	// Check for transient
	if ( get_transient( 'inspry_toolkit_activation_notification' ) ) {
		// Transient available, we can delete it now
		delete_transient( 'inspry_toolkit_activation_notification' );
		// Display notification
		?>
		<div class="notice notice-success is-dismissible">
			<p style="font-weight: bold;">Inspry Toolkit Activated</p>
			<p>Inspry Toolkit has been activated. You may visit your options page <strong><a href="
			<?php
			echo esc_url(
				get_admin_url()
			);
			?>
			admin.php?page=inspry-agency-toolkit">here</a></strong>.</p>
		</div>
		<?php
	}
}

// Include the rescue page file
require plugin_dir_path( __FILE__ ) . 'rescue_feature.php';

// Include Common Funcitons
require plugin_dir_path( __FILE__ ) . 'common_functions.php';

// Privacy export/erase for the users summary; always loaded, the data outlives the setting
require plugin_dir_path( __FILE__ ) . 'privacy.php';

// Include the options page file
require plugin_dir_path( __FILE__ ) . 'options.php';
// One description of every setting; read by the registration, the export/import and the REST route
require plugin_dir_path( __FILE__ ) . 'settings-schema.php';
require plugin_dir_path( __FILE__ ) . 'html/header.php';
require plugin_dir_path( __FILE__ ) . 'html/general.php';
require plugin_dir_path( __FILE__ ) . 'html/performance.php';
require plugin_dir_path( __FILE__ ) . 'html/security.php';
require plugin_dir_path( __FILE__ ) . 'html/email_notifications.php';
require plugin_dir_path( __FILE__ ) . 'html/faqs.php';
require plugin_dir_path( __FILE__ ) . 'html/tools.php';

require plugin_dir_path( __FILE__ ) . 'tools.php';

// The settings REST route; always loaded (the loop below includes only enabled features)
require plugin_dir_path( __FILE__ ) . 'functions/settings-rest.php';

// Staging detection; always loaded so every feature and the WP-CLI command get the same answer
require plugin_dir_path( __FILE__ ) . 'functions/staging-detection.php';
require plugin_dir_path( __FILE__ ) . 'functions/staging-cli.php';

// What AI readiness would publish; always loaded for the REST route's preview. It registers
// nothing on the front end: the hooks that publish are in ai-readiness.php, loaded below when on
require plugin_dir_path( __FILE__ ) . 'functions/ai-readiness-core.php';

// When WP-Cron last ran and whether outgoing email fails; always loaded, because the
// mail counters must see every request that sends email, not only REST calls
require plugin_dir_path( __FILE__ ) . 'functions/site-health.php';

$plugin_data    = get_file_data( __FILE__, array( 'Version' => 'Version' ), false );
$plugin_version = $plugin_data['Version'];
define( 'INSPRY_TOOLKIT_CURRENT_VERSION', $plugin_version );

/**
 * Turn the backend users summary on by default, once.
 *
 * It shipped off by default in 1.0.35, and the settings form stores an empty
 * value for every unticked box, so a stored "off" almost always means only
 * that the form was saved. (The exception, a site that switched it on and off
 * again before 1.0.36, is accepted.) The first load of 1.0.36 (or of a new
 * install) therefore switches it on and records that it did. From then on the
 * checkbox is the only authority: a site that unticks it stays off, through
 * this and every later update.
 *
 * To keep a site off before it updates, store an explicit 0 first
 * (wp option update inspry_toolkit_users_summary 0) and do not save the
 * toolkit settings form until 1.0.36 is installed: the form stores an empty
 * value for an unticked box, never 0, so saving it would replace the 0.
 *
 * @return void
 */
function inspry_toolkit_apply_users_summary_default() {
	// No options table yet while WordPress itself is being installed.
	if ( function_exists( 'wp_installing' ) && wp_installing() ) {
		return;
	}

	if ( get_option( 'inspry_toolkit_users_summary_default_applied' ) ) {
		return;
	}

	$current  = get_option( 'inspry_toolkit_users_summary' );
	$declined = ( 0 === $current || '0' === $current );

	if ( ! $declined && 1 != $current ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- stored as "1" or 1.
		update_option( 'inspry_toolkit_users_summary', 1 );
	}

	update_option( 'inspry_toolkit_users_summary_default_applied', 1 );
}

// Before the loop below, so the summary loads on this same request.
inspry_toolkit_apply_users_summary_default();

/**
 * Turn staging protection on by default, once, and carry over the old
 * environment indicator's host name.
 *
 * Same pattern as the users summary above: the first load of 1.0.45 (or a new
 * install) switches it on and records that it did; from then on the checkbox is
 * the only authority. An explicit 0 stored before updating keeps it off.
 *
 * The old "Development Host Name" is carried over into "Addresses marked as
 * staging" only when that address itself looks like a staging or temporary
 * address. A site that typed its own live domain there (seen in the fleet) would
 * otherwise mark its live site as staging. The old settings are then deleted.
 *
 * @return void
 */
function inspry_toolkit_apply_staging_protection_default() {
	if ( function_exists( 'wp_installing' ) && wp_installing() ) {
		return;
	}

	if ( get_option( 'inspry_toolkit_staging_protection_default_applied' ) ) {
		return;
	}

	$current  = get_option( 'inspry_toolkit_staging_protection' );
	$declined = ( 0 === $current || '0' === $current );

	if ( ! $declined && 1 != $current ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- stored as "1" or 1.
		update_option( 'inspry_toolkit_staging_protection', 1 );
	}

	$old_value = (string) get_option( 'inspry_toolkit_development_environment_host_name', '' );
	// The old field accepted wildcards (*.example.com); those cannot become an exact address.
	$old_host  = false === strpos( $old_value, '*' ) ? inspry_toolkit_staging_normalize_host( $old_value ) : '';

	if ( '' !== $old_host ) {
		$looks = inspry_toolkit_staging_classify(
			$old_host,
			'production',
			array(),
			array(),
			inspry_toolkit_staging_host_patterns(),
			inspry_toolkit_temporary_host_patterns()
		);

		if ( 'production' !== $looks['state'] ) {
			$marked = inspry_toolkit_staging_host_list( get_option( 'inspry_toolkit_staging_protection_marked_hosts', '' ) );
			if ( ! in_array( $old_host, $marked, true ) ) {
				$marked[] = $old_host;
				update_option( 'inspry_toolkit_staging_protection_marked_hosts', implode( ', ', $marked ) );
			}
		}
	}

	update_option( 'inspry_toolkit_staging_protection_default_applied', 1 );

	// The environment indicator's settings are no longer used by anything.
	delete_option( 'inspry_toolkit_manage_environment_indicator' );
	delete_option( 'inspry_toolkit_development_environment_host_name' );
	delete_option( 'inspry_toolkit_development_environment_user_list' );
	delete_option( 'inspry_toolkit_manage_development_environment_banner_color' );
}

inspry_toolkit_apply_staging_protection_default();

$toolkit_all_options = array_merge(
	$toolkit_options,
	$toolkit_security_options,
	$toolkit_performance_options,
	$toolkit_email_notification_options
);

// Loop through options and enable what is enabled
foreach ( $toolkit_all_options as $option ) {

	// Check if the option is enabled
	if ( get_option( 'inspry_toolkit_' . $option['name'] ) == 1 ) {
		// Exclude limit admins file since there is none
		if ( $option['name'] != 'limit_admins' ) {
			// Include the file that option is located in. Filenames follow the
			// WordPress standard of hyphens as word separators; files not yet
			// renamed still use the option name verbatim, so fall back to that.
			$option_file = plugin_dir_path( __FILE__ ) . 'functions/' .
				str_replace( '_', '-', $option['name'] ) . '.php';

			if ( ! file_exists( $option_file ) ) {
				$option_file = plugin_dir_path( __FILE__ ) . 'functions/' .
					$option['name'] . '.php';
			}

			include $option_file;
		}
	} else {
		// Check for hard-coded options that we need to disable.
		//
		// NOTE: unlike the option-driven include above, these three paths are
		// hard-coded, so the hyphen/underscore fallback does NOT cover them.
		// When these files are renamed to the WordPress convention, update the
		// literals here in the same commit or the disable behaviour silently
		// stops loading.
		if ( $option['name'] == 'secure_wpconfig' ) {
			// Include the disable function file
			include plugin_dir_path( __FILE__ ) .
				'functions/disable_secure_wpconfig.php';
		}
		if ( $option['name'] == 'stop_user_enumeration' ) {
			// Include the disable function file
			include plugin_dir_path( __FILE__ ) .
				'functions/disable_stop_user_enumeration.php';
		}
		if ( $option['name'] == 'disable_admin_notice' ) {
			// Include the disable function file
			include plugin_dir_path( __FILE__ ) .
				'functions/disable_override_admin_notices.php';
		}
		// The test mode check schedules a 5-minute event; drop it once the check is off.
		if ( $option['name'] == 'payments_test_mode_check' && wp_next_scheduled( 'check_gateway_test_mode_event' ) ) {
			wp_clear_scheduled_hook( 'check_gateway_test_mode_event' );
		}
	}
}
