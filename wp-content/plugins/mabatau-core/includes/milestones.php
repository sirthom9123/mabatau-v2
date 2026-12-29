<?php
/**
 * Milestones: the company story, added by the owners in wp-admin.
 *
 * [mabatau_timeline]   Full colour bands for Our journey.
 * [mabatau_milestones] Short list for Home (only milestones with a short line).
 *
 * @package MabatauCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Band colours: slug => label and hex. The hex matches the theme palette.
 *
 * @return array<string,array{0:string,1:string}>
 */
function mabatau_milestone_bands() {
	return array(
		'soil'    => array( __( 'Topsoil', 'mabatau' ), '#a8431c' ),
		'clay'    => array( __( 'Clay', 'mabatau' ), '#853312' ),
		'subsoil' => array( __( 'Subsoil', 'mabatau' ), '#64260f' ),
		'navy'    => array( __( 'Water', 'mabatau' ), '#081f50' ),
	);
}

/**
 * Register the post type. Milestones have no page of their own.
 */
function mabatau_register_milestone_type() {
	register_post_type(
		'mabatau_milestone',
		array(
			'labels'        => array(
				'name'          => __( 'Milestones', 'mabatau' ),
				'singular_name' => __( 'Milestone', 'mabatau' ),
				'add_new_item'  => __( 'Add milestone', 'mabatau' ),
				'edit_item'     => __( 'Edit milestone', 'mabatau' ),
				'all_items'     => __( 'All milestones', 'mabatau' ),
				'menu_name'     => __( 'Milestones', 'mabatau' ),
			),
			'public'        => false,
			'show_ui'       => true,
			'show_in_rest'  => false,
			'menu_icon'     => 'dashicons-flag',
			'menu_position' => 20,
			'supports'      => array( 'title', 'thumbnail', 'page-attributes' ),
		)
	);
}
add_action( 'init', 'mabatau_register_milestone_type' );

/**
 * One milestone as clean values.
 *
 * @param int $post_id Post ID.
 * @return array{year:string,text:string,short:string,band:string,focus:int}
 */
function mabatau_milestone_values( $post_id ) {
	return mabatau_milestone_sanitize(
		array(
			'year'  => get_post_meta( $post_id, 'mabatau_milestone_year', true ),
			'text'  => get_post_meta( $post_id, 'mabatau_milestone_text', true ),
			'short' => get_post_meta( $post_id, 'mabatau_milestone_short', true ),
			'band'  => get_post_meta( $post_id, 'mabatau_milestone_band', true ),
			'focus' => get_post_meta( $post_id, 'mabatau_milestone_focus', true ),
		)
	);
}

/**
 * Sanitise milestone values.
 *
 * @param array<string,mixed> $input Raw values.
 * @return array{year:string,text:string,short:string,band:string,focus:int}
 */
function mabatau_milestone_sanitize( $input ) {
	$band  = sanitize_key( $input['band'] ?? '' );
	$focus = $input['focus'] ?? '';
	return array(
		'year'  => sanitize_text_field( $input['year'] ?? '' ),
		'text'  => sanitize_textarea_field( $input['text'] ?? '' ),
		'short' => sanitize_text_field( $input['short'] ?? '' ),
		'band'  => array_key_exists( $band, mabatau_milestone_bands() ) ? $band : 'soil',
		'focus' => is_numeric( $focus ) ? max( 0, min( 100, (int) $focus ) ) : 50,
	);
}

/**
 * Save milestone values.
 *
 * @param int                 $post_id Post ID.
 * @param array<string,mixed> $input   Raw, unslashed values.
 */
function mabatau_milestone_store( $post_id, $input ) {
	foreach ( mabatau_milestone_sanitize( $input ) as $key => $value ) {
		update_post_meta( $post_id, 'mabatau_milestone_' . $key, wp_slash( $value ) );
	}
}

/**
 * Published milestones in order.
 *
 * @return WP_Post[]
 */
function mabatau_get_milestones() {
	return get_posts(
		array(
			'post_type'      => 'mabatau_milestone',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'orderby'        => array(
				'menu_order' => 'ASC',
				'date'       => 'ASC',
			),
		)
	);
}

/**
 * Wavy edge between a band and the water band below it.
 *
 * @param string $above Hex colour of the band above.
 */
function mabatau_waterline( $above ) {
	?>
	<svg class="mb-waterline" aria-hidden="true" viewBox="0 0 1440 70" preserveAspectRatio="none"><path d="M0 0H1440V30C1260 62 1100 8 900 30C700 54 560 10 360 32C220 48 100 20 0 34Z" fill="<?php echo esc_attr( $above ); ?>"/><path d="M0 34C100 20 220 48 360 32C560 10 700 54 900 30C1100 8 1260 62 1440 30V42C1260 74 1100 20 900 42C700 66 560 22 360 44C220 60 100 32 0 46Z" fill="#2f7fc4"/></svg>
	<?php
}

/**
 * [mabatau_timeline] shortcode.
 *
 * @return string
 */
function mabatau_timeline_shortcode() {
	$bands    = mabatau_milestone_bands();
	$previous = '';
	ob_start();
	foreach ( mabatau_get_milestones() as $post ) {
		$item  = mabatau_milestone_values( $post->ID );
		$water = 'navy' === $item['band'] && '' !== $previous && 'navy' !== $previous;
		$image = get_the_post_thumbnail(
			$post,
			'large',
			array(
				'class'   => 'mb-photo',
				'loading' => 'lazy',
				'sizes'   => '(max-width: 860px) 90vw, 42vw',
				'style'   => 'object-position:50% ' . $item['focus'] . '%',
			)
		);
		?>
<section class="mb-milestone<?php echo $water ? ' mb-milestone--water' : ''; ?>" style="background-color:<?php echo esc_attr( $bands[ $item['band'] ][1] ); ?>">
		<?php
		if ( $water ) {
			mabatau_waterline( $bands[ $previous ][1] );
		}
		?>
	<div class="mb-split">
		<div>
			<h2 class="mb-year"><?php echo esc_html( $item['year'] ); ?></h2>
			<h3><?php echo esc_html( get_the_title( $post ) ); ?></h3>
			<p><?php echo nl2br( esc_html( $item['text'] ) ); ?></p>
		</div>
		<?php echo $image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core image markup. ?>
	</div>
</section>
		<?php
		$previous = $item['band'];
	}
	return trim( (string) ob_get_clean() );
}
add_shortcode( 'mabatau_timeline', 'mabatau_timeline_shortcode' );

/**
 * [mabatau_milestones] shortcode.
 *
 * @return string
 */
function mabatau_milestones_shortcode() {
	$rows = '';
	foreach ( mabatau_get_milestones() as $post ) {
		$item = mabatau_milestone_values( $post->ID );
		if ( '' !== $item['short'] ) {
			$rows .= '<li><strong>' . esc_html( $item['year'] ) . '</strong><span>' . esc_html( $item['short'] ) . '</span></li>';
		}
	}
	return $rows ? '<ul class="mb-milestones">' . $rows . '</ul>' : '';
}
add_shortcode( 'mabatau_milestones', 'mabatau_milestones_shortcode' );

/**
 * Details box on the milestone screen.
 */
function mabatau_milestone_meta_box() {
	add_meta_box( 'mabatau_milestone_details', __( 'Milestone', 'mabatau' ), 'mabatau_milestone_meta_box_render', 'mabatau_milestone', 'normal', 'high' );
}
add_action( 'add_meta_boxes', 'mabatau_milestone_meta_box' );

/**
 * Render the details box.
 *
 * @param WP_Post $post Post.
 */
function mabatau_milestone_meta_box_render( $post ) {
	wp_nonce_field( 'mabatau_milestone_save', 'mabatau_milestone_nonce' );
	$item = mabatau_milestone_values( $post->ID );
	?>
	<p><label for="mb-ms-year"><strong><?php esc_html_e( 'Year or label', 'mabatau' ); ?></strong></label><br>
	<input type="text" id="mb-ms-year" name="mabatau_milestone[year]" value="<?php echo esc_attr( $item['year'] ); ?>" class="regular-text" maxlength="20" required>
	<br><span class="description"><?php esc_html_e( 'For example 2019, or Today.', 'mabatau' ); ?></span></p>
	<p><label for="mb-ms-text"><strong><?php esc_html_e( 'What happened (Our journey page)', 'mabatau' ); ?></strong></label><br>
	<textarea id="mb-ms-text" name="mabatau_milestone[text]" class="widefat" rows="4"><?php echo esc_textarea( $item['text'] ); ?></textarea></p>
	<p><label for="mb-ms-short"><strong><?php esc_html_e( 'Short line for Home', 'mabatau' ); ?></strong></label><br>
	<input type="text" id="mb-ms-short" name="mabatau_milestone[short]" value="<?php echo esc_attr( $item['short'] ); ?>" class="widefat" maxlength="140">
	<br><span class="description"><?php esc_html_e( 'Leave empty to keep this milestone off the Home page.', 'mabatau' ); ?></span></p>
	<p><label for="mb-ms-band"><strong><?php esc_html_e( 'Band colour', 'mabatau' ); ?></strong></label><br>
	<select id="mb-ms-band" name="mabatau_milestone[band]">
		<?php foreach ( mabatau_milestone_bands() as $slug => $band ) : ?>
		<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $item['band'], $slug ); ?>><?php echo esc_html( $band[0] ); ?></option>
		<?php endforeach; ?>
	</select></p>
	<p><label for="mb-ms-focus"><strong><?php esc_html_e( 'Photo crop: 0 keeps the top, 100 keeps the bottom', 'mabatau' ); ?></strong></label><br>
	<input type="number" id="mb-ms-focus" name="mabatau_milestone[focus]" value="<?php echo esc_attr( (string) $item['focus'] ); ?>" min="0" max="100"></p>
	<p class="description"><?php esc_html_e( 'Photo: set the featured image. Order: use the Order box, lowest first.', 'mabatau' ); ?></p>
	<?php
}

/**
 * Save the details box.
 *
 * @param int $post_id Post ID.
 */
function mabatau_milestone_meta_box_save( $post_id ) {
	if ( ! isset( $_POST['mabatau_milestone_nonce'], $_POST['mabatau_milestone'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mabatau_milestone_nonce'] ) ), 'mabatau_milestone_save' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) || ! is_array( $_POST['mabatau_milestone'] ) ) {
		return;
	}
	mabatau_milestone_store( $post_id, wp_unslash( $_POST['mabatau_milestone'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in mabatau_milestone_sanitize().
}
add_action( 'save_post_mabatau_milestone', 'mabatau_milestone_meta_box_save' );

/**
 * Milestone list columns.
 *
 * @param array $columns Columns.
 * @return array
 */
function mabatau_milestone_columns( $columns ) {
	return array(
		'cb'           => $columns['cb'] ?? '',
		'mabatau_year' => __( 'Year', 'mabatau' ),
		'title'        => __( 'Title', 'mabatau' ),
		'mabatau_home' => __( 'On Home', 'mabatau' ),
	);
}
add_filter( 'manage_mabatau_milestone_posts_columns', 'mabatau_milestone_columns' );

/**
 * Print milestone columns.
 *
 * @param string $column  Column.
 * @param int    $post_id Post ID.
 */
function mabatau_milestone_column_value( $column, $post_id ) {
	$item = mabatau_milestone_values( $post_id );
	if ( 'mabatau_year' === $column ) {
		echo esc_html( $item['year'] );
	} elseif ( 'mabatau_home' === $column ) {
		echo esc_html( '' === $item['short'] ? __( 'No', 'mabatau' ) : __( 'Yes', 'mabatau' ) );
	}
}
add_action( 'manage_mabatau_milestone_posts_custom_column', 'mabatau_milestone_column_value', 10, 2 );

/**
 * List milestones in story order in the admin.
 *
 * @param WP_Query $query Query.
 */
function mabatau_milestone_admin_order( $query ) {
	if ( is_admin() && $query->is_main_query() && 'mabatau_milestone' === $query->get( 'post_type' ) && ! $query->get( 'orderby' ) ) {
		$query->set( 'orderby', 'menu_order' );
		$query->set( 'order', 'ASC' );
	}
}
add_action( 'pre_get_posts', 'mabatau_milestone_admin_order' );
