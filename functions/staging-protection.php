<?php
/**
 * Staging protection: make a staging copy, or a site on its host's temporary
 * address, impossible to mistake for the live site.
 *
 * Loaded only while the "Staging protection" setting is on (on by default from
 * 1.0.45). Does nothing at all on the live site: every hook below starts by asking
 * inspry_toolkit_staging_detect() (functions/staging-detection.php).
 *
 * What it shows:
 * - A slim bar fixed to the bottom of every front-end page, for every visitor, with a
 *   close button that hides it for the rest of the browser session. It never moves
 *   the page layout, is hidden when printing, and carries the id
 *   inspry-toolkit-staging-bar so screenshot and testing tools can hide it.
 * - A coloured label in the admin bar.
 * - "[STAGING]" or "[TEMPORARY]" at the start of the browser tab title.
 * - A note on the login screen and a notice in wp-admin.
 * - On staging copies only: warnings for live payment keys, WooCommerce
 *   Subscriptions outside staging mode, and a connected Jetpack.
 *
 * @package Agency_Toolkit
 */

// Standard WP check if direct.
defined( 'ABSPATH' ) || exit;

/**
 * Wording and colour for the current state.
 *
 * @return array{label: string, bar: string, color: string}|null Null on the live site.
 */
function inspry_toolkit_staging_display() {
	$detected = inspry_toolkit_staging_detect();

	if ( 'staging' === $detected['state'] ) {
		return array(
			'label' => 'STAGING',
			'bar'   => 'Staging site. This is not the live website.',
			'color' => '#b91c1c',
		);
	}

	if ( 'temporary' === $detected['state'] ) {
		return array(
			'label' => 'TEMPORARY',
			'bar'   => 'Temporary address. This is not the live website.',
			'color' => '#b45309',
		);
	}

	return null;
}

/**
 * Link to the live site for the bar, from the "Live site domain" setting.
 *
 * @return string URL, or '' when the setting is empty.
 */
function inspry_toolkit_staging_live_url() {
	$hosts = inspry_toolkit_staging_host_list( get_option( 'inspry_toolkit_staging_protection_live_domain', '' ) );
	return empty( $hosts ) ? '' : 'https://' . $hosts[0] . '/';
}

add_action( 'wp_footer', 'inspry_toolkit_staging_bar', 9999 );

/**
 * Whether this request is a page builder or Customizer preview, where the bar would
 * sit over the editing canvas.
 *
 * @return bool
 */
function inspry_toolkit_staging_is_builder_preview() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only presence checks.
	return ( function_exists( 'is_customize_preview' ) && is_customize_preview() )
		|| isset( $_GET['elementor-preview'] )
		|| isset( $_GET['fl_builder'] )
		|| isset( $_GET['et_fb'] )
		|| isset( $_GET['ct_builder'] )
		|| isset( $_GET['bricks'] )
		|| isset( $_GET['vc_editable'] )
		|| isset( $_GET['breakdance'] )
		|| isset( $_GET['tve'] );
	// phpcs:enable
}

/**
 * Front-end bar for every visitor.
 *
 * @return void
 */
function inspry_toolkit_staging_bar() {
	$display = inspry_toolkit_staging_display();

	if ( null === $display || is_admin() || is_feed() || is_embed() || inspry_toolkit_staging_is_builder_preview() ) {
		return;
	}

	/**
	 * Filters whether the staging bar is printed on this request.
	 *
	 * @param bool $show Whether to show the bar.
	 */
	if ( ! apply_filters( 'agency_toolkit_staging_bar_show', true ) ) {
		return;
	}

	$live_url = inspry_toolkit_staging_live_url();
	?>
	<style id="inspry-toolkit-staging-bar-css">
		#inspry-toolkit-staging-bar{position:fixed;left:12px;bottom:12px;z-index:99998;max-width:calc(100% - 24px);display:flex;align-items:center;gap:8px;padding:6px 6px 6px 12px;border-radius:6px;background:<?php echo esc_attr( $display['color'] ); ?>;color:#fff;font:600 13px/1.3 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;box-shadow:0 2px 8px rgba(0,0,0,.25);}
		#inspry-toolkit-staging-bar a{color:#fff;text-decoration:underline;}
		#inspry-toolkit-staging-bar button{all:unset;cursor:pointer;min-width:24px;min-height:24px;display:inline-flex;align-items:center;justify-content:center;font-size:16px;line-height:1;color:#fff;border-radius:4px;}
		#inspry-toolkit-staging-bar button:focus-visible{outline:2px solid #fff;outline-offset:1px;}
		#inspry-toolkit-staging-bar[hidden]{display:none!important;}
		@media print{#inspry-toolkit-staging-bar{display:none!important;}}
	</style>
	<div id="inspry-toolkit-staging-bar" data-inspry-staging-bar="<?php echo esc_attr( strtolower( $display['label'] ) ); ?>" role="note">
		<span><?php echo esc_html( $display['bar'] ); ?><?php if ( $live_url ) : ?> <a href="<?php echo esc_url( $live_url ); ?>">Go to the live site</a><?php endif; ?></span>
		<button type="button" aria-label="Hide this notice">&times;</button>
	</div>
	<?php
	$script = "(function(){var bar=document.getElementById('inspry-toolkit-staging-bar');if(!bar){return;}try{if(window.sessionStorage.getItem('inspryToolkitStagingBarHidden')){bar.hidden=true;}}catch(e){}bar.querySelector('button').addEventListener('click',function(){bar.hidden=true;try{window.sessionStorage.setItem('inspryToolkitStagingBarHidden','1');}catch(e){}});}());";

	if ( function_exists( 'wp_print_inline_script_tag' ) ) {
		wp_print_inline_script_tag( $script, array( 'id' => 'inspry-toolkit-staging-bar-js' ) );
	} else {
		echo '<script id="inspry-toolkit-staging-bar-js">' . $script . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static script.
	}
}

add_action( 'admin_bar_menu', 'inspry_toolkit_staging_admin_bar', 9999 );

/**
 * Coloured label in the admin bar.
 *
 * @param WP_Admin_Bar $admin_bar Admin bar.
 * @return void
 */
function inspry_toolkit_staging_admin_bar( $admin_bar ) {
	$display = inspry_toolkit_staging_display();

	if ( null === $display ) {
		return;
	}

	$admin_bar->add_menu(
		array(
			'id'    => 'inspry-toolkit-staging-indicator',
			'title' => esc_html( $display['label'] ),
			'href'  => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=inspry-agency-toolkit' ) : false,
			'meta'  => array( 'title' => esc_attr( $display['bar'] ) ),
		)
	);
}

add_action( 'admin_head', 'inspry_toolkit_staging_admin_bar_css' );
add_action( 'wp_head', 'inspry_toolkit_staging_admin_bar_css' );

/**
 * Admin bar label colour. Printed only when the admin bar is showing.
 *
 * @return void
 */
function inspry_toolkit_staging_admin_bar_css() {
	$display = inspry_toolkit_staging_display();

	if ( null === $display || ! is_admin_bar_showing() ) {
		return;
	}

	printf(
		'<style>#wpadminbar #wp-admin-bar-inspry-toolkit-staging-indicator>.ab-item{background:%s;color:#fff;font-weight:600;}</style>',
		esc_attr( $display['color'] )
	);
}

add_filter( 'document_title_parts', 'inspry_toolkit_staging_title_parts' );
add_filter( 'pre_get_document_title', 'inspry_toolkit_staging_pre_title', PHP_INT_MAX );

/**
 * Prefix a title that an SEO plugin set through pre_get_document_title (Yoast, Rank
 * Math and others return early there, so document_title_parts never runs).
 *
 * @param string $title Title, or '' when WordPress builds it.
 * @return string
 */
function inspry_toolkit_staging_pre_title( $title ) {
	$display = inspry_toolkit_staging_display();

	if ( null === $display || ! is_string( $title ) || '' === $title ) {
		return $title;
	}

	return '[' . $display['label'] . '] ' . $title;
}

/**
 * Front-end browser tab title prefix.
 *
 * @param array $parts Title parts.
 * @return array
 */
function inspry_toolkit_staging_title_parts( $parts ) {
	$display = inspry_toolkit_staging_display();

	if ( null !== $display && isset( $parts['title'] ) ) {
		$parts['title'] = '[' . $display['label'] . '] ' . $parts['title'];
	}

	return $parts;
}

add_filter( 'admin_title', 'inspry_toolkit_staging_admin_title' );

/**
 * wp-admin browser tab title prefix.
 *
 * @param string $title Admin title.
 * @return string
 */
function inspry_toolkit_staging_admin_title( $title ) {
	$display = inspry_toolkit_staging_display();
	return null === $display ? $title : '[' . $display['label'] . '] ' . $title;
}

add_filter( 'login_message', 'inspry_toolkit_staging_login_message' );

/**
 * Note on the login screen.
 *
 * @param string $message Existing login message.
 * @return string
 */
function inspry_toolkit_staging_login_message( $message ) {
	$display = inspry_toolkit_staging_display();

	if ( null === $display ) {
		return $message;
	}

	return '<p class="message" style="border-left-color:' . esc_attr( $display['color'] ) . ';"><strong>' . esc_html( $display['label'] ) . ':</strong> ' . esc_html( $display['bar'] ) . '</p>' . $message;
}

add_action( 'admin_notices', 'inspry_toolkit_staging_admin_notices' );

/**
 * wp-admin notice, plus warnings on staging copies.
 *
 * @return void
 */
function inspry_toolkit_staging_admin_notices() {
	$display = inspry_toolkit_staging_display();

	if ( null === $display || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$detected = inspry_toolkit_staging_detect();

	printf(
		'<div class="notice notice-warning"><p><strong>%1$s:</strong> %2$s <em>%3$s</em></p></div>',
		esc_html( $display['label'] ),
		esc_html( $display['bar'] ),
		esc_html( $detected['reason'] )
	);

	if ( 'staging' !== $detected['state'] ) {
		return;
	}

	foreach ( inspry_toolkit_staging_warnings() as $warning ) {
		printf( '<div class="notice notice-error"><p><strong>Staging warning:</strong> %s</p></div>', esc_html( $warning ) );
	}
}

/**
 * Risks that matter only on a staging copy of a live site.
 *
 * @return string[] Plain-text warnings.
 */
function inspry_toolkit_staging_warnings() {
	$warnings = array();

	$live_gateways = inspry_toolkit_staging_live_payment_gateways();
	if ( ! empty( $live_gateways ) ) {
		$warnings[] = sprintf(
			'%s is in live mode on this staging copy, so a test checkout can charge a real card. Switch it to test or sandbox mode.',
			implode( ', ', $live_gateways )
		);
	}

	if ( class_exists( 'WCS_Staging' ) && method_exists( 'WCS_Staging', 'is_duplicate_site' ) && ! WCS_Staging::is_duplicate_site() ) {
		$warnings[] = 'WooCommerce Subscriptions is not in staging mode, so this copy can process renewal payments and send renewal emails to real customers.';
	}

	if ( class_exists( 'Jetpack' ) && method_exists( 'Jetpack', 'is_connection_ready' ) && Jetpack::is_connection_ready() ) {
		$warnings[] = 'Jetpack is connected on this staging copy. If it was copied from the live site, Jetpack may treat it as the live site. Use Jetpack\'s Safe Mode or disconnect it here.';
	}

	/**
	 * Filters the warnings shown on staging copies.
	 *
	 * @param string[] $warnings Plain-text warnings.
	 */
	return (array) apply_filters( 'agency_toolkit_staging_warnings', $warnings );
}

/**
 * Payment gateways whose saved settings are in live mode.
 *
 * Reads saved settings only, so it never calls a payment provider.
 *
 * @return string[] Gateway names.
 */
function inspry_toolkit_staging_live_payment_gateways() {
	$live = array();

	$stripe = get_option( 'woocommerce_stripe_settings' );
	if ( is_array( $stripe ) && isset( $stripe['enabled'] ) && 'yes' === $stripe['enabled'] && ( ! isset( $stripe['testmode'] ) || 'yes' !== $stripe['testmode'] ) ) {
		$live[] = 'Stripe';
	}

	if ( function_exists( 'wc_braintree_environment' ) && 'production' === wc_braintree_environment() ) {
		$live[] = 'Braintree';
	}

	if ( inspry_toolkit_staging_paypal_is_live( get_option( 'woocommerce-ppcp-data-common' ) ) ) {
		$live[] = 'PayPal';
	}

	$authnet = get_option( 'woocommerce_authorize_net_cim_credit_card_settings' );
	if ( is_array( $authnet ) && isset( $authnet['enabled'] ) && 'yes' === $authnet['enabled'] && isset( $authnet['environment'] ) && 'test' !== $authnet['environment'] ) {
		$live[] = 'Authorize.net';
	}

	return $live;
}

/**
 * Whether PayPal Payments (4.x) is connected to a live PayPal account.
 *
 * The plugin builds its environment from sandbox_merchant, set when an account is
 * connected. use_sandbox is only the setup screen's switch and can stay off after a
 * sandbox account is connected. Connected means all four details are saved, as in
 * the plugin's GeneralSettings::is_merchant_connected().
 *
 * @param mixed $settings The woocommerce-ppcp-data-common option.
 * @return bool
 */
function inspry_toolkit_staging_paypal_is_live( $settings ) {
	if ( ! is_array( $settings ) ) {
		return false;
	}
	foreach ( array( 'merchant_email', 'merchant_id', 'client_id', 'client_secret' ) as $key ) {
		if ( empty( $settings[ $key ] ) ) {
			return false;
		}
	}
	return empty( $settings['sandbox_merchant'] );
}
