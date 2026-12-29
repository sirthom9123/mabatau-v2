<?php
/**
 * Smoke test for a local install with the site setup run. CLI only, never deployed.
 *   php tests/mabatau-smoke.php [http://localhost:8091]
 * Saves one test enquiry and deletes it again. Refuses to run outside a local environment.
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}
$base                      = rtrim( $argv[1] ?? 'http://localhost:8091', '/' );
$_SERVER['HTTP_HOST']      = (string) preg_replace( '#^https?://#', '', $base );
$_SERVER['REQUEST_URI']    = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
require dirname( __DIR__ ) . '/wp-load.php';
if ( 'local' !== wp_get_environment_type() ) {
	exit( "Local environments only.\n" );
}

$failed = 0;
function check( $name, $ok, $detail = '' ) {
	global $failed;
	$failed += $ok ? 0 : 1;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok || '' === $detail ? '' : ' -> ' . $detail ) . "\n";
}
function fetch( $path, $args = array() ) {
	global $base;
	$r = wp_remote_request( $base . $path, $args + array( 'redirection' => 0, 'timeout' => 30 ) );
	return is_wp_error( $r ) ? array( 0, $r->get_error_message(), '' ) : array( wp_remote_retrieve_response_code( $r ), wp_remote_retrieve_body( $r ), (string) wp_remote_retrieve_header( $r, 'location' ) );
}

// Pages: status, placeholder text, statistics, foreign requests, one H1, noindex, meta description.
foreach ( array_keys( mabatau_setup_pages() ) as $path ) {
	$url                  = 'home' === $path ? '/' : "/$path/";
	list( $code, $html )  = fetch( $url );
	$body                 = (string) preg_replace( '#<(script|style)\b.*?</\1>#s', '', (string) strstr( $html, '<body' ) );
	$text                 = html_entity_decode( wp_strip_all_tags( $body ) );
	$alts                 = preg_match_all( '#(?:alt|aria-label|content|title)="([^"]*)"#', $html, $m ) ? implode( ' ', $m[1] ) : '';
	check( "$url returns 200", 200 === $code, (string) $code );
	check( "$url has no [placeholder] text", ! preg_match( '/\[[^\]]*\]?|lorem ipsum/i', "$text $alts", $hit ), $hit[0] ?? '' );
	check( "$url shows no statistics", ! preg_match( '/\d+\s*(%|\+|percent|years? of|projects|clients|employees|people|jobs)/i', $text, $hit ), $hit[0] ?? '' );
	check( "$url has one H1 and a description", 1 === substr_count( $body, '<h1' ) && str_contains( $html, '<meta name="description"' ) );
	check( "$url is noindex off production", (bool) preg_match( "#name='robots' content='[^']*noindex#", $html ) );
	preg_match_all( '#<(?:script|img|iframe|link(?=[^>]*rel=.(?:stylesheet|preload|preconnect|dns-prefetch|icon)))\b[^>]*?(?:src|href)=["\'](https?://[^"\']+)#', $html, $m );
	$foreign = array_filter( $m[1], static fn( $u ) => ! str_starts_with( $u, $base ) );
	check( "$url loads nothing from other hosts", ! $foreign, implode( ' ', $foreign ) );
	check( "$url images have alt text", ! preg_match( '#<img(?![^>]*\balt=")[^>]*>#', $body, $hit ), $hit[0] ?? '' );
}

// Old URLs, with and without the slash.
foreach ( mabatau_redirects_builtin() as $from => $to ) {
	foreach ( array( $from, $from . '/' ) as $old ) {
		list( $code, , $location ) = fetch( $old );
		check( "$old 301 to $to", 301 === $code && ( str_starts_with( $to, '/' ) ? $base . $to : $to ) === $location, "$code $location" );
	}
}
check( 'new service page is not redirected', '' === mabatau_redirect_target( '/services/water-and-pump-services/' ) );
check( 'extra redirects: only paths on this site', '/old/ /new/' === mabatau_redirects_sanitize_text( "/old/ /new/\nnope\n/x https://evil.example/\n/ /loop/\n/same /same/" ) );
preg_match_all( '#<a\b[^>]*href="https://mse-training\.co\.za/"[^>]*>#', fetch( '/' )[1], $school );
check( 'School of Excellence links (menu, band, footer) open the training site in a new tab', 3 === count( $school[0] ) && 3 === count( preg_grep( '#target="_blank"#', $school[0] ) ) && 3 === count( preg_grep( '#noopener#', $school[0] ) ), implode( ' ', $school[0] ) );
check( 'School of Excellence has no page here', 404 === fetch( '/school-of-excellence/' )[0] );
foreach ( array( '/', '/contact/', '/privacy-policy/', '/terms/' ) as $path ) {
	$html = fetch( $path )[1];
	check( "$path shows the right email address", str_contains( $html, 'info@mabataugroup.co.za' ) && ! str_contains( $html, 'info@mabataugroup.com' ) );
}
check( 'mail route follows wp-config', ( mabatau_smtp_on() ? 'smtp' : ( '' !== mabatau_resend_config( 'API_KEY' ) ? 'resend' : 'server' ) ) === mabatau_mail_route() );
check( 'privacy policy does not name Resend', ! str_contains( fetch( '/privacy-policy/' )[1], 'Resend' ) );
check( 'unknown page is 404', 404 === fetch( '/no-such-page/' )[0] );
check( 'empty projects archive is 404', wp_count_posts( 'mabatau_project' )->publish > 0 || 404 === fetch( '/projects/' )[0] );

// Enquiry form rules.
check( 'stamp: fresh, forged, garbage', mabatau_form_age( mabatau_form_stamp() ) < 3 && -1 === mabatau_form_age( ( time() - 60 ) . '.' . explode( '.', mabatau_form_stamp() )[1] ) && -1 === mabatau_form_age( 'x' ) );
list( $clean, $errors ) = mabatau_validate_enquiry( array( 'name' => array( 'x' ), 'phone' => '12', 'need' => "<b>One</b>\ntwo" ) );
check( 'validation: array, short phone, no consent rejected', isset( $errors['name'], $errors['phone'], $errors['consent'] ) && ! isset( $errors['need'] ) );
check( 'validation: tags stripped, lines kept', "One\ntwo" === $clean['need'] );

// A real submit through the site. The rate limit counter is put back afterwards.
$rl      = 'mabatau_rl_' . substr( wp_hash( '127.0.0.1', 'nonce' ), 0, 20 );
$rl6     = 'mabatau_rl_' . substr( wp_hash( '::1', 'nonce' ), 0, 20 );
$count   = static fn() => count( get_posts( array( 'post_type' => 'mabatau_enquiry', 'post_status' => 'private', 'posts_per_page' => -1, 'fields' => 'ids' ) ) );
$before  = $count();
$contact = get_page_by_path( 'contact' );
preg_match( '#name="mf_nonce" value="([^"]+)"#', fetch( '/contact/' )[1], $nonce );
$good = array(
	'action'   => 'mabatau_enquiry',
	'mf_nonce' => $nonce[1] ?? '',
	'mf_page'  => $contact->ID,
	'mf_ts'    => mabatau_form_stamp( time() - 30 ),
	'name'     => 'Smoke "Test" O\'Neil',
	'phone'    => '051 000 0000',
	'need'     => "Line one\nLine \\two",
	'consent'  => '1',
);
$send = static fn( $change ) => fetch( '/wp-admin/admin-post.php', array( 'method' => 'POST', 'body' => array_merge( $good, $change ) ) );

check( 'bad nonce refused', str_contains( $send( array( 'mf_nonce' => 'bad' ) )[2], 'mf_err=expired' ) );
$send( array( MABATAU_FORM_HONEYPOT => 'spam' ) );
$send( array( 'mf_ts' => mabatau_form_stamp() ) );
wp_cache_flush();
check( 'honeypot and too-fast posts are not saved', $before === $count() );
$fast = $send( array( 'mf_ts' => mabatau_form_stamp() ) )[2];
check( 'too fast: told it was not sent', ! str_contains( $fast, 'sent=1' ) && str_contains( fetch( (string) str_replace( $base, '', strtok( $fast, '#' ) ) )[1], 'Nothing was sent yet' ) );
$back = $send( array( 'consent' => '' ) )[2];
$page = fetch( (string) str_replace( $base, '', strtok( $back, '#' ) ) )[1];
check( 'no consent: sent back with message and old values', str_contains( $page, 'mf-consent-error' ) && str_contains( $page, 'Smoke &quot;Test&quot;' ) );
preg_match( '#name="mf_ts" value="([^"]+)"#', $page, $stamp );
check( 'after an error the first timestamp is kept, so a quick fix goes through', mabatau_form_age( $stamp[1] ?? '' ) >= 30 );
$cache = wp_remote_retrieve_header( wp_remote_get( $base . '/contact/' ), 'cache-control' );
check( 'pages with the form are not cached', str_contains( (string) $cache, 'no-store' ), (string) $cache );
$sent = $send( array( 'mf_ts' => $stamp[1] ?? '' ) );
wp_cache_flush();
$ids = get_posts( array( 'post_type' => 'mabatau_enquiry', 'post_status' => 'private', 'posts_per_page' => 1, 'fields' => 'ids' ) );
check( 'good enquiry is saved once', 303 === $sent[0] && str_contains( $sent[2], 'sent=1' ) && $before + 1 === $count(), $sent[0] . ' ' . $sent[2] );

if ( $before + 1 === $count() ) {
	$id     = $ids[0];
	$fields = get_post_meta( $id, 'mabatau_enquiry_fields', true );
	check( 'values stored exactly, with the page it came from', $good['name'] === get_post( $id )->post_title && str_replace( "\r", '', $fields['What do you need?'] ) === $good['need'] && str_contains( $fields['Sent from'], '/contact/' ) );
	check( 'mail result recorded', '' !== mabatau_enquiry_mail_text( (string) get_post_meta( $id, 'mabatau_enquiry_mail', true ) ) );

	$public = fetch( "/?post_type=mabatau_enquiry&p=$id" );
	check( 'visitor cannot open it', ! str_contains( $public[1], '051 000 0000' ) && ! str_contains( $public[1], 'Smoke' ), (string) $public[0] );
	check( 'not in REST, search or sitemap', 404 === fetch( '/wp-json/wp/v2/mabatau_enquiry' )[0] && ! str_contains( fetch( '/?s=Smoke' )[1], 'O&#8217;Neil' ) && ! str_contains( fetch( '/wp-sitemap.xml' )[1], 'enquiry' ) );
	foreach ( array( 'subscriber', 'author', 'editor' ) as $role ) {
		$user = new WP_User( 0 );
		$user->add_role( $role );
		check( "$role cannot read, edit, list or delete enquiries", ! $user->has_cap( 'read_post', $id ) && ! $user->has_cap( 'edit_post', $id ) && ! $user->has_cap( 'delete_post', $id ) && ! $user->has_cap( get_post_type_object( 'mabatau_enquiry' )->cap->edit_posts ) );
	}
	$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
	check( 'administrator can', $admin->has_cap( 'edit_post', $id ) );
	wp_delete_post( $id, true );
}
foreach ( array( $rl, $rl6 ) as $key ) {
	delete_transient( $key );
	set_transient( $key, MABATAU_FORM_MAX_PER_HOUR, 60 );
}
wp_cache_flush();
check( 'rate limit refuses', str_contains( $send( array() )[2], 'mf_err=limit' ) );
delete_transient( $rl );
delete_transient( $rl6 );

// Milestones and hardening.
$item = mabatau_milestone_sanitize( array( 'year' => '<b>2019</b>', 'band' => 'pink', 'focus' => 900 ) );
check( 'milestone values cleaned', '2019' === $item['year'] && 'soil' === $item['band'] && 100 === $item['focus'] );
check( 'journey and Home show the milestones', count( mabatau_get_milestones() ) === substr_count( fetch( '/our-journey/' )[1], 'class="mb-year"' ) && str_contains( fetch( '/' )[1], 'class="mb-milestones"' ) );
check( 'file editing and XML-RPC off', DISALLOW_FILE_EDIT && false === apply_filters( 'xmlrpc_enabled', true ) );
check( 'users hidden from REST', 404 === fetch( '/wp-json/wp/v2/users' )[0] );
check( 'WordPress version hidden', ! str_contains( fetch( '/' )[1], 'ver=' . get_bloginfo( 'version' ) ) );

$login = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
check( 'author archive and search are 404', 404 === fetch( '/author/' . $login->user_nicename . '/' )[0] && 404 === fetch( '/?s=water' )[0] );
foreach ( array( '/?s=water&feed=rss2', '/author/' . $login->user_nicename . '/feed/', '/feed/' ) as $feed ) {
	check( "$feed does not name the login", ! str_contains( fetch( $feed )[1], $login->user_login ) );
}
foreach ( array( '', '?action=x', '?action=RP' ) as $query ) {
	$try = fetch( '/wp-login.php' . $query, array( 'method' => 'POST', 'body' => array( 'log' => 'nobody-here', 'pwd' => 'wrong' ) ) )[1];
	check( "wp-login.php$query gives nothing away", str_contains( $try, 'The login details are not correct' ) && ! str_contains( $try, 'not registered' ) );
}
foreach ( array( '127.0.0.1', '::1' ) as $ip ) {
	delete_transient( 'mabatau_login_' . substr( wp_hash( $ip, 'nonce' ), 0, 20 ) );
}
$embed = fetch( '/wp-json/oembed/1.0/embed?url=' . rawurlencode( $base . '/contact/' ) );
check( 'oEmbed does not name the author', 200 === $embed[0] && ! str_contains( $embed[1], 'author_' ) );

echo $failed ? "$failed FAILED\n" : "ALL PASSED\n";
exit( $failed ? 1 : 0 );
