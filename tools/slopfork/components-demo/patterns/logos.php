<?php
/**
 * Title: Logo row
 * Slug: components-demo/logos
 * Description: Who you work with.
 * Viewport Width: 1400
 * Synced: yes
 */

?>
<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"},"blockGap":"var:preset|spacing|50"}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)"><!-- wp:paragraph {"metadata":{"name":"Text","bindings":{"__default":{"source":"core/pattern-overrides"}}},"style":{"typography":{"textAlign":"center"}}} -->
<p class="has-text-align-center">They trust us</p>
<!-- /wp:paragraph -->

<!-- wp:group {"metadata":{"name":"Logos","slot":{"type":"repeat","min":3,"max":8,"allowedBlocks":["core/image","core/icon"]}},"style":{"spacing":{"blockGap":"var:preset|spacing|50"}},"layout":{"type":"flex","justifyContent":"center","flexWrap":"wrap"}} -->
<div class="wp-block-group"><!-- wp:image {"width":"96px","height":"96px","aspectRatio":"1","scale":"cover","style":{"border":{"radius":"999px"}}} -->
<figure class="wp-block-image is-resized has-custom-border"><img src="<?php echo esc_url( get_parent_theme_file_uri( 'assets/images/star-thristle-flower.webp' ) ); ?>" alt="" style="border-radius:999px;aspect-ratio:1;object-fit:cover;width:96px;height:96px"/></figure>
<!-- /wp:image -->

<!-- wp:image {"width":"96px","height":"96px","aspectRatio":"1","scale":"cover","style":{"border":{"radius":"999px"}}} -->
<figure class="wp-block-image is-resized has-custom-border"><img src="<?php echo esc_url( get_parent_theme_file_uri( 'assets/images/delphinium-flowers.webp' ) ); ?>" alt="" style="border-radius:999px;aspect-ratio:1;object-fit:cover;width:96px;height:96px"/></figure>
<!-- /wp:image -->

<!-- wp:image {"width":"96px","height":"96px","aspectRatio":"1","scale":"cover","style":{"border":{"radius":"999px"}}} -->
<figure class="wp-block-image is-resized has-custom-border"><img src="<?php echo esc_url( get_parent_theme_file_uri( 'assets/images/coral-square.webp' ) ); ?>" alt="" style="border-radius:999px;aspect-ratio:1;object-fit:cover;width:96px;height:96px"/></figure>
<!-- /wp:image -->

<!-- wp:image {"width":"96px","height":"96px","aspectRatio":"1","scale":"cover","style":{"border":{"radius":"999px"}}} -->
<figure class="wp-block-image is-resized has-custom-border"><img src="<?php echo esc_url( get_parent_theme_file_uri( 'assets/images/marshland-birds-square.webp' ) ); ?>" alt="" style="border-radius:999px;aspect-ratio:1;object-fit:cover;width:96px;height:96px"/></figure>
<!-- /wp:image --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
