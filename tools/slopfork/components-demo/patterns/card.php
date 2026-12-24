<?php
/**
 * Title: Card
 * Slug: components-demo/card
 * Description: An image, a title, and a text.
 * Categories: components-demo-cards
 * Viewport Width: 420
 * Synced: yes
 */

?>
<!-- wp:group {"metadata":{"name":"Card","options":{"color":{"preset":"backgrounds"}}},"className":"is-style-section-1","style":{"spacing":{"padding":{"top":"var:preset|spacing|40","bottom":"var:preset|spacing|40","left":"var:preset|spacing|40","right":"var:preset|spacing|40"},"blockGap":"var:preset|spacing|30"},"border":{"radius":"16px"}},"layout":{"type":"default"}} -->
<div class="wp-block-group is-style-section-1" style="border-radius:16px;padding-top:var(--wp--preset--spacing--40);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--40);padding-left:var(--wp--preset--spacing--40)"><!-- wp:image {"aspectRatio":"4/3","scale":"cover","metadata":{"name":"Image","bindings":{"__default":{"source":"core/pattern-overrides"}},"options":{"image":{"label":"Show image","choices":[{"value":"show","label":"Show"},{"value":"hide","label":"Hide","hidden":true}]}}},"style":{"border":{"radius":"8px"}}} -->
<figure class="wp-block-image has-custom-border"><img alt="" style="border-radius:8px;aspect-ratio:4/3;object-fit:cover"/><figcaption class="wp-element-caption"></figcaption></figure>
<!-- /wp:image -->

<!-- wp:heading {"level":3,"metadata":{"name":"Title","bindings":{"__default":{"source":"core/pattern-overrides"}}}} -->
<h3 class="wp-block-heading">Card title</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"metadata":{"name":"Text","bindings":{"__default":{"source":"core/pattern-overrides"}}}} -->
<p>A short text about this card.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
