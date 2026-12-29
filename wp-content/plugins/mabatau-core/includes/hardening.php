<?php
/**
 * Hardening: XML-RPC off, no file editing, version hidden, login limits, no user enumeration.
 *
 * @package MabatauCore
 */

defined( 'ABSPATH' ) || exit;

// No theme/plugin file editor in wp-admin. Checked at runtime by map_meta_cap.
if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
	define( 'DISALLOW_FILE_EDIT', true );
}

// XML-RPC off, and its discovery headers removed.
add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'xmlrpc_methods', '__return_empty_array' );
remove_action( 'wp_head', 'rsd_link' );
add_filter(
	'wp_headers',
	static function ( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}
);
add_filter( 'pings_open', '__return_false' );

// Hide the WordPress version.
remove_action( 'wp_head', 'wp_generator' );
add_filter( 'the_generator', '__return_empty_string' );

/**
 * Strip ?ver=<wp version> from core assets so the version is not exposed.
 *
 * @param string $src Asset URL.
 * @return string
 */
function mabatau_strip_core_version( $src ) {
	if ( $src && str_contains( $src, 'ver=' . get_bloginfo( 'version' ) ) ) {
		$src = remove_query_arg( 'ver', $src );
	}
	return $src;
}
add_filter( 'style_loader_src', 'mabatau_strip_core_version', 20 );
add_filter( 'script_loader_src', 'mabatau_strip_core_version', 20 );

/**
 * Basic security headers on front-end responses.
 */
function mabatau_security_headers() {
	if ( is_admin() || headers_sent() ) {
		return;
	}
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()' );
}
add_action( 'send_headers', 'mabatau_security_headers' );

/**
 * Stop ?author=N user enumeration for visitors.
 */
function mabatau_block_author_scan() {
	if ( is_admin() || is_user_logged_in() ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check, no state change.
	if ( isset( $_GET['author'] ) ) {
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}
}
add_action( 'template_redirect', 'mabatau_block_author_scan', 1 );

/**
 * No author archives (they show the login name) and no search page (the site has no search box).
 */
function mabatau_close_unused_views() {
	if ( is_author() || is_search() ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		if ( is_feed() ) {
			exit; // WordPress would still print the feed after a 404.
		}
	}
}
add_action( 'template_redirect', 'mabatau_close_unused_views', 2 );

/**
 * Feeds name the site as the author, not the login.
 *
 * @param string|null $name Author name.
 * @return string|null
 */
function mabatau_feed_author( $name ) {
	return is_feed() ? get_bloginfo( 'name' ) : $name;
}
add_filter( 'the_author', 'mabatau_feed_author' );

/**
 * Keep the author's login name out of oEmbed responses.
 *
 * @param array $data oEmbed data.
 * @return array
 */
function mabatau_oembed_hide_author( $data ) {
	unset( $data['author_name'], $data['author_url'] );
	return $data;
}
add_filter( 'oembed_response_data', 'mabatau_oembed_hide_author', 20 );

/**
 * Hide the REST users endpoints from visitors (the block editor still works when logged in).
 *
 * @param array $endpoints REST endpoints.
 * @return array
 */
function mabatau_rest_hide_users( $endpoints ) {
	if ( ! is_user_logged_in() ) {
		unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
	}
	return $endpoints;
}
add_filter( 'rest_endpoints', 'mabatau_rest_hide_users' );

/**
 * Hashed client IP used as a rate-limit key. REMOTE_ADDR only: forwarded headers can be spoofed.
 *
 * @return string
 */
function mabatau_client_key() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
	return substr( wp_hash( $ip, 'nonce' ), 0, 20 );
}

const MABATAU_LOGIN_MAX_FAILS = 5;
const MABATAU_LOGIN_LOCK_SECS = 900;

/**
 * Refuse logins from an IP that has failed too often.
 *
 * @param WP_User|WP_Error|null $user User or error so far.
 * @return WP_User|WP_Error|null
 */
function mabatau_login_check_lock( $user ) {
	$fails = (int) get_transient( 'mabatau_login_' . mabatau_client_key() );
	if ( $fails >= MABATAU_LOGIN_MAX_FAILS ) {
		return new WP_Error(
			'mabatau_locked',
			__( 'Too many failed login attempts. Try again in 15 minutes.', 'mabatau' )
		);
	}
	return $user;
}
add_filter( 'authenticate', 'mabatau_login_check_lock', 30 );

/**
 * Count a failed login.
 *
 * @param string        $username Username tried.
 * @param WP_Error|null $error    Why it failed.
 */
function mabatau_login_failed( $username, $error = null ) {
	// Opening the login page while locked out also lands here. Do not restart the clock.
	if ( is_wp_error( $error ) && 'mabatau_locked' === $error->get_error_code() ) {
		return;
	}
	$key   = 'mabatau_login_' . mabatau_client_key();
	$fails = (int) get_transient( $key );
	set_transient( $key, $fails + 1, MABATAU_LOGIN_LOCK_SECS );
}
add_action( 'wp_login_failed', 'mabatau_login_failed', 10, 2 );

/**
 * Clear the counter after a good login.
 */
function mabatau_login_ok() {
	delete_transient( 'mabatau_login_' . mabatau_client_key() );
}
add_action( 'wp_login', 'mabatau_login_ok' );

/**
 * Same message for a bad username and a bad password. The lockout message is kept.
 *
 * @param string $error Login error HTML.
 * @return string
 */
function mabatau_login_generic_error( $error ) {
	// Password reset uses this filter too, and needs its own messages. WordPress treats any unknown action as a login.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared, exactly as WordPress does.
	$action = isset( $_REQUEST['action'] ) ? wp_unslash( $_REQUEST['action'] ) : 'login';
	if ( in_array( $action, array( 'lostpassword', 'retrievepassword', 'rp', 'resetpass' ), true ) ) {
		return $error;
	}
	if ( str_contains( (string) $error, __( 'Too many failed login attempts', 'mabatau' ) ) ) {
		return $error;
	}
	return __( 'The login details are not correct.', 'mabatau' );
}
add_filter( 'login_errors', 'mabatau_login_generic_error' );
