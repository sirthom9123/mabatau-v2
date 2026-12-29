<?php
/**
 * One-click site setup (Settings > Mabatau): pages from the theme patterns, photos into the media
 * library, milestones, reading and permalink settings. Safe to run again: it only creates what is missing.
 *
 * @package MabatauCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pages the site needs, parents first. Keys are full paths.
 *
 * @return array<string,array{title:string,pattern:string,template:string,seo:array{0:string,1:string}}>
 */
function mabatau_setup_pages() {
	return array(
		'home'                                     => array(
			'title'    => 'Home',
			'pattern'  => 'mabatau/page-home',
			'template' => '',
			'seo'      => array( 'Mabatau Group | Farming, building and water in Bloemfontein', 'Mabatau Group works in farming, building, water and skills training from Bloemfontein, helping communities put land to work.' ),
		),
		'our-journey'                              => array(
			'title'    => 'Our journey',
			'pattern'  => 'mabatau/page-journey',
			'template' => 'page-contact-band',
			'seo'      => array( 'Our journey | Mabatau Group', 'How Mabatau Group grew: farm fencing, farm infrastructure, houses, boreholes and tank stands, and a school for the people who do the work next.' ),
		),
		'services'                                 => array(
			'title'    => 'What we do',
			'pattern'  => 'mabatau/page-services',
			'template' => 'page-contact-band',
			'seo'      => array( 'What we do | Mabatau Group', 'Agricultural development, construction and civil works, water and pump services, and skills training from Mabatau Group in Bloemfontein.' ),
		),
		'services/agricultural-development'        => array(
			'title'    => 'Agricultural development',
			'pattern'  => 'mabatau/page-agriculture',
			'template' => 'page-full',
			'seo'      => array( 'Agricultural development | Mabatau Group', 'Production plans, business plans, feasibility studies, mentorship, training and farm water reticulation for small and medium farms.' ),
		),
		'services/water-and-pump-services'         => array(
			'title'    => 'Water and pump services',
			'pattern'  => 'mabatau/page-water',
			'template' => 'page-full',
			'seo'      => array( 'Water and pump services | Mabatau Group', 'Geo-hydrology studies, drilling, borehole testing and equipping, windmills, tank stands and dams for farms.' ),
		),
		'services/construction-and-civil-works'    => array(
			'title'    => 'Construction and civil works',
			'pattern'  => 'mabatau/page-construction',
			'template' => 'page-full',
			'seo'      => array( 'Construction and civil works | Mabatau Group', 'General building, civil works, bulk water reticulation, fencing and cattle kraals from Mabatau Group in Bloemfontein.' ),
		),
		'contact'                                  => array(
			'title'    => 'Contact',
			'pattern'  => 'mabatau/page-contact',
			'template' => 'page-full',
			'seo'      => array( 'Contact | Mabatau Group', 'Call, write or send an enquiry to Mabatau Group, 19 Mill Street, Hamilton, Bloemfontein.' ),
		),
		'privacy-policy'                           => array(
			'title'    => 'Privacy policy',
			'pattern'  => 'mabatau/page-privacy',
			'template' => '',
			'seo'      => array( 'Privacy policy | Mabatau Group', 'What Mabatau Group does with the details you send through this website, and your rights under POPIA.' ),
		),
		'terms'                                    => array(
			'title'    => 'Terms',
			'pattern'  => 'mabatau/page-terms',
			'template' => '',
			'seo'      => array( 'Terms | Mabatau Group', 'The terms that apply when you use the Mabatau Group website.' ),
		),
	);
}

/**
 * Full block markup of a registered pattern, with nested wp:pattern references expanded.
 *
 * @param string $slug  Pattern slug.
 * @param int    $depth Recursion guard.
 * @return string
 */
function mabatau_setup_pattern_content( $slug, $depth = 0 ) {
	$registry = WP_Block_Patterns_Registry::get_instance();
	if ( $depth > 3 || ! $registry->is_registered( $slug ) ) {
		return '';
	}
	return (string) preg_replace_callback(
		'#<!-- wp:pattern \{"slug":"([a-z0-9/_-]+)"\} /-->#',
		static function ( $m ) use ( $depth ) {
			return mabatau_setup_pattern_content( $m[1], $depth + 1 );
		},
		(string) $registry->get_registered( $slug )['content']
	);
}

/**
 * Copy a theme photo into the media library once, and return its ID.
 *
 * @param string $file File name in the theme's assets/images folder.
 * @param string $alt  Alt text for a new attachment.
 * @return int 0 if the photo is not there.
 */
function mabatau_setup_photo( $file, $alt = '' ) {
	$file  = wp_basename( $file );
	$found = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => 'mabatau_theme_photo', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- setup only.
			'meta_value'     => $file, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- setup only.
		)
	);
	if ( $found ) {
		return (int) $found[0];
	}
	$source = get_theme_file_path( 'assets/images/' . $file );
	if ( ! is_readable( $source ) ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$copy = wp_tempnam( $file );
	if ( ! $copy || ! copy( $source, $copy ) ) {
		return 0;
	}
	$id = media_handle_sideload(
		array(
			'name'     => $file,
			'tmp_name' => $copy,
		)
	);
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $copy );
		return 0;
	}
	update_post_meta( $id, 'mabatau_theme_photo', $file );
	update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
	return (int) $id;
}

/**
 * Point image blocks that use a theme photo at the media library copy, so WordPress adds
 * sizes and editors can swap them. An image block whose photo is missing is removed.
 *
 * @param string $content Block markup.
 * @return string
 */
function mabatau_setup_link_photos( $content ) {
	return (string) preg_replace_callback(
		'#<!-- wp:image (\{.*?\}) -->\s*(<figure.*?</figure>)\s*<!-- /wp:image -->#s',
		static function ( $m ) {
			if ( ! preg_match( '#src="[^"]*/assets/images/([a-z0-9-]+\.jpg)" alt="([^"]*)"#', $m[2], $img ) ) {
				return $m[0];
			}
			$id = mabatau_setup_photo( $img[1], html_entity_decode( $img[2], ENT_QUOTES ) );
			if ( ! $id ) {
				return '';
			}
			$attrs = array( 'id' => $id ) + (array) json_decode( $m[1], true );
			$html  = preg_replace( '#src="[^"]*"#', 'src="' . esc_url( (string) wp_get_attachment_url( $id ) ) . '"', $m[2], 1 );
			$html  = preg_replace( '#(<img [^>]*?)\s*/>#', '$1 class="wp-image-' . $id . '"/>', $html, 1 );
			return '<!-- wp:image ' . serialize_block_attributes( $attrs ) . " -->\n" . $html . "\n<!-- /wp:image -->";
		},
		$content
	);
}

/**
 * Create the starter milestones from data/milestones.json, if there are none yet.
 * The file is not in the public repo; without it, milestones are added by hand.
 *
 * @return string Log line.
 */
function mabatau_setup_milestones() {
	$file = MABATAU_CORE_DIR . 'data/milestones.json';
	$counts = array_diff_key( (array) wp_count_posts( 'mabatau_milestone' ), array( 'auto-draft' => 0 ) );
	if ( array_sum( $counts ) > 0 ) {
		return 'Milestones already exist. Left as they are.';
	}
	$items = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
	if ( ! is_array( $items ) ) {
		return 'No starter milestones in this package. Add them under Milestones.';
	}
	foreach ( $items as $order => $item ) {
		$id = wp_insert_post(
			array(
				'post_type'   => 'mabatau_milestone',
				'post_status' => 'publish',
				'post_title'  => wp_slash( $item['title'] ),
				'menu_order'  => ( $order + 1 ) * 10,
			)
		);
		if ( $id ) {
			mabatau_milestone_store( $id, $item );
			$photo = empty( $item['photo'] ) ? 0 : mabatau_setup_photo( $item['photo'], $item['alt'] ?? '' );
			if ( $photo ) {
				set_post_thumbnail( $id, $photo );
			}
		}
	}
	return sprintf( 'Created %d milestones.', count( $items ) );
}

/**
 * Trash the sample post and page that come with WordPress, unless someone edited them.
 *
 * @return string[] Log lines.
 */
function mabatau_setup_remove_samples() {
	$log = array();
	foreach ( array( 'hello-world' => 'post', 'sample-page' => 'page' ) as $slug => $type ) {
		$post = get_page_by_path( $slug, OBJECT, $type );
		if ( $post && 'publish' === $post->post_status && $post->post_date_gmt === $post->post_modified_gmt ) {
			wp_trash_post( $post->ID );
			$log[] = sprintf( 'Moved the WordPress sample /%s/ to the Trash.', $slug );
		}
	}
	return $log;
}

/**
 * Is a page with this slug in the Trash?
 *
 * @param string $slug Page slug.
 * @return bool
 */
function mabatau_setup_in_trash( $slug ) {
	return (bool) get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'trash',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_wp_desired_post_slug', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- setup only.
			'meta_value'     => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- setup only.
		)
	);
}

/**
 * Run the setup.
 *
 * @return string[] Log lines.
 */
function mabatau_setup_run() {
	if ( 'mabatau' !== get_stylesheet() ) {
		return array( 'Activate the Mabatau theme first. Nothing was changed.' );
	}
	$log = array();
	$ids = array();
	foreach ( mabatau_setup_pages() as $path => $page ) {
		$existing = get_page_by_path( $path );
		$is_draft = $existing && 'privacy-policy' === $path && 'draft' === $existing->post_status && (int) get_option( 'wp_page_for_privacy_policy' ) === $existing->ID;
		if ( $existing && ! $is_draft ) {
			$ids[ $path ] = $existing->ID;
			$log[]        = sprintf( 'Page /%s/ already exists. Left as it is.', $path );
			continue;
		}
		$parent = dirname( $path );
		if ( ! $existing && mabatau_setup_in_trash( basename( $path ) ) ) {
			$log[] = sprintf( 'Page /%s/ is in the Trash. Restore it, or delete it permanently, then run setup again.', $path );
			continue;
		}
		if ( '.' !== $parent && ! isset( $ids[ $parent ] ) ) {
			$log[] = sprintf( 'Skipped /%1$s/: its parent page /%2$s/ is missing.', $path, $parent );
			continue;
		}
		$content = mabatau_setup_pattern_content( $page['pattern'] );
		if ( '' === $content ) {
			$log[] = sprintf( 'Could not create /%s/: its pattern is missing.', $path );
			continue;
		}
		$id = wp_insert_post(
			array(
				// WordPress installs a draft Privacy Policy on the same slug: fill that one.
				'ID'           => $is_draft ? $existing->ID : 0,
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $page['title'],
				'post_name'    => basename( $path ),
				'post_parent'  => $ids[ $parent ] ?? 0,
				'post_content' => wp_slash( mabatau_setup_link_photos( $content ) ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			$log[] = sprintf( 'Could not create /%s/: %s', $path, $id->get_error_message() );
			continue;
		}
		if ( $page['template'] ) {
			update_post_meta( $id, '_wp_page_template', $page['template'] );
		}
		update_post_meta( $id, 'mabatau_seo_title', $page['seo'][0] );
		update_post_meta( $id, 'mabatau_seo_desc', $page['seo'][1] );
		$ids[ $path ] = $id;
		$log[]        = sprintf( 'Created page /%s/.', $path );
	}

	$log[] = mabatau_setup_milestones();
	$log   = array_merge( $log, mabatau_setup_remove_samples() );

	if ( isset( $ids['home'] ) ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $ids['home'] );
	}
	if ( isset( $ids['privacy-policy'] ) ) {
		update_option( 'wp_page_for_privacy_policy', $ids['privacy-policy'] );
	}
	if ( ! get_option( 'mabatau_setup_done' ) ) {
		update_option( 'blogname', 'Mabatau Group' );
		update_option( 'blogdescription', 'Farming, building, water and skills training' );
		update_option( 'mabatau_setup_done', 1, false );
	}
	update_option( 'timezone_string', 'Africa/Johannesburg' );
	update_option( 'date_format', 'j F Y' );
	update_option( 'default_comment_status', 'closed' );
	update_option( 'default_ping_status', 'closed' );
	$log[] = 'Set Home as the front page and checked the site settings.';

	// Pages 404 on Apache/LiteSpeed until these rules are in .htaccess.
	global $wp_rewrite;
	$wp_rewrite->set_permalink_structure( '/%postname%/' );
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	flush_rewrite_rules( false );
	$log[] = got_mod_rewrite() && save_mod_rewrite_rules()
		? 'Permalink rules written to .htaccess.'
		: 'Permalinks set. If pages other than Home are not found, open Settings > Permalinks and click Save Changes.';
	return $log;
}

/**
 * Handle the setup button.
 */
function mabatau_setup_handle() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'mabatau' ), 403 );
	}
	check_admin_referer( 'mabatau_setup' );
	set_transient( 'mabatau_setup_log_' . get_current_user_id(), mabatau_setup_run(), 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'options-general.php?page=mabatau-core' ) );
	exit;
}
add_action( 'admin_post_mabatau_setup', 'mabatau_setup_handle' );

/**
 * Setup box on the settings page.
 */
function mabatau_setup_render_box() {
	$key = 'mabatau_setup_log_' . get_current_user_id();
	$log = get_transient( $key );
	?>
	<hr>
	<h2><?php esc_html_e( 'Site setup', 'mabatau' ); ?></h2>
	<p><?php esc_html_e( 'Creates any missing pages, photos and milestones, and sets the front page, site title, tagline, time zone and permalinks. Pages that already exist are not changed.', 'mabatau' ); ?></p>
	<?php
	if ( is_array( $log ) ) {
		delete_transient( $key );
		echo '<div class="notice notice-success inline"><ul>';
		foreach ( $log as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}
		echo '</ul></div>';
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'mabatau_setup' ); ?>
		<input type="hidden" name="action" value="mabatau_setup">
		<?php submit_button( __( 'Run site setup', 'mabatau' ), 'secondary', 'submit', false ); ?>
	</form>
	<?php
}

/**
 * One-time wording corrections for pages that already exist.
 *
 * @return array<string,string> Old text => new text.
 */
function mabatau_page_corrections() {
	return array(
		// 0.1.2: the domain in the old address does not exist.
		'info@mabataugroup.com' => 'info@mabataugroup.co.za',
		// 0.1.3: email no longer has to go through Resend.
		'Enquiry emails are sent through Resend, which may process them outside South Africa.' => 'Some of these companies may process details outside South Africa.',
	);
}

/**
 * Apply the corrections once per version of the list.
 */
function mabatau_correct_pages() {
	// Only on a plain page view: during a save, the form being saved would be applied to these pages too.
	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return;
	}
	$fixes = mabatau_page_corrections();
	$done  = md5( (string) wp_json_encode( $fixes ) );
	if ( get_option( 'mabatau_corrections_done' ) === $done || wp_doing_ajax() || ! current_user_can( 'manage_options' ) || ! current_user_can( 'unfiltered_html' ) ) {
		return;
	}
	$pages  = get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'numberposts' => -1,
		)
	);
	$failed = false;
	foreach ( $pages as $page ) {
		$content = strtr( $page->post_content, $fixes );
		if ( $content !== $page->post_content ) {
			$result = wp_update_post(
				wp_slash(
					array(
						'ID'           => $page->ID,
						'post_content' => $content,
					)
				)
			);
			$failed = $failed || ! $result;
		}
	}
	if ( ! $failed ) {
		update_option( 'mabatau_corrections_done', $done, false );
		delete_option( 'mabatau_address_fixed' );
	}
}
add_action( 'admin_init', 'mabatau_correct_pages' );
