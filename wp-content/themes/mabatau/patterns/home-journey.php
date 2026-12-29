<?php
/**
 * Title: Home: the journey so far
 * Slug: mabatau/home-journey
 * Categories: mabatau
 * Description: Photo and the short milestone list. Milestones are edited under Milestones.
 *
 * @package Mabatau
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"align":"full","className":"mb-band mb-band--white","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull mb-band mb-band--white">
<!-- wp:group {"className":"mb-split mb-split--wide","layout":{"type":"default"}} -->
<div class="wp-block-group mb-split mb-split--wide">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none","className":"mb-photo mb-photo--tall"} -->
<figure class="wp-block-image size-full mb-photo mb-photo--tall"><img src="<?php echo esc_url( get_theme_file_uri( 'assets/images/harvest.jpg' ) ); ?>" alt="Thapelo Mabaleng, founder of Mabatau, standing on the back of a bakkie loaded with freshly cut cabbages"/></figure>
<!-- /wp:image -->
<!-- wp:group {"layout":{"type":"default"}} -->
<div class="wp-block-group">
<!-- wp:heading -->
<h2 class="wp-block-heading">The journey so far</h2>
<!-- /wp:heading -->
<!-- wp:shortcode -->
[mabatau_milestones]
<!-- /wp:shortcode -->
<!-- wp:buttons -->
<div class="wp-block-buttons">
<!-- wp:button {"className":"is-style-navy"} -->
<div class="wp-block-button is-style-navy"><a class="wp-block-button__link wp-element-button" href="/our-journey/">Read our journey</a></div>
<!-- /wp:button -->
</div>
<!-- /wp:buttons -->
</div>
<!-- /wp:group -->
</div>
<!-- /wp:group -->
</div>
<!-- /wp:group -->
