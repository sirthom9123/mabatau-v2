<?php
/**
 * Enquiries: every form entry is saved as a private mabatau_enquiry post. Admins only (personal data, POPIA).
 *
 * @package MabatauCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register the enquiry post type. Every capability needs manage_options.
 */
function mabatau_register_enquiry_type() {
	register_post_type(
		'mabatau_enquiry',
		array(
			'labels'              => array(
				'name'          => __( 'Enquiries', 'mabatau' ),
				'singular_name' => __( 'Enquiry', 'mabatau' ),
				'edit_item'     => __( 'Enquiry', 'mabatau' ),
				'all_items'     => __( 'All enquiries', 'mabatau' ),
				'menu_name'     => __( 'Enquiries', 'mabatau' ),
			),
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_rest'        => false,
			'menu_icon'           => 'dashicons-email-alt',
			'menu_position'       => 22,
			'supports'            => array( 'title' ),
			'map_meta_cap'        => false,
			'capabilities'        => array(
				'edit_post'          => 'manage_options',
				'read_post'          => 'manage_options',
				'delete_post'        => 'manage_options',
				'edit_posts'         => 'manage_options',
				'edit_others_posts'  => 'manage_options',
				'delete_posts'       => 'manage_options',
				'publish_posts'      => 'manage_options',
				'read_private_posts' => 'manage_options',
				'create_posts'       => 'do_not_allow',
			),
		)
	);
}
add_action( 'init', 'mabatau_register_enquiry_type' );

/**
 * Save an enquiry.
 *
 * @param array<string,string> $rows  Label => clean value, in display order.
 * @param array<string,string> $clean Clean values keyed by field name.
 * @return int|WP_Error Post ID.
 */
function mabatau_save_enquiry( $rows, $clean ) {
	$post_id = wp_insert_post(
		array(
			'post_type'   => 'mabatau_enquiry',
			'post_status' => 'private',
			'post_title'  => wp_slash( $clean['name'] ),
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}
	update_post_meta( $post_id, 'mabatau_enquiry_phone', wp_slash( $clean['phone'] ) );
	update_post_meta( $post_id, 'mabatau_enquiry_fields', wp_slash( $rows ) );

	/**
	 * An enquiry was saved.
	 *
	 * @param int   $post_id Enquiry post ID.
	 * @param array $clean   Clean values keyed by field name.
	 */
	do_action( 'mabatau_enquiry_created', $post_id, $clean );
	return $post_id;
}

/**
 * Email an enquiry to the address in settings, and record how that went.
 *
 * @param array<string,string> $rows       Label => value.
 * @param string               $name       Visitor name.
 * @param int                  $enquiry_id Enquiry post ID.
 */
function mabatau_send_enquiry_email( $rows, $name, $enquiry_id ) {
	$to = mabatau_setting( 'enquiry_email' );
	if ( '' === $to ) {
		update_post_meta( $enquiry_id, 'mabatau_enquiry_mail', 'no-address' );
		return;
	}
	$lines = array();
	foreach ( $rows as $label => $value ) {
		$lines[] = $label . ":\n" . $value . "\n";
	}
	$lines[] = '---';
	$lines[] = __( 'Saved in WordPress:', 'mabatau' ) . ' ' . admin_url( 'post.php?post=' . $enquiry_id . '&action=edit' );

	/* translators: %s: visitor name */
	$subject = preg_replace( '/[\r\n]+/', ' ', sprintf( __( 'Website enquiry: %s', 'mabatau' ), $name ) );
	$route   = mabatau_mail_route();
	$reason  = '';
	$catch   = static function ( $error ) use ( &$reason ) {
		$reason = is_wp_error( $error ) ? $error->get_error_message() : '';
	};
	add_action( 'wp_mail_failed', $catch );
	$sent    = wp_mail( $to, $subject, implode( "\n", $lines ), array( 'Content-Type: text/plain; charset=UTF-8' ) );
	remove_action( 'wp_mail_failed', $catch );
	update_post_meta( $enquiry_id, 'mabatau_enquiry_mail', $route . ( $sent ? '-ok' : '-failed' ) );
	if ( ! $sent && '' !== $reason ) {
		update_post_meta( $enquiry_id, 'mabatau_enquiry_mail_error', wp_slash( wp_html_excerpt( $reason, 300 ) ) );
	}
}

/**
 * Plain words for the mail result.
 *
 * @param string $result Stored result.
 * @return string
 */
function mabatau_enquiry_mail_text( $result ) {
	$texts = array(
		'no-address'    => __( 'Not emailed: no enquiry address is set in Settings > Mabatau.', 'mabatau' ),
		'smtp-ok'       => __( 'Email accepted by the mail server (SMTP).', 'mabatau' ),
		'smtp-failed'   => __( 'Email FAILED through SMTP. The enquiry is saved here.', 'mabatau' ),
		'resend-ok'     => __( 'Email accepted by Resend.', 'mabatau' ),
		'resend-failed' => __( 'Email FAILED through Resend. The enquiry is saved here.', 'mabatau' ),
		'server-ok'     => __( 'Email accepted by the server (no SMTP or Resend set).', 'mabatau' ),
		'server-failed' => __( 'Email FAILED through the server (no SMTP or Resend set). The enquiry is saved here.', 'mabatau' ),
	);
	return $texts[ $result ] ?? '';
}

/**
 * Read-only details box on the enquiry screen.
 */
function mabatau_enquiry_meta_box() {
	add_meta_box( 'mabatau_enquiry_details', __( 'Details', 'mabatau' ), 'mabatau_enquiry_meta_box_render', 'mabatau_enquiry', 'normal', 'high' );
	remove_meta_box( 'submitdiv', 'mabatau_enquiry', 'side' );
}
add_action( 'add_meta_boxes', 'mabatau_enquiry_meta_box' );

/**
 * Render the enquiry details.
 *
 * @param WP_Post $post Post.
 */
function mabatau_enquiry_meta_box_render( $post ) {
	$fields = get_post_meta( $post->ID, 'mabatau_enquiry_fields', true );
	/* translators: %s: date */
	echo '<p>' . esc_html( sprintf( __( 'Received %s', 'mabatau' ), get_the_date( 'j F Y, H:i', $post ) ) ) . '</p>';
	echo '<p><strong>' . esc_html( mabatau_enquiry_mail_text( (string) get_post_meta( $post->ID, 'mabatau_enquiry_mail', true ) ) ) . '</strong></p>';
	$reason = (string) get_post_meta( $post->ID, 'mabatau_enquiry_mail_error', true );
	if ( '' !== $reason ) {
		/* translators: %s: technical reason */
		echo '<p>' . esc_html( sprintf( __( 'Reason: %s', 'mabatau' ), $reason ) ) . '</p>';
	}
	echo '<table class="widefat striped"><tbody>';
	foreach ( is_array( $fields ) ? $fields : array() as $label => $value ) {
		echo '<tr><th style="width:30%">' . esc_html( $label ) . '</th><td>' . nl2br( esc_html( $value ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
	$delete = get_delete_post_link( $post->ID );
	if ( $delete ) {
		printf( '<p><a class="submitdelete" href="%s">%s</a></p>', esc_url( $delete ), esc_html__( 'Move to Trash', 'mabatau' ) );
	}
}

/**
 * Enquiry list columns.
 *
 * @param array $columns Columns.
 * @return array
 */
function mabatau_enquiry_columns( $columns ) {
	return array(
		'cb'            => $columns['cb'] ?? '',
		'title'         => __( 'Name', 'mabatau' ),
		'mabatau_phone' => __( 'Phone', 'mabatau' ),
		'mabatau_mail'  => __( 'Email', 'mabatau' ),
		'date'          => __( 'Received', 'mabatau' ),
	);
}
add_filter( 'manage_mabatau_enquiry_posts_columns', 'mabatau_enquiry_columns' );

/**
 * Print enquiry columns.
 *
 * @param string $column  Column.
 * @param int    $post_id Post ID.
 */
function mabatau_enquiry_column_value( $column, $post_id ) {
	if ( 'mabatau_phone' === $column ) {
		echo esc_html( (string) get_post_meta( $post_id, 'mabatau_enquiry_phone', true ) );
	} elseif ( 'mabatau_mail' === $column ) {
		echo esc_html( mabatau_enquiry_mail_text( (string) get_post_meta( $post_id, 'mabatau_enquiry_mail', true ) ) );
	}
}
add_action( 'manage_mabatau_enquiry_posts_custom_column', 'mabatau_enquiry_column_value', 10, 2 );
