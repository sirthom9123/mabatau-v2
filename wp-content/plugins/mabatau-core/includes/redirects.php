<?php
/**
 * 301 redirects from the old Django URLs, plus extra ones set in Settings > Mabatau.
 *
 * @package MabatauCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fixed redirects for the old site. Paths are compared without a trailing slash.
 *
 * @return array<string,string>
 */
function mabatau_redirects_builtin() {
	return array(
		'/about-us'                => '/our-journey/',
		'/category-services'       => '/services/',
		'/services/1'              => '/services/agricultural-development/',
		'/services/2'              => '/services/water-and-pump-services/',
		'/services/3'              => '/services/construction-and-civil-works/',
		'/services/4'              => 'https://mse-training.co.za/',
		'/1/agricultural-solution' => '/services/agricultural-development/',
		'/2/borehole-pump-service' => '/services/water-and-pump-services/',
		'/3/construction'          => '/services/construction-and-civil-works/',
		'/contact-form'            => '/contact/',
		'/vacancies'               => '/contact/',
	);
}

/**
 * Clean the textarea of extra redirects: keep only "/from /to" lines, both on this site.
 *
 * @param mixed $text Raw textarea.
 * @return string
 */
function mabatau_redirects_sanitize_text( $text ) {
	$keep = array();
	foreach ( preg_split( '/\r\n|\r|\n/', is_string( $text ) ? $text : '' ) as $line ) {
		$parts = preg_split( '/\s+/', trim( sanitize_text_field( $line ) ) );
		if ( 2 !== count( $parts ) || ! str_starts_with( $parts[0], '/' ) || ! str_starts_with( $parts[1], '/' ) ) {
			continue;
		}
		$from = '/' . ltrim( (string) wp_parse_url( $parts[0], PHP_URL_PATH ), '/' );
		$to   = '/' . ltrim( $parts[1], '/' );
		if ( '/' !== $from && untrailingslashit( $from ) !== untrailingslashit( $to ) ) {
			$keep[] = $from . ' ' . $to;
		}
	}
	return implode( "\n", $keep );
}

/**
 * Extra redirects from settings.
 *
 * @return array<string,string>
 */
function mabatau_redirects_custom() {
	$map = array();
	foreach ( explode( "\n", mabatau_setting( 'redirects' ) ) as $line ) {
		$parts = preg_split( '/\s+/', trim( $line ) );
		if ( 2 === count( $parts ) ) {
			$map[ untrailingslashit( strtolower( $parts[0] ) ) ] = $parts[1];
		}
	}
	return $map;
}

/**
 * Work out where a path should go, if anywhere.
 *
 * @param string $path Request path (no query string).
 * @return string Target path or full URL, or '' for no redirect.
 */
function mabatau_redirect_target( $path ) {
	$key = untrailingslashit( strtolower( $path ) );
	$map = mabatau_redirects_builtin() + mabatau_redirects_custom();
	return $map[ $key ] ?? '';
}

/**
 * Redirect before WordPress queries anything.
 */
function mabatau_maybe_redirect() {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$home = (string) wp_parse_url( home_url(), PHP_URL_PATH );
	if ( $home && str_starts_with( $path, $home ) ) {
		$path = substr( $path, strlen( $home ) );
	}
	$target = mabatau_redirect_target( '/' . ltrim( $path, '/' ) );
	if ( '' !== $target ) {
		wp_safe_redirect( str_starts_with( $target, '/' ) ? home_url( $target ) : $target, 301, 'mabatau-core' );
		exit;
	}
}
add_action( 'parse_request', 'mabatau_maybe_redirect', 1 );

/**
 * The School of Excellence has its own website: allow the redirect to it.
 *
 * @param string[] $hosts Allowed hosts.
 * @return string[]
 */
function mabatau_redirect_hosts( $hosts ) {
	$hosts[] = 'mse-training.co.za';
	return $hosts;
}
add_filter( 'allowed_redirect_hosts', 'mabatau_redirect_hosts' );
