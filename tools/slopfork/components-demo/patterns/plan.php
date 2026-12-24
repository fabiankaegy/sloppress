<?php
/**
 * Title: Plan
 * Slug: components-demo/plan
 * Description: A price and what is included.
 * Categories: components-demo-plans
 * Viewport Width: 420
 * Synced: yes
 */

?>
<!-- wp:group {"metadata":{"name":"Plan","options":{"color":{"preset":"backgrounds"}}},"className":"is-style-section-1","style":{"spacing":{"padding":{"top":"var:preset|spacing|40","bottom":"var:preset|spacing|40","left":"var:preset|spacing|40","right":"var:preset|spacing|40"},"blockGap":"var:preset|spacing|30"},"border":{"radius":"16px"}},"layout":{"type":"default"}} -->
<div class="wp-block-group is-style-section-1" style="border-radius:16px;padding-top:var(--wp--preset--spacing--40);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--40);padding-left:var(--wp--preset--spacing--40)"><!-- wp:heading {"level":3,"metadata":{"name":"Name","bindings":{"__default":{"source":"core/pattern-overrides"}}},"fontSize":"large"} -->
<h3 class="wp-block-heading has-large-font-size">Name</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"metadata":{"name":"Price","bindings":{"__default":{"source":"core/pattern-overrides"}}},"fontSize":"x-large"} -->
<p class="has-x-large-font-size">€0</p>
<!-- /wp:paragraph -->

<!-- wp:list {"metadata":{"name":"Included","slot":{"type":"repeat","max":8}}} -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li>One visit</li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li>A written plan</li>
<!-- /wp:list-item --></ul>
<!-- /wp:list -->

<!-- wp:buttons {"metadata":{"name":"Actions","slot":{"type":"repeat","max":2,"optional":true,"allowedBlocks":["core/button"]}}} -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Choose</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->
