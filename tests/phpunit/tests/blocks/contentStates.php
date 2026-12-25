<?php
/**
 * Tests for the states of posts that blocks have a design for.
 *
 * @group blocks
 * @group content-states
 *
 * @covers ::wp_register_content_state
 * @covers ::wp_get_content_states
 * @covers ::wp_get_content_state_value
 * @covers ::_wp_render_content_states
 * @covers ::_wp_hide_block_in_states
 */
class Tests_Blocks_ContentStates extends WP_UnitTestCase {

	/**
	 * States before the test.
	 *
	 * @var array[]
	 */
	private array $states;

	public function set_up() {
		parent::set_up();
		$this->states = WP_Content_States_Registry::$states;
		register_post_type(
			'event',
			array(
				'public'     => true,
				'taxonomies' => array( 'category' ),
			)
		);
		wp_register_content_state(
			'events/over',
			array(
				'label'              => 'Over',
				'post_type'          => 'event',
				'get_value_callback' => static fn( WP_Post $post ) => array( 'from' => strtotime( get_post_meta( $post->ID, 'ends', true ) ) ),
			)
		);
		wp_register_content_state(
			'events/sold-out',
			array(
				'label'      => 'Sold out',
				'post_type'  => 'event',
				'meta_key'   => 'tickets_left',
				'meta_value' => 0,
			)
		);
	}

	public function tear_down() {
		WP_Content_States_Registry::$states = $this->states;
		unregister_post_type( 'event' );
		remove_action( 'wp_footer', '_wp_print_content_states_script' );
		parent::tear_down();
	}

	private function create_event( string $ends, $tickets_left = 5 ): int {
		return self::factory()->post->create(
			array(
				'post_type'  => 'event',
				'meta_input' => array(
					'ends'         => $ends,
					'tickets_left' => $tickets_left,
				),
			)
		);
	}

	private function render( string $content, int $post_id ): string {
		$GLOBALS['post'] = get_post( $post_id );
		return do_blocks( $content );
	}

	private function get_card( array $attributes, string $text = 'Text' ): string {
		return '<!-- wp:paragraph ' . wp_json_encode( (object) $attributes ) . " --><p>$text</p><!-- /wp:paragraph -->";
	}

	private function get_visibility( array $states ): array {
		return array( 'metadata' => array( 'blockVisibility' => array( 'states' => array( 'post' => $states ) ) ) );
	}

	public function test_needs_a_name_with_a_prefix_and_an_answer() {
		$this->setExpectedIncorrectUsage( 'wp_register_content_state' );
		$this->assertFalse(
			wp_register_content_state(
				'over',
				array(
					'label'    => 'Over',
					'meta_key' => 'over',
				)
			)
		);
		$this->assertFalse( wp_register_content_state( 'events/new', array( 'label' => 'New' ) ) );
		$this->assertFalse(
			wp_register_content_state(
				'events/over',
				array(
					'label'    => 'Over',
					'meta_key' => 'over',
				)
			)
		);
	}

	public function test_a_state_belongs_to_a_post_type() {
		$this->assertArrayHasKey( '-events-over', wp_get_content_states( 'event' ) );
		$this->assertArrayNotHasKey( '-events-over', wp_get_content_states( 'post' ) );
		$this->assertArrayHasKey( '-no-image', wp_get_content_states( 'post' ) );
		$this->assertArrayNotHasKey( '-no-image', wp_get_content_states( 'event' ), 'Events have no featured image here.' );
		$this->assertArrayNotHasKey( '-sticky', wp_get_content_states( 'page' ) );
	}

	/**
	 * @dataProvider data_periods
	 */
	public function test_a_period_is_final_when_nothing_changes_anymore( $period, $expected ) {
		wp_register_content_state(
			'events/test',
			array(
				'label'              => 'Test',
				'get_value_callback' => static fn() => array_map( static fn( $offset ) => is_int( $offset ) ? time() + $offset : $offset, $period ),
			)
		);
		$value = wp_get_content_state_value( '-events-test', get_post( $this->create_event( '' ) ) );
		if ( is_bool( $expected ) ) {
			$this->assertSame( $expected, $value );
		} else {
			$this->assertSame( $expected, array( null === $value['from'], null === $value['until'] ) );
		}
	}

	public function data_periods() {
		return array(
			'started, no end' => array( array( 'from' => -100 ), true ),
			'starts later'    => array( array( 'from' => 100 ), array( false, true ) ),
			'running'         => array(
				array(
					'from'  => -100,
					'until' => 100,
				),
				array( true, false ),
			),
			'all later'       => array(
				array(
					'from'  => 100,
					'until' => 200,
				),
				array( false, false ),
			),
			'ended'           => array(
				array(
					'from'  => -200,
					'until' => -100,
				),
				false,
			),
			'only an end'     => array( array( 'until' => 100 ), array( true, false ) ),
			'no date entered' => array( array( 'from' => false ), false ),
			'nothing'         => array( array(), false ),
			'wrong way round' => array(
				array(
					'from'  => 200,
					'until' => 100,
				),
				false,
			),
		);
	}

	public function test_core_states() {
		$post_id = self::factory()->post->create( array( 'post_password' => 'secret' ) );
		$get     = static fn( $key ) => wp_get_content_state_value( $key, get_post( $post_id ) );
		$this->assertTrue( $get( '-no-image' ) );
		$this->assertTrue( $get( '-protected' ) );
		$this->assertFalse( $get( '-sticky' ) );
		$this->assertFalse( $get( '-updated' ) );
		stick_post( $post_id );
		set_post_thumbnail( $post_id, self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post_id ) );
		$this->assertTrue( $get( '-sticky' ) );
		$this->assertFalse( $get( '-no-image' ) );
	}

	public function test_an_error_does_not_break_the_page() {
		wp_register_content_state(
			'events/broken',
			array(
				'label'              => 'Broken',
				'get_value_callback' => static fn() => throw new Exception( 'No.' ),
			)
		);
		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );
		$this->assertFalse( wp_get_content_state_value( '-events-broken', get_post( $this->create_event( '' ) ) ) );
	}

	public function test_only_blocks_with_a_design_say_the_state() {
		$post_id = $this->create_event( '-1 day', 0 );
		$styled  = $this->render( $this->get_card( array( 'style' => array( '-events-over' => array( 'color' => array( 'text' => '#777' ) ) ) ) ), $post_id );
		$this->assertStringContainsString( 'data-wp-state="events-over"', $styled );
		$this->assertStringNotContainsString( 'sold-out', $styled );
		$this->assertStringNotContainsString( 'data-wp-state', $this->render( $this->get_card( array( 'style' => array( 'color' => array( 'text' => '#777' ) ) ) ), $post_id ) );

		$css = wp_style_engine_get_stylesheet_from_context( 'block-supports' );
		$this->assertMatchesRegularExpression( '/\.wp-states-\w+:is\(\[data-wp-state~="events-over"\]\)\s*{\s*color:\s*#777 !important/', $css );
	}

	public function test_states_combine_with_each_other_and_with_a_screen_size() {
		$style = array(
			'-events-over' => array( 'color' => array( 'text' => '#777' ) ),
			'@mobile'      => array( '-events-sold-out' => array( 'color' => array( 'background' => '#eee' ) ) ),
		);
		$html  = $this->render( $this->get_card( array( 'style' => $style ) ), $this->create_event( '-1 day', 0 ) );
		$this->assertStringContainsString( 'data-wp-state="events-over events-sold-out"', $html );
		$this->assertMatchesRegularExpression( '/@media[^{]+{\s*\.wp-states-\w+:is\(\[data-wp-state~="events-sold-out"\]\)/', wp_style_engine_get_stylesheet_from_context( 'block-supports' ) );
	}

	public function test_a_block_is_not_in_the_html_when_the_server_knows_the_state() {
		$over = $this->create_event( '-1 day', 0 );
		$sold = $this->create_event( '', 0 );
		$free = $this->create_event( '' );

		$not_over = $this->get_card( $this->get_visibility( array( '-events-over' => false ) ) );
		$this->assertSame( '', $this->render( $not_over, $over ) );
		$this->assertStringContainsString( 'Text', $this->render( $not_over, $sold ) );

		$only = $this->get_card(
			$this->get_visibility(
				array(
					'-events-over'     => true,
					'-events-sold-out' => true,
				)
			)
		);
		$this->assertStringContainsString( 'Text', $this->render( $only, $sold ), 'One of the states is enough.' );
		$this->assertSame( '', $this->render( $only, $free ) );

		$both = $this->get_card(
			$this->get_visibility(
				array(
					'-events-over'     => false,
					'-events-sold-out' => true,
				)
			)
		);
		$this->assertSame( '', $this->render( $both, $over ), 'False wins.' );

		$gone = $this->get_card( $this->get_visibility( array( '-plugin-gone' => true ) ) );
		$this->assertSame( '', $this->render( $gone, $over ), 'A text for a state never shows without it.' );
		$this->assertFalse( has_action( 'wp_footer', '_wp_print_content_states_script' ), 'Nothing changes on this page.' );
	}

	public function test_a_state_that_will_change_has_its_times_in_the_html() {
		$ends = time() + HOUR_IN_SECONDS;
		$html = $this->render( $this->get_card( $this->get_visibility( array( '-events-over' => true ) ) ), $this->create_event( gmdate( 'c', $ends ) ) );

		$processor = new WP_HTML_Tag_Processor( $html );
		$processor->next_tag();
		$this->assertSame( '', $processor->get_attribute( 'data-wp-state' ) );
		$this->assertSame( array( 'events-over' => array( $ends, null ) ), json_decode( $processor->get_attribute( 'data-wp-state-times' ), true ) );
		$this->assertMatchesRegularExpression( '/\.wp-block-hidden-\w+:not\(\[data-wp-state~="events-over"\]\)\s*{\s*display:\s*none !important/', wp_style_engine_get_stylesheet_from_context( 'block-supports' ) );
		$this->assertSame( 10, has_action( 'wp_footer', '_wp_print_content_states_script' ) );
	}

	public function test_true_works_for_the_states_of_blocks() {
		$html = do_blocks( $this->get_card( array( 'metadata' => array( 'blockVisibility' => array( 'states' => array( 'core/query' => array( '-no-results' => true ) ) ) ) ) ) );
		$this->assertStringContainsString( 'wp-block-hidden-', $html );
		$this->assertMatchesRegularExpression( '/\.wp-block-hidden-\w+:not\(:is\([^{]+\) \*\)\s*{\s*display:\s*none/', wp_style_engine_get_stylesheet_from_context( 'block-supports' ) );
	}

	public function test_a_card_in_a_card_has_its_own_state() {
		self::factory()->post->create( array( 'post_title' => 'Inner' ) );
		$card = $this->get_card(
			array(
				'style' => array(
					'-events-over' => array( 'color' => array( 'text' => '#777' ) ),
					'-no-image'    => array( 'color' => array( 'text' => '#111' ) ),
				),
			)
		);
		$html = $this->render( $card . '<!-- wp:query {"query":{"postType":"post","perPage":1,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template -->' . $card . '<!-- /wp:post-template --></div><!-- /wp:query -->', $this->create_event( '-1 day' ) );
		preg_match_all( '/data-wp-state="([^"]*)"/', $html, $matches );
		$this->assertSame( array( 'events-over', 'no-image' ), $matches[1] );
	}

	public function test_more_cards_need_no_more_queries() {
		for ( $i = 0; $i < 12; $i++ ) {
			$this->create_event( $i % 2 ? '-1 day' : '+1 day', $i % 3 );
		}
		add_post_type_support( 'event', 'thumbnail' );
		$style = array_fill_keys( array( '-events-over', '-events-sold-out', '-no-image', '-updated', '-protected', '-category-news', '-first' ), array( 'color' => array( 'text' => '#777' ) ) );
		$count = function ( int $per_page ) use ( $style ) {
			wp_cache_flush();
			wp_load_alloptions();
			$before = get_num_queries();
			$html   = do_blocks( '<!-- wp:query {"query":{"postType":"event","perPage":' . $per_page . ',"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template -->' . $this->get_card( array( 'style' => $style ) ) . '<!-- /wp:post-template --></div><!-- /wp:query -->' );
			$this->assertSame( $per_page, substr_count( $html, 'data-wp-state=' ) );
			return get_num_queries() - $before;
		};
		$count( 2 );
		$this->assertSame( $count( 2 ), $count( 12 ) );
	}

	public function test_the_text_of_a_protected_post_is_not_there_for_visitors() {
		$post_id = self::factory()->post->create(
			array(
				'post_password' => 'secret',
				'post_content'  => 'Only for members',
			)
		);
		$html    = $this->render( '<!-- wp:post-content ' . wp_json_encode( array( 'style' => array( '-protected' => array( 'color' => array( 'text' => '#777' ) ) ) ) ) . ' /-->', $post_id );
		$this->assertStringContainsString( 'data-wp-state="protected"', $html );
		$this->assertStringNotContainsString( 'Only for members', $html );
	}

	/**
	 * Gets the rules of all blocks that were rendered, without spaces.
	 */
	private function get_css(): string {
		return preg_replace( '/\s+/', '', wp_style_engine_get_stylesheet_from_context( 'block-supports' ) );
	}

	private function get_states_in( string $html ): ?string {
		$processor = new WP_HTML_Tag_Processor( $html );
		$processor->next_tag();
		return $processor->get_attribute( 'data-wp-state' );
	}

	private function register_fields(): void {
		register_post_meta(
			'event',
			'number',
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'label'        => 'Number',
			)
		);
		register_post_meta(
			'event',
			'Short_Intro',
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
			)
		);
		register_post_meta(
			'event',
			'is_free',
			array(
				'type'         => 'boolean',
				'single'       => true,
				'show_in_rest' => true,
			)
		);
		register_post_meta(
			'event',
			'internal',
			array(
				'type'   => 'string',
				'single' => true,
			)
		);
	}

	public function test_every_field_that_blocks_can_show_can_be_empty() {
		$this->register_fields();
		$states = wp_get_content_states( 'event' );
		$this->assertSame( 'Number is empty', $states['-empty-number']['label'] );
		$this->assertSame( 'Short_Intro is empty', $states['-empty-short-intro']['label'] );
		$this->assertArrayNotHasKey( '-empty-is-free', $states, 'A switch that is off is not empty.' );
		$this->assertArrayNotHasKey( '-empty-internal', $states, 'Blocks can not show it.' );
		$this->assertArrayNotHasKey( '-empty-number', wp_get_content_states( 'post' ) );
	}

	/**
	 * @dataProvider data_empty_values
	 */
	public function test_what_is_empty( $value, bool $expected ) {
		$this->assertSame( $expected, _wp_is_empty_field( $value ) );
	}

	public function data_empty_values(): array {
		return array(
			'nothing'                => array( '', true ),
			'spaces'                 => array( "  \n", true ),
			'zero'                   => array( 0, false ),
			'zero as text'           => array( '0', false ),
			'no items'               => array( array(), true ),
			'a group without values' => array(
				array(
					'city'  => '',
					'photo' => array( 'id' => null ),
				),
				true,
			),
			'a group with a value'   => array(
				array(
					'city' => '',
					'zip'  => '10',
				),
				false,
			),
		);
	}

	public function test_a_row_that_becomes_a_stack_has_no_heights_from_widths() {
		$this->register_fields();
		$row = static fn( $layout ) => '<!-- wp:group ' . wp_json_encode(
			array(
				'style'  => array( '-empty-number' => array( 'layout' => $layout ) ),
				'layout' => array( 'type' => 'flex' ),
			)
		) . ' --><div class="wp-block-group"></div><!-- /wp:group -->';
		$this->render( $row( array( 'justifyContent' => 'center' ) ), $this->create_event( '' ) );
		$this->assertStringNotContainsString( 'flex-basis', $this->get_css() );
		$this->render( $row( array( 'orientation' => 'vertical' ) ), $this->create_event( '' ) );
		$this->assertStringContainsString( '"empty-number"])>*{flex-basis:auto;}', $this->get_css() );
	}

	/**
	 * A header with a number and a description, which are both optional, has four layouts.
	 */
	public function test_a_block_around_empty_fields_has_another_layout() {
		$this->register_fields();
		$field  = fn( $key ) => $this->get_card(
			array(
				'metadata' => array(
					'bindings' => array(
						'content' => array(
							'source' => 'core/post-meta',
							'args'   => array( 'key' => $key ),
						),
					),
				),
			),
			''
		);
		$style  = array(
			'-empty'             => array( 'layout' => array( 'columnCount' => 1 ) ),
			'-empty-number'      => array( 'layout' => array( 'columnCount' => 4 ) ),
			'-empty-short-intro' => array( 'color' => array( 'text' => '#777' ) ),
		);
		$header = '<!-- wp:group ' . wp_json_encode(
			array(
				'style'  => $style,
				'layout' => array(
					'type'        => 'grid',
					'columnCount' => 2,
				),
			)
		) . ' --><div class="wp-block-group">' . $this->get_card( array(), 'Title' ) . $field( 'number' ) . $field( 'Short_Intro' ) . '</div><!-- /wp:group -->';
		$states = array();
		foreach ( array( array( '12', 'Text' ), array( '', 'Text' ), array( '12', '' ), array( '', '' ) ) as list( $number, $intro ) ) {
			$id = $this->create_event( '' );
			update_post_meta( $id, 'number', $number );
			update_post_meta( $id, 'Short_Intro', $intro );
			$states[] = $this->get_states_in( $this->render( $header, $id ) );
		}
		$this->assertSame( null, $states[0] );
		$this->assertSame( 'empty-number', $states[1] );
		$this->assertSame( 'empty-short-intro', $states[2] );
		$this->assertSameSets( array( 'empty', 'empty-number', 'empty-short-intro' ), explode( ' ', $states[3] ) );

		$css = $this->get_css();
		$one = strpos( $css, 'data-wp-state~="empty"])' );
		$this->assertIsInt( $one );
		$this->assertGreaterThan( strpos( $css, 'data-wp-state~="empty-number"])' ), $one, 'The state for all fields counts more than the one for a single field.' );
		$this->assertMatchesRegularExpression( '/data-wp-state~="empty"\]\)\{[^}]*grid-template-columns:repeat\(1,/', $css );
	}

	public function test_a_group_knows_that_its_list_has_no_posts() {
		$get = fn( string $title ) => do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:heading ' . wp_json_encode( array( 'metadata' => array( 'blockVisibility' => array( 'states' => array( 'core/group' => array( '-no-results' => false ) ) ) ) ) ) . ' --><h2 class="wp-block-heading">Related</h2><!-- /wp:heading --><!-- wp:query {"query":{"postType":"event","search":"' . $title . '","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:group --><div class="wp-block-group"><!-- wp:query {"query":{"postType":"event","search":"nothing","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query --></div><!-- /wp:group --><!-- /wp:post-template --></div><!-- /wp:query --></div><!-- /wp:group -->' );
		self::factory()->post->create(
			array(
				'post_type'  => 'event',
				'post_title' => 'Walk',
			)
		);
		$this->assertSame( 'no-results', $this->get_states_in( $get( 'nothing' ) ) );
		$this->assertNull( $this->get_states_in( $get( 'Walk' ) ), 'An empty list in a card is not about the list around it.' );
		$this->assertMatchesRegularExpression( '/data-wp-state~="no-results"\]\)?\)?\*\)\{display:none!important/', $this->get_css() );
	}

	public function test_the_first_post_of_a_list_is_only_on_its_first_page() {
		for ( $i = 0; $i < 5; $i++ ) {
			self::factory()->post->create( array( 'post_title' => "Post $i" ) );
		}
		$card = $this->get_card(
			array(
				'style' => array(
					'-first' => array(
						'color'  => array( 'text' => '#777' ),
						'layout' => array( 'columnSpan' => 4 ),
					),
				),
			) + $this->get_visibility( array( '-first' => true ) )
		) . '<!-- wp:post-title /-->';
		$list = '<!-- wp:query {"queryId":7,"query":{"postType":"post","perPage":2,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template {"layout":{"type":"grid","columnCount":3}} -->' . $card . '<!-- /wp:post-template --></div><!-- /wp:query -->';
		$html = do_blocks( $list );
		$this->assertSame( 1, substr_count( $html, 'data-wp-state="first"' ) );
		$this->assertSame( 1, preg_match_all( '/<li class="[^"]*(wp-container-content-\w+)"/', $html, $matches ) );
		$this->assertStringContainsString( "@medianotalland(max-width:600px){.{$matches[1][0]}{grid-column:span3;}}", $this->get_css(), 'Not wider than the grid, and one column on a phone.' );

		$_GET['query-7-page'] = 2;
		$second               = do_blocks( $list );
		unset( $_GET['query-7-page'] );
		$this->assertSame( 2, substr_count( $second, '<li ' ) );
		$this->assertStringNotContainsString( 'data-wp-state', $second );
		$this->assertStringNotContainsString( 'wp-container-content-', $second );

		$this->go_to( '/?paged=2' );
		$this->assertStringNotContainsString( 'data-wp-state', do_blocks( str_replace( '"inherit":false', '"inherit":true', $list ) ) );
	}

	public function test_a_term_is_a_state_and_so_is_one_of_several() {
		$news    = self::factory()->category->create(
			array(
				'name' => 'News',
				'slug' => 'news',
			)
		);
		$opinion = self::factory()->category->create(
			array(
				'name' => 'Opinion',
				'slug' => 'opinion',
			)
		);
		$other   = self::factory()->category->create( array( 'name' => 'Новости' ) );
		$post    = self::factory()->post->create( array( 'post_category' => array( $opinion, $other ) ) );
		$is_in   = static fn( $key ) => wp_get_content_state_value( $key, get_post( $post ) );
		$this->assertFalse( $is_in( '-category-news' ) );
		$this->assertTrue( $is_in( '-category-opinion' ) );
		$this->assertTrue( $is_in( '-category-news--opinion' ) );
		$this->assertTrue( $is_in( "-category-id-$other" ), 'A slug with other letters has its ID.' );
		$this->assertFalse( $is_in( '-post-tag-opinion' ) );
		$this->assertFalse( $is_in( '-category-' ) );
		$this->assertTrue( _wp_has_terms_of_content_state( '-category-news--opinion' ) );
		$this->assertFalse( _wp_has_terms_of_content_state( '-category-news--typo' ) );
	}

	public function test_the_order_of_states_is_clear() {
		$this->register_fields();
		$keys  = array( '-first', '-events-sold-out', '-category-a', '-category-b--c', '-empty-number', '-category-b', '-no-image' );
		$order = array( '-category-b--c', '-category-b', '-category-a', '-empty-number', '-no-image', '-events-sold-out', '-first' );
		$style = array_fill_keys( $keys, array( 'color' => array( 'text' => '#777' ) ) );
		$this->assertSame( $order, array_keys( _wp_get_used_content_states( $style ) ) );
		$this->assertSame( $order, array_keys( _wp_get_used_content_states( array( '@mobile' => array_reverse( $style ) ) ) ) );
	}
}
