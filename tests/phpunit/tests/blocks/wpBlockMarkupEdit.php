<?php
/**
 * Tests for WP_Block_Markup::read(), WP_Block_Markup::search(), and WP_Block_Markup::edit().
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @covers WP_Block_Markup::read
 * @covers WP_Block_Markup::search
 * @covers WP_Block_Markup::edit
 * @covers WP_Block_Markup_Editor
 * @covers WP_Block_Markup_Tree
 *
 * @group blocks
 */
class Tests_Blocks_wpBlockMarkupEdit extends WP_UnitTestCase {

	/**
	 * Content that nobody would write like this, to see that it stays the same.
	 */
	const CONTENT = <<<'HTML'
<!-- wp:heading   {"level":3, "textColor":"black"} -->
	<h3 class="has-black-color has-text-color wp-block-heading">Prices &amp; plans</h3>
<!-- /wp:heading -->

<!-- wp:group {"metadata":{"name":"Plans"},"layout":{"type":"constrained"}} -->
	<div class="wp-block-group">
		<!-- wp:paragraph -->
		<p>One<br>two</p>
		<!-- /wp:paragraph -->

		<!-- wp:buttons -->
		<div class="wp-block-buttons"><!-- wp:button -->
		<div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Join</a></div>
		<!-- /wp:button --></div>
		<!-- /wp:buttons -->
	</div>
<!-- /wp:group -->
<!-- wp:list --><ul><li>Old</li></ul><!-- /wp:list -->
<p>Loose</p>
<!-- wp:latest-posts /-->
HTML;

	/**
	 * Returns the reference of the first block with a name.
	 *
	 * @param string $content Block markup.
	 * @param string $name    Block name.
	 * @param int    $index   Optional. How many to skip. Default 0.
	 * @return string Reference.
	 */
	private static function get_ref( string $content, string $name, int $index = 0 ): string {
		$refs = array();
		$walk = static function ( array $blocks ) use ( &$walk, &$refs, $name ) {
			foreach ( $blocks as $block ) {
				if ( ( $block['name'] ?? '' ) === $name ) {
					$refs[] = $block['ref'];
				}
				$walk( $block['innerBlocks'] ?? array() );
			}
		};
		$walk( WP_Block_Markup::read( $content ) );
		return $refs[ $index ];
	}

	/**
	 * Returns a paragraph for `insert`.
	 *
	 * @param string $content Text.
	 * @return array[] Blocks.
	 */
	private static function get_paragraph( string $content ): array {
		return array(
			array(
				'name'       => 'core/paragraph',
				'attributes' => array( 'content' => $content ),
			),
		);
	}

	public function test_reads_an_outline() {
		$remove_refs = static function ( array $blocks ) use ( &$remove_refs ): array {
			foreach ( $blocks as $index => $block ) {
				unset( $blocks[ $index ]['ref'] );
				if ( isset( $block['innerBlocks'] ) ) {
					$blocks[ $index ]['innerBlocks'] = $remove_refs( $block['innerBlocks'] );
				}
			}
			return $blocks;
		};

		$this->assertSame(
			array(
				array(
					'name' => 'core/heading',
					'text' => 'Prices & plans',
				),
				array(
					'name'        => 'core/group',
					'label'       => 'Plans',
					'innerBlocks' => array(
						array(
							'name' => 'core/paragraph',
							'text' => 'One two',
						),
						array(
							'name'        => 'core/buttons',
							'innerBlocks' => array(
								array(
									'name' => 'core/button',
									'text' => 'Join',
								),
							),
						),
					),
				),
				array(
					'name'     => 'core/list',
					'text'     => 'Old',
					'problems' => array( 'outdated_markup: This is not the current markup of the block, but the editor reads it as an older version. The markup changes when someone opens and saves the post.' ),
				),
				array(
					'text'     => 'Loose',
					'problems' => array( 'html_outside_blocks: This HTML is not inside of a block, or the comment of its block is not valid.' ),
				),
				array( 'name' => 'core/latest-posts' ),
			),
			$remove_refs( WP_Block_Markup::read( self::CONTENT ) )
		);
	}

	public function test_reads_the_details_of_blocks() {
		$ref    = self::get_ref( self::CONTENT, 'core/heading' );
		$blocks = WP_Block_Markup::read( self::CONTENT, array( $ref ) );

		$this->assertSame(
			array(
				array(
					'ref'        => $ref,
					'name'       => 'core/heading',
					'attributes' => array(
						'content'   => 'Prices &amp; plans',
						'level'     => 3,
						'textColor' => 'black',
					),
				),
			),
			$blocks
		);
	}

	public function test_details_have_the_format_that_creates_the_block() {
		$content = WP_Block_Markup::create(
			array(
				array(
					'name'        => 'core/columns',
					'innerBlocks' => array(
						array(
							'name'        => 'core/column',
							'attributes'  => array( 'width' => '50%' ),
							'innerBlocks' => self::get_paragraph( 'Hi <em>you</em>' ),
						),
					),
				),
			)
		);
		$blocks  = WP_Block_Markup::read( $content, array( self::get_ref( $content, 'core/columns' ) ) );

		$this->assertSame( $content, WP_Block_Markup::create( $blocks ) );
	}

	/**
	 * @dataProvider data_searches
	 *
	 * @param string $search   Words.
	 * @param array  $expected Text of each block that is found, by its path.
	 */
	public function test_finds_blocks_by_their_text( string $search, array $expected ) {
		$this->assertSame( $expected, array_column( WP_Block_Markup::search( self::CONTENT, $search ), 'text', 'path' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: array<string, string>}>
	 */
	public static function data_searches(): array {
		$heading = array( 'blocks[0] (core/heading)' => 'Prices & plans' );
		return array(
			'a part of a word, in another case' => array( 'PRICE', $heading ),
			'words in another order'            => array( ' plans  prices', $heading ),
			'an escaped character'              => array( '&', $heading ),
			'words with HTML between them'      => array( 'one two', array( 'blocks[1] (core/group).innerBlocks[0] (core/paragraph)' => 'One two' ) ),
			'text without a block'              => array( 'loose', array( 'blocks[3]' => 'Loose' ) ),
			'several blocks'                    => array(
				'o',
				array(
					'blocks[1] (core/group).innerBlocks[0] (core/paragraph)' => 'One two',
					'blocks[1] (core/group).innerBlocks[1] (core/buttons).innerBlocks[0] (core/button)' => 'Join',
					'blocks[2] (core/list)' => 'Old',
					'blocks[3]'             => 'Loose',
				),
			),
			'words in different blocks'         => array( 'prices join', array() ),
			'an attribute'                      => array( 'has-black-color', array() ),
			'only spaces'                       => array( ' ', array() ),
		);
	}

	public function test_search_results_have_the_reference_and_the_part_with_the_match() {
		$text    = str_repeat( 'ééénnn ', 100 ) . 'It’s “here” ' . str_repeat( 'z ', 100 );
		$content = "<!-- wp:paragraph -->\n<p>{$text}</p>\n<!-- /wp:paragraph -->";

		$this->assertSame(
			array(
				array(
					'ref'  => self::get_ref( $content, 'core/paragraph' ),
					'path' => 'blocks[0] (core/paragraph)',
					'text' => '…ééénnn ééénnn ééénnn It’s “here” ' . str_repeat( 'z ', 32 ) . 'z…',
				),
			),
			WP_Block_Markup::search( $content, "it's \"HERE\"" )
		);
	}

	/**
	 * @dataProvider data_edits
	 *
	 * @param array  $edit     Change. A block name stands for the reference of the first one.
	 * @param string $search   What the change replaces.
	 * @param string $expected The new markup there.
	 */
	public function test_only_changes_what_it_should( array $edit, string $search, string $expected ) {
		foreach ( array( 'ref', 'to' ) as $key ) {
			if ( isset( $edit[ $key ] ) ) {
				$edit[ $key ] = self::get_ref( self::CONTENT, $edit[ $key ] );
			}
		}
		$this->assertStringContainsString( $search, self::CONTENT );
		$this->assertSame( str_replace( $search, $expected, self::CONTENT ), WP_Block_Markup::edit( self::CONTENT, array( $edit ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: array, 1: string, 2: string}>
	 */
	public static function data_edits(): array {
		$paragraph = "<!-- wp:paragraph -->\n<p>New</p>\n<!-- /wp:paragraph -->";
		$button    = "<!-- wp:button -->\n\t\t<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\">Join</a></div>\n\t\t<!-- /wp:button -->";
		return array(
			'nothing'              => array(
				array(
					'action'     => 'update',
					'ref'        => 'core/latest-posts',
					'attributes' => array(),
				),
				'',
				'',
			),
			'text'                 => array(
				array(
					'action'     => 'update',
					'ref'        => 'core/button',
					'attributes' => array(
						'text' => 'Start',
						'url'  => '/start',
					),
				),
				$button,
				"<!-- wp:button -->\n\t\t<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"/start\">Start</a></div>\n\t\t<!-- /wp:button -->",
			),
			'reset an attribute'   => array(
				array(
					'action'     => 'update',
					'ref'        => 'core/heading',
					'attributes' => array( 'textColor' => null ),
				),
				strstr( self::CONTENT, "\n\n", true ),
				"<!-- wp:heading {\"level\":3} -->\n\t<h3 class=\"wp-block-heading\">Prices &amp; plans</h3>\n<!-- /wp:heading -->",
			),
			'container'            => array(
				array(
					'action'     => 'update',
					'ref'        => 'core/buttons',
					'attributes' => array( 'layout' => array( 'type' => 'flex' ) ),
				),
				"<!-- wp:buttons -->\n\t\t<div class=\"wp-block-buttons\">{$button}</div>\n\t\t<!-- /wp:buttons -->",
				"<!-- wp:buttons {\"layout\":{\"type\":\"flex\"}} -->\n\t\t<div class=\"wp-block-buttons\">{$button}</div>\n\t\t<!-- /wp:buttons -->",
			),
			'insert at the start'  => array(
				array(
					'action'   => 'insert',
					'position' => 'start',
					'blocks'   => self::get_paragraph( 'New' ),
				),
				'<!-- wp:heading   {',
				"{$paragraph}\n\n<!-- wp:heading   {",
			),
			'insert at the end'    => array(
				array(
					'action' => 'insert',
					'blocks' => self::get_paragraph( 'New' ),
				),
				'<!-- wp:latest-posts /-->',
				"<!-- wp:latest-posts /-->\n\n{$paragraph}",
			),
			'insert before'        => array(
				array(
					'action'   => 'insert',
					'to'       => 'core/buttons',
					'position' => 'before',
					'blocks'   => self::get_paragraph( 'New' ),
				),
				'<!-- wp:buttons -->',
				"{$paragraph}\n\n<!-- wp:buttons -->",
			),
			'insert inside'        => array(
				array(
					'action' => 'insert',
					'to'     => 'core/group',
					'blocks' => self::get_paragraph( 'New' ),
				),
				'<!-- /wp:buttons -->',
				"<!-- /wp:buttons -->\n\n{$paragraph}",
			),
			'remove the first one' => array(
				array(
					'action' => 'remove',
					'ref'    => 'core/paragraph',
				),
				"<!-- wp:paragraph -->\n\t\t<p>One<br>two</p>\n\t\t<!-- /wp:paragraph -->\n\n\t\t",
				'',
			),
			'remove the last one'  => array(
				array(
					'action' => 'remove',
					'ref'    => 'core/buttons',
				),
				"\n\n\t\t<!-- wp:buttons -->\n\t\t<div class=\"wp-block-buttons\">{$button}</div>\n\t\t<!-- /wp:buttons -->",
				'',
			),
			'remove the only one'  => array(
				array(
					'action' => 'remove',
					'ref'    => 'core/button',
				),
				$button,
				'',
			),
			'repair'               => array(
				array(
					'action'     => 'update',
					'ref'        => 'core/list',
					'attributes' => array(),
				),
				'<!-- wp:list --><ul><li>Old</li></ul><!-- /wp:list -->',
				"<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>Old</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->",
			),
		);
	}

	public function test_summarizes_changes() {
		$edits  = array(
			array(
				'action'     => 'update',
				'ref'        => self::get_ref( self::CONTENT, 'core/heading' ),
				'attributes' => array( 'content' => 'New' ),
			),
			array(
				'action' => 'remove',
				'ref'    => self::get_ref( self::CONTENT, 'core/latest-posts' ),
			),
			array(
				'action' => 'insert',
				'blocks' => array_merge( self::get_paragraph( str_repeat( '<em>Long</em> ', 20 ) ), array( array( 'name' => 'core/separator' ) ) ),
			),
		);
		$move   = array(
			'action' => 'move',
			'ref'    => self::get_ref( self::CONTENT, 'core/group' ),
		);
		$editor = new WP_Block_Markup_Editor( self::CONTENT, '' );

		$this->assertSame( 'Changed Heading “Prices & plans”. Removed Latest Posts. Added Paragraph “Long Long Long Long Long Long Long Long…” and Separator.', $editor->summarize( $edits ) );
		$this->assertSame( 'Moved Group “Plans”. Changed Heading “Prices & plans”. Removed Latest Posts. 1 more change.', $editor->summarize( array_merge( array( $move ), $edits ) ) );
	}

	public function test_moves_a_block() {
		$content = "<!-- wp:more /-->\n\n<!-- wp:group -->\n<div class=\"wp-block-group\"></div>\n<!-- /wp:group -->\n\n<!-- wp:latest-posts   /-->";
		$moved   = WP_Block_Markup::edit(
			$content,
			array(
				array(
					'action' => 'move',
					'ref'    => self::get_ref( $content, 'core/latest-posts' ),
					'to'     => self::get_ref( $content, 'core/group' ),
				),
				array(
					'action'   => 'move',
					'ref'      => self::get_ref( $content, 'core/more' ),
					'to'       => self::get_ref( $content, 'core/latest-posts' ),
					'position' => 'after',
				),
			)
		);

		$this->assertSame( "<!-- wp:group -->\n<div class=\"wp-block-group\"><!-- wp:latest-posts   /-->\n\n<!-- wp:more /--></div>\n<!-- /wp:group -->", $moved );
	}

	public function test_makes_several_changes_to_a_block() {
		$content = "<!-- wp:paragraph -->\n<p>One</p>\n<!-- /wp:paragraph -->";
		$ref     = self::get_ref( $content, 'core/paragraph' );
		$changed = WP_Block_Markup::edit(
			$content,
			array(
				array(
					'action'     => 'update',
					'ref'        => $ref,
					'attributes' => array( 'content' => 'Two' ),
				),
				array(
					'action'     => 'update',
					'ref'        => $ref,
					'attributes' => array( 'dropCap' => true ),
				),
			)
		);

		$this->assertSame( "<!-- wp:paragraph {\"dropCap\":true} -->\n<p class=\"has-drop-cap\">Two</p>\n<!-- /wp:paragraph -->", $changed );
	}

	/**
	 * A plugin can store its own data in the block comment. Only the plugin knows if it is still needed.
	 */
	public function test_keeps_attributes_that_nobody_registered() {
		$content = "<!-- wp:paragraph {\"myPlugin\":{\"a\":{}}} -->\n<p>One</p>\n<!-- /wp:paragraph -->";
		$edit    = array(
			'action'     => 'update',
			'ref'        => self::get_ref( $content, 'core/paragraph' ),
			'attributes' => array( 'content' => 'Two' ),
		);

		$this->assertSame( str_replace( 'One', 'Two', $content ), WP_Block_Markup::edit( $content, array( $edit ) ) );
	}

	public function test_repairs_invalid_markup() {
		$content = '<!-- wp:heading {"level":3} --><h2>Hi</h2><!-- /wp:heading -->';
		$edit    = array(
			'action'     => 'update',
			'ref'        => self::get_ref( $content, 'core/heading' ),
			'attributes' => array(),
		);

		$this->assertSame( "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">Hi</h3>\n<!-- /wp:heading -->", WP_Block_Markup::edit( $content, array( $edit ) ) );
	}

	/**
	 * A repair is the last thing where somebody expects to lose a sentence.
	 */
	public function test_a_repair_names_what_would_be_gone() {
		$content = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Hours</h2>\n<p>Closed &amp; quiet on <em>holidays</em>. <a href=\"/plan/\">The plan</a></p>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>The plan</p>\n<!-- /wp:paragraph -->";
		$repair  = array(
			'action'     => 'update',
			'ref'        => self::get_ref( $content, 'core/heading' ),
			'attributes' => array(),
		);

		$error = WP_Block_Markup::edit( $content, array( $repair ) );
		$this->assertWPError( $error );
		$this->assertSame( array( 'content_would_be_lost' ), $error->get_error_codes() );
		$this->assertStringContainsString( '“Closed & quiet on”, “holidays”, “/plan/”, “The plan”', $error->get_error_message() );

		// In another place, with other tags.
		$move     = array(
			'action'   => 'insert',
			'to'       => $repair['ref'],
			'position' => 'after',
			'blocks'   => array(
				array(
					'name'       => 'core/paragraph',
					'attributes' => array( 'content' => 'Closed &amp; quiet on <strong>holidays</strong>. <a href="/plan/">The plan</a>' ),
				),
			),
		);
		$repaired = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Hours</h2>\n<!-- /wp:heading -->";
		$this->assertStringStartsWith( "{$repaired}\n\n<!-- wp:paragraph -->\n<p>Closed", WP_Block_Markup::edit( $content, array( $repair, $move ) ) );
		$this->assertStringStartsWith( "{$repaired}\n\n<!-- wp:paragraph -->\n<p>The plan", WP_Block_Markup::edit( $content, array( $repair + array( 'can_lose_content' => true ) ) ) );
	}

	/**
	 * An old block is not broken. It is updated like in the editor, where some links go to another size of the image.
	 *
	 * @dataProvider data_old_blocks
	 *
	 * @param string $content Block markup.
	 */
	public function test_updates_old_blocks_like_the_editor( string $content ) {
		$edits = array();
		$walk  = static function ( array $blocks ) use ( &$walk, &$edits ): void {
			foreach ( $blocks as $block ) {
				$walk( $block['innerBlocks'] ?? array() );
				if ( preg_grep( '/^outdated_markup/', $block['problems'] ?? array() ) ) {
					$edits[] = array(
						'action'     => 'update',
						'ref'        => $block['ref'],
						'attributes' => array(),
					);
				}
			}
		};
		$walk( WP_Block_Markup::read( $content ) );
		if ( ! $edits ) {
			$this->markTestSkipped( 'Nothing is old here.' );
		}
		$result = WP_Block_Markup::edit( $content, $edits );
		// PHP can not update a few of them, which is another error.
		$this->assertNotContains( 'content_would_be_lost', is_wp_error( $result ) ? $result->get_error_codes() : array() );
	}

	/**
	 * Data provider.
	 *
	 * @return Generator<string, array{0: string}>
	 */
	public static function data_old_blocks(): Generator {
		foreach ( glob( dirname( ABSPATH ) . '/gutenberg/test/integration/fixtures/blocks/*__deprecated*.html' ) as $file ) {
			if ( ! str_ends_with( $file, '.serialized.html' ) ) {
				yield basename( $file, '.html' ) => array( file_get_contents( $file ) );
			}
		}
	}

	/**
	 * The old HTML of a table of contents repeats the headings of the page. What someone added to it does not.
	 */
	public function test_updates_an_old_table_of_contents_but_keeps_what_someone_added() {
		$content = file_get_contents( dirname( ABSPATH ) . '/gutenberg/test/integration/fixtures/blocks/core__table-of-contents__deprecated-v1.html' );
		$repair  = static fn( string $content ) => WP_Block_Markup::edit(
			$content,
			array(
				array(
					'action'     => 'update',
					'ref'        => WP_Block_Markup::read( $content )[0]['ref'],
					'attributes' => array(),
				),
			)
		);

		$this->assertSame( '<!-- wp:table-of-contents {"maxLevel":3,"ordered":false} /-->', trim( $repair( $content ) ) );

		$error = $repair( str_replace( '</nav>', '<p>We are closed on public holidays.</p></nav>', $content ) );
		$this->assertWPError( $error );
		$this->assertContains( 'content_would_be_lost', $error->get_error_codes() );
		$this->assertStringContainsString( 'We are closed on public holidays.', $error->get_error_message( 'content_would_be_lost' ) );
	}

	/**
	 * @dataProvider data_refused_edits
	 *
	 * @param string $content Block markup. The change is for the first block that has "me" as its name.
	 * @param array  $edit    Change, without the reference.
	 * @param string $code    Expected error code.
	 */
	public function test_refuses_to_lose_something( string $content, array $edit, string $code ) {
		$refs = array();
		$walk = static function ( array $blocks ) use ( &$walk, &$refs ) {
			foreach ( $blocks as $block ) {
				$refs[ $block['label'] ?? '' ] = $block['ref'];
				$walk( $block['innerBlocks'] ?? array() );
			}
		};
		$walk( WP_Block_Markup::read( $content ) );
		$edit[ 'insert' === $edit['action'] ? 'to' : 'ref' ] = $refs['me'];
		$error = WP_Block_Markup::edit( $content, array( $edit ) );

		$this->assertWPError( $error );
		$this->assertSame( $code, $error->get_error_code() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: array, 2: string}>
	 */
	public static function data_refused_edits(): array {
		$get_update = static function ( array $attributes ): array {
			return array(
				'action'     => 'update',
				'attributes' => $attributes,
			);
		};
		$insert     = array(
			'action' => 'insert',
			'blocks' => self::get_paragraph( 'New' ),
		);

		$old_list  = '<!-- wp:list {"metadata":{"name":"me"}} --><ul><li>One <img src="a.png" alt=""/></li></ul><!-- /wp:list -->';
		$invalid   = '<!-- wp:group {"metadata":{"name":"me"}} --><div class="wp-block-group"><p>Loose</p></div><!-- /wp:group -->';
		$paragraph = '<!-- wp:paragraph {"metadata":{"name":"me"}} --><p>Hi</p><!-- /wp:paragraph -->';
		$content   = '<!-- wp:group {"templateLock":"contentOnly"} --><div class="wp-block-group">' . $paragraph . '</div><!-- /wp:group -->';
		return array(
			'older markup that only the editor can update' => array( $old_list, $get_update( array( 'className' => 'x' ) ), 'unsupported_block' ),
			'the same, to repair it'                       => array( $old_list, $get_update( array() ), 'unsupported_block' ),
			'invalid markup'                               => array( $invalid, $get_update( array( 'className' => 'x' ) ), 'invalid_markup' ),
			'insert into invalid markup'                   => array( $invalid, $insert, 'invalid_markup' ),
			'end of a block in the text'                   => array( $paragraph, $get_update( array( 'content' => 'a <!-- /wp:paragraph --> b' ) ), 'invalid_attributes' ),
			'pattern in the text'                          => array( $paragraph, $get_update( array( 'content' => '<!-- wp:pattern {"slug":"a"} /-->' ) ), 'invalid_attributes' ),
			'lock'                                         => array( $paragraph, $get_update( array( 'lock' => null ) ), 'locked' ),
			'design of a locked block'                     => array( $content, $get_update( array( 'textColor' => 'black' ) ), 'locked' ),
		);
	}

	public function test_changes_the_text_of_a_locked_block() {
		$content = '<!-- wp:group {"templateLock":"contentOnly"} --><div class="wp-block-group"><!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$edit    = array(
			'action'     => 'update',
			'ref'        => self::get_ref( $content, 'core/paragraph' ),
			'attributes' => array( 'content' => 'New' ),
		);

		$this->assertStringContainsString( '<p>New</p>', WP_Block_Markup::edit( $content, array( $edit ) ) );
	}

	/**
	 * Both changes use the references from before, and the list keeps its older markup.
	 */
	public function test_does_not_update_the_blocks_inside_of_an_older_block() {
		$list    = '<!-- wp:list --><ul><li>Old</li></ul><!-- /wp:list -->';
		$content = '<!-- wp:group {"layout":{"contentSize":"500px"}} --><div class="wp-block-group">' . $list . '<!-- wp:heading --><h2 class="wp-block-heading">Hi</h2><!-- /wp:heading --></div><!-- /wp:group -->';
		$edits   = array(
			array(
				'action'     => 'update',
				'ref'        => self::get_ref( $content, 'core/group' ),
				'attributes' => array( 'className' => 'x' ),
			),
			array(
				'action'     => 'update',
				'ref'        => self::get_ref( $content, 'core/heading' ),
				'attributes' => array( 'content' => 'New' ),
			),
		);
		$result  = WP_Block_Markup::edit( $content, $edits );

		$this->assertStringContainsString( $list, $result );
		$this->assertStringContainsString( '<h2 class="wp-block-heading">New</h2>', $result );
		$this->assertStringContainsString( '<div class="wp-block-group x">', $result );
	}

	public function test_reads_odd_attributes() {
		$private = self::factory()->post->create(
			array(
				'post_status' => 'private',
				'post_title'  => 'Secret',
			)
		);
		$blocks  = WP_Block_Markup::read( '<!-- wp:paragraph {"metadata":{"name":5}} --><p>0</p><!-- /wp:paragraph --><!-- wp:block {"ref":' . $private . '} /-->' );

		$this->assertArrayNotHasKey( 'label', $blocks[0] );
		$this->assertSame( '0', $blocks[0]['text'] );
		$this->assertArrayNotHasKey( 'text', $blocks[1] );
	}

	public function test_inserts_into_an_empty_block_with_older_markup() {
		$content = '<!-- wp:group {"layout":{"contentSize":"500px"}} --><div class="wp-block-group"></div><!-- /wp:group --><!-- wp:quote --><blockquote class="wp-block-quote"></blockquote><!-- /wp:quote -->';
		$this->assertStringContainsString( 'outdated_markup', WP_Block_Markup::read( $content )[0]['problems'][0] );
		$edits = array();
		foreach ( array( 'core/group', 'core/quote' ) as $name ) {
			$edits[] = array(
				'action' => 'insert',
				'to'     => self::get_ref( $content, $name ),
				'blocks' => self::get_paragraph( 'New' ),
			);
		}
		$blocks = WP_Block_Markup::read( WP_Block_Markup::edit( $content, $edits ) );

		$this->assertSame( array( 'New', 'New' ), array( $blocks[0]['innerBlocks'][0]['text'], $blocks[1]['innerBlocks'][0]['text'] ) );
		$this->assertArrayNotHasKey( 'problems', $blocks[0] );
	}

	/**
	 * The new name and color come from the older block, so they are not a mistake in the change.
	 */
	public function test_updates_a_block_with_another_name_and_a_missing_color() {
		$content = '<!-- wp:cover-image {"url":"https://example.org/a.jpg","overlayColor":"nope"} --><div class="wp-block-cover-image has-nope-background-color has-background-dim" style="background-image:url(https://example.org/a.jpg)"><p class="wp-block-cover-image-text">Hi</p></div><!-- /wp:cover-image -->';
		$edit    = array(
			'action'     => 'update',
			'ref'        => WP_Block_Markup::read( $content )[0]['ref'],
			'attributes' => array(),
		);

		$this->assertSame( WP_Block_Markup::update( $content ), WP_Block_Markup::edit( $content, array( $edit ) ) );
		$this->assertStringStartsWith( '<!-- wp:cover {', WP_Block_Markup::update( $content ) );
	}

	public function test_inserts_copies_of_patterns() {
		register_block_pattern(
			'test/pattern',
			array(
				'title'   => 'Mine',
				'content' => '<!-- wp:heading {"textColor":"nope"} --><h2 class="wp-block-heading has-nope-color has-text-color">Hi</h2><!-- /wp:heading -->',
			)
		);
		$pattern = array(
			'name'       => 'core/pattern',
			'attributes' => array( 'slug' => 'test/pattern' ),
		);
		$edit    = array(
			'action' => 'insert',
			'blocks' => array(
				$pattern,
				array(
					'name'        => 'core/group',
					'innerBlocks' => array( $pattern ),
				),
			),
		);
		// The unknown color comes from the pattern, so it is not a mistake in the change.
		$content = WP_Block_Markup::edit( '', array( $edit ) );
		unregister_block_pattern( 'test/pattern' );
		$blocks = WP_Block_Markup::read( $content );

		$this->assertSame( array( 'core/heading', 'core/group' ), array_column( $blocks, 'name' ) );
		$this->assertSame( 'Mine', $blocks[0]['label'] );
		$this->assertCount( 1, $blocks[0]['problems'] );
		$this->assertStringStartsWith( 'unknown_value: attributes.textColor: This site has no color with the slug "nope".', $blocks[0]['problems'][0] );
		$this->assertSame( 'Hi', $blocks[1]['innerBlocks'][0]['text'] );
	}

	public function test_a_reference_only_depends_on_the_block() {
		$ref     = self::get_ref( self::CONTENT, 'core/button' );
		$changed = WP_Block_Markup::edit(
			self::CONTENT,
			array(
				array(
					'action' => 'remove',
					'ref'    => self::get_ref( self::CONTENT, 'core/heading' ),
				),
				array(
					'action'     => 'update',
					'ref'        => self::get_ref( self::CONTENT, 'core/paragraph' ),
					'attributes' => array( 'content' => 'Other' ),
				),
			)
		);

		$this->assertSame( $ref, self::get_ref( $changed, 'core/button' ) );
		$this->assertNotSame( self::get_ref( self::CONTENT, 'core/group' ), self::get_ref( $changed, 'core/group' ) );
	}

	/**
	 * If another block with the same markup is added, the references must not point to a wrong one.
	 */
	public function test_references_of_equal_blocks_never_change_places() {
		$get_plan = static function ( string $name ): string {
			return "<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:heading --><h2 class=\"wp-block-heading\">{$name}</h2><!-- /wp:heading --><!-- wp:more /--><!-- wp:more /--></div><!-- /wp:group -->";
		};
		$content  = $get_plan( 'A' ) . $get_plan( 'B' );
		$refs     = array_map( static fn( $index ) => self::get_ref( $content, 'core/more', $index ), range( 0, 3 ) );
		$this->assertCount( 4, array_unique( $refs ) );

		// The plans are different, so the blocks inside of them can still be told apart.
		$more = $get_plan( 'New' ) . $content;
		$this->assertSame( $refs[2], self::get_ref( $more, 'core/more', 4 ) );
		$this->assertSame( $refs[3], self::get_ref( $more, 'core/more', 5 ) );

		// These cannot, so their references stop working.
		$equal = '<!-- wp:more /--><!-- wp:more /-->';
		$refs  = array( self::get_ref( $equal, 'core/more', 0 ), self::get_ref( $equal, 'core/more', 1 ) );
		$error = WP_Block_Markup::read( "<!-- wp:more /-->{$equal}", $refs );
		$this->assertWPError( $error );
		$this->assertCount( 2, $error->get_error_messages() );
	}

	/**
	 * @dataProvider data_errors
	 *
	 * @param array  $edits   Changes. A block name stands for the reference of the first one.
	 * @param string $code    Expected error code.
	 * @param string $message Expected end of the message.
	 */
	public function test_returns_an_error( array $edits, string $code, string $message ) {
		$content = '<!-- wp:group {"templateLock":"insert"} --><div class="wp-block-group"><!-- wp:heading {"lock":{"edit":true}} --><h2 class="wp-block-heading">Hi</h2><!-- /wp:heading --><!-- wp:spacer --><div style="height:100px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer --></div><!-- /wp:group --><!-- wp:latest-posts {"lock":{"move":true,"remove":false}} /--><!-- wp:quote --><blockquote class="wp-block-quote"><!-- wp:more --><!--more--><!-- /wp:more --></blockquote><!-- /wp:quote --><!-- wp:calendar /-->';
		foreach ( $edits as $index => $edit ) {
			foreach ( array( 'ref', 'to' ) as $key ) {
				if ( isset( $edit[ $key ] ) && str_starts_with( $edit[ $key ], 'core/' ) ) {
					$edits[ $index ][ $key ] = self::get_ref( $content, $edit[ $key ] );
				}
			}
		}
		$error = WP_Block_Markup::edit( $content, $edits );

		$this->assertWPError( $error );
		$this->assertSame( $code, $error->get_error_code() );
		$this->assertStringContainsString( $message, $error->get_error_message() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: array, 1: string, 2: string}>
	 */
	public static function data_errors(): array {
		$get_case = static function ( array $edit, string $code, string $message ): array {
			return array( array( $edit ), $code, $message );
		};
		$insert   = array(
			'action' => 'insert',
			'blocks' => self::get_paragraph( 'New' ),
		);
		return array(
			'unknown reference'    => $get_case(
				array(
					'action' => 'remove',
					'ref'    => 'b1234567',
				),
				'unknown_ref',
				'edits[0].ref: There is no block with the reference "b1234567". Someone changed or removed the block after you read it. Read the blocks again.'
			),
			'no reference'         => $get_case( array( 'action' => 'remove' ), 'unknown_ref', 'Read the blocks again.' ),
			'removed before'       => array(
				array(
					array(
						'action' => 'remove',
						'ref'    => 'core/latest-posts',
					),
					array(
						'action' => 'remove',
						'ref'    => 'core/latest-posts',
					),
				),
				'unknown_ref',
				'Read the blocks again.',
			),
			'no action'            => $get_case( array(), 'invalid_edit', 'edits[0].action: This must be `update`, `replace`, `insert`, `move`, or `remove`.' ),
			'no attributes'        => $get_case(
				array(
					'action' => 'update',
					'ref'    => 'core/more',
				),
				'invalid_edit',
				'edits[0].attributes: This must be an object with the attributes to change.'
			),
			'no blocks'            => $get_case( array( 'action' => 'insert' ), 'invalid_edit', 'edits[0].blocks: This must be a list of blocks.' ),
			'wrong position'       => $get_case( array( 'position' => 'after' ) + $insert, 'invalid_edit', 'Without `to`, it must be `start` or `end`.' ),
			'wrong attribute'      => $get_case(
				array(
					'action'     => 'update',
					'ref'        => 'core/more',
					'attributes' => array( 'customText' => array() ),
				),
				'invalid_attribute',
				'edits[0] (core/more).attributes.customText is not of type string.'
			),
			'unknown value'        => $get_case(
				array(
					'action'     => 'update',
					'ref'        => 'core/quote',
					'attributes' => array( 'className' => 'is-style-nope' ),
				),
				'unknown_value',
				'This block has no style with the name "nope". It has: default, plain'
			),
			'wrong nesting'        => $get_case(
				array(
					'action' => 'insert',
					'blocks' => array( array( 'name' => 'core/column' ) ),
				),
				'wrong_nesting',
				'This block must be directly inside one of these blocks: core/columns.'
			),
			'unknown pattern'      => $get_case(
				array(
					'action' => 'insert',
					'blocks' => array(
						array(
							'name'       => 'core/pattern',
							'attributes' => array( 'slug' => 'test/nope' ),
						),
					),
				),
				'unknown_value',
				'There is no pattern with this name.'
			),
			'into itself'          => $get_case(
				array(
					'action' => 'move',
					'ref'    => 'core/quote',
					'to'     => 'core/more',
				),
				'invalid_edit',
				'edits[0].to: A block cannot move inside of itself.'
			),
			'cannot have blocks'   => $get_case( array( 'to' => 'core/more' ) + $insert, 'invalid_attributes', 'The block cannot be saved with these attributes and inner blocks.' ),
			'locked list, insert'  => $get_case( array( 'to' => 'core/group' ) + $insert, 'locked', 'edits[0]: Someone locked this block, so that it stays as it is.' ),
			'locked list, remove'  => $get_case(
				array(
					'action' => 'remove',
					'ref'    => 'core/spacer',
				),
				'locked',
				'Someone locked this block, so that it stays as it is.'
			),
			'locked block, move'   => $get_case(
				array(
					'action' => 'move',
					'ref'    => 'core/latest-posts',
				),
				'locked',
				'Someone locked this block, so that it stays as it is.'
			),
			'locked block, update' => $get_case(
				array(
					'action'     => 'update',
					'ref'        => 'core/heading',
					'attributes' => array( 'content' => 'New' ),
				),
				'locked',
				'Someone locked this block, so that it stays as it is.'
			),
		);
	}

	public function test_blocks_can_have_problems_that_were_there_before() {
		$content = '<!-- wp:column {"textColor":"nope"} --><div class="wp-block-column has-nope-color has-text-color"></div><!-- /wp:column --><!-- wp:latest-posts /-->';
		$edit    = array(
			'action' => 'remove',
			'ref'    => self::get_ref( $content, 'core/latest-posts' ),
		);

		$this->assertSame( strstr( $content, '<!-- wp:latest-posts', true ), WP_Block_Markup::edit( $content, array( $edit ) ) );
	}

	public function test_respects_the_template_of_the_post_type() {
		$post_type = get_post_type_object( 'page' );
		$content   = '<!-- wp:latest-posts /-->';
		$edit      = array(
			'action' => 'remove',
			'ref'    => self::get_ref( $content, 'core/latest-posts' ),
		);

		$post_type->template      = array( array( 'core/latest-posts' ) );
		$post_type->template_lock = 'all';

		$locked = WP_Block_Markup::edit( $content, array( $edit ), 'page' );
		$other  = WP_Block_Markup::edit( $content, array( $edit ), 'post' );

		$post_type->template      = array();
		$post_type->template_lock = false;

		$this->assertWPError( $locked );
		$this->assertSame( '', $other );
	}

	public function test_works_with_blocks_from_plugins() {
		register_block_type( 'test/block', array() );
		$content = '<!-- wp:test/block {"a":1} --><b><!-- wp:more /--></b><!-- /wp:test/block -->';
		$ref     = self::get_ref( $content, 'test/block' );
		$details = WP_Block_Markup::read( $content, array( $ref ) );
		$moved   = WP_Block_Markup::edit(
			$content,
			array(
				array(
					'action' => 'insert',
					'to'     => $ref,
					'blocks' => self::get_paragraph( 'New' ),
				),
			)
		);
		$error   = WP_Block_Markup::edit(
			$content,
			array(
				array(
					'action'     => 'update',
					'ref'        => $ref,
					'attributes' => array( 'a' => 2 ),
				),
			)
		);
		unregister_block_type( 'test/block' );

		$this->assertSame( array( 'a' => 1 ), $details[0]['attributes'] );
		$this->assertSame( str_replace( '<!-- wp:more /-->', "<!-- wp:more /-->\n\n<!-- wp:paragraph -->\n<p>New</p>\n<!-- /wp:paragraph -->", $content ), $moved );
		$this->assertWPError( $error );
		$this->assertSame( 'unsupported_block', $error->get_error_code() );
	}
}
