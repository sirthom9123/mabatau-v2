<?php
/**
 * Projects at /projects/. Not in the site menu, and a 404 until the first one is published.
 *
 * @package MabatauCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register the post type. Title, text, summary (excerpt) and photo (featured image).
 */
function mabatau_register_project_type() {
	register_post_type(
		'mabatau_project',
		array(
			'labels'        => array(
				'name'          => __( 'Projects', 'mabatau' ),
				'singular_name' => __( 'Project', 'mabatau' ),
				'add_new_item'  => __( 'Add project', 'mabatau' ),
				'edit_item'     => __( 'Edit project', 'mabatau' ),
				'all_items'     => __( 'All projects', 'mabatau' ),
				'menu_name'     => __( 'Projects', 'mabatau' ),
			),
			'public'        => true,
			'show_in_rest'  => true,
			'has_archive'   => 'projects',
			'rewrite'       => array(
				'slug'       => 'projects',
				'with_front' => false,
			),
			'menu_icon'     => 'dashicons-hammer',
			'menu_position' => 21,
			'supports'      => array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes', 'revisions', 'custom-fields' ),
		)
	);
}
add_action( 'init', 'mabatau_register_project_type' );

/**
 * No empty archive page: 404 until there is a project to show.
 *
 * @param bool     $handled Already handled.
 * @param WP_Query $query   Main query.
 * @return bool
 */
function mabatau_project_empty_archive( $handled, $query ) {
	if ( $query->is_post_type_archive( 'mabatau_project' ) && ! $query->posts ) {
		$query->set_404();
		status_header( 404 );
		nocache_headers();
		return true;
	}
	return $handled;
}
add_filter( 'pre_handle_404', 'mabatau_project_empty_archive', 10, 2 );

/**
 * Archive order: the Order box first, then newest.
 *
 * @param WP_Query $query Query.
 */
function mabatau_project_archive_order( $query ) {
	if ( ! is_admin() && $query->is_main_query() && $query->is_post_type_archive( 'mabatau_project' ) ) {
		$query->set(
			'orderby',
			array(
				'menu_order' => 'ASC',
				'date'       => 'DESC',
			)
		);
	}
}
add_action( 'pre_get_posts', 'mabatau_project_archive_order' );
