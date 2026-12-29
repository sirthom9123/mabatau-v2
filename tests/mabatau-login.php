<?php
/**
 * Checks the private login address over HTTP, on a local install that has MABATAU_LOGIN_KEY set.
 * Run: php tests/mabatau-login.php http://localhost:8091 <key>
 * CLI only. Not part of the deploy zip.
 */
if ( PHP_SAPI !== 'cli' ) { exit; }
list( , $base, $key ) = $argv + array( '', '', '' );
if ( ! preg_match( '#^http://localhost(:\d+)?$#', $base ) || '' === $key ) { exit( "Local use only: give http://localhost:<port> and the key.\n" ); }
$fail = 0;
function t( $name, $ok, $detail = '' ) { global $fail; echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok ? '' : " -> $detail" ) . "\n"; $fail += $ok ? 0 : 1; }
function get( $path, $cookie = '', $post = null ) {
	global $base;
	$c = curl_init( $base . $path );
	curl_setopt_array( $c, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30, CURLOPT_COOKIE => $cookie ) );
	if ( null !== $post ) { curl_setopt( $c, CURLOPT_POSTFIELDS, http_build_query( $post ) ); }
	$r = (string) curl_exec( $c );
	return array( curl_getinfo( $c, CURLINFO_RESPONSE_CODE ), $r );
}
$login = array( 'log' => 'nobody-here', 'pwd' => 'wrong' );
foreach ( array( '/wp-login.php', '/wp-login.php?action=lostpassword', '/wp-login.php?action=register', '/wp-login.php?action=RP', '/wp-login.php?action=rp&checkemail=confirm', '/wp-login.php?loggedout=true', '/wp-admin/', '/wp-admin/index.php', '/wp-admin/options-general.php?page=mabatau-core', '/login', '/admin', '/wp-admin-wrong-key-123/' ) as $path ) {
	list( $code, $body ) = get( $path );
	t( "closed: $path", 404 === $code && ! str_contains( $body, 'user_login' ) && ! str_contains( $body, $key ), (string) $code );
}
list( $code, $body ) = get( '/wp-login.php', '', $login );
t( 'closed: posting a password straight to wp-login.php', 404 === $code && ! str_contains( $body, 'login details' ), (string) $code );
t( 'closed: made-up cookie', 404 === get( '/wp-login.php', 'mabatau_door=' . str_repeat( 'a', 64 ) )[0] );
list( $code, $body ) = get( "/wp-admin-$key/" );
preg_match( '#set-cookie: (mabatau_door=[a-f0-9]+)([^\r\n]*)#i', $body, $m );
$cookie = $m[1] ?? '';
t( 'private address goes to the login page', 302 === $code && (bool) preg_match( '#location: \S+/wp-login\.php#i', $body ), (string) $code );
t( 'private address: cookie is HttpOnly, and does not hold the key', '' !== $cookie && false !== stripos( $m[2], 'httponly' ) && ! str_contains( $cookie, $key ) );
t( 'private address is never cached', str_contains( $body, 'no-store' ) && str_contains( $body, 'X-LiteSpeed-Cache-Control: no-cache' ) );
t( 'private address works without the last slash', 302 === get( "/wp-admin-$key" )[0] );
$form = get( '/wp-login.php', $cookie )[1];
t( 'open: login form with the cookie', str_contains( $form, 'user_login' ) );
t( 'login form is never cached', str_contains( $form, 'no-store' ) && str_contains( $form, 'X-LiteSpeed-Cache-Control: no-cache' ) );
t( 'open: lost password with the cookie', 200 === get( '/wp-login.php?action=lostpassword', $cookie )[0] );
t( 'open: wp-admin with the cookie goes to the login page', 302 === get( '/wp-admin/', $cookie )[0] );
t( 'reset links in emails still work', 404 !== get( '/wp-login.php?action=rp&key=x&login=y' )[0] );
t( 'admin-ajax still answers visitors', 400 === get( '/wp-admin/admin-ajax.php' )[0] );
t( 'enquiry form still works', in_array( get( '/wp-admin/admin-post.php', '', array( 'action' => 'mabatau_enquiry' ) )[0], array( 302, 303 ), true ) );
$home = get( '/' );
t( 'home page works and does not give the key away', 200 === $home[0] && ! str_contains( $home[1], $key ) );
echo $fail ? "$fail FAILED\n" : "ALL PASSED\n";
exit( $fail ? 1 : 0 );
