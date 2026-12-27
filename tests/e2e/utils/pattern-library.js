/**
 * Registers a card in three colors, a section with a slot for cards that share
 * their color, and a pattern that is not synced.
 *
 * @param {string} id Makes the patterns unique to one test.
 * @return {string} The plugin.
 */
export const getPlugin = ( id ) => `<?php
	add_action( 'init', function () {
		register_block_pattern( 'e2e/card-${ id }', array(
			'title'   => 'Card ${ id }',
			'synced'  => true,
			'content' => '<!-- wp:group {"metadata":{"name":"Card","options":{"tone":{"label":"Tone","choices":[{"value":"white","label":"White"},{"value":"yellow","label":"Yellow","attributes":{"backgroundColor":"yellow"}},{"value":"purple","label":"Purple","attributes":{"backgroundColor":"purple"}}]}}},"backgroundColor":"white"} --><div class="wp-block-group has-white-background-color has-background"><!-- wp:paragraph --><p>Card text</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
		) );
		register_block_pattern( 'e2e/cards-${ id }', array(
			'title'   => 'Section ${ id }',
			'synced'  => true,
			'content' => '<!-- wp:group {"metadata":{"name":"Cards","slot":{"type":"free","allowedPatterns":["e2e/card-${ id }"],"sharedOptions":["tone"]}}} --><div class="wp-block-group"><!-- wp:block {"ref":"e2e/card-${ id }"} /--></div><!-- /wp:group -->',
		) );
		register_block_pattern( 'e2e/text-${ id }', array(
			'title'      => 'Text ${ id }',
			'categories' => array( 'text' ),
			'source'     => 'pattern-directory/core',
			'content'    => '<!-- wp:paragraph --><p>Plain ${ id }</p><!-- /wp:paragraph -->',
		) );
	} );`;
