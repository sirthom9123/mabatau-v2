<?php
/**
 * How wp_mail() sends: SMTP if it is configured, else Resend if it is, else the server's own mail.
 *
 * Config lives in wp-config, never in the repo:
 *   MABATAU_SMTP_HOST / MABATAU_SMTP_USER / MABATAU_SMTP_PASS / MABATAU_SMTP_PORT (465 if left out)
 *   MABATAU_RESEND_API_KEY / MABATAU_RESEND_FROM_EMAIL / MABATAU_RESEND_FROM_NAME
 * SMTP sends from the mailbox it logs in to, always encrypted.
 * Resend has no default sender: the address must be on a domain verified in Resend.
 *
 * @package MabatauCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read an SMTP setting from wp-config.
 *
 * @param string $name HOST|USER|PASS|PORT.
 * @return string
 */
function mabatau_smtp_config( $name ) {
	$constant = 'MABATAU_SMTP_' . $name;
	return defined( $constant ) ? (string) constant( $constant ) : '';
}

/**
 * Has SMTP been chosen? True as soon as one setting is filled in, so a half-done setup is reported, not ignored.
 *
 * @return bool
 */
function mabatau_smtp_on() {
	return '' !== mabatau_smtp_config( 'HOST' ) . mabatau_smtp_config( 'USER' ) . mabatau_smtp_config( 'PASS' );
}

/**
 * Which route wp_mail() takes.
 *
 * @return string smtp|resend|server
 */
function mabatau_mail_route() {
	if ( mabatau_smtp_on() ) {
		return 'smtp';
	}
	return '' !== mabatau_resend_config( 'API_KEY' ) ? 'resend' : 'server';
}

/**
 * Stop with a clear reason when the SMTP settings are incomplete.
 *
 * @param null|bool $result Null to let WordPress send.
 * @return null|bool
 */
function mabatau_smtp_check( $result ) {
	if ( null !== $result || ! mabatau_smtp_on() ) {
		return $result;
	}
	if ( '' === mabatau_smtp_config( 'HOST' ) || '' === mabatau_smtp_config( 'PASS' ) || ! is_email( mabatau_smtp_config( 'USER' ) ) ) {
		do_action( 'wp_mail_failed', new WP_Error( 'mabatau_smtp_incomplete', 'SMTP: MABATAU_SMTP_HOST, MABATAU_SMTP_USER (the full email address) and MABATAU_SMTP_PASS are all needed.' ) );
		return false;
	}
	return $result;
}
add_filter( 'pre_wp_mail', 'mabatau_smtp_check', 5 );

/**
 * Point PHPMailer at the SMTP server.
 *
 * @param PHPMailer\PHPMailer\PHPMailer $mailer Mailer.
 */
function mabatau_smtp_setup( $mailer ) {
	if ( ! mabatau_smtp_on() ) {
		return;
	}
	$port = (int) mabatau_smtp_config( 'PORT' );
	$port = $port > 0 ? $port : 465;
	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's names.
	$mailer->isSMTP();
	$mailer->Host       = mabatau_smtp_config( 'HOST' );
	$mailer->Port       = $port;
	$mailer->SMTPSecure = 465 === $port ? 'ssl' : 'tls';
	$mailer->SMTPAuth   = true;
	$mailer->Username   = mabatau_smtp_config( 'USER' );
	$mailer->Password   = mabatau_smtp_config( 'PASS' );
	$mailer->Timeout    = 15;
	// phpcs:enable
}
add_action( 'phpmailer_init', 'mabatau_smtp_setup' );

/**
 * Send from the mailbox that logs in. Mail servers refuse or distrust any other sender.
 *
 * @param string $email Sender address.
 * @return string
 */
function mabatau_smtp_from( $email ) {
	return mabatau_smtp_on() ? mabatau_smtp_config( 'USER' ) : $email;
}
add_filter( 'wp_mail_from', 'mabatau_smtp_from', 20 );

/**
 * Sender name.
 *
 * @param string $name Sender name.
 * @return string
 */
function mabatau_smtp_from_name( $name ) {
	return mabatau_smtp_on() && 'WordPress' === $name ? 'Mabatau Group' : $name;
}
add_filter( 'wp_mail_from_name', 'mabatau_smtp_from_name', 20 );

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
	if ( null !== $result || mabatau_smtp_on() || '' === $key || ! empty( $atts['attachments'] ) ) {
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
