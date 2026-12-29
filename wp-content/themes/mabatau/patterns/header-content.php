<?php
/**
 * Title: Header content
 * Slug: mabatau/header-content
 * Inserter: no
 *
 * @package Mabatau
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:html -->
<a class="mb-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>"><img src="<?php echo esc_url( get_theme_file_uri( 'assets/images/logo-dark.png' ) ); ?>" alt="Mabatau Group home" width="168" height="69"></a>
<!-- /wp:html -->
<!-- wp:html -->
<button type="button" class="mb-menu-button" aria-expanded="false" aria-controls="mb-menu" data-open="<?php esc_attr_e( 'Menu', 'mabatau' ); ?>" data-close="<?php esc_attr_e( 'Close', 'mabatau' ); ?>" hidden><?php esc_html_e( 'Menu', 'mabatau' ); ?></button>
<!-- /wp:html -->
<!-- wp:group {"className":"mb-menu","layout":{"type":"default"}} -->
<div id="mb-menu" class="wp-block-group mb-menu">
<!-- wp:navigation {"ariaLabel":"Main","overlayMenu":"never","layout":{"type":"flex"}} -->
<!-- wp:navigation-link {"label":"Our journey","url":"/our-journey/","kind":"custom"} /-->
<!-- wp:navigation-link {"label":"What we do","url":"/services/","kind":"custom"} /-->
<!-- wp:navigation-link {"label":"School of Excellence","opensInNewTab":true,"rel":"noopener","url":"https://mse-training.co.za/","kind":"custom"} /-->
<!-- wp:navigation-link {"label":"Talk to us","url":"/contact/","kind":"custom","className":"mb-nav-button"} /-->
<!-- /wp:navigation -->
</div>
<!-- /wp:group -->
