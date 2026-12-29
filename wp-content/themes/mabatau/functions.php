<?php
/**
 * Mabatau theme setup.
 *
 * @package Mabatau
 */

defined( 'ABSPATH' ) || exit;

define( 'MABATAU_THEME_VERSION', '0.1.1' );

/**
 * Theme supports and editor styles.
 */
function mabatau_theme_setup() {
	add_theme_support( 'editor-styles' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'responsive-embeds' );
	add_editor_style( 'assets/css/theme.css' );
	remove_theme_support( 'core-block-patterns' );
}
add_action( 'after_setup_theme', 'mabatau_theme_setup' );

/**
 * Front-end style and the phone menu script.
 */
function mabatau_theme_enqueue() {
	wp_enqueue_style( 'mabatau-theme', get_theme_file_uri( 'assets/css/theme.css' ), array(), MABATAU_THEME_VERSION );
	wp_enqueue_script(
		'mabatau-menu',
		get_theme_file_uri( 'assets/js/menu.js' ),
		array(),
		MABATAU_THEME_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}
add_action( 'wp_enqueue_scripts', 'mabatau_theme_enqueue' );

/**
 * Preload the two font weights used above the fold.
 */
function mabatau_theme_preload_fonts() {
	foreach ( array( '400', '800' ) as $weight ) {
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
			esc_url( get_theme_file_uri( 'assets/fonts/epilogue-latin-' . $weight . '-normal.woff2' ) )
		);
	}
}
add_action( 'wp_head', 'mabatau_theme_preload_fonts', 1 );

// No emoji script: it would load images from s.w.org.
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
add_filter( 'emoji_svg_url', '__return_false' );

/**
 * Use the theme icon until a Site Icon is chosen.
 *
 * @param string $url Site icon URL.
 * @return string
 */
function mabatau_theme_site_icon_url( $url ) {
	return get_option( 'site_icon' ) ? $url : get_theme_file_uri( 'assets/images/site-icon.png' );
}
add_filter( 'get_site_icon_url', 'mabatau_theme_site_icon_url' );

/**
 * Button styles and pattern categories.
 */
function mabatau_theme_register_block_bits() {
	register_block_style(
		'core/button',
		array(
			'name'  => 'navy',
			'label' => __( 'Navy', 'mabatau' ),
		)
	);
	register_block_style(
		'core/button',
		array(
			'name'  => 'white',
			'label' => __( 'White', 'mabatau' ),
		)
	);
	register_block_pattern_category( 'mabatau', array( 'label' => __( 'Mabatau sections', 'mabatau' ) ) );
	register_block_pattern_category( 'mabatau-pages', array( 'label' => __( 'Mabatau full pages', 'mabatau' ) ) );
}
add_action( 'init', 'mabatau_theme_register_block_bits' );

/**
 * Photos in the sections fill about half the screen. Say so, so phones and laptops get a smaller file.
 * Opening photos load first; the rest wait until they are near the screen.
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string
 */
function mabatau_theme_photo_loading( $content, $block ) {
	$class = (string) ( $block['attrs']['className'] ?? '' );
	$cover = str_contains( $class, 'mb-cover' );
	if ( ! $cover && ! str_contains( $class, 'mb-photo' ) ) {
		return $content;
	}
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( $tags->next_tag( 'img' ) ) {
		$tags->set_attribute( 'sizes', $cover ? '(max-width: 880px) 100vw, 50vw' : '(max-width: 860px) 90vw, 42vw' );
		$tags->set_attribute( 'loading', $cover ? 'eager' : 'lazy' );
		if ( $cover ) {
			$tags->set_attribute( 'fetchpriority', 'high' );
		}
	}
	return $tags->get_updated_html();
}
add_filter( 'render_block_core/image', 'mabatau_theme_photo_loading', 10, 2 );

/**
 * Mark the menu link of the page being viewed.
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string
 */
function mabatau_theme_current_link( $content, $block ) {
	if ( ! is_page() || untrailingslashit( home_url( $block['attrs']['url'] ?? '' ) ) !== untrailingslashit( (string) get_permalink() ) ) {
		return $content;
	}
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( $tags->next_tag( 'a' ) ) {
		$tags->set_attribute( 'aria-current', 'page' );
	}
	return $tags->get_updated_html();
}
add_filter( 'render_block_core/navigation-link', 'mabatau_theme_current_link', 10, 2 );

/**
 * Tell screen reader users when a link opens a new tab.
 *
 * @param string $content Rendered block.
 * @return string
 */
function mabatau_theme_new_tab_hint( $content ) {
	return (string) preg_replace(
		'#(<a\b[^>]*\btarget="_blank"[^>]*>.*?)</a>#s',
		'$1<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'mabatau' ) . '</span></a>',
		$content
	);
}
add_filter( 'render_block_core/navigation-link', 'mabatau_theme_new_tab_hint', 20 );
add_filter( 'render_block_core/paragraph', 'mabatau_theme_new_tab_hint', 20 );
