<?php
/**
 * Plugin Name: Everything demo
 * Description: Post types, patterns and content that use the features of the integration branch together.
 */

add_action(
	'init',
	static function () {
		$meta = static function ( $post_type, $fields ) {
			foreach ( $fields as $key => $args ) {
				register_post_meta(
					$post_type,
					$key,
					$args + array(
						'single'       => true,
						'type'         => 'string',
						'show_in_rest' => true,
					)
				);
			}
		};

		// Only fields: a list with a drawer.
		register_post_type(
			'book',
			array(
				'labels'       => array(
					'name'          => 'Books',
					'singular_name' => 'Book',
					'add_new_item'  => 'Add Book',
				),
				'public'       => true,
				'show_in_rest' => true,
				'menu_icon'    => 'dashicons-book',
				'supports'     => array( 'title', 'thumbnail', 'custom-fields' ),
			)
		);
		$meta(
			'book',
			array(
				'book_isbn'  => array( 'label' => 'ISBN' ),
				'book_pages' => array(
					'label'        => 'Pages',
					'type'         => 'integer',
					'show_in_rest' => array( 'schema' => array( 'minimum' => 1 ) ),
				),
			)
		);

		// Fields and content: a form next to the page, with review steps.
		register_post_type(
			'project',
			array(
				'labels'       => array(
					'name'          => 'Projects',
					'singular_name' => 'Project',
				),
				'public'       => true,
				'show_in_rest' => true,
				'menu_icon'    => 'dashicons-portfolio',
				'supports'     => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
			)
		);
		$meta(
			'project',
			array(
				'project_client' => array( 'label' => 'Client' ),
				'project_year'   => array(
					'label' => 'Year',
					'type'  => 'integer',
				),
			)
		);
		register_post_status(
			'client-review',
			array(
				'label'       => 'With the client',
				'description' => 'The client reads the project.',
				'protected'   => true,
				'post_types'  => array( 'project' ),
			)
		);

		$bound = static fn ( $name, $key ) => '<!-- wp:paragraph {"metadata":{"name":"' . $name . '","bindings":{"content":{"source":"core/post-meta","args":{"key":"' . $key . '"}}}}} --><p></p><!-- /wp:paragraph -->';
		register_block_template(
			'everything//single-project',
			array(
				'title'      => 'Project',
				'post_types' => array( 'project' ),
				'content'    => '<!-- wp:template-part {"slug":"header"} /--><!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} --><main class="wp-block-group"><!-- wp:post-title {"level":1} /-->'
					. '<!-- wp:group {"metadata":{"name":"Byline","blockVisibility":{"whenEmpty":false}},"layout":{"type":"flex"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Client:</p><!-- /wp:paragraph -->' . $bound( 'Client', 'project_client' ) . $bound( 'Year', 'project_year' ) . '</div><!-- /wp:group -->'
					. '<!-- wp:post-content {"align":"full","layout":{"type":"constrained"}} /--></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer"} /-->',
			)
		);

		$override = '"bindings":{"__default":{"source":"core/pattern-overrides"}}';
		register_block_pattern(
			'everything/card',
			array(
				'title'      => 'Card',
				'categories' => array( 'featured' ),
				'synced'     => true,
				'content'    => '<!-- wp:group {"metadata":{"name":"Card","options":{"color":{"label":"Background","choices":[{"value":"plain","label":"Plain"},{"value":"violet","label":"Violet","attributes":{"backgroundColor":"accent-3","textColor":"base"}}]}}},"style":{"spacing":{"padding":{"top":"var:preset|spacing|40","right":"var:preset|spacing|40","bottom":"var:preset|spacing|40","left":"var:preset|spacing|40"}}},"backgroundColor":"accent-5","layout":{"type":"constrained"}} --><div class="wp-block-group has-accent-5-background-color has-background" style="padding-top:var(--wp--preset--spacing--40);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--40);padding-left:var(--wp--preset--spacing--40)"><!-- wp:heading {"level":3,"metadata":{"name":"Title",' . $override . '}} --><h3 class="wp-block-heading">Card title</h3><!-- /wp:heading --><!-- wp:paragraph {"metadata":{"name":"Text",' . $override . ',"options":{"text":{"label":"Text","choices":[{"value":"show"},{"value":"hide","hidden":true}]}}}} --><p>What this card is about.</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
			)
		);
		register_block_pattern(
			'everything/cards',
			array(
				'title'      => 'Cards section',
				'categories' => array( 'featured' ),
				'synced'     => true,
				'content'    => '<!-- wp:group {"align":"wide","layout":{"type":"default"}} --><div class="wp-block-group alignwide"><!-- wp:heading {"metadata":{"name":"Heading",' . $override . '}} --><h2 class="wp-block-heading">What we do</h2><!-- /wp:heading --><!-- wp:group {"metadata":{"name":"Cards","slot":{"type":"repeat","min":1,"max":4,"allowedPatterns":["everything/card"]}},"layout":{"type":"grid","minimumColumnWidth":"14rem"}} --><div class="wp-block-group"><!-- wp:block {"ref":"everything/card","content":{"Title":{"content":"Listen"}}} /--><!-- wp:block {"ref":"everything/card","content":{"Title":{"content":"Design"}}} /--></div><!-- /wp:group --></div><!-- /wp:group -->',
			)
		);
		$person = static fn ( $name ) => '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group"><!-- wp:heading {"level":3} --><h3 class="wp-block-heading">' . $name . '</h3><!-- /wp:heading --><!-- wp:paragraph --><p>About ' . $name . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		register_block_pattern(
			'everything/team',
			array(
				'title'      => 'Team',
				'categories' => array( 'featured' ),
				'content'    => '<!-- wp:group {"align":"wide","layout":{"type":"default"}} --><div class="wp-block-group alignwide"><!-- wp:heading --><h2 class="wp-block-heading">Our team</h2><!-- /wp:heading --><!-- wp:group {"layout":{"type":"grid","minimumColumnWidth":"8rem"}} --><div class="wp-block-group">' . $person( 'Ada' ) . $person( 'Grace' ) . $person( 'Mary' ) . '</div><!-- /wp:group --></div><!-- /wp:group -->',
			)
		);
	}
);

add_action(
	'wp_entity_fields_api_init',
	static function () {
		wp_update_entity_fields( 'everything', 'postType', 'book', array( array( 'id' => 'meta.book_isbn', 'isValid' => array( 'required' => true ) ) ) );
		wp_update_entity_fields( 'everything', 'postType', 'project', array( array( 'id' => 'meta.project_client', 'isValid' => array( 'required' => true ) ) ) );
	}
);

// The site is only for this computer, so nobody has to log in.
add_action(
	'init',
	static function () {
		if ( defined( 'EVERYTHING_DEMO' ) && ! is_user_logged_in() && ! isset( $_GET['loggedout'] ) && ! wp_doing_ajax() && 'cli' !== PHP_SAPI && ! headers_sent() ) {
			wp_set_auth_cookie( 1, true );
			wp_set_current_user( 1 );
			if ( 'GET' === $_SERVER['REQUEST_METHOD'] && ! preg_match( '#rest_route|/wp-json/#', $_SERVER['REQUEST_URI'] ) ) {
				wp_safe_redirect( $_SERVER['REQUEST_URI'] );
				exit;
			}
		}
	},
	0
);

// Creates the content once.
add_action(
	'wp_loaded',
	static function () {
		if ( get_option( 'everything_demo' ) || ! is_blog_installed() || wp_doing_ajax() ) {
			return;
		}
		update_option( 'everything_demo', 1 );
		update_option( 'blogdescription', 'Everything together' );
		switch_theme( 'components-demo' );
		update_option( 'active_plugins', array( 'react-demo/react-demo.php' ) );
		wp_set_current_user( 1 );
		kses_remove_filters();
		$insert = static fn ( $type, $title, $args = array() ) => wp_insert_post(
			wp_slash(
				$args + array(
					'post_type'   => $type,
					'post_title'  => $title,
					'post_status' => 'publish',
				)
			)
		);

		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$images = array();
		foreach ( array(
			'marshland-birds-square' => 'Birds over the marsh',
			'malibu-plantlife'       => 'Plants at the coast',
			'parthenon-square'       => 'The Parthenon',
			'typewriter'             => 'A typewriter',
			'dallas-creek-square'    => 'A creek between trees',
			'coral-square'           => 'Coral',
		) as $name => $title ) {
			$copy = wp_tempnam( $name );
			copy( WP_CONTENT_DIR . "/themes/twentytwentyfive/assets/images/$name.webp", $copy );
			$image = media_handle_sideload(
				array(
					'name'     => "$name.webp",
					'tmp_name' => $copy,
				),
				0,
				$title
			);
			if ( ! is_wp_error( $image ) ) {
				update_post_meta( $image, '_wp_attachment_image_alt', $title );
				$images[] = $image;
			}
		}

		foreach ( array( 'Goats on the wall', 'A slow harbour', 'Letters from the north', 'The night train', 'How bread rises', 'Small islands', 'A field of glass', 'What the river kept' ) as $i => $title ) {
			$insert(
				'post',
				$title,
				array(
					'post_content'  => '<!-- wp:paragraph --><p>' . $title . ', and what happened next.</p><!-- /wp:paragraph -->',
					'post_status'   => 5 === $i ? 'draft' : 'publish',
					'_thumbnail_id' => $images[ $i ] ?? 0,
				)
			);
		}
		foreach ( array( 'The Lighthouse Year' => 312, 'Paper Mountains' => 208, 'An Atlas of Quiet Rooms' => 146 ) as $title => $pages ) {
			$insert(
				'book',
				$title,
				array(
					'meta_input' => array(
						'book_isbn'  => '978-3-16-' . ( 148000 + $pages ) . '-0',
						'book_pages' => $pages,
					),
				)
			);
		}
		$pattern = static fn ( $name ) => WP_Block_Patterns_Registry::get_instance()->get_registered( $name )['content'];
		$team    = substr_replace( $pattern( 'everything/team' ), '<!-- wp:group {"metadata":{"patternName":"everything/team","name":"Team"},', 0, strlen( '<!-- wp:group {' ) );
		$cards   = '<!-- wp:block {"ref":"everything/cards","align":"wide"} /-->';
		foreach ( array( 'Harbour Office' => 'publish', 'Night Library' => 'client-review' ) as $title => $status ) {
			$insert(
				'project',
				$title,
				array(
					'post_status'  => $status,
					'post_content' => '<!-- wp:paragraph --><p>The story of this project.</p><!-- /wp:paragraph -->' . $team . $cards,
					'meta_input'   => array(
						'project_client' => 'Atomic Studios',
						'project_year'   => 2026,
					),
				)
			);
		}
		$insert( 'story', 'Goats climb again', array( 'post_status' => 'in-review' ) );
		$insert( 'page', 'Patterns', array( 'post_content' => $cards . $team ) );
		// The patterns of the theme are only there from the next request on.
		$parts = array( 'hero', 'logos', 'cards', 'team', 'testimonial', 'pricing', 'questions', 'call-to-action' );
		$insert( 'page', 'Studio', array( 'post_content' => implode( '', array_map( static fn ( $part ) => '<!-- wp:block {"ref":"components-demo/' . $part . '"} /-->', $parts ) ) ) );
		$bit  = static fn ( $source, $field, $text, $attributes = '' ) => '<data class="wp-bit" value="core/' . $source . '" data-field="' . $field . '"' . $attributes . '>' . $text . '</data>';
		$card = static fn ( $title, $text ) => get_comment_delimited_block_content(
			'core/block',
			array(
				'ref'     => 'everything/card',
				'content' => array(
					'Title' => array( 'content' => $title ),
					'Text'  => array( 'content' => $text ),
				),
			),
			''
		);
		$insert(
			'page',
			'Live values',
			array(
				'post_content' => '<!-- wp:paragraph --><p>Written by ' . $bit( 'post-data', 'author', 'admin' ) . ' ' . $bit( 'post-data', 'date', 'today', ' data-format="human-diff"' ) . ', for ' . $bit( 'site-data', 'title', 'this site' ) . '.</p><!-- /wp:paragraph -->'
					. '<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column">' . $card( 'About ' . $bit( 'site-data', 'title', 'this site' ), $bit( 'site-data', 'tagline', 'Tagline' ) ) . '</div><!-- /wp:column --><!-- wp:column --><div class="wp-block-column">'
					. $card( 'Since 2003', '© ' . $bit( 'site-data', 'year', '2026', ' data-start-year="2003"' ) . ' ' . $bit( 'site-data', 'title', 'this site' ) ) . '</div><!-- /wp:column --></div><!-- /wp:columns -->',
			)
		);
		$insert(
			'page',
			'React blocks',
			array(
				'post_content' => '<!-- wp:react-demo/card {"title":"One component"} --><!-- wp:paragraph --><p>For the editor and the site.</p><!-- /wp:paragraph --><!-- /wp:react-demo/card -->'
					. '<!-- wp:react-demo/tabs --><!-- wp:react-demo/tab {"title":"Cards"} -->' . $cards . '<!-- /wp:react-demo/tab --><!-- wp:react-demo/tab {"title":"Likes"} --><!-- wp:react-demo/likes /--><!-- /wp:react-demo/tab --><!-- /wp:react-demo/tabs -->'
					. '<!-- wp:react-demo/archive /-->',
			)
		);
	},
	20
);
