<?php
/**
 * The enquiry form: shortcode [mabatau_enquiry].
 *
 * Posts go to admin-post.php. Checks: nonce, honeypot, minimum fill time, rate limit per IP,
 * field validation. Good entries are saved as enquiries and emailed.
 *
 * @package MabatauCore
 */

defined( 'ABSPATH' ) || exit;

const MABATAU_FORM_MIN_SECONDS  = 3;
const MABATAU_FORM_MAX_PER_HOUR = 10;
const MABATAU_FORM_HONEYPOT     = 'mf_website';
const MABATAU_FORM_ID           = 'mabatau-enquiry';

/**
 * Register the stylesheet; it is enqueued only on pages with the form.
 */
function mabatau_forms_register_assets() {
	wp_register_style( 'mabatau-forms', MABATAU_CORE_URL . 'assets/css/forms.css', array(), MABATAU_CORE_VERSION );
}
add_action( 'init', 'mabatau_forms_register_assets' );
add_shortcode( 'mabatau_enquiry', 'mabatau_enquiry_shortcode' );

/**
 * Never cache a page with the form: it holds a nonce, and after an error the visitor's own details.
 */
function mabatau_form_no_cache() {
	if ( ! is_singular() || ! has_shortcode( (string) get_queried_object()->post_content, 'mabatau_enquiry' ) ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- shared by cache plugins.
	}
	nocache_headers();
	header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private' );
}
add_action( 'template_redirect', 'mabatau_form_no_cache' );

/**
 * The form fields.
 *
 * @return array<string,array<string,mixed>>
 */
function mabatau_enquiry_fields() {
	return array(
		'name'  => array(
			'label'        => __( 'Name', 'mabatau' ),
			'type'         => 'text',
			'max'          => 100,
			'autocomplete' => 'name',
			'empty'        => __( 'Enter your name.', 'mabatau' ),
		),
		'phone' => array(
			'label'        => __( 'Phone', 'mabatau' ),
			'type'         => 'tel',
			'max'          => 25,
			'autocomplete' => 'tel',
			'empty'        => __( 'Enter a phone number we can call you on.', 'mabatau' ),
		),
		'need'  => array(
			'label' => __( 'What do you need?', 'mabatau' ),
			'type'  => 'textarea',
			'max'   => 3000,
			'empty' => __( 'Tell us what you need.', 'mabatau' ),
		),
	);
}

/**
 * Signed timestamp so we can tell how fast a form was filled in.
 *
 * @param int|null $time Unix time, now by default.
 * @return string
 */
function mabatau_form_stamp( $time = null ) {
	$time = (string) ( $time ?? time() );
	return $time . '.' . substr( wp_hash( 'mabatau_form|' . $time, 'nonce' ), 0, 16 );
}

/**
 * Seconds since the form was shown, or -1 if the stamp is missing or forged.
 *
 * @param string $stamp Posted stamp.
 * @return int
 */
function mabatau_form_age( $stamp ) {
	$time = strtok( $stamp, '.' );
	if ( ! is_string( $time ) || ! ctype_digit( $time ) || ! hash_equals( mabatau_form_stamp( (int) $time ), $stamp ) ) {
		return -1;
	}
	return time() - (int) $time;
}

/**
 * Fixed messages for problems that are not about one field.
 *
 * @return array<string,string>
 */
function mabatau_form_error_codes() {
	return array(
		'expired' => __( 'This form expired. Please fill it in again.', 'mabatau' ),
		'limit'   => __( 'Too many attempts from this connection. Please try again in an hour, or call 063 755 8272.', 'mabatau' ),
		'save'    => __( 'Something went wrong on our side. Please try again, or call 063 755 8272.', 'mabatau' ),
	);
}

/**
 * Errors and old values carried back after a failed submit.
 *
 * @return array{errors:array<string,string>,values:array<string,mixed>}
 */
function mabatau_form_state() {
	static $state = null;
	if ( null !== $state ) {
		return $state;
	}
	$state = array(
		'errors' => array(),
		'values' => array(),
	);
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only lookups by random token.
	$token = isset( $_GET['mf'] ) ? sanitize_key( wp_unslash( $_GET['mf'] ) ) : '';
	$code  = isset( $_GET['mf_err'] ) ? sanitize_key( wp_unslash( $_GET['mf_err'] ) ) : '';
	// phpcs:enable
	if ( $token ) {
		$stored = get_transient( 'mabatau_form_' . $token );
		if ( is_array( $stored ) ) {
			$state = $stored;
			// The values hold personal data: one read only.
			delete_transient( 'mabatau_form_' . $token );
		}
	}
	$messages = mabatau_form_error_codes();
	if ( isset( $messages[ $code ] ) ) {
		$state['errors']['form'] = $messages[ $code ];
	}
	return $state;
}

/**
 * [mabatau_enquiry] shortcode.
 *
 * @return string
 */
function mabatau_enquiry_shortcode() {
	wp_enqueue_style( 'mabatau-forms' );
	ob_start();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only.
	if ( isset( $_GET['sent'] ) ) {
		?>
	<div class="mf-thanks" id="<?php echo esc_attr( MABATAU_FORM_ID ); ?>" role="status" tabindex="-1">
		<h3><?php esc_html_e( 'Thank you. Your enquiry is with us.', 'mabatau' ); ?></h3>
		<p><?php esc_html_e( 'We will call you on the number you gave.', 'mabatau' ); ?></p>
	</div>
		<?php
		return (string) ob_get_clean();
	}

	$state  = mabatau_form_state();
	$errors = $state['errors'];
	$values = $state['values'];
	?>
	<form class="mf-form" id="<?php echo esc_attr( MABATAU_FORM_ID ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'mabatau_enquiry', 'mf_nonce', false ); ?>
		<input type="hidden" name="action" value="mabatau_enquiry">
		<input type="hidden" name="mf_page" value="<?php echo esc_attr( (string) get_queried_object_id() ); ?>">
		<input type="hidden" name="mf_ts" value="<?php echo esc_attr( $state['stamp'] ?? mabatau_form_stamp() ); ?>">
		<div class="mf-hp" aria-hidden="true">
			<label for="mf-hp"><?php esc_html_e( 'Leave this empty', 'mabatau' ); ?></label>
			<input type="text" id="mf-hp" name="<?php echo esc_attr( MABATAU_FORM_HONEYPOT ); ?>" value="" tabindex="-1" autocomplete="off">
		</div>
		<?php if ( $errors ) : ?>
		<div class="mf-summary" role="alert">
			<p><?php echo esc_html( $errors['form'] ?? __( 'Please check the fields below. Nothing was sent.', 'mabatau' ) ); ?></p>
		</div>
			<?php
		endif;
		foreach ( mabatau_enquiry_fields() as $key => $field ) {
			mabatau_render_field( $key, $field, (string) ( $values[ $key ] ?? '' ), $errors[ $key ] ?? '' );
		}
		mabatau_render_consent( ! empty( $values['consent'] ), $errors['consent'] ?? '' );
		?>
		<div><button type="submit" class="mf-submit"><?php esc_html_e( 'Send enquiry', 'mabatau' ); ?></button></div>
	</form>
	<?php
	return (string) ob_get_clean();
}

/**
 * Print the aria attributes and message for a field error.
 *
 * @param string $id    Field ID.
 * @param string $error Error message, if any.
 */
function mabatau_field_error_attrs( $id, $error ) {
	if ( $error ) {
		echo ' aria-invalid="true" aria-describedby="' . esc_attr( $id . '-error' ) . '"';
	}
}

/**
 * Render one field.
 *
 * @param string $key   Field name.
 * @param array  $field Field definition.
 * @param string $value Current value.
 * @param string $error Error message, if any.
 */
function mabatau_render_field( $key, $field, $value, $error ) {
	$id = 'mf-' . $key;
	?>
	<div class="mf-field<?php echo $error ? ' has-error' : ''; ?>">
		<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
		<?php if ( 'textarea' === $field['type'] ) : ?>
		<textarea rows="4" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $key ); ?>" maxlength="<?php echo esc_attr( (string) $field['max'] ); ?>" required<?php mabatau_field_error_attrs( $id, $error ); ?>><?php echo esc_textarea( $value ); ?></textarea>
		<?php else : ?>
		<input type="<?php echo esc_attr( $field['type'] ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>" maxlength="<?php echo esc_attr( (string) $field['max'] ); ?>" autocomplete="<?php echo esc_attr( $field['autocomplete'] ); ?>" required<?php mabatau_field_error_attrs( $id, $error ); ?>>
		<?php endif; ?>
		<?php if ( $error ) : ?>
		<p class="mf-error" id="<?php echo esc_attr( $id . '-error' ); ?>"><?php echo esc_html( $error ); ?></p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * POPIA consent tick.
 *
 * @param bool   $value Ticked.
 * @param string $error Error.
 */
function mabatau_render_consent( $value, $error ) {
	?>
	<div class="mf-field<?php echo $error ? ' has-error' : ''; ?>">
		<label class="mf-consent" for="mf-consent">
			<input type="checkbox" id="mf-consent" name="consent" value="1" required <?php checked( $value ); ?><?php mabatau_field_error_attrs( 'mf-consent', $error ); ?>>
			<span><?php esc_html_e( 'Mabatau may use these details to answer my enquiry.', 'mabatau' ); ?>
			<?php
			printf(
				/* translators: %s: privacy policy link */
				esc_html__( 'See the %s.', 'mabatau' ),
				'<a href="' . esc_url( home_url( '/privacy-policy/' ) ) . '">' . esc_html__( 'privacy policy', 'mabatau' ) . '</a>'
			);
			?>
			</span>
		</label>
		<?php if ( $error ) : ?>
		<p class="mf-error" id="mf-consent-error"><?php echo esc_html( $error ); ?></p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Validate posted values.
 *
 * @param array<string,mixed> $input Unslashed POST data.
 * @return array{0:array<string,mixed>,1:array<string,string>} Clean values, errors.
 */
function mabatau_validate_enquiry( $input ) {
	$clean  = array();
	$errors = array();
	foreach ( mabatau_enquiry_fields() as $key => $field ) {
		$raw   = is_string( $input[ $key ] ?? '' ) ? (string) ( $input[ $key ] ?? '' ) : '';
		$value = trim( 'textarea' === $field['type'] ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw ) );
		if ( '' === $value ) {
			$errors[ $key ] = $field['empty'];
		} elseif ( mb_strlen( $value ) > $field['max'] ) {
			$value = mb_substr( $value, 0, $field['max'] );
			/* translators: %d: number of characters */
			$errors[ $key ] = sprintf( __( 'Use %d characters or fewer.', 'mabatau' ), $field['max'] );
		} elseif ( 'tel' === $field['type'] ) {
			$digits = strlen( (string) preg_replace( '/\D/', '', $value ) );
			if ( ! preg_match( '/^\+?[0-9\s\-().]+$/', $value ) || $digits < 9 || $digits > 15 ) {
				$errors[ $key ] = __( 'Enter a phone number with its code, for example 051 123 4567.', 'mabatau' );
			}
		}
		$clean[ $key ] = $value;
	}
	$clean['consent'] = ! empty( $input['consent'] );
	if ( ! $clean['consent'] ) {
		$errors['consent'] = __( 'Tick the box so that we may call you back.', 'mabatau' );
	}
	return array( $clean, $errors );
}

/**
 * The public page a form was sent from, or 0.
 *
 * @return int
 */
function mabatau_form_page() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only picks which public page to return to.
	$page_id = isset( $_POST['mf_page'] ) ? absint( wp_unslash( $_POST['mf_page'] ) ) : 0;
	return $page_id && is_post_publicly_viewable( $page_id ) ? $page_id : 0;
}

/**
 * Send the visitor back to the form.
 *
 * @param array<string,string> $args Query args.
 * @return never
 */
function mabatau_form_return( $args ) {
	$page_id = mabatau_form_page();
	$url     = $page_id ? (string) get_permalink( $page_id ) : home_url( '/contact/' );
	nocache_headers();
	wp_safe_redirect( add_query_arg( $args, $url ) . '#' . MABATAU_FORM_ID, 303 );
	exit;
}

/**
 * Per-IP rate limit. Counts this attempt and says whether it is over the limit.
 *
 * @return bool
 */
function mabatau_form_rate_limited() {
	$key   = 'mabatau_rl_' . mabatau_client_key();
	$count = (int) get_transient( $key );
	if ( $count >= MABATAU_FORM_MAX_PER_HOUR ) {
		return true;
	}
	set_transient( $key, $count + 1, HOUR_IN_SECONDS );
	return false;
}

/**
 * Handle an enquiry post.
 */
function mabatau_handle_enquiry() {
	if ( ! isset( $_POST['mf_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mf_nonce'] ) ), 'mabatau_enquiry' ) ) {
		mabatau_form_return( array( 'mf_err' => 'expired' ) );
	}
	$input = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitised in mabatau_validate_enquiry().
	if ( ! empty( $input[ MABATAU_FORM_HONEYPOT ] ) ) {
		// Look like a success to a bot. Nothing is saved.
		mabatau_form_return( array( 'sent' => '1' ) );
	}
	// Every attempt counts, valid or not, so failed posts cannot flood the database.
	if ( mabatau_form_rate_limited() ) {
		mabatau_form_return( array( 'mf_err' => 'limit' ) );
	}

	list( $clean, $errors ) = mabatau_validate_enquiry( $input );

	// Too fast looks like a bot, but it can be a person with autofill: say so, never pretend it was sent.
	$stamp = is_string( $input['mf_ts'] ?? null ) ? $input['mf_ts'] : '';
	$age   = mabatau_form_age( $stamp );
	if ( $age < MABATAU_FORM_MIN_SECONDS && ! $errors ) {
		$errors['form'] = __( 'That was very quick, so we stopped it as possible spam. Nothing was sent yet. Please press Send enquiry again.', 'mabatau' );
	}
	if ( $errors ) {
		$token = strtolower( wp_generate_password( 20, false ) );
		set_transient(
			'mabatau_form_' . $token,
			array(
				'errors' => $errors,
				'values' => $clean,
				// Keep the first timestamp, so a quick correction is not taken for a bot.
				'stamp'  => $age < 0 ? mabatau_form_stamp() : $stamp,
			),
			10 * MINUTE_IN_SECONDS
		);
		mabatau_form_return( array( 'mf' => $token ) );
	}

	$rows = array();
	foreach ( mabatau_enquiry_fields() as $key => $field ) {
		$rows[ $field['label'] ] = $clean[ $key ];
	}
	$page_id = mabatau_form_page();
	if ( $page_id ) {
		$rows[ __( 'Sent from', 'mabatau' ) ] = get_the_title( $page_id ) . ' (' . get_permalink( $page_id ) . ')';
	}
	$rows[ __( 'Consent', 'mabatau' ) ] = __( 'Given on the form', 'mabatau' );

	$enquiry_id = mabatau_save_enquiry( $rows, $clean );
	if ( is_wp_error( $enquiry_id ) ) {
		mabatau_form_return( array( 'mf_err' => 'save' ) );
	}
	mabatau_send_enquiry_email( $rows, $clean['name'], $enquiry_id );
	mabatau_form_return( array( 'sent' => '1' ) );
}
add_action( 'admin_post_nopriv_mabatau_enquiry', 'mabatau_handle_enquiry' );
add_action( 'admin_post_mabatau_enquiry', 'mabatau_handle_enquiry' );
