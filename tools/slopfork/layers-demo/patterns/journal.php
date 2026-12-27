<?php
/**
 * Title: Journal
 * Slug: layers-demo/journal
 * Categories: featured
 * Description: A hero, a text with an image and a quote, and three cards.
 *
 * @package WordPress
 */

$images = get_template_directory_uri() . '/assets/images';
?>
<!-- wp:group {"align":"full","className":"hero-section","layout":{"type":"constrained","contentSize":"72rem"}} -->
<div class="wp-block-group alignfull hero-section"><!-- wp:group {"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:heading {"level":1,"className":"u-short"} -->
<h1 class="wp-block-heading u-short">What grows at the edge of the path</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"u-short"} -->
<p class="wp-block-paragraph u-short">Notes from slow walks, written down before the boots are dry.</p>
<!-- /wp:paragraph -->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#notes">Read the notes</a></div>
<!-- /wp:button -->

<!-- wp:button {"backgroundColor":"sand"} -->
<div class="wp-block-button"><a class="wp-block-button__link has-sand-background-color has-background wp-element-button" href="#walks">Find a walk</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:heading {"anchor":"notes"} -->
<h2 class="wp-block-heading" id="notes">Start before the sun does</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p class="wp-block-paragraph">The best hour is the first one. The flowers are still closed, the grass is heavy with water, and <a href="#walks">the path along the river</a> belongs to nobody yet.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p class="wp-block-paragraph">Take less than you think. A pencil works in the rain, a phone does not.</p>
<!-- /wp:paragraph -->

<!-- wp:image {"sizeSlug":"full","linkDestination":"none","className":"o-frame"} -->
<figure class="wp-block-image size-full o-frame"><img src="<?php echo esc_url( $images ); ?>/botany-flowers-closeup.webp" alt="White flowers with a yellow middle, between large leaves"/><figcaption class="wp-element-caption">The same place, three weeks later.</figcaption></figure>
<!-- /wp:image -->

<!-- wp:paragraph -->
<p class="wp-block-paragraph">Come back to the same place. One visit shows you what is there, and the tenth one shows you what has changed.</p>
<!-- /wp:paragraph -->

<!-- wp:quote -->
<blockquote class="wp-block-quote"><!-- wp:paragraph -->
<p class="wp-block-paragraph">Nobody hurries past a plant whose name they know.</p>
<!-- /wp:paragraph --></blockquote>
<!-- /wp:quote -->

<!-- wp:heading {"anchor":"walks"} -->
<h2 class="wp-block-heading" id="walks">Three walks</h2>
<!-- /wp:heading -->

<!-- wp:group {"align":"wide","layout":{"type":"grid","minimumColumnWidth":"20rem"}} -->
<div class="wp-block-group alignwide"><!-- wp:group {"className":"card","layout":{"type":"default"}} -->
<div class="wp-block-group card"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">The river</h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p class="wp-block-paragraph">Two hours, flat, and wet until noon.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"card","backgroundColor":"clay","textColor":"paper","layout":{"type":"default"}} -->
<div class="wp-block-group card has-paper-color has-clay-background-color has-text-color has-background"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">The quarry</h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p class="wp-block-paragraph">Someone chose the color of this card in the editor. It wins.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"className":"card","layout":{"type":"default"}} -->
<div class="wp-block-group card"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">The ridge</h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p class="wp-block-paragraph">Half a day, and the wind is part of it.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
