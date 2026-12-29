<?php
/**
 * Private login address. Off until a key is set in wp-config.php (never in the repo):
 *   define( 'MABATAU_LOGIN_KEY', '...' );  // 12 to 64 letters, numbers, - or _
 *
 * The login page is then only shown to a browser that has opened /wp-admin-<key>/ first. Everyone else gets a 404
 * from wp-login.php and wp-admin. This hides the door from bots; passwords and the login lockout still guard it.
 * Locked out? Remove the line from wp-config.php and the normal address works again.
 *
 * @package MabatauCore
 */

defined( 'ABSPATH' ) || exit;

const MABATAU_LOGIN_COOKIE = 'mabatau_door';

/**
 * The key, or '' when the feature is off. A key that is not valid counts as off, so a typo cannot lock anyone out.
 *
 * @return string
 */
function mabatau_login_key() {
	$key = defined( 'MABATAU_LOGIN_KEY' ) && is_string( MABATAU_LOGIN_KEY ) ? MABATAU_LOGIN_KEY : '';
	return preg_match( '/^[A-Za-z0-9_-]{12,64}\z/', $key ) ? $key : '';
}

/**
 * Cookie value for the current key. Changing the key ends every old cookie.
 *
 * @return string
 */
function mabatau_login_token() {
	return hash_hmac( 'sha256', 'mabatau_door|' . mabatau_login_key(), wp_salt( 'auth' ) );
}

/**
 * Has this browser come through the private address?
 *
 * @return bool
 */
function mabatau_login_door_open() {
	$cookie = isset( $_COOKIE[ MABATAU_LOGIN_COOKIE ] ) && is_string( $_COOKIE[ MABATAU_LOGIN_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ MABATAU_LOGIN_COOKIE ] ) ) : '';
	return hash_equals( mabatau_login_token(), $cookie );
}

/**
 * Remember this browser for 30 days.
 */
function mabatau_login_open_door() {
	setcookie(
		MABATAU_LOGIN_COOKIE,
		mabatau_login_token(),
		array(
			'expires'  => time() + 30 * DAY_IN_SECONDS,
			'path'     => '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
}

/**
 * Keep caches away from every login answer: a stored login form would be shown to everyone.
 */
function mabatau_login_no_cache() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- shared by cache plugins.
	}
	do_action( 'litespeed_control_set_nocache', 'mabatau login' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's hook.
	nocache_headers();
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
}

/**
 * Plain 404, the same for every closed address.
 */
function mabatau_login_not_found() {
	mabatau_login_no_cache();
	status_header( 404 );
	header( 'Content-Type: text/html; charset=utf-8' );
	printf(
		'<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="robots" content="noindex"><title>%1$s</title></head><body><h1>%1$s</h1><p><a href="%2$s">%3$s</a></p></body></html>',
		esc_html__( 'Page not found', 'mabatau' ),
		esc_url( home_url( '/' ) ),
		esc_html__( 'Go to the home page', 'mabatau' )
	);
	exit;
}

/**
 * Open the door at the private address, and close wp-admin to visitors.
 */
function mabatau_login_guard() {
	$key = mabatau_login_key();
	if ( '' === $key || wp_doing_cron() || 'cli' === PHP_SAPI ) {
		return;
	}
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path = untrailingslashit( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
	$home = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	if ( hash_equals( $home . '/wp-admin-' . $key, $path ) ) {
		mabatau_login_open_door();
		mabatau_login_no_cache();
		header( 'Referrer-Policy: no-referrer' );
		wp_safe_redirect( is_user_logged_in() ? admin_url() : wp_login_url(), 302, 'mabatau-core' );
		exit;
	}

	// Visitors need these two: the enquiry form posts to admin-post.php.
	global $pagenow;
	if ( is_admin() && ! is_user_logged_in() && ! wp_doing_ajax() && 'admin-post.php' !== $pagenow && ! wp_is_recovery_mode() && ! mabatau_login_door_open() ) {
		mabatau_login_not_found();
	}
}
add_action( 'init', 'mabatau_login_guard', 1 );

/**
 * Close wp-login.php, except for links WordPress sends by email and for people already logged in.
 */
function mabatau_login_page_guard() {
	if ( '' === mabatau_login_key() ) {
		return;
	}
	mabatau_login_no_cache();
	// Recovery mode: a signed link that WordPress emails to the admin after a fatal error.
	if ( is_user_logged_in() || mabatau_login_door_open() || wp_is_recovery_mode() ) {
		return;
	}
	// The same rules as wp-login.php, which reads the action from here and treats an unknown one as a login.
	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared.
	$action = isset( $_REQUEST['action'] ) ? wp_unslash( $_REQUEST['action'] ) : '';
	if ( ! isset( $_GET['checkemail'] ) && in_array( $action, array( 'rp', 'resetpass', 'postpass', 'confirmaction' ), true ) ) {
		return;
	}
	// phpcs:enable
	mabatau_login_not_found();
}
add_action( 'login_init', 'mabatau_login_page_guard', 1 );

/**
 * Do not let /login or /admin point visitors at the login page.
 */
function mabatau_login_no_shortcuts() {
	if ( '' !== mabatau_login_key() ) {
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
	}
}
add_action( 'init', 'mabatau_login_no_shortcuts' );

/**
 * Someone already working in wp-admin keeps access to the login page after their session ends.
 */
function mabatau_login_keep_door() {
	if ( '' !== mabatau_login_key() && is_user_logged_in() && ! wp_doing_ajax() && ! headers_sent() && ! mabatau_login_door_open() ) {
		mabatau_login_open_door();
	}
}
add_action( 'admin_init', 'mabatau_login_keep_door' );

/**
 * Show the state on Settings > Mabatau.
 */
function mabatau_login_render_box() {
	echo '<h2>' . esc_html__( 'Private login address', 'mabatau' ) . '</h2>';
	if ( '' !== mabatau_login_key() ) {
		printf(
			'<p>%s<br><code>%s</code></p><p>%s</p>',
			esc_html__( 'On. Bookmark this address and share it only with people who log in:', 'mabatau' ),
			esc_html( home_url( '/wp-admin-' . mabatau_login_key() . '/' ) ),
			esc_html__( 'If you lose it, look up MABATAU_LOGIN_KEY in wp-config.php.', 'mabatau' )
		);
		return;
	}
	if ( defined( 'MABATAU_LOGIN_KEY' ) ) {
		echo '<p><strong>' . esc_html__( 'Off: MABATAU_LOGIN_KEY is not valid. Use 12 to 64 letters, numbers, - or _.', 'mabatau' ) . '</strong></p>';
		return;
	}
	echo '<p>' . esc_html__( 'Off. Set MABATAU_LOGIN_KEY in wp-config.php to hide the login page.', 'mabatau' ) . '</p>';
}
