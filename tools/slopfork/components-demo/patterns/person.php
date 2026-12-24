<?php
/**
 * Title: Person
 * Slug: components-demo/person
 * Description: A photo, a name, and a role.
 * Categories: components-demo-people
 * Viewport Width: 360
 * Synced: yes
 */

?>
<!-- wp:group {"metadata":{"name":"Person"},"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:image {"aspectRatio":"1","scale":"cover","metadata":{"name":"Photo","bindings":{"__default":{"source":"core/pattern-overrides"}},"options":{"shape":{"label":"Photos","choices":[{"value":"square","label":"Square"},{"value":"round","label":"Round","attributes":{"style":{"border":{"radius":"999px"}}}}]}}},"style":{"border":{"radius":"16px"}}} -->
<figure class="wp-block-image has-custom-border"><img alt="" style="border-radius:16px;aspect-ratio:1;object-fit:cover"/><figcaption class="wp-element-caption"></figcaption></figure>
<!-- /wp:image -->

<!-- wp:heading {"level":3,"metadata":{"name":"Name","bindings":{"__default":{"source":"core/pattern-overrides"}}},"fontSize":"large"} -->
<h3 class="wp-block-heading has-large-font-size">Name</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"metadata":{"name":"Role","bindings":{"__default":{"source":"core/pattern-overrides"}}}} -->
<p>Role</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
