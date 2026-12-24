<?php
/**
 * Title: Hero
 * Slug: components-demo/hero
 * Description: The start of a page.
 * Viewport Width: 1400
 * Synced: yes
 */

?>
<!-- wp:group {"metadata":{"name":"Hero","options":{"color":{"preset":"backgrounds"}}},"align":"full","className":"is-style-section-1","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60","left":"var:preset|spacing|50","right":"var:preset|spacing|50"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull is-style-section-1" style="padding-top:var(--wp--preset--spacing--60);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--50)"><!-- wp:media-text {"align":"wide","mediaPosition":"right","mediaType":"image","metadata":{"name":"Media","options":{"media":{"label":"Image position","choices":[{"value":"right","label":"Right"},{"value":"left","label":"Left","attributes":{"mediaPosition":"left"}}]}}}} -->
<div class="wp-block-media-text alignwide has-media-on-the-right is-stacked-on-mobile"><div class="wp-block-media-text__content"><!-- wp:heading {"level":1,"metadata":{"name":"Title","bindings":{"__default":{"source":"core/pattern-overrides"}}},"fontSize":"xx-large"} -->
<h1 class="wp-block-heading has-xx-large-font-size">Make something people keep</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"metadata":{"name":"Text","bindings":{"__default":{"source":"core/pattern-overrides"}}},"fontSize":"large"} -->
<p class="has-large-font-size">We help small teams design and build products that last longer than a season.</p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"metadata":{"name":"Actions","slot":{"type":"repeat","max":2,"optional":true,"allowedBlocks":["core/button"]}}} -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Start a project</a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button">See our work</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div><figure class="wp-block-media-text__media"><img src="<?php echo esc_url( get_parent_theme_file_uri( 'assets/images/ruins-image.webp' ) ); ?>" alt=""/></figure></div>
<!-- /wp:media-text --></div>
<!-- /wp:group -->
