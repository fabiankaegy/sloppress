<?php
/**
 * Title: Team
 * Slug: components-demo/team
 * Description: The people behind the work.
 * Viewport Width: 1400
 * Synced: yes
 */

?>
<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"},"blockGap":"var:preset|spacing|50"}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)"><!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:heading {"metadata":{"name":"Title","bindings":{"__default":{"source":"core/pattern-overrides"}}}} -->
<h2 class="wp-block-heading">Who you talk to</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"metadata":{"name":"Text","bindings":{"__default":{"source":"core/pattern-overrides"}},"options":{"text":{"label":"Show text","choices":[{"value":"show","label":"Show"},{"value":"hide","label":"Hide","hidden":true}]}}}} -->
<p>There is no front desk. You always speak to the person who does the work.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"People","slot":{"type":"repeat","allowedPatterns":["components-demo/person"],"sharedOptions":["shape"]},"options":{"columns":{"label":"Columns","default":"4","choices":[{"value":"3","label":"3","attributes":{"layout":{"type":"grid","columnCount":3}}},{"value":"4","label":"4"}]}}},"layout":{"type":"grid","columnCount":4,"minimumColumnWidth":"12rem"}} -->
<div class="wp-block-group"><!-- wp:block {"ref":"components-demo/person","content":{"Photo":{"url":"<?php echo esc_url( get_parent_theme_file_uri( 'assets/images/nurse.webp' ) ); ?>","alt":""},"Name":{"content":"Ada"},"Role":{"content":"Architecture"}}} /-->

<!-- wp:block {"ref":"components-demo/person","content":{"Photo":{"url":"<?php echo esc_url( get_parent_theme_file_uri( 'assets/images/link-in-bio-background.webp' ) ); ?>","alt":""},"Name":{"content":"Mira"},"Role":{"content":"Textiles"}}} /-->

<!-- wp:block {"ref":"components-demo/person","content":{"Photo":{"url":"<?php echo esc_url( get_parent_theme_file_uri( 'assets/images/man-in-hat.webp' ) ); ?>","alt":""},"Name":{"content":"Jun"},"Role":{"content":"Wood and metal"}}} /-->

<!-- wp:block {"ref":"components-demo/person","content":{"Photo":{"url":"<?php echo esc_url( get_parent_theme_file_uri( 'assets/images/typewriter.webp' ) ); ?>","alt":""},"Name":{"content":"Tom"},"Role":{"content":"Numbers"}}} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
