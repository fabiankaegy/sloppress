<?php
/**
 * Title: Pricing
 * Slug: components-demo/pricing
 * Description: Two to four plans next to each other.
 * Viewport Width: 1400
 * Synced: yes
 */

?>
<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"},"blockGap":"var:preset|spacing|50"}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)"><!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:heading {"metadata":{"name":"Title","bindings":{"__default":{"source":"core/pattern-overrides"}}}} -->
<h2 class="wp-block-heading">What it costs</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"metadata":{"name":"Text","bindings":{"__default":{"source":"core/pattern-overrides"}},"options":{"text":{"label":"Show text","choices":[{"value":"show","label":"Show"},{"value":"hide","label":"Hide","hidden":true}]}}}} -->
<p>Fixed prices, so that nobody has to count hours.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Plans","slot":{"type":"repeat","min":2,"max":4,"allowedPatterns":["components-demo/plan"]}},"layout":{"type":"grid","columnCount":3,"minimumColumnWidth":"12rem"}} -->
<div class="wp-block-group"><!-- wp:block {"ref":"components-demo/plan","content":{"Name":{"content":"Advice"},"Price":{"content":"€400"}}} /-->

<!-- wp:block {"ref":"components-demo/plan","content":{"Name":{"content":"Concept"},"Price":{"content":"€3,200"}},"options":{"color":"black"}} /-->

<!-- wp:block {"ref":"components-demo/plan","content":{"Name":{"content":"Everything"},"Price":{"content":"€18,000"}}} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
