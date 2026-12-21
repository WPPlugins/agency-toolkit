<?php
// Standard WP check if direct
defined( 'ABSPATH' ) || exit;


// get wp-config.php file path
function inspry_get_wp_config() {

    $config_path = '';

    if ( file_exists( ABSPATH . 'wp-config.php' ) ) {
        /** The config file resides in ABSPATH */
        $config_path  = ABSPATH . 'wp-config.php';
    } elseif ( @file_exists( dirname( ABSPATH ) . '/wp-config.php' ) && ! @file_exists( dirname( ABSPATH ) . '/wp-settings.php' ) ) {
        /** The config file resides one level above ABSPATH but is not part of another installation */
        $config_path  =  dirname( ABSPATH ) . '/wp-config.php';
    }

    // if writeable
    if (!empty($config_path)) {
        return $config_path;
    }

    // return empty if no path found
    return ;
}


// Write code to wp-config.php file
function inspry_write_wp_config($file, $contents) {

    //Cannot save the config file with empty contents.
    if ( ! trim( $contents ) ) {
       return false;
    }

    $result = file_put_contents( $file, $contents, LOCK_EX );

    //Failed to update the config file.
    if ( false === $result ) {
        return false;
    }
    return true;
}

/**
 * Whether .htaccess rules take effect on this server.
 *
 * Only Apache and LiteSpeed read .htaccess; WordPress sets $is_apache for both.
 * On nginx hosts (Pressable, BigScoots) and under WP-CLI it is false, and a
 * rule written there would do nothing.
 *
 * @return bool
 */
function inspry_toolkit_htaccess_applies() {
	global $is_apache;
	return ! empty( $is_apache );
}

/**
 * The site's .htaccess contents, or an empty string when there is none.
 *
 * @return string
 */
function inspry_toolkit_htaccess_read() {
	$path = ABSPATH . '.htaccess';
	if ( ! is_readable( $path ) ) {
		return '';
	}
	$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
	return false === $contents ? '' : $contents;
}

/**
 * Append a rule to the site's .htaccess, creating the file if needed.
 *
 * @param string $rule Text to append.
 * @return bool Whether the rule was written.
 */
function inspry_toolkit_htaccess_append( $rule ) {
	$path = ABSPATH . '.htaccess';
	if ( file_exists( $path ) ) {
		// A file that can be written but not read cannot be checked for the rule,
		// so every request would append it again. Refuse; the caller shows the
		// permissions error.
		$writable = is_readable( $path ) && is_writable( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- local file.
	} else {
		$writable = is_writable( ABSPATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- local file.
	}
	if ( ! $writable ) {
		return false;
	}
	// LOCK_EX: two requests appending at once must not interleave their rules.
	return false !== file_put_contents( $path, $rule, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- local file.
}

/**
 * Remove a toolkit rule block from the site's .htaccess.
 *
 * Matches by pattern, not exact text: the blocks have been written in more than
 * one form (the wp-config rule's syntax, the site URL inside the enumeration
 * rule), and an exact-text match that misses leaves the rule behind forever.
 * Writes only when something was removed.
 *
 * @param string $pattern PCRE pattern for the whole block.
 * @return bool Whether the file was changed.
 */
function inspry_toolkit_htaccess_remove( $pattern ) {
	$path     = ABSPATH . '.htaccess';
	$contents = inspry_toolkit_htaccess_read();
	if ( '' === $contents ) {
		return false;
	}
	$updated = preg_replace( $pattern, '', $contents );
	if ( null === $updated || $updated === $contents || ! is_writable( $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- local file.
		return false;
	}
	return false !== file_put_contents( $path, $updated, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- local file.
}

/*
 * The two toolkit rule blocks. Each pattern matches ONLY the lines this plugin
 * writes, in every form it has written them since 1.0.1, plus exactly the
 * newlines it put in front of the block (one for the wp-config rule, two for
 * the user enumeration rule). Removing more would take the file's own last
 * newline with it; removing less leaves blank lines behind on every on/off
 * cycle. A looser "marker to the next closing tag" match could delete the
 * site's own rules from a hand-edited file, so a block that does not match is
 * left alone.
 */

/**
 * Remove the Secure wp-config rule from .htaccess.
 *
 * @return bool Whether the file was changed.
 */
function inspry_toolkit_htaccess_remove_config_rule() {
	return inspry_toolkit_htaccess_remove(
		'/\R?# AGENCY TOOLKIT - SECURE WP CONFIG\R<files wp-config\.php>\R'
		. '(?:(?:<IfModule !?mod_authz_core\.c>|<\/IfModule>|Require all denied|order allow,deny|deny from all)\h*\R)+'
		. '<\/files>/i'
	);
}

/**
 * Remove the Stop User Enumeration rule from .htaccess, whatever site URL it
 * was written with (an exact-text match stopped matching after an http to
 * https change, and the rule then stayed with the setting off).
 *
 * @return bool Whether the file was changed.
 */
function inspry_toolkit_htaccess_remove_user_enum_rule() {
	return inspry_toolkit_htaccess_remove(
		'/\R?\R?# AGENCY TOOLKIT - STOP USER ENUM\R<IfModule mod_rewrite\.c>\R'
		. 'RewriteCond %\{REQUEST_URI\}\h+\^\/\$\h*\R'
		. 'RewriteCond %\{QUERY_STRING\}\h+\^\/\?author=\(\[0-9\]\*\)\h*\R'
		. 'RewriteRule \^\(\.\*\)\$ [^\r\n]*\R'
		. '<\/IfModule>/i'
	);
}

/**
 * Remove every toolkit rule from .htaccess. Runs on deactivation and
 * uninstall: the rules are the plugin's behaviour, so they go when it does.
 * Settings are kept, so reactivating writes them back on the next request.
 * It also means deactivating the plugin clears a rule that a server rejects.
 */
function inspry_toolkit_htaccess_remove_rules() {
	inspry_toolkit_htaccess_remove_config_rule();
	inspry_toolkit_htaccess_remove_user_enum_rule();
}

/**
 * Which PayPal account WooCommerce PayPal Payments (4.x) is connected to.
 *
 * The plugin builds its environment from sandbox_merchant, set when an account is
 * connected. use_sandbox is only the setup screen's switch and can disagree with it.
 * Connected means all four details are saved, as in the plugin's
 * GeneralSettings::is_merchant_connected().
 *
 * @param mixed $settings The woocommerce-ppcp-data-common option.
 * @return string 'live', 'sandbox', or '' when no account is connected.
 */
function inspry_toolkit_paypal_payments_mode( $settings ) {
	if ( ! is_array( $settings ) ) {
		return '';
	}
	foreach ( array( 'merchant_email', 'merchant_id', 'client_id', 'client_secret' ) as $key ) {
		if ( empty( $settings[ $key ] ) ) {
			return '';
		}
	}
	return empty( $settings['sandbox_merchant'] ) ? 'live' : 'sandbox';
}

/**
 * is_plugin_active() outside wp-admin. WordPress loads it on every request only
 * from 6.7, and this plugin supports older versions.
 *
 * @param string $plugin Plugin basename, e.g. woocommerce/woocommerce.php.
 * @return bool
 */
function inspry_toolkit_is_plugin_active( $plugin ) {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	return is_plugin_active( $plugin );
}

/**
 * Whether a gateway's saved settings have it switched on.
 *
 * @param mixed $settings A woocommerce_<id>_settings option.
 * @return bool
 */
function inspry_toolkit_gateway_is_on( $settings ) {
	return is_array( $settings ) && isset( $settings['enabled'] ) && 'yes' === $settings['enabled'];
}

/**
 * Whether any of a plugin's gateways is switched on (a plugin can offer several
 * payment methods that share one environment setting).
 *
 * @param string[] $ids Gateway ids.
 * @return bool
 */
function inspry_toolkit_any_gateway_on( $ids ) {
	foreach ( $ids as $id ) {
		if ( inspry_toolkit_gateway_is_on( get_option( 'woocommerce_' . $id . '_settings' ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Live or test mode of each payment gateway that is active, switched on and set up,
 * read from saved settings only (never calls a provider). Each rule follows the
 * gateway plugin's own setting and default, checked against its source.
 *
 * @return array<string, string> Gateway name => 'live' or 'test'.
 */
function inspry_toolkit_payment_gateway_modes() {
	$modes = array();

	// WooCommerce Stripe Gateway.
	if ( inspry_toolkit_is_plugin_active( 'woocommerce-gateway-stripe/woocommerce-gateway-stripe.php' ) ) {
		$s = get_option( 'woocommerce_stripe_settings' );
		if ( inspry_toolkit_gateway_is_on( $s ) ) {
			$modes['Stripe'] = ( isset( $s['testmode'] ) && 'yes' === $s['testmode'] ) ? 'test' : 'live';
		}
	}

	// Payment Plugins Braintree, through the plugin's own environment. Its settings object
	// exists only after woocommerce_init, and an unsaved environment defaults to sandbox,
	// so it counts only once WooCommerce is up and one of its gateways is on.
	$braintree_ids = array( 'braintree_cc', 'braintree_paypal', 'braintree_googlepay', 'braintree_applepay', 'braintree_venmo', 'braintree_ideal', 'braintree_p24', 'braintree_eps', 'braintree_giropay', 'braintree_bancontact', 'braintree_sepa', 'braintree_wechatpay', 'braintree_mybank', 'braintree_sofort', 'braintree_alipay' );
	if ( function_exists( 'wc_braintree_environment' ) && did_action( 'woocommerce_init' ) && inspry_toolkit_any_gateway_on( $braintree_ids ) ) {
		$env = wc_braintree_environment();
		if ( 'sandbox' === $env || 'production' === $env ) {
			$modes['Braintree'] = 'sandbox' === $env ? 'test' : 'live';
		}
	}

	// WooCommerce PayPal Payments (4.x).
	if ( inspry_toolkit_is_plugin_active( 'woocommerce-paypal-payments/woocommerce-paypal-payments.php' ) && inspry_toolkit_any_gateway_on( array( 'ppcp-gateway', 'ppcp-credit-card-gateway', 'ppcp-axo-gateway', 'ppcp-card-button-gateway' ) ) ) {
		$mode = inspry_toolkit_paypal_payments_mode( get_option( 'woocommerce-ppcp-data-common' ) );
		if ( '' !== $mode ) {
			$modes['PayPal'] = 'sandbox' === $mode ? 'test' : 'live';
		}
	}

	// WooCommerce Authorize.Net Gateway (SkyVerge).
	if ( inspry_toolkit_is_plugin_active( 'woocommerce-gateway-authorize-net-cim/woocommerce-gateway-authorize-net-cim.php' ) ) {
		$s = get_option( 'woocommerce_authorize_net_cim_credit_card_settings' );
		if ( inspry_toolkit_gateway_is_on( $s ) ) {
			$modes['Authorize.net'] = ( isset( $s['environment'] ) && 'test' === $s['environment'] ) ? 'test' : 'live';
		}
	}

	// Payment Plugins for PayPal WooCommerce: environment is in its API settings.
	if ( inspry_toolkit_is_plugin_active( 'pymntpl-paypal-woocommerce/pymntpl-paypal-woocommerce.php' ) && inspry_toolkit_any_gateway_on( array( 'ppcp', 'ppcp_card', 'ppcp_applepay', 'ppcp_googlepay' ) ) ) {
		$api = get_option( 'woocommerce_ppcp_api_settings' );
		$env = ( is_array( $api ) && isset( $api['environment'] ) ) ? $api['environment'] : 'production';
		$modes['PayPal (Payment Plugins)'] = 'sandbox' === $env ? 'test' : 'live';
	}

	// Affirm: WooCommerce Gateway Affirm, or the Affirm Connect build of it (same gateway id).
	if ( inspry_toolkit_is_plugin_active( 'woocommerce-gateway-affirm/woocommerce-gateway-affirm.php' ) || inspry_toolkit_is_plugin_active( 'Affirm_Connect-woocommerce-connect/woocommerce-gateway-affirm.php' ) ) {
		$s = get_option( 'woocommerce_affirm_settings' );
		if ( inspry_toolkit_gateway_is_on( $s ) && isset( $s['testmode'] ) ) {
			$modes['Affirm'] = 'yes' === $s['testmode'] ? 'test' : 'live';
		}
	}

	// Katapult: the environment is the API address; sandbox is https://sandbox.katapult.com/.
	if ( inspry_toolkit_is_plugin_active( 'katapult/katapult.php' ) ) {
		$s    = get_option( 'woocommerce_katapult_settings' );
		$host = ( inspry_toolkit_gateway_is_on( $s ) && ! empty( $s['environment'] ) ) ? wp_parse_url( $s['environment'], PHP_URL_HOST ) : '';
		if ( is_string( $host ) && '' !== $host ) {
			$modes['Katapult'] = false !== strpos( strtolower( $host ), 'sandbox' ) ? 'test' : 'live';
		}
	}

	// Afterpay Gateway for WooCommerce: 'testmode' holds the environment name.
	if ( inspry_toolkit_is_plugin_active( 'afterpay-gateway-for-woocommerce/afterpay-gateway-for-woocommerce.php' ) ) {
		$s = get_option( 'woocommerce_afterpay_settings' );
		if ( inspry_toolkit_gateway_is_on( $s ) ) {
			$modes['Afterpay'] = ( isset( $s['testmode'] ) && 'sandbox' === $s['testmode'] ) ? 'test' : 'live';
		}
	}

	// Sezzle.
	if ( inspry_toolkit_is_plugin_active( 'sezzle-woocommerce-payment/woocommerce-gateway-sezzle.php' ) ) {
		$s = get_option( 'woocommerce_sezzlepay_settings' );
		if ( inspry_toolkit_gateway_is_on( $s ) ) {
			$modes['Sezzle'] = ( isset( $s['transaction-mode'] ) && 'sandbox' === $s['transaction-mode'] ) ? 'test' : 'live';
		}
	}

	// WooCommerce PayTrace Gateway: card and checks share the card gateway's testmode.
	if ( inspry_toolkit_is_plugin_active( 'woocommerce-gateway-paytrace/woocommerce-gateway-paytrace.php' ) ) {
		$s = get_option( 'woocommerce_paytrace_settings' );
		if ( inspry_toolkit_any_gateway_on( array( 'paytrace', 'paytrace_checks' ) ) ) {
			$modes['PayTrace'] = ( isset( $s['testmode'] ) && 'yes' === $s['testmode'] ) ? 'test' : 'live';
		}
	}

	// WooCommerce Square: sandbox is a plugin-wide setting or the WC_SQUARE_SANDBOX constant.
	if ( inspry_toolkit_is_plugin_active( 'woocommerce-square/woocommerce-square.php' ) && inspry_toolkit_any_gateway_on( array( 'square_credit_card', 'square_cash_app_pay' ) ) ) {
		$square  = get_option( 'wc_square_settings' );
		$sandbox = ( defined( 'WC_SQUARE_SANDBOX' ) && WC_SQUARE_SANDBOX ) || ( is_array( $square ) && isset( $square['enable_sandbox'] ) && 'yes' === $square['enable_sandbox'] );
		$modes['Square'] = $sandbox ? 'test' : 'live';
	}

	// Payment Gateway of Stripe for WooCommerce (WebToffee).
	if ( inspry_toolkit_is_plugin_active( 'payment-gateway-stripe-and-woocommerce-integration/payment-gateway-stripe-and-woocommerce-integration.php' ) ) {
		$s = get_option( 'woocommerce_eh_stripe_pay_settings' );
		if ( inspry_toolkit_gateway_is_on( $s ) ) {
			$modes['Stripe (WebToffee)'] = ( isset( $s['eh_stripe_mode'] ) && 'test' === $s['eh_stripe_mode'] ) ? 'test' : 'live';
		}
	}

	return $modes;
}

/**
 * Email addresses for an alert: the first user list that still has a user with an
 * email, else the site's admin email. Deleted users are skipped.
 *
 * @param string[] $list_options Option names holding user ID lists, in order.
 * @return string[]
 */
function inspry_toolkit_alert_recipients( $list_options ) {
	foreach ( (array) $list_options as $option ) {
		$to = array();
		foreach ( (array) get_option( $option, array() ) as $user_id ) {
			$user = get_userdata( $user_id );
			if ( $user && ! empty( $user->user_email ) ) {
				$to[] = $user->user_email;
			}
		}
		if ( $to ) {
			return $to;
		}
	}
	return array( get_option( 'admin_email' ) );
}
