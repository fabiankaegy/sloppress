<?php
/**
 * Title: Banner
 * Slug: storybook-test/banner
 * Synced: yes
 */

?>
<!-- wp:group {"metadata":{"name":"Banner","options":{"color":{"label":"Background","choices":[{"value":"none","label":"None"},{"value":"dark","label":"Dark","attributes":{"className":"is-style-section-5"}}]}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group"><!-- wp:heading {"metadata":{"name":"Title","bindings":{"__default":{"source":"core/pattern-overrides"}}}} -->
<h2 class="wp-block-heading">A banner</h2>
<!-- /wp:heading -->

<!-- wp:buttons {"metadata":{"name":"Actions","slot":{"type":"repeat","max":2,"optional":true,"allowedBlocks":["core/button"]}}} -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://example.org/">Start</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->
