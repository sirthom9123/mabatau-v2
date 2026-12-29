<?php
/**
 * Send wp_mail() through the Resend HTTP API when a key is configured (production).
 *
 * Config lives in wp-config, never in the repo:
 *   MABATAU_RESEND_API_KEY / MABATAU_RESEND_FROM_EMAIL / MABATAU_RESEND_FROM_NAME
 * There is no default sender: the address must be on a domain verified in Resend.
 * Without a key, WordPress sends mail the normal way.
 *
 * @package MabatauCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read a Resend setting from wp-config.
 *
 * @param string $name API_KEY|FROM_EMAIL|FROM_NAME.
 * @return string
 */
function mabatau_resend_config( $name ) {
	$constant = 'MABATAU_RESEND_' . $name;
	if ( defined( $constant ) && '' !== (string) constant( $constant ) ) {
		return (string) constant( $constant );
	}
	return 'FROM_NAME' === $name ? 'Mabatau Group' : '';
}

/**
 * Split a wp_mail address list into clean addresses.
 *
 * @param string|string[] $list Addresses.
 * @return string[]
 */
function mabatau_resend_addresses( $list ) {
	$list = is_array( $list ) ? $list : explode( ',', (string) $list );
	$out  = array();
	foreach ( $list as $item ) {
		$item = trim( (string) $item );
		if ( preg_match( '/<([^>]+)>/', $item, $m ) ) {
			$item = $m[1];
		}
		$item = sanitize_email( $item );
		if ( is_email( $item ) ) {
			$out[] = $item;
		}
	}
	return $out;
}

/**
 * Short-circuit wp_mail() and send through Resend.
 *
 * @param null|bool $result Null to let WordPress send.
 * @param array     $atts   to, subject, message, headers, attachments.
 * @return null|bool
 */
function mabatau_resend_send( $result, $atts ) {
	$key = mabatau_resend_config( 'API_KEY' );
	if ( null !== $result || '' === $key || ! empty( $atts['attachments'] ) ) {
		return $result;
	}

	$to = mabatau_resend_addresses( $atts['to'] ?? array() );
	if ( ! $to ) {
		return $result;
	}

	$headers = $atts['headers'] ?? array();
	$headers = is_array( $headers ) ? $headers : explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) );
	$is_html = false;
	$reply   = array();
	$cc      = array();
	$bcc     = array();
	foreach ( $headers as $header ) {
		if ( ! str_contains( (string) $header, ':' ) ) {
			continue;
		}
		list( $name, $value ) = array_map( 'trim', explode( ':', (string) $header, 2 ) );
		switch ( strtolower( $name ) ) {
			case 'content-type':
				$is_html = str_contains( strtolower( $value ), 'text/html' );
				break;
			case 'reply-to':
				$reply = array_merge( $reply, mabatau_resend_addresses( $value ) );
				break;
			case 'cc':
				$cc = array_merge( $cc, mabatau_resend_addresses( $value ) );
				break;
			case 'bcc':
				$bcc = array_merge( $bcc, mabatau_resend_addresses( $value ) );
				break;
		}
	}

	$from_name  = str_replace( array( '"', "\r", "\n" ), '', mabatau_resend_config( 'FROM_NAME' ) );
	$from_email = sanitize_email( mabatau_resend_config( 'FROM_EMAIL' ) );
	if ( ! is_email( $from_email ) ) {
		do_action( 'wp_mail_failed', new WP_Error( 'mabatau_resend_no_sender', 'Resend: MABATAU_RESEND_FROM_EMAIL is missing or not valid.' ) );
		return false;
	}
	$payload = array(
		'from'    => sprintf( '%s <%s>', $from_name, $from_email ),
		'to'      => $to,
		'subject' => preg_replace( '/[\r\n]+/', ' ', (string) ( $atts['subject'] ?? '' ) ),
	);
	$payload[ $is_html ? 'html' : 'text' ] = (string) ( $atts['message'] ?? '' );
	if ( $reply ) {
		$payload['reply_to'] = $reply;
	}
	if ( $cc ) {
		$payload['cc'] = $cc;
	}
	if ( $bcc ) {
		$payload['bcc'] = $bcc;
	}

	$response = wp_remote_post(
		'https://api.resend.com/emails',
		array(
			'timeout' => 15,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( $payload ),
		)
	);

	$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	if ( $code >= 200 && $code < 300 ) {
		return true;
	}

	// Report the failure without the key or the message body.
	$reason = is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . $code . ' ' . wp_remote_retrieve_body( $response );
	do_action(
		'wp_mail_failed',
		new WP_Error(
			'mabatau_resend_failed',
			'Resend: ' . wp_html_excerpt( $reason, 300 ),
			array(
				'to'      => $to,
				'subject' => $payload['subject'],
			)
		)
	);
	return false;
}
add_filter( 'pre_wp_mail', 'mabatau_resend_send', 10, 2 );

/**
 * Log mail failures to the PHP error log (no message bodies).
 *
 * @param WP_Error $error Error.
 */
function mabatau_log_mail_failure( $error ) {
	if ( is_wp_error( $error ) ) {
		error_log( 'mabatau-core mail failed: ' . $error->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}
add_action( 'wp_mail_failed', 'mabatau_log_mail_failure' );
