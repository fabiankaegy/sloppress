<?php
/**
 * Title: Card grid
 * Slug: components-demo/cards
 * Description: A title and any number of cards.
 * Viewport Width: 1400
 * Synced: yes
 */

?>
<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"},"blockGap":"var:preset|spacing|50"}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)"><!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:heading {"metadata":{"name":"Title","bindings":{"__default":{"source":"core/pattern-overrides"}}}} -->
<h2 class="wp-block-heading">What we do</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"metadata":{"name":"Text","bindings":{"__default":{"source":"core/pattern-overrides"}},"options":{"text":{"label":"Show text","choices":[{"value":"show","label":"Show"},{"value":"hide","label":"Hide","hidden":true}]}}}} -->
<p>From the first sketch to the day it opens, and a while after.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Cards","slot":{"type":"repeat","max":9,"allowedPatternCategories":["components-demo-cards"],"sharedOptions":["color"]},"options":{"columns":{"label":"Columns","default":"3","choices":[{"value":"2","label":"2","attributes":{"layout":{"type":"grid","columnCount":2}}},{"value":"3","label":"3"},{"value":"4","label":"4","attributes":{"layout":{"type":"grid","columnCount":4}}}]}}},"layout":{"type":"grid","columnCount":3,"minimumColumnWidth":"12rem"}} -->
<div class="wp-block-group"><!-- wp:block {"ref":"components-demo/card","content":{"Image":{"url":"<?php echo esc_url( get_parent_theme_file_uri( 'assets/images/location.webp' ) ); ?>","alt":""},"Title":{"content":"Design"},"Text":{"content":"Drawings and models that you can hold."}}} /-->

<!-- wp:block {"ref":"components-demo/card","content":{"Image":{"url":"<?php echo esc_url( get_parent_theme_file_uri( 'assets/images/parthenon-square.webp' ) ); ?>","alt":""},"Title":{"content":"Build"},"Text":{"content":"One team from the plan to the last screw."}}} /-->

<!-- wp:block {"ref":"components-demo/number","content":{"Number":{"content":"94"},"Text":{"content":"projects since 2009, and most of them are still in use."}}} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
