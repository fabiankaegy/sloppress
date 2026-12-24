<?php
/**
 * Title: Testimonial
 * Slug: components-demo/testimonial
 * Description: What somebody says about you.
 * Viewport Width: 1200
 * Synced: yes
 */

?>
<!-- wp:group {"metadata":{"name":"Testimonial","options":{"color":{"preset":"backgrounds"}}},"align":"wide","className":"is-style-section-1","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50","left":"var:preset|spacing|50","right":"var:preset|spacing|50"}},"border":{"radius":"16px"}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide is-style-section-1" style="border-radius:16px;padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50);padding-left:var(--wp--preset--spacing--50)"><!-- wp:image {"width":"96px","height":"96px","aspectRatio":"1","scale":"cover","metadata":{"name":"Photo","bindings":{"__default":{"source":"core/pattern-overrides"}},"options":{"photo":{"label":"Show photo","choices":[{"value":"show","label":"Show"},{"value":"hide","label":"Hide","hidden":true}]}}},"align":"center","style":{"border":{"radius":"999px"}}} -->
<figure class="wp-block-image aligncenter is-resized has-custom-border"><img src="<?php echo esc_url( get_parent_theme_file_uri( 'assets/images/woman-splashing-water.webp' ) ); ?>" alt="" style="border-radius:999px;aspect-ratio:1;object-fit:cover;width:96px;height:96px"/><figcaption class="wp-element-caption"></figcaption></figure>
<!-- /wp:image -->

<!-- wp:paragraph {"metadata":{"name":"Quote","bindings":{"__default":{"source":"core/pattern-overrides"}}},"style":{"typography":{"textAlign":"center"}},"fontSize":"x-large"} -->
<p class="has-text-align-center has-x-large-font-size">“They asked what the room should sound like. Nobody had ever asked me that.”</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"metadata":{"name":"Source","bindings":{"__default":{"source":"core/pattern-overrides"}}},"style":{"typography":{"textAlign":"center"}}} -->
<p class="has-text-align-center">Lea, who runs a small cinema</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
