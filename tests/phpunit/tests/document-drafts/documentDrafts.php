<?php
/**
 * Tests the example plugin in `tools/slopfork/document-drafts/`.
 *
 * It only uses public functions, so these tests also fail when one of them does not do its work anymore.
 *
 * @package WordPress
 *
 * @group document-drafts
 */
class Tests_DocumentDrafts extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once dirname( ABSPATH ) . '/tools/slopfork/document-drafts/document-drafts.php';

		wp_register_connector_use(
			'document-drafts/import',
			array(
				'label' => 'Drafts',
				'needs' => array( 'core/document-query', 'core/document-get' ),
			)
		);
		WP_Connector_Registry::get_instance()->register(
			'acme-docs',
			array(
				'name'           => 'Acme',
				'type'           => 'service',
				'api'            => array( 'https://docs.example.com/' ),
				'authentication' => array( 'method' => 'api_key' ),
				'test'           => '__return_true',
				'provides'       => array(
					'core/document-query' => '__return_empty_array',
					'core/document-get'   => static fn( $input ) => self::get_document( $input['id'] ),
				),
			)
		);
		wp_connect_connector( 'acme-docs', 'key' );

		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		remove_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		add_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
		add_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		// The first test that needs abilities registers them. After other tests, that has to happen again.
		if ( ! wp_has_ability( 'core/media-upload' ) ) {
			do_action( 'wp_abilities_api_categories_init' );
			do_action( 'wp_abilities_api_init' );
		}
	}

	public static function tear_down_after_class() {
		add_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		add_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		array_map( 'wp_unregister_ability', array_keys( wp_get_abilities() ) );
		array_map( 'wp_unregister_ability_category', array_keys( wp_get_ability_categories() ) );
		wp_connect_connector( 'acme-docs', '' );
		WP_Connector_Registry::get_instance()->unregister( 'acme-docs' );
		wp_unregister_connector_use( 'document-drafts/import' );
		parent::tear_down_after_class();
	}

	public function set_up() {
		parent::set_up();
		// The hooks of the plugin are gone after each test, when the tests of another class ran before.
		add_filter( 'wp_ability_execute_result', 'document_drafts_add_comparison', 10, 3 );
		document_drafts_register_decided();
		// So is all meta, and posts can not have footnotes without theirs.
		register_block_core_footnotes_post_meta();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
	}

	/**
	 * Returns a document.
	 *
	 * @param string $name File name, or HTML.
	 * @return array Document.
	 */
	private static function get_document( string $name ): array {
		if ( ! str_contains( $name, '<' ) ) {
			return require DIR_TESTDATA . "/document-drafts/{$name}.php";
		}
		return array(
			'id'      => 'doc-1',
			'title'   => 'A document',
			'url'     => 'https://docs.example.com/doc-1',
			'content' => $name,
		);
	}

	/**
	 * Imports a document, and returns its blocks without the ones that are only white space.
	 *
	 * @param array $document The document.
	 * @param array $result   Gets the result of the import.
	 * @return array[] Parsed blocks.
	 */
	private function import( array $document, &$result = null ): array {
		$result = document_drafts_import( $document, 'acme-docs' );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );

		$content = get_post( $result['id'] )->post_content;
		$this->assertSame( array(), WP_Block_Markup::validate( $content, 'post' ) );
		return array_values( array_filter( parse_blocks( $content ), static fn( $block ) => null !== $block['blockName'] ) );
	}

	/**
	 * Lists the names of blocks.
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return string[] Names without the namespace.
	 */
	private static function get_names( array $blocks ): array {
		return array_map( static fn( $block ) => str_replace( 'core/', '', $block['blockName'] ), $blocks );
	}

	public function test_a_legal_page_has_each_word() {
		$document = self::get_document( 'legal' );
		$blocks   = $this->import( $document, $result );
		$post     = get_post( $result['id'] );

		$this->assertSame( array(), $result['left_out'] );
		$this->assertSame( array(), $result['notes'] );
		$this->assertSame( 'draft', $post->post_status );
		$this->assertSame( 'Terms for course bookings', $post->post_title );
		$this->assertSame( array( 'paragraph', 'heading', 'list', 'heading', 'paragraph', 'table', 'paragraph', 'footnotes' ), self::get_names( $blocks ) );
		// The title of the document is not in the content, and the sections are below the title of the post.
		$this->assertStringContainsString( '<h2 class="wp-block-heading">1. Booking</h2>', $post->post_content );
		$this->assertStringContainsString( '<td>50 %,<br>at least €25.00</td>', $post->post_content );
		$this->assertStringContainsString( '<td colspan="2">', $post->post_content );

		$footnotes = json_decode( get_post_meta( $post->ID, 'footnotes', true ), true );
		$this->assertSame( array( 'Not by phone. See <em>section 2</em> for exceptions.', 'Unless you name someone who takes your place.' ), array_column( $footnotes, 'content' ) );
		$this->assertStringContainsString( sprintf( '<sup class="fn" data-fn="%1$s"><a href="#%1$s" id="%1$s-link">2</a></sup>', $footnotes[1]['id'] ), $post->post_content );
	}

	public function test_an_article_with_everything() {
		$blocks = $this->import( self::get_document( 'article' ), $result );

		$this->assertSame( array(), $result['left_out'] );
		$this->assertSame(
			array( 'paragraph', 'group', 'heading', 'list', 'image', 'list', 'heading', 'details', 'heading', 'list', 'embed', 'code', 'paragraph' ),
			self::get_names( $blocks )
		);
		// A picture stays at its step, and the numbers go on after it.
		$this->assertSame( 2, $blocks[5]['attrs']['start'] );
		$this->assertStringContainsString( '<h2 class="wp-block-heading">Three steps</h2>', $blocks[2]['innerHTML'] );
		$this->assertSame(
			array(
				'2 comments in the document are still open.',
				'1 suggested change is still open. The draft has the text without it.',
				'Not in the draft: 2 drawings.',
				'1 picture could not be loaded: The service did not send it.',
				'1 link leads to another document. Visitors may not be able to open it.',
				'To-dos are a list now, without what is done.',
			),
			$result['notes']
		);
	}

	/** The browser does the same in tests/e2e/specs/document-drafts.test.js. */
	public function test_the_same_blocks_as_pasting() {
		$this->import( self::get_document( '<h2>A</h2><p>One <strong>two</strong> <em>three</em> <a href="https://example.org/">four</a></p><ol><li>a<ul><li>b</li></ul></li><li>c</li></ol><table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td colspan="2">c</td></tr></tbody></table><blockquote><p>q</p></blockquote><hr>' ), $result );
		$this->assertSame(
			'<!-- wp:heading --><h2 class="wp-block-heading">A</h2><!-- /wp:heading --><!-- wp:paragraph --><p>One <strong>two</strong> <em>three</em> <a href="https://example.org/">four</a></p><!-- /wp:paragraph --><!-- wp:list {"ordered":true} --><ol class="wp-block-list"><!-- wp:list-item --><li>a<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>b</li><!-- /wp:list-item --></ul><!-- /wp:list --></li><!-- /wp:list-item --><!-- wp:list-item --><li>c</li><!-- /wp:list-item --></ol><!-- /wp:list --><!-- wp:table --><figure class="wp-block-table"><table class="has-fixed-layout"><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td colspan="2">c</td></tr></tbody></table></figure><!-- /wp:table --><!-- wp:quote --><blockquote class="wp-block-quote"><!-- wp:paragraph --><p>q</p><!-- /wp:paragraph --></blockquote><!-- /wp:quote --><!-- wp:separator --><hr class="wp-block-separator has-alpha-channel-opacity"/><!-- /wp:separator -->',
			// The filter for the HTML of an author takes away the slash at the end of a tag.
			preg_replace( array( '~\n~', '~(<hr [^>]*[^/])>~' ), array( '', '$1/>' ), get_post( $result['id'] )->post_content )
		);
	}

	/**
	 * @dataProvider data_html
	 *
	 * @param string $html     HTML of the document.
	 * @param string $expected Markup, without line breaks.
	 */
	public function test_html( string $html, string $expected ) {
		$this->import( self::get_document( $html ), $result );
		$content = str_replace( "\n", '', get_post( $result['id'] )->post_content );
		$this->assertSame( $expected, $content );
		$this->assertSame( array(), $result['left_out'] );
	}

	public static function data_html(): array {
		$p = static fn( string $text ): string => "<!-- wp:paragraph --><p>{$text}</p><!-- /wp:paragraph -->";
		return array(
			'text without a paragraph'        => array( 'One <b>two</b><p>Three</p>', $p( 'One <strong>two</strong>' ) . $p( 'Three' ) ),
			'empty lines'                     => array( '<p></p><p>&nbsp;</p><p><br></p><p>Text<br></p>', $p( 'Text' ) ),
			'formats'                         => array( '<p><i>a</i> <del>b</del> <u>c</u> H<sub>2</sub>O <code>d &lt; e</code></p>', $p( '<em>a</em> <s>b</s> <span style="text-decoration: underline">c</span> H<sub>2</sub>O <code>d &lt; e</code>' ) ),
			'a link to a heading'             => array( '<p>See <a href="#h.1x">below</a></p>', $p( 'See below' ) ),
			'a link with a script'            => array( '<p><a href="javascript:alert(1)">Click</a></p>', $p( 'Click' ) ),
			'attributes and unknown elements' => array( '<section onclick="x()"><p style="color:red" class="a">Text <font color="red">red</font></p></section>', $p( 'Text' ) . $p( 'red' ) ),
			'text that looks like a block'    => array( '<p>&lt;!-- wp:html --&gt;</p>', $p( '&lt;!-- wp:html --&gt;' ) ),
			'formats in the wrong order'      => array( '<p><b>a <i>b</b> c</i></p>', $p( '<strong>a <em>b</em></strong><em> c</em>' ) ),
			'a list right in a list'          => array( '<ul><li>a</li><ul><li>b</li></ul></ul>', '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>a<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>b</li><!-- /wp:list-item --></ul><!-- /wp:list --></li><!-- /wp:list-item --></ul><!-- /wp:list -->' ),
			'two paragraphs in an item'       => array( '<ul><li><p>a</p><p>b</p></li></ul>', '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>a<br>b</li><!-- /wp:list-item --></ul><!-- /wp:list -->' ),
		);
	}

	public function test_a_list_in_a_cell_becomes_lines() {
		$this->import( self::get_document( '<table><tbody><tr><td><p>Bring:</p><ul><li>an apron</li><li>shoes</li></ul></td></tr></tbody></table>' ), $result );
		$this->assertStringContainsString( '<td>Bring:<br>• an apron<br>• shoes</td>', get_post( $result['id'] )->post_content );
		$this->assertSame( array(), $result['left_out'] );
	}

	public function test_nothing_runs_a_script() {
		$document              = self::get_document( '<p>Hello<sup data-footnote="1">1</sup></p>' );
		$document['title']     = 'Hi <script>alert(1)</script>';
		$document['footnotes'] = array( '1' => '<p>Note <img src=x onerror=alert(1)></p>' );
		$this->import( $document, $result );
		$this->assertStringNotContainsString( 'onerror', get_post_meta( $result['id'], 'footnotes', true ) );
		$this->assertStringNotContainsString( '<script', get_post( $result['id'] )->post_title );
	}

	public function test_two_marks_of_one_footnote() {
		$document              = self::get_document( '<p>a<sup data-footnote="1">1</sup> b<sup data-footnote="1">1</sup></p>' );
		$document['footnotes'] = array( '1' => 'Note' );
		$this->import( $document, $result );
		$content = get_post( $result['id'] )->post_content;
		$this->assertSame( 1, substr_count( $content, '-link"' ) );
		$this->assertSame( 2, substr_count( $content, '>1</a></sup>' ) );
	}

	public function test_what_a_filter_removes_is_left_out() {
		add_filter( 'content_save_pre', static fn( $content ) => str_replace( 'fee of €15.00', 'fee', $content ) );
		$this->import( self::get_document( 'legal' ), $result );
		$this->assertSame( array( 'of €15.00' ), $result['left_out'] );
	}

	public function test_a_link_to_an_imported_document_leads_to_its_post() {
		$boiler       = self::get_document( '<p>Old.</p>' );
		$boiler['id'] = '0a1b2c3d-4e5f-6071-8293-a4b5c6d7e8f9';
		$this->import( $boiler, $first );
		$this->import( self::get_document( 'article' ), $result );

		$this->assertStringContainsString( '<a href="' . esc_url( get_permalink( $first['id'] ) ) . '">our old boiler</a>', get_post( $result['id'] )->post_content );
		$this->assertCount( 5, $result['notes'] );
	}

	public function test_the_post_knows_its_document() {
		$document = self::get_document( 'legal' );
		$this->import( $document, $result );

		$this->assertSame( array( $document['id'] => $result['id'] ), document_drafts_get_posts( 'acme-docs', array( $document['id'], 'other' ) ) );
		$this->assertSame( array(), document_drafts_get_posts( 'other', array( $document['id'] ) ) );
		$this->assertSame( 'v41', get_post_meta( $result['id'], DOCUMENT_DRAFTS_KEY, true )['version'] );

		wp_trash_post( $result['id'] );
		$this->assertSame( array(), document_drafts_get_posts( 'acme-docs', array( $document['id'] ) ) );
	}

	/**
	 * Answers requests for the picture of the article, and counts them.
	 *
	 * @param int $requests Gets the number of requests.
	 */
	private function add_service( int &$requests ): void {
		if ( ! gethostbynamel( 'www.example.com' ) ) {
			$this->markTestSkipped( 'Needs a connection to look up a host.' );
		}
		add_filter(
			'pre_http_request',
			static function ( $response, $args ) use ( &$requests ) {
				++$requests;
				copy( DIR_TESTDATA . '/images/canola.jpg', $args['filename'] );
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array( 'code' => 200 ),
					'cookies'  => array(),
					'filename' => $args['filename'],
				);
			},
			10,
			2
		);
	}

	public function test_pictures_are_added_once() {
		$requests = 0;
		$this->add_service( $requests );
		$document                    = self::get_document( 'article' );
		$document['files'][0]['url'] = 'https://www.example.com/candle.jpg?signature=1';

		$blocks = $this->import( $document, $first );
		$image  = $blocks[4]['attrs']['id'];
		$this->assertSame( 'A candle in front of an old window', get_post_meta( $image, '_wp_attachment_image_alt', true ) );
		$this->assertSame( $first['id'], get_post( $image )->post_parent );
		$this->assertStringContainsString( 'The flame moves where air comes in.', $blocks[4]['innerHTML'] );
		$this->assertStringNotContainsString( 'signature', get_post( $first['id'] )->post_content );

		$blocks = $this->import( $document, $second );
		$this->assertSame( $image, $blocks[4]['attrs']['id'] );
		$this->assertSame( 1, $requests );
	}

	public function test_pictures_of_a_draft_that_was_not_saved_are_deleted() {
		$requests = 0;
		$this->add_service( $requests );
		$document                    = self::get_document( 'article' );
		$document['files'][0]['url'] = 'https://www.example.com/candle.jpg';
		add_filter( 'wp_insert_post_empty_content', static fn( $is_empty, $post ) => 'post' === $post['post_type'], 10, 2 );

		$this->assertWPError( document_drafts_import( $document, 'acme-docs' ) );
		$this->assertSame( 1, $requests );
		$this->assertSame(
			array(),
			get_posts(
				array(
					'post_type'   => 'attachment',
					'post_status' => 'any',
				)
			)
		);
	}

	/**
	 * @dataProvider data_left_out
	 */
	public function test_find_left_out( string $document, string $post, array $expected ) {
		$this->assertSame( $expected, Document_Drafts_Text::find_left_out( $document, $post ) );
	}

	public static function data_left_out(): array {
		return array(
			'the same'          => array( 'a b c', 'a b  c', array() ),
			'more'              => array( 'a b c', 'x a b y c', array() ),
			'another order'     => array( 'a b c d', 'c d a b', array() ),
			'a number'          => array( 'It costs €140 now', 'It costs €104 now', array( '€140' ) ),
			'a word less often' => array( 'very very good', 'very good', array( 'very' ) ),
			'moved, with a gap' => array( 'x We send the pieces to you. People like it y', 'x y We send the pieces to you. It is great', array( 'People like it' ) ),
			'everything'        => array( 'a b', '', array( 'a b' ) ),
		);
	}

	public function test_an_agent_makes_a_draft_and_hears_what_is_lost_and_invented() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$ability = wp_get_ability( 'document-drafts/import' );
		$draft   = $ability->execute( array( 'id' => 'legal' ) );
		$this->assertIsArray( $draft, is_wp_error( $draft ) ? $draft->get_error_message() : '' );
		$this->assertSame( array(), $draft['left_out'] );

		$first = $draft['blocks'][0];
		$this->assertStringContainsString( 'Version of 1 December 2026', $first['text'] );
		$result = wp_get_ability( 'core/content-blocks-update' )->execute(
			array(
				'where' => array(
					'type' => 'post',
					'id'   => $draft['id'],
				),
				'edits' => array(
					array(
						'action'     => 'update',
						'ref'        => $first['ref'],
						'attributes' => array( 'content' => 'Version of 3 December 2026, for all bookings.' ),
					),
				),
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_code() . ': ' . $result->get_error_message() . wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertSame(
			array(
				'left_out'        => array( '1', 'bookings from 1 January 2027.' ),
				'not_in_document' => array( '3' ),
			),
			$result['document']
		);

		$again = $ability->execute( array( 'id' => 'legal' ) );
		$this->assertSame( 'document_has_draft', $again->get_error_code() );
	}

	public function test_what_changed_in_a_document() {
		$document = self::get_document( 'legal' );
		$this->import( $document, $result );
		$post = get_post( $result['id'] );

		// The same content with another time and version.
		$document['version'] = 'v42';
		$this->assertSame( array(), document_drafts_get_changes( $post, $document )['changes'] );
		$this->assertSame( 'v42', get_post_meta( $post->ID, DOCUMENT_DRAFTS_KEY, true )['version'] );

		$document['version']             = 'v43';
		$document['title']               = 'Terms for bookings';
		$document['footnotes']['kix.a1'] = 'Not by phone.';
		$document['content']             = str_replace(
			array( '1&nbsp;January 2027', '<p>The fee depends on when you cancel:</p>', 'at least €25.00' ),
			array( '1&nbsp;March 2027', '<p>The fee depends on when you cancel:</p><p>Please write to us.</p>', 'at least €30.00' ),
			$document['content']
		);
		$answer                          = document_drafts_get_changes( $post, $document );
		$this->assertSame( array( 'title', 'changed', 'new', 'changed', 'footnote' ), array_column( $answer['changes'], 'type' ) );
		$this->assertContains(
			array(
				'type' => 'new',
				'text' => 'March',
			),
			$answer['changes'][1]['difference']
		);
		$this->assertStringContainsString( 'The fee depends', $answer['changes'][2]['follows'] );
		// A block that has a footnote keeps its ID, so the block in the post is found.
		$this->assertStringContainsString( get_post_meta( $post->ID, DOCUMENT_DRAFTS_KEY, true )['note_ids']['kix.b2'], $answer['changes'][3]['before'] );

		// Nothing counts until the post is saved.
		$this->assertSame( 'v42', get_post_meta( $post->ID, DOCUMENT_DRAFTS_KEY, true )['version'] );
		update_post_meta( $post->ID, DOCUMENT_DRAFTS_DECIDED_KEY, $answer['version'] );
		$this->assertSame( 'v43', get_post_meta( $post->ID, DOCUMENT_DRAFTS_KEY, true )['version'] );
		$this->assertSame( array(), document_drafts_get_changes( $post, $document )['changes'] );
	}

	public function test_an_author_can_not_read_the_documents() {
		$this->assertWPError( wp_get_ability( 'document-drafts/import' )->execute( array( 'id' => 'legal' ) ) );
	}

	public function test_icons_and_marks_are_not_a_part_of_the_text() {
		$post = self::factory()->post->create_and_get(
			array(
				'post_title'   => 'T',
				'post_content' => '<!-- wp:block {"ref":1,"content":{"Title":{"content":"From <b>an</b> instance"},"Image":{"url":"x.jpg"}}} /--><p>Shoes?<span aria-hidden="true">+</span><sup data-fn="1">1</sup></p>',
			)
		);
		$this->assertSame( 'T Shoes? From an instance', trim( preg_replace( '~\s+~', ' ', Document_Drafts_Text::get_text_of_post( $post ) ) ) );
	}

	/**
	 * Creates a Word document from the parts that a test needs.
	 *
	 * @param string $body XML in the body.
	 * @return string Path.
	 */
	private static function create_word_file( string $body ): string {
		$start = '<?xml version="1.0" encoding="UTF-8"?>';
		$w     = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
		$path  = get_temp_dir() . wp_unique_id( 'document-drafts-' ) . '.docx';
		$zip   = new ZipArchive();
		$zip->open( $path, ZipArchive::CREATE );
		$zip->addFromString( 'word/document.xml', "{$start}<w:document {$w} xmlns:a=\"http://schemas.openxmlformats.org/drawingml/2006/main\" xmlns:wp=\"http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing\"><w:body>{$body}</w:body></w:document>" );
		// A German Word: the IDs of the styles are not in English.
		$zip->addFromString( 'word/styles.xml', "{$start}<w:styles {$w}><w:style w:styleId=\"Titel\"><w:name w:val=\"Title\"/></w:style><w:style w:styleId=\"berschrift1\"><w:name w:val=\"heading 1\"/></w:style></w:styles>" );
		$zip->addFromString( 'word/numbering.xml', "{$start}<w:numbering {$w}><w:abstractNum w:abstractNumId=\"7\"><w:lvl w:ilvl=\"0\"><w:numFmt w:val=\"decimal\"/></w:lvl><w:lvl w:ilvl=\"1\"><w:numFmt w:val=\"bullet\"/></w:lvl></w:abstractNum><w:num w:numId=\"3\"><w:abstractNumId w:val=\"7\"/></w:num></w:numbering>" );
		$zip->addFromString( 'word/footnotes.xml', "{$start}<w:footnotes {$w}><w:footnote w:type=\"separator\" w:id=\"0\"/><w:footnote w:id=\"2\"><w:p><w:r><w:t>Not by phone.</w:t></w:r></w:p></w:footnote></w:footnotes>" );
		$zip->addFromString( 'word/_rels/document.xml.rels', $start . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="https://example.org/" TargetMode="External"/><Relationship Id="rId2" Target="media/image1.jpeg"/></Relationships>' );
		$zip->addFile( DIR_TESTDATA . '/images/canola.jpg', 'word/media/image1.jpeg' );
		$zip->close();
		return $path;
	}

	public function test_a_word_file() {
		$p    = static fn( string $text, string $properties = '' ): string => "<w:p><w:pPr>{$properties}</w:pPr>{$text}</w:p>";
		$r    = static fn( string $text, string $properties = '' ): string => "<w:r><w:rPr>{$properties}</w:rPr><w:t xml:space=\"preserve\">{$text}</w:t></w:r>";
		$item = static fn( string $text, int $level ): string => $p( $r( $text ), "<w:numPr><w:ilvl w:val=\"{$level}\"/><w:numId w:val=\"3\"/></w:numPr>" );
		$cell = static fn( string $text, string $properties = '' ): string => '<w:tc><w:tcPr>' . $properties . '</w:tcPr>' . $p( $r( $text ) ) . '</w:tc>';
		$path = self::create_word_file(
			$p( $r( 'Terms' ), '<w:pStyle w:val="Titel"/>' )
			. $p( $r( '1. Booking' ), '<w:pStyle w:val="berschrift1"/>' )
			. $p( $r( 'Bin', '<w:b/>' ) . $r( 'ding', '<w:b/>' ) . $r( ' by email.', '<w:b w:val="0"/>' ) . '<w:r><w:footnoteReference w:id="2"/></w:r>' . '<w:hyperlink r:id="rId1">' . $r( ' More', '<w:u w:val="single"/>' ) . '</w:hyperlink>' )
			. $p( $r( 'The fee is ' ) . '<w:del><w:r><w:delText>€15</w:delText></w:r></w:del><w:ins>' . $r( '€20' ) . '</w:ins>' . $r( '.' ) )
			. $item( 'One', 0 ) . $item( 'Two', 0 ) . $item( 'Two and a half', 1 ) . $item( 'Three', 0 )
			. '<w:tbl><w:tr><w:trPr><w:tblHeader/></w:trPr>' . $cell( 'When' ) . $cell( 'Fee' ) . '</w:tr><w:tr>' . $cell( 'Early', '<w:vMerge w:val="restart"/>' ) . $cell( 'none' ) . '</w:tr><w:tr>' . $cell( '', '<w:vMerge/>' ) . $cell( 'half' ) . '</w:tr><w:tr>' . $cell( 'Later: all', '<w:gridSpan w:val="2"/>' ) . '</w:tr></w:tbl>'
			. $p( '<w:r><w:drawing><wp:inline><wp:docPr id="1" name="x" descr="A yellow field"/><a:blip r:embed="rId2"/></wp:inline></w:drawing></w:r>' )
			. $p( $r( 'In May' ), '<w:pStyle w:val="Caption"/>' )
		);

		$document = Document_Drafts_File::read( $path, 'Terms v2.docx' );
		unlink( $path );
		$this->assertSame( 'Terms', $document['title'] );
		$this->assertSame( 2, $document['suggestions'] );

		$this->import( $document, $result );
		$content = str_replace( "\n", '', get_post( $result['id'] )->post_content );
		$this->assertSame( array(), $result['left_out'] );
		$this->assertStringContainsString( '<h2 class="wp-block-heading">1. Booking</h2>', $content );
		$this->assertStringContainsString( '<p><strong>Binding</strong> by email.<sup', $content );
		$this->assertStringContainsString( '<a href="https://example.org/"> More</a>', $content );
		$this->assertStringContainsString( '<p>The fee is €15.</p>', $content );
		$this->assertMatchesRegularExpression( '~<ol[^>]*>.*<li>Two<!-- wp:list --><ul[^>]*><!-- wp:list-item --><li>Two and a half</li>.*<li>Three</li>~', $content );
		$this->assertStringContainsString( '<tr><td rowspan="2">Early</td><td>none</td></tr><tr><td>half</td></tr><tr><td colspan="2">Later: all</td></tr>', $content );
		$this->assertMatchesRegularExpression( '~<img alt="A yellow field"[^>]+><figcaption[^>]*>In May</figcaption>~', $content );
		$this->assertStringContainsString( 'Not by phone.', get_post_meta( $result['id'], 'footnotes', true ) );
	}

	public function test_files_that_can_not_be_read() {
		$path = wp_tempnam();
		file_put_contents( $path, 'This is no archive.' );
		$this->assertSame( 'unreadable', Document_Drafts_File::read( $path, 'a.docx' )->get_error_code() );
		$this->assertSame( 'wrong_type', Document_Drafts_File::read( $path, 'a.pdf' )->get_error_code() );

		// An entity could read a file of the server.
		$zip = new ZipArchive();
		$zip->open( $path, ZipArchive::OVERWRITE );
		$zip->addFromString( 'word/document.xml', '<!DOCTYPE a [<!ENTITY b SYSTEM "file:///etc/passwd">]><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>&b;</w:t></w:r></w:p></w:body></w:document>' );
		$zip->close();
		$this->assertSame( 'unreadable', Document_Drafts_File::read( $path, 'a.docx' )->get_error_code() );
		unlink( $path );
	}

	public function test_a_markdown_file() {
		$document = Document_Drafts_Markdown::read(
			"---\ntitle: Terms\ntags: [clay, \"two words\"]\n---\n\nFrom **1 January** to *May*, 2 * 3 * 4 and snake_case_name.[^a]\nSame paragraph.\n\n1. One\n   - Nested\n2. Two\n\n   Still two\n\n- [x] Done\n\n| A | B |\n|---|---|\n| `a|b` \\| c | [x](https://example.org/a_b_c) |\n\n```php\n**no**\n```\n\n[^a]: A <b>note</b>.\n"
		);
		$this->assertSame( 'Terms', $document['title'] );
		$this->assertSame( array( 'clay', 'two words' ), $document['properties'][0]['value'] );
		$this->assertSame( array( 'a' => 'A &lt;b&gt;note&lt;/b&gt;.' ), $document['footnotes'] );
		$this->assertSame(
			"<p>From <strong>1 January</strong> to <em>May</em>, 2 * 3 * 4 and snake_case_name.<sup data-footnote=\"a\"></sup>\nSame paragraph.</p>"
			. '<ol start="1"><li><p>One</p><ul><li><p>Nested</p></li></ul></li><li><p>Two</p><p>Still two</p></li></ol>'
			. '<ul><li data-checked="true"><p>Done</p></li></ul>'
			. '<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td>`a</td><td>b` | c</td><td><a href="https://example.org/a_b_c">x</a></td></tr></tbody></table>'
			. '<pre><code data-language="php">**no**</code></pre>',
			$document['content']
		);
	}

	public function test_properties_become_fields() {
		$author = self::factory()->user->create(
			array(
				'role'         => 'editor',
				'display_name' => 'Lea Sommer',
			)
		);
		$tips   = self::factory()->category->create( array( 'name' => 'Tips' ) );
		wp_set_current_user( $author );
		$document               = self::get_document( '<p>Text</p>' );
		$document['properties'] = array(
			array(
				'name'  => 'Meta description',
				'type'  => 'text',
				'value' => 'Why "bowls" crack',
			),
			array(
				'name'  => 'Category',
				'type'  => 'list',
				'value' => array( 'Tips', 'Unknown' ),
			),
			array(
				'name'  => 'Author',
				'type'  => 'person',
				'value' => 'lea sommer',
			),
			array(
				'name'  => 'Publish on',
				'type'  => 'date',
				'value' => '2027-01-08',
			),
			array(
				'name'  => 'Budget',
				'type'  => 'number',
				'value' => 12,
			),
		);

		$fields = document_drafts_get_fields( $document, 'post' );
		$this->assertSame( array( 'Excerpt', 'Categories', 'Author', 'Date' ), array_column( $fields, 'label' ) );
		$this->assertStringContainsString( 'Unknown', $fields[1]['problem'] );

		$this->import( $document, $result );
		$post = get_post( $result['id'] );
		$this->assertSame( 'Why "bowls" crack', $post->post_excerpt );
		$this->assertSame( (string) $author, $post->post_author );
		$this->assertSame( '2027-01-08 00:00:00', $post->post_date );
		$this->assertSame( array( $tips ), wp_get_post_categories( $post->ID ) );
		$this->assertSame( 'draft', $post->post_status );
		$this->assertFalse( get_term_by( 'name', 'Unknown', 'category' ) );
	}

	public function test_find_new_facts() {
		$this->assertSame(
			array( '9.4', '“It changed how our whole team works”' ),
			Document_Drafts_Text::find_new_facts(
				'From 1,200 to 860 hours. Mara says: "We finally sleep at night."',
				'From 1,200 to 860 hours, 9.4 points. “We finally sleep at night” “It changed how our whole team works”'
			)
		);
	}
}
