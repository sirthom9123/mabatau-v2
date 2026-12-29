<?php
/**
 * SEO basics: per-page title and description, Open Graph, Organization JSON-LD, GTM, robots on staging.
 *
 * @package MabatauCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post types that get the SEO box.
 *
 * @return string[]
 */
function mabatau_seo_post_types() {
	return array( 'page', 'mabatau_project' );
}

/**
 * Register SEO meta.
 */
function mabatau_seo_register_meta() {
	foreach ( mabatau_seo_post_types() as $type ) {
		foreach ( array( 'mabatau_seo_title', 'mabatau_seo_desc' ) as $key ) {
			register_post_meta(
				$type,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					},
				)
			);
		}
	}
}
add_action( 'init', 'mabatau_seo_register_meta' );

/**
 * SEO meta box.
 */
function mabatau_seo_meta_box() {
	add_meta_box( 'mabatau_seo', __( 'Search and sharing', 'mabatau' ), 'mabatau_seo_meta_box_render', mabatau_seo_post_types(), 'normal', 'low' );
}
add_action( 'add_meta_boxes', 'mabatau_seo_meta_box' );

/**
 * Render the SEO box.
 *
 * @param WP_Post $post Post.
 */
function mabatau_seo_meta_box_render( $post ) {
	wp_nonce_field( 'mabatau_seo_save', 'mabatau_seo_nonce' );
	$title = (string) get_post_meta( $post->ID, 'mabatau_seo_title', true );
	$desc  = (string) get_post_meta( $post->ID, 'mabatau_seo_desc', true );
	?>
	<p><label for="mabatau-seo-title"><strong><?php esc_html_e( 'Title for search results', 'mabatau' ); ?></strong></label><br>
	<input type="text" id="mabatau-seo-title" name="mabatau_seo_title" value="<?php echo esc_attr( $title ); ?>" class="widefat" maxlength="70">
	<span class="description"><?php esc_html_e( '50 to 60 characters. Empty uses the page title and site name.', 'mabatau' ); ?></span></p>
	<p><label for="mabatau-seo-desc"><strong><?php esc_html_e( 'Description for search results', 'mabatau' ); ?></strong></label><br>
	<textarea id="mabatau-seo-desc" name="mabatau_seo_desc" class="widefat" rows="2" maxlength="170"><?php echo esc_textarea( $desc ); ?></textarea>
	<span class="description"><?php esc_html_e( '150 to 160 characters. Empty uses the excerpt.', 'mabatau' ); ?></span></p>
	<?php
}

/**
 * Save the SEO box.
 *
 * @param int $post_id Post ID.
 */
function mabatau_seo_meta_box_save( $post_id ) {
	if ( ! isset( $_POST['mabatau_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mabatau_seo_nonce'] ) ), 'mabatau_seo_save' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	foreach ( array( 'mabatau_seo_title', 'mabatau_seo_desc' ) as $key ) {
		if ( isset( $_POST[ $key ] ) ) {
			update_post_meta( $post_id, $key, sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) );
		}
	}
}
add_action( 'save_post', 'mabatau_seo_meta_box_save' );

/**
 * The post whose SEO fields apply to this request, if any.
 *
 * @return WP_Post|null
 */
function mabatau_seo_current_post() {
	if ( is_singular() ) {
		return get_queried_object();
	}
	if ( is_home() && ! is_front_page() ) {
		$page_id = (int) get_option( 'page_for_posts' );
		return $page_id ? get_post( $page_id ) : null;
	}
	return null;
}

/**
 * Custom document title.
 *
 * @param string $title Title so far.
 * @return string
 */
function mabatau_seo_document_title( $title ) {
	$post = mabatau_seo_current_post();
	if ( $post ) {
		$custom = (string) get_post_meta( $post->ID, 'mabatau_seo_title', true );
		if ( '' !== $custom ) {
			return $custom;
		}
	}
	if ( is_post_type_archive( 'mabatau_project' ) ) {
		return __( 'Projects | Mabatau Group', 'mabatau' );
	}
	return $title;
}
add_filter( 'pre_get_document_title', 'mabatau_seo_document_title' );

/**
 * Meta description for this request.
 *
 * @return string
 */
function mabatau_seo_description() {
	$post = mabatau_seo_current_post();
	$desc = '';
	if ( $post ) {
		$desc = (string) get_post_meta( $post->ID, 'mabatau_seo_desc', true );
		if ( '' === $desc && has_excerpt( $post ) ) {
			$desc = get_the_excerpt( $post );
		}
	} elseif ( is_post_type_archive( 'mabatau_project' ) ) {
		$desc = __( 'Farming, building and water projects by Mabatau Group.', 'mabatau' );
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$desc = term_description();
	}
	if ( '' === $desc ) {
		$desc = (string) get_bloginfo( 'description' );
	}
	return wp_html_excerpt( wp_strip_all_tags( $desc ), 170, '' );
}

/**
 * Share image for this request.
 *
 * @return string
 */
function mabatau_seo_image() {
	$post = mabatau_seo_current_post();
	if ( $post && has_post_thumbnail( $post ) ) {
		$src = wp_get_attachment_image_url( get_post_thumbnail_id( $post ), 'large' );
		if ( $src ) {
			return $src;
		}
	}
	return mabatau_setting( 'og_image' );
}

/**
 * Print description, Open Graph and Twitter tags.
 */
function mabatau_seo_head() {
	if ( is_404() ) {
		return;
	}
	$title = wp_get_document_title();
	$desc  = mabatau_seo_description();
	$image = mabatau_seo_image();
	$url   = is_singular() ? get_permalink() : home_url( add_query_arg( array() ) );
	if ( is_front_page() ) {
		$url = home_url( '/' );
	}

	echo "\n<!-- mabatau-core seo -->\n";
	if ( $desc ) {
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( $desc ) );
	}
	printf( '<meta property="og:site_name" content="%s">' . "\n", esc_attr( get_bloginfo( 'name' ) ) );
	printf( '<meta property="og:locale" content="%s">' . "\n", esc_attr( 'en_ZA' ) );
	printf( '<meta property="og:type" content="%s">' . "\n", esc_attr( is_singular( 'post' ) ? 'article' : 'website' ) );
	printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $title ) );
	if ( $desc ) {
		printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $desc ) );
	}
	printf( '<meta property="og:url" content="%s">' . "\n", esc_url( $url ) );
	if ( $image ) {
		printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $image ) );
		printf( '<meta name="twitter:card" content="%s">' . "\n", 'summary_large_image' );
	} else {
		printf( '<meta name="twitter:card" content="%s">' . "\n", 'summary' );
	}
	if ( is_singular( 'post' ) ) {
		printf( '<meta property="article:published_time" content="%s">' . "\n", esc_attr( get_the_date( DATE_W3C ) ) );
		printf( '<meta property="article:modified_time" content="%s">' . "\n", esc_attr( get_the_modified_date( DATE_W3C ) ) );
	}

	if ( is_front_page() ) {
		$org = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Organization',
			'name'     => 'Mabatau Group (Pty) Ltd',
			'url'      => home_url( '/' ),
			'logo'     => get_theme_file_uri( 'assets/images/site-icon.png' ),
			'email'    => 'info@mabataugroup.co.za',
			'address'  => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => '19 Mill Street, Hamilton',
				'addressLocality' => 'Bloemfontein',
				'addressRegion'   => 'Free State',
				'postalCode'      => '9301',
				'addressCountry'  => 'ZA',
			),
		);
		$phone = mabatau_setting( 'org_phone' );
		if ( $phone ) {
			$org['telephone'] = $phone;
		}
		if ( $image ) {
			$org['image'] = $image;
		}
		echo '<script type="application/ld+json">' . wp_json_encode( $org, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . "</script>\n";
	}
}
add_action( 'wp_head', 'mabatau_seo_head', 2 );

/**
 * GTM container in the head.
 */
function mabatau_gtm_head() {
	$id = mabatau_setting( 'gtm_id' );
	if ( ! $id ) {
		return;
	}
	?>
<!-- Google Tag Manager -->
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer',<?php echo wp_json_encode( $id ); ?>);</script>
<!-- End Google Tag Manager -->
	<?php
}
add_action( 'wp_head', 'mabatau_gtm_head', 1 );

/**
 * GTM noscript after <body>.
 */
function mabatau_gtm_body() {
	$id = mabatau_setting( 'gtm_id' );
	if ( ! $id ) {
		return;
	}
	printf(
		'<noscript><iframe src="%s" height="0" width="0" style="display:none;visibility:hidden" title="Google Tag Manager"></iframe></noscript>' . "\n",
		esc_url( 'https://www.googletagmanager.com/ns.html?id=' . rawurlencode( $id ) )
	);
}
add_action( 'wp_body_open', 'mabatau_gtm_body', 1 );

/**
 * Never let a staging or local copy be indexed, whatever the reading settings say.
 *
 * @param array $robots Robots directives.
 * @return array
 */
function mabatau_robots_non_production( $robots ) {
	if ( 'production' !== wp_get_environment_type() ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
	}
	return $robots;
}
add_filter( 'wp_robots', 'mabatau_robots_non_production' );

/**
 * Keep author archives out of the sitemap (no user enumeration).
 *
 * @param WP_Sitemaps_Provider $provider Provider.
 * @param string               $name     Provider name.
 * @return WP_Sitemaps_Provider|false
 */
function mabatau_sitemap_no_users( $provider, $name ) {
	return 'users' === $name ? false : $provider;
}
add_filter( 'wp_sitemaps_add_provider', 'mabatau_sitemap_no_users', 10, 2 );
