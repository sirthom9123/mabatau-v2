<?php
/**
 * Settings (Settings > Mabatau). One option array: mabatau_core_settings.
 *
 * @package MabatauCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default settings. The enquiry address is empty until the owners choose an inbox:
 * enquiries are then saved, but not emailed.
 *
 * @return array<string,string>
 */
function mabatau_settings_defaults() {
	return array(
		'enquiry_email' => '',
		'gtm_id'        => '',
		'og_image'      => '',
		'org_phone'     => '+27637558272',
		'redirects'     => '',
	);
}

/**
 * All settings, with defaults filled in.
 *
 * @return array<string,string>
 */
function mabatau_settings() {
	$settings = get_option( 'mabatau_core_settings', array() );
	return wp_parse_args( is_array( $settings ) ? $settings : array(), mabatau_settings_defaults() );
}

/**
 * Read one setting.
 *
 * @param string $key Setting key.
 * @return string
 */
function mabatau_setting( $key ) {
	return (string) ( mabatau_settings()[ $key ] ?? '' );
}

/**
 * Register the option with a sanitiser.
 */
function mabatau_settings_register() {
	register_setting(
		'mabatau_core',
		'mabatau_core_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'mabatau_settings_sanitize',
			'default'           => mabatau_settings_defaults(),
			'show_in_rest'      => false,
		)
	);
}
add_action( 'admin_init', 'mabatau_settings_register' );

/**
 * Sanitise the settings array. A value that is not valid keeps the saved one.
 *
 * @param mixed $input Raw input (already unslashed by options.php).
 * @return array<string,string>
 */
function mabatau_settings_sanitize( $input ) {
	$input = is_array( $input ) ? $input : array();
	$out   = mabatau_settings();

	$email = sanitize_email( $input['enquiry_email'] ?? '' );
	if ( '' === trim( (string) ( $input['enquiry_email'] ?? '' ) ) || is_email( $email ) ) {
		$out['enquiry_email'] = $email;
	} else {
		add_settings_error( 'mabatau_core_settings', 'mabatau_enquiry_email', __( 'The enquiry email is not valid. The old one was kept.', 'mabatau' ) );
	}

	$gtm = strtoupper( sanitize_text_field( $input['gtm_id'] ?? '' ) );
	if ( '' === $gtm || preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $gtm ) ) {
		$out['gtm_id'] = $gtm;
	} else {
		add_settings_error( 'mabatau_core_settings', 'mabatau_gtm', __( 'The GTM ID must look like GTM-XXXXXXX. The old one was kept.', 'mabatau' ) );
	}

	$out['og_image']  = esc_url_raw( $input['og_image'] ?? '' );
	$out['org_phone'] = sanitize_text_field( $input['org_phone'] ?? '' );
	$out['redirects'] = mabatau_redirects_sanitize_text( $input['redirects'] ?? '' );

	return $out;
}

/**
 * Add the settings page.
 */
function mabatau_settings_menu() {
	add_options_page( __( 'Mabatau settings', 'mabatau' ), __( 'Mabatau', 'mabatau' ), 'manage_options', 'mabatau-core', 'mabatau_settings_page' );
}
add_action( 'admin_menu', 'mabatau_settings_menu' );

/**
 * Tell admins when enquiries are being saved but not emailed.
 */
function mabatau_settings_email_notice() {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'edit-mabatau_enquiry', 'settings_page_mabatau-core' ), true ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) || '' !== mabatau_setting( 'enquiry_email' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
		esc_html__( 'Website enquiries are saved here, but nobody is emailed: no enquiry address is set.', 'mabatau' ),
		esc_url( admin_url( 'options-general.php?page=mabatau-core' ) ),
		esc_html__( 'Set the address', 'mabatau' )
	);
}
add_action( 'admin_notices', 'mabatau_settings_email_notice' );

/**
 * Render the settings page.
 */
function mabatau_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$values = mabatau_settings();
	$fields = array(
		'enquiry_email' => array( 'email', __( 'Send enquiries to', 'mabatau' ), __( 'Leave empty to save enquiries without emailing anyone.', 'mabatau' ) ),
		'gtm_id'        => array( 'text', __( 'Google Tag Manager ID', 'mabatau' ), __( 'Leave empty to switch analytics off (always on staging).', 'mabatau' ) ),
		'og_image'      => array( 'url', __( 'Default share image URL', 'mabatau' ), __( '1200 x 630. Used when a page has no featured image.', 'mabatau' ) ),
		'org_phone'     => array( 'text', __( 'Company phone for search engines', 'mabatau' ), __( 'International format. Does not change the number shown on the pages.', 'mabatau' ) ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Mabatau settings', 'mabatau' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'mabatau_core' ); ?>
			<table class="form-table" role="presentation">
				<?php foreach ( $fields as $key => list( $type, $label, $help ) ) : ?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( 'mabatau-' . $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
					<td><input type="<?php echo esc_attr( $type ); ?>" class="regular-text" id="<?php echo esc_attr( 'mabatau-' . $key ); ?>" name="mabatau_core_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $values[ $key ] ); ?>">
					<p class="description"><?php echo esc_html( $help ); ?></p></td>
				</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><label for="mabatau-redirects"><?php esc_html_e( 'Extra 301 redirects', 'mabatau' ); ?></label></th>
					<td><textarea class="large-text code" rows="8" id="mabatau-redirects" name="mabatau_core_settings[redirects]"><?php echo esc_textarea( $values['redirects'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One per line: /old-path/ /new-path/ . The built-in redirects for the old site always apply.', 'mabatau' ); ?></p></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php mabatau_login_render_box(); ?>
		<?php mabatau_setup_render_box(); ?>
	</div>
	<?php
}
