<?php
/**
 * Tests for the ability `core/pattern-create`.
 *
 * @package WordPress
 * @subpackage Abilities_API
 *
 * @covers WP_Abilities_Pattern_Create
 * @covers WP_Block_Pattern_Maker
 *
 * @group abilities-api
 */
class Tests_Abilities_API_WpRegisterCorePatternCreateAbility extends WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		remove_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		add_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
		add_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	public static function tear_down_after_class(): void {
		add_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		add_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $category ) {
			wp_unregister_ability_category( $category->get_slug() );
		}

		parent::tear_down_after_class();
	}

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	/**
	 * Returns a card, in the format of the abilities.
	 */
	private static function get_card( string $title, array $buttons, array $attributes = array(), bool $has_image = true ): array {
		$block = static fn( string $name, array $attributes, array $inner_blocks = array() ): array => array(
			'name'        => "core/{$name}",
			'attributes'  => $attributes,
			'innerBlocks' => $inner_blocks,
		);
		$image = $block(
			'image',
			array(
				'url' => 'https://example.org/' . sanitize_title( $title ) . '.jpg',
				'alt' => "Picture of {$title}",
			)
		);
		return $block(
			'group',
			$attributes,
			array_merge(
				$has_image ? array( $image ) : array(),
				array(
					$block( 'heading', array( 'content' => "{$title} &amp; <em>more</em>" ) ),
					$block( 'paragraph', array( 'content' => "About {$title}." ) ),
					$block( 'buttons', array(), array_map( static fn( string $text ): array => $block( 'button', compact( 'text' ) ), $buttons ) ),
				)
			)
		);
	}

	private static function create_page( string $title, array ...$blocks ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => $title,
				'post_content' => WP_Block_Markup::create( $blocks ),
			)
		);
	}

	private static function read( int $id ): array {
		return wp_get_ability( 'core/content-blocks-get' )->execute( array( 'where' => self::get_place( $id ) ) )['blocks'];
	}

	private static function get_place( int $id, array $refs = array() ): array {
		return array(
			'type' => 'page',
			'id'   => $id,
		) + ( $refs ? compact( 'refs' ) : array() );
	}

	private static function create( array $input ) {
		return wp_get_ability( 'core/pattern-create' )->execute( $input + array( 'title' => 'Card' ) );
	}

	/**
	 * Returns the HTML that visitors get, without the numbers that WordPress counts up. The order of classes means nothing.
	 */
	private static function render( int $id ): string {
		$GLOBALS['post'] = get_post( $id );
		$html            = preg_replace( array( '/wp-container-[\w-]+/', '/\s+/' ), array( '', ' ' ), do_blocks( get_post( $id )->post_content ) );
		return trim(
			preg_replace_callback(
				'/class="([^"]*)"/',
				static function ( array $matches ): string {
					$classes = explode( ' ', trim( $matches[1] ) );
					sort( $classes );
					return 'class="' . implode( ' ', $classes ) . '"';
				},
				$html
			)
		);
	}

	/**
	 * One component for cards on two pages, with other texts, another color, without an image, and with more buttons.
	 */
	public function test_everything_looks_the_same_after_it_and_after_taking_it_back() {
		$dark  = array(
			'backgroundColor' => 'black',
			'textColor'       => 'white',
		);
		$first = self::create_page( 'First', self::get_card( 'One', array( 'Go' ) ), self::get_card( 'Two', array( 'Buy', 'Read' ), $dark ) );
		$other = self::create_page( 'Other', self::get_card( 'Three', array( 'Go' ), $dark, false ), self::get_card( 'Four', array( 'Go' ), array( 'className' => 'special' ) ) );

		$before   = array( self::render( $first ), self::render( $other ) );
		$contents = array( get_post( $first )->post_content, get_post( $other )->post_content );

		list( $a, $b ) = self::read( $first );
		list( $c )     = self::read( $other );

		list( $image, , $text, $buttons ) = array_column( $a['innerBlocks'], 'ref' );

		$result = self::create(
			array(
				'from'    => self::get_place( $first, array( $a['ref'] ) ),
				'also'    => array( self::get_place( $first, array( $b['ref'] ) ), self::get_place( $other, array( $c['ref'] ) ) ),
				'content' => array(
					array(
						'ref'  => $text,
						'name' => 'About',
					),
				),
				'options' => array(
					array(
						'name'    => 'color',
						'label'   => 'Color',
						'choices' => array(
							array( 'value' => 'light' ),
							array(
								'value'   => 'dark',
								'label'   => 'Dark',
								'changes' => array(
									array(
										'ref'        => $a['ref'],
										'attributes' => $dark,
									),
								),
							),
						),
					),
					array(
						'name'    => 'image',
						'choices' => array(
							array( 'value' => 'show' ),
							array(
								'value'   => 'hide',
								'changes' => array(
									array(
										'ref'    => $image,
										'hidden' => true,
									),
								),
							),
						),
					),
				),
				'slots'   => array(
					array(
						'ref'     => $buttons,
						'name'    => 'Actions',
						'accepts' => array( 'core/button' ),
						'max'     => 3,
					),
				),
			)
		);

		$this->assertNotWPError( $result );
		$this->assertSame( array( 'Image', 'Title', 'About' ), array_keys( $result['parts']->content ) );
		$this->assertSame( array( 'color', 'image' ), array_keys( $result['parts']->options ) );
		$this->assertSame( array( 'core/button' ), $result['parts']->slots['Actions']['accepts'] );
		$this->assertSame( array( 'First', 'Other' ), array_column( $result['places'], 'title' ) );
		// The one with a class of its own does not fit.
		$this->assertArrayNotHasKey( 'similar', $result );

		$this->assertSame( $before, array( self::render( $first ), self::render( $other ) ) );
		$instances = array_merge( parse_blocks( get_post( $first )->post_content ), parse_blocks( get_post( $other )->post_content ) );
		$instances = array_values( array_filter( $instances, static fn( array $block ): bool => 'core/block' === $block['blockName'] ) );
		$this->assertCount( 3, $instances );
		$this->assertArrayNotHasKey( 'options', $instances[0]['attrs'] );
		$this->assertSame( array( 'color' => 'dark' ), $instances[1]['attrs']['options'] );
		$this->assertSame(
			array(
				'color' => 'dark',
				'image' => 'hide',
			),
			$instances[2]['attrs']['options']
		);
		foreach ( array( $first, $other ) as $id ) {
			$this->assertSame( array(), WP_Block_Markup::validate( get_post( $id )->post_content, 'page' ) );
		}
		$this->assertSame( array(), WP_Block_Markup::validate( get_post( $result['id'] )->post_content, 'wp_block' ) );

		$this->assertSame( array( 'undone' => true ), wp_get_ability( 'core/pattern-create' )->execute( array( 'undo' => $result['id'] ) ) );
		$this->assertSame( $contents, array( get_post( $first )->post_content, get_post( $other )->post_content ) );
		$this->assertSame( 'trash', get_post_status( $result['id'] ) );
	}

	public function test_finds_the_other_places_and_works_with_blocks_next_to_each_other() {
		$column = static fn( string $title ): array => array(
			'name'        => 'core/column',
			'innerBlocks' => self::get_card( $title, array( 'Go' ) )['innerBlocks'],
		);
		$id     = self::create_page(
			'Page',
			array(
				'name'        => 'core/columns',
				'innerBlocks' => array( $column( 'One' ), $column( 'Two' ) ),
			)
		);
		$before = self::render( $id );
		$result = self::create( array( 'from' => self::get_place( $id, array_column( self::read( $id )[0]['innerBlocks'][0]['innerBlocks'], 'ref' ) ) ) );

		// These are the references after the change.
		$this->assertSame( array( array_column( self::read( $id )[0]['innerBlocks'][1]['innerBlocks'], 'ref' ) ), array_column( $result['similar'], 'refs' ) );
		$this->assertSame( $before, self::render( $id ) );
		$this->assertCount( 1, self::read( $id )[0]['innerBlocks'][0]['innerBlocks'] );
	}

	/**
	 * Nothing is saved then, not even the pattern.
	 */
	public function test_says_what_is_different_and_changes_nothing() {
		$id      = self::create_page( 'Page', self::get_card( 'One', array( 'Go' ) ), self::get_card( 'Two', array( 'Go' ), array( 'backgroundColor' => 'black' ) ) );
		$other   = self::create_page( 'Other', self::get_card( 'Three', array( 'Go' ) ) );
		$refs    = array_column( self::read( $id ), 'ref' );
		$content = get_post( $id )->post_content;
		$count   = array_sum( (array) wp_count_posts( 'wp_block' ) );
		$error   = self::create(
			array(
				'from' => self::get_place( $other, array( self::read( $other )[0]['ref'] ) ),
				'also' => array( self::get_place( $id, array( $refs[0] ) ), self::get_place( $id, array( $refs[1] ) ) ),
			)
		);

		$this->assertSame( 'different_blocks', $error->get_error_code() );
		$this->assertSame( 'also[1]: blocks[0] (core/group): backgroundColor is different. Make it an option, or leave this place out.', $error->get_error_message() );
		$this->assertSame( $content, get_post( $id )->post_content );
		$this->assertStringNotContainsString( 'wp:block ', get_post( $other )->post_content );
		$this->assertSame( $count, array_sum( (array) wp_count_posts( 'wp_block' ) ) );
	}

	/**
	 * @dataProvider data_wrong_input
	 *
	 * @param callable $get_input Gets the blocks and returns the input.
	 * @param string   $message   Part of the message.
	 */
	public function test_refuses_wrong_input( callable $get_input, string $message ) {
		$id    = self::create_page( 'Page', self::get_card( 'One', array( 'Go' ) ), array( 'name' => 'core/separator' ) );
		$input = $get_input( self::read( $id ) );
		$error = self::create( $input + array( 'from' => self::get_place( $id, array( self::read( $id )[0]['ref'] ) ) ) );

		$this->assertWPError( $error );
		$this->assertStringContainsString( $message, implode( ' ', $error->get_error_messages() ) );
		$this->assertStringNotContainsString( 'wp:block ', get_post( $id )->post_content );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: callable, 1: string}>
	 */
	public static function data_wrong_input(): array {
		$get_option = static fn( array $change, array $first = array() ): array => array(
			'options' => array(
				array(
					'name'    => 'a',
					'choices' => array(
						array( 'value' => '1' ) + $first,
						array(
							'value'   => '2',
							'changes' => array( $change ),
						),
					),
				),
			),
		);
		return array(
			'block of something else'    => array(
				static fn( array $blocks ): array => array(
					'content' => array(
						array(
							'ref'  => $blocks[1]['ref'],
							'name' => 'A',
						),
					),
				),
				'content[0].ref: ',
			),
			'the same name twice'        => array(
				static fn( array $blocks ): array => array(
					'content' => array(
						array(
							'ref'  => $blocks[0]['innerBlocks'][1]['ref'],
							'name' => 'A',
						),
						array(
							'ref'  => $blocks[0]['innerBlocks'][2]['ref'],
							'name' => 'A',
						),
					),
				),
				'Two blocks can not have the same name',
			),
			'option for the level'       => array(
				static fn( array $blocks ): array => $get_option(
					array(
						'ref'        => $blocks[0]['innerBlocks'][1]['ref'],
						'attributes' => array( 'level' => 4 ),
					)
				),
				'An option can not change this: level.',
			),
			'first choice with a change' => array(
				static fn( array $blocks ): array => $get_option(
					array( 'ref' => $blocks[0]['ref'] ),
					array( 'changes' => array( array( 'ref' => $blocks[0]['ref'] ) ) )
				),
				'The first choice is how the blocks look now',
			),
			'slot without blocks'        => array(
				static fn( array $blocks ): array => array(
					'slots' => array(
						array(
							'ref'  => $blocks[0]['innerBlocks'][1]['ref'],
							'name' => 'A',
						),
					),
				),
				'slots[0].ref: ',
			),
			'button without its buttons' => array(
				static fn( array $blocks ): array => array( 'from' => self::get_place( self::create_page( 'Buttons', self::get_card( 'One', array( 'Go' ) ) ), array( $blocks[0]['innerBlocks'][3]['innerBlocks'][0]['ref'] ) ) ),
				'These blocks can not be a pattern of their own.',
			),
		);
	}

	/**
	 * Undoing would remove what someone did after it.
	 */
	public function test_can_not_be_taken_back_after_another_change() {
		$id      = self::create_page( 'Page', self::get_card( 'One', array( 'Go' ) ) );
		$result  = self::create( array( 'from' => self::get_place( $id, array( self::read( $id )[0]['ref'] ) ) ) );
		$content = get_post( $id )->post_content . '<!-- wp:paragraph --><p>New</p><!-- /wp:paragraph -->';
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => wp_slash( $content ),
			)
		);
		$error = wp_get_ability( 'core/pattern-create' )->execute( array( 'undo' => $result['id'] ) );

		$this->assertSame( 'content_changed', $error->get_error_code() );
		$this->assertStringStartsWith( 'Page: ', $error->get_error_message() );
		$this->assertSame( $content, get_post( $id )->post_content );
		$this->assertSame( 'publish', get_post_status( $result['id'] ) );
	}

	public function test_people_only_change_what_they_can_edit() {
		$id    = self::create_page( 'Page', self::get_card( 'One', array( 'Go' ) ) );
		$place = self::get_place( $id, array( self::read( $id )[0]['ref'] ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$this->assertSame( 'content_not_found', self::create( array( 'from' => $place ) )->get_error_code() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->assertWPError( self::create( array( 'from' => $place ) ) );
	}
}
