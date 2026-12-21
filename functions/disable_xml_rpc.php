<?php
/**
 * Disable XML-RPC.
 *
 * Two layers. The `xmlrpc_enabled` filter is the original one: it switches off
 * every XML-RPC method that needs a login. On its own it leaves xmlrpc.php
 * answering the methods that need none (system.listMethods, system.multicall,
 * pingback.ping), so since 1.0.43 the request itself is refused with a 403
 * before WordPress builds the XML-RPC server.
 *
 * One exception: Jetpack's connection. WordPress.com reaches a site through
 * xmlrpc.php?for=jetpack, and sites with this setting on have been answering
 * those requests all along. They are still let through, but only when Jetpack's
 * connection package is loaded (the Jetpack plugin, Jetpack's standalone
 * plugins and WooCommerce all ship it), and only for methods named jetpack.*,
 * the same limit Jetpack applies to its own alternate endpoint. XML-RPC's
 * built-in system.* methods remain and can only reach those. Jetpack
 * authenticates the calls itself: by request signature, or by the registration
 * secrets for the methods that connect a site. Where the package is not loaded,
 * adding ?for=jetpack changes nothing: the request is refused like any other.
 *
 * A site that needs another XML-RPC integration to keep working can return
 * false from the `agency_toolkit_block_xmlrpc_request` filter for that request.
 * The request then reaches WordPress with the login methods still switched off,
 * but with every method that needs no login back, pingback.ping and
 * system.multicall included, so the filter should decide per request.
 *
 * @package Agency_Toolkit
 */

// Standard WP check if direct
defined( 'ABSPATH' ) || exit;

// Disable XML RPC
add_filter( 'xmlrpc_enabled', '__return_false' );

/**
 * Whether this is a request Jetpack's connection code is set up to answer.
 *
 * The class is checked without autoloading: a plugin can ship the connection
 * package without ever starting it, and only a started connection handles the
 * request.
 *
 * @return bool
 */
function inspry_toolkit_is_jetpack_xmlrpc_request() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, to recognise Jetpack's own requests; Jetpack authenticates them.
	if ( ! isset( $_GET['for'] ) || 'jetpack' !== $_GET['for'] ) {
		return false;
	}

	return class_exists( 'Automattic\Jetpack\Connection\Manager', false );
}

/**
 * Keep only Jetpack's own methods on a request let through for Jetpack.
 *
 * @param array $methods XML-RPC method name => callback.
 * @return array
 */
function inspry_toolkit_xmlrpc_jetpack_methods_only( $methods ) {
	$kept = array();

	foreach ( (array) $methods as $name => $callback ) {
		if ( 0 === strpos( (string) $name, 'jetpack.' ) ) {
			$kept[ $name ] = $callback;
		}
	}

	return $kept;
}

/**
 * Refuse XML-RPC requests.
 *
 * Runs on init: late enough that Jetpack, which starts on plugins_loaded, has
 * loaded its connection code, and before xmlrpc.php does anything with the
 * request (including its ?rsd output).
 *
 * @return void
 */
function inspry_toolkit_block_xmlrpc_request() {
	if ( ! defined( 'XMLRPC_REQUEST' ) || ! XMLRPC_REQUEST ) {
		return;
	}

	if ( inspry_toolkit_is_jetpack_xmlrpc_request() ) {
		// Last, after Jetpack's own filters (priority 10 and 1000) and anything else.
		add_filter( 'xmlrpc_methods', 'inspry_toolkit_xmlrpc_jetpack_methods_only', PHP_INT_MAX );

		return;
	}

	/**
	 * Whether to refuse this XML-RPC request.
	 *
	 * Return false to let the current request through to WordPress, for an
	 * integration that registers its own XML-RPC methods and authenticates
	 * them itself. Methods that need a WordPress login stay switched off, but
	 * a false return brings back every core method that needs no login for
	 * that request, including pingback.ping and system.multicall. Decide per
	 * request, for example by remote address or by the method name in the
	 * request body, rather than returning false for every request.
	 *
	 * Hook it at plugin load or on plugins_loaded: the request is refused on
	 * init at priority 0, so a callback added on init is too late.
	 *
	 * @since 1.0.43
	 *
	 * @param bool $block Whether to refuse the request. Default true.
	 */
	if ( ! apply_filters( 'agency_toolkit_block_xmlrpc_request', true ) ) {
		return;
	}

	status_header( 403 );
	nocache_headers();
	header( 'Content-Type: text/plain; charset=UTF-8' );
	echo 'XML-RPC services are disabled on this site.';
	exit;
}
add_action( 'init', 'inspry_toolkit_block_xmlrpc_request', 0 );
