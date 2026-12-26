<?php
/**
 * Tests for undoing an older change without what came after it.
 *
 * @package WordPress
 *
 * @covers WP_Change_Log
 * @covers WP_Block_Markup_Undo
 *
 * @group changes
 */
class Tests_ChangesByBlock extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private static function p( string $text ): string {
		return "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
	}

	private static function h( string $text ): string {
		return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">$text</h2>\n<!-- /wp:heading -->";
	}

	private static function group( array $blocks, string $class_name = '' ): string {
		$attributes = '' === $class_name ? '' : "{\"className\":\"$class_name\",\"layout\":{\"type\":\"constrained\"}} ";
		$attributes = '' === $attributes ? '{"layout":{"type":"constrained"}} ' : $attributes;
		return "<!-- wp:group $attributes-->\n<div class=\"" . trim( "wp-block-group $class_name" ) . '">' . implode( "\n\n", $blocks ) . "</div>\n<!-- /wp:group -->";
	}

	private static function join( string ...$blocks ): string {
		return implode( "\n\n", $blocks );
	}

	private static function save( int $id, string $content ): void {
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $id,
					'post_content' => $content,
				)
			)
		);
	}

	/** Makes changes one after another. The ones with a name are requests, the others are made by a person. */
	private static function create_page( string $before, array $steps ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $before,
			)
		);
		foreach ( $steps as list( $name, $content ) ) {
			if ( $name ) {
				wp_run_as_change( $name, static fn() => self::save( $id, $content ) );
			} else {
				self::save( $id, $content );
			}
		}
		return $id;
	}

	private static function get_content( int $id ): string {
		clean_post_cache( $id );
		return get_post( $id )->post_content;
	}

	public function test_undoing_an_older_request_keeps_the_newer_one() {
		$id   = self::create_page(
			self::join( self::h( 'Prices' ), self::p( 'One' ), self::p( 'Two' ) ),
			array(
				array( 'first', self::join( self::h( 'Our prices' ), self::p( 'One' ), self::p( 'Two' ) ) ),
				array( 'second', self::join( self::h( 'Our prices' ), self::p( 'One' ), self::p( 'Two and a half' ), self::p( 'Three' ) ) ),
			)
		);
		$undo = wp_undo_change( 'first' );
		$this->assertSame( array( array( $id ), array() ), array( array_column( $undo['items'], 'id' ), $undo['others'] ) );
		$this->assertSame( self::join( self::h( 'Prices' ), self::p( 'One' ), self::p( 'Two and a half' ), self::p( 'Three' ) ), self::get_content( $id ) );

		// The undoing can go back on its own, and the newer one after it.
		wp_undo_change( 'second' );
		$this->assertSame( self::join( self::h( 'Prices' ), self::p( 'One' ), self::p( 'Two' ) ), self::get_content( $id ) );
		$this->assertSame( array(), wp_undo_change( $undo['change'] )['others'] );
		$this->assertSame( self::join( self::h( 'Our prices' ), self::p( 'One' ), self::p( 'Two' ) ), self::get_content( $id ) );
	}

	public function test_a_block_that_a_person_edited_since_stays_and_is_named() {
		$id   = self::create_page(
			self::join( self::h( 'Prices' ), self::p( 'One' ), self::p( 'Two' ) ),
			array(
				array( 'first', self::join( self::h( 'Our prices' ), self::p( 'First' ), self::p( 'Two' ) ) ),
				array( '', self::join( self::h( 'Our fair prices' ), self::p( 'First' ), self::p( 'Two' ) ) ),
			)
		);
		$undo = wp_undo_change( 'first' );
		$this->assertSame( self::join( self::h( 'Our fair prices' ), self::p( 'One' ), self::p( 'Two' ) ), self::get_content( $id ) );
		$this->assertSame( array(), $undo['items'] );
		$this->assertSame( array( 'Heading “Our fair prices”' ), $undo['others'][0]['blocks'] );
		$this->assertSame( 'These blocks stay, because they were changed again since: Heading “Our fair prices”. The rest of the change is taken back.', $undo['others'][0]['reason'] );
		$this->assertArrayNotHasKey( 'is_partly', $undo['others'][0] );

		// The link shows what the request did.
		$this->assertSame( 1, preg_match( '/revision=(\d+)$/', $undo['others'][0]['url'], $matches ) );
		$this->assertStringContainsString( 'Our prices', get_post( (int) $matches[1] )->post_content );
		$this->assertTrue( wp_get_changes( 'first' )[0]['is_undone'] );

		// Once more does nothing.
		$content = self::get_content( $id );
		wp_undo_change( 'first' );
		$this->assertSame( $content, self::get_content( $id ) );
	}

	public function test_what_a_person_did_between_two_steps_of_a_request_stays() {
		$id = self::create_page(
			self::join( self::h( 'Prices' ), self::p( 'One' ), self::p( 'Two' ) ),
			array(
				array( 'first', self::join( self::h( 'Our prices' ), self::p( 'One' ), self::p( 'Two' ) ) ),
				array( '', self::join( self::h( 'Our prices' ), self::p( 'One, by a person' ), self::p( 'Two' ) ) ),
				array( 'first', self::join( self::h( 'Our prices' ), self::p( 'One, by a person' ), self::p( 'Second' ) ) ),
			)
		);
		$this->assertSame( array(), wp_undo_change( 'first' )['others'] );
		$this->assertSame( self::join( self::h( 'Prices' ), self::p( 'One, by a person' ), self::p( 'Two' ) ), self::get_content( $id ) );
	}

	public function test_other_fields_that_a_person_changed_between_two_steps_stay() {
		$id = self::factory()->post->create( array( 'post_title' => 'A' ) );
		update_option( 'blogdescription', 'A' );
		$change = static function ( string $text ) use ( $id ): void {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => $text,
				)
			);
			update_option( 'blogdescription', $text );
			update_post_meta( $id, '_wp_page_template', $text );
		};
		wp_run_as_change( 'first', static fn() => $change( 'B' ) );
		$change( 'By a person' );
		wp_run_as_change( 'first', static fn() => $change( 'C' ) );
		wp_undo_change( 'first' );
		$this->assertSame( array( 'By a person', 'By a person', 'By a person' ), array( get_post( $id )->post_title, get_option( 'blogdescription' ), get_post_meta( $id, '_wp_page_template', true ) ) );
	}

	/**
	 * @dataProvider data_contents
	 */
	public function test_takes_back_only_what_is_as_the_change_left_it( string $before, string $after, string $now, string $expected, array $left = array() ) {
		$result = $this->take_back( $before, $after, $now );
		$this->assertSame( $expected, $result['content'] );
		$this->assertSame( $left, $result['left'] );
		$this->assertSame( $expected, $this->take_back( $before, $after, $result['content'] )['content'], 'A second time does nothing.' );
	}

	private function take_back( string $before, string $after, string $now ): array {
		WP_Block_Markup::load();
		return WP_Block_Markup_Undo::take_back( $before, $after, $now, 'page' );
	}

	public static function data_contents(): array {
		$a       = self::p( 'Alpha is the first' );
		$b       = self::p( 'Beta is the second' );
		$c       = self::p( 'Gamma is the third' );
		$x       = self::p( 'Something else' );
		$h       = self::h( 'Title' );
		$columns = static fn( string $first, string $second ): string => "<!-- wp:columns -->\n<div class=\"wp-block-columns\"><!-- wp:column -->\n<div class=\"wp-block-column\">$first</div>\n<!-- /wp:column -->\n\n<!-- wp:column -->\n<div class=\"wp-block-column\">$second</div>\n<!-- /wp:column --></div>\n<!-- /wp:columns -->";
		return array(
			'added, and more added after it'         => array( self::join( $a, $b ), self::join( $a, $x, $b ), self::join( $a, $x, $c, $b ), self::join( $a, $c, $b ) ),
			'added at the start'                     => array( self::join( $a, $b ), self::join( $h, $a, $b ), self::join( $h, $a, $b, $c ), self::join( $a, $b, $c ) ),
			'added, and removed by a person'         => array( $a, self::join( $a, $x ), self::join( $a, $c ), self::join( $a, $c ), array( 'Paragraph “Gamma is the third”' ) ),
			'added, gone, nothing in its place'      => array( self::join( $a, $b ), self::join( $a, $h, $b ), self::join( $a, $b, $c ), self::join( $a, $b, $c ) ),
			'removed, and another one changed'       => array( self::join( $a, $b, $c ), self::join( $a, $c ), self::join( $a, $x ), self::join( $a, $b, $x ) ),
			'removed, and put back by a person'      => array( self::join( $a, $b, $c ), self::join( $a, $c ), self::join( $a, $b, $c, $x ), self::join( $a, $b, $c, $x ) ),
			'replaced by another type'               => array( self::join( $a, $b ), self::join( $h, $b ), self::join( $h, $b, $c ), self::join( $a, $b, $c ) ),
			'replaced, and the new one changed'      => array( self::join( $a, $b ), self::join( $h, $b ), self::join( self::h( 'Title 2' ), $b ), self::join( self::h( 'Title 2' ), $b ), array( 'Heading “Title 2”' ) ),
			'moved, and another one changed'         => array( self::join( $a, $b, $c ), self::join( $b, $c, $a ), self::join( $b, $x, $a ), self::join( $a, $b, $x ) ),
			'nested, and a sibling changed'          => array( self::group( array( $h, $a, $b ) ), self::group( array( $h, $x, $b ) ), self::group( array( $h, $x, $c ) ), self::group( array( $h, $a, $c ) ) ),
			'nested, and the same block changed'     => array( self::group( array( $h, $a ) ), self::group( array( $h, $b ) ), self::group( array( $h, $c ) ), self::group( array( $h, $c ) ), array( 'Paragraph “Gamma is the third”' ) ),
			'only the container, and a child after'  => array( self::group( array( $h, $a ) ), self::group( array( $h, $a ), 'is-style-section-1' ), self::group( array( $h, $x ), 'is-style-section-1' ), self::group( array( $h, $x ) ) ),
			'the container twice'                    => array( self::group( array( $h, $a ) ), self::group( array( $h, $b ), 'one' ), self::group( array( $h, $b ), 'two' ), self::group( array( $h, $a ), 'two' ), array( 'Group “Title”' ) ),
			'all children replaced'                  => array( self::group( array( $a, $b ) ), self::group( array( $h ) ), self::group( array( $h ), 'two' ), self::group( array( $a, $b ), 'two' ) ),
			'from one column to the other'           => array( $columns( self::join( $a, $b ), $c ), $columns( $b, self::join( $c, $a ) ), $columns( $x, self::join( $c, $a ) ), $columns( self::join( $a, $x ), $c ) ),
			'to the other column, and changed there' => array( $columns( self::join( $a, $b ), $c ), $columns( $b, self::join( $c, $a ) ), $columns( $b, self::join( $c, self::p( 'Alpha is the best' ) ) ), $columns( $b, self::join( $c, self::p( 'Alpha is the best' ) ) ), array( 'Paragraph “Alpha is the best”' ) ),
			'put into a group after it'              => array( self::join( $a, $b ), self::join( $x, $b ), self::group( array( $x, $b ) ), self::group( array( $x, $b ) ), array( 'Paragraph “Something else”' ) ),
			'the same block several times'           => array( self::join( $a, $a, $a ), self::join( $a, $a, $a, $a ), self::join( $a, $a, $a, $a, $c ), self::join( $a, $a, $a, $c ) ),
			'content without blocks'                 => array( 'Old text', 'New text', 'Other text', 'Other text', array( 'HTML “Other text”' ) ),
			'everything is new'                      => array( '', self::join( $a, $b ), self::join( $a, $b, $c ), $c ),
			'everything was removed'                 => array( self::join( $a, $b ), '', $c, self::join( $a, $b, $c ) ),
		);
	}

	/**
	 * Wrong blocks must not come out of it, whatever happened in between.
	 */
	public function test_every_result_is_valid() {
		mt_srand( 7 );
		$create = static function ( int $depth ) use ( &$create ): array {
			$blocks = array();
			for ( $i = mt_rand( 1, 5 ); $i > 0; $i-- ) {
				$blocks[] = 0 === $depth || mt_rand( 0, 2 ) ? 'Text ' . mt_rand( 0, 30 ) : array(
					'class'  => 'c' . mt_rand( 0, 3 ),
					'blocks' => $create( $depth - 1 ),
				);
			}
			return $blocks;
		};
		$change = static function ( array $blocks ) use ( &$change, $create ): array {
			for ( $i = mt_rand( 1, 2 ); $i > 0; $i-- ) {
				$index = mt_rand( 0, max( 0, count( $blocks ) - 1 ) );
				switch ( mt_rand( 0, 4 ) ) {
					case 0:
						array_splice( $blocks, $index, 0, $create( 1 ) );
						break;
					case 1:
						if ( count( $blocks ) > 1 ) {
							array_splice( $blocks, $index, 1 );
						}
						break;
					case 2:
						shuffle( $blocks );
						break;
					default:
						if ( isset( $blocks[ $index ]['blocks'] ) ) {
							$blocks[ $index ]['blocks'] = $change( $blocks[ $index ]['blocks'] );
							$blocks[ $index ]['class']  = 'c' . mt_rand( 0, 3 );
						} else {
							$blocks[ $index ] = 'Text ' . mt_rand( 0, 30 );
						}
				}
			}
			return $blocks;
		};
		$write  = static function ( array $blocks ) use ( &$write ): array {
			return array_map( static fn( $block ) => is_string( $block ) ? self::p( $block ) : self::group( $write( $block['blocks'] ), $block['class'] ), $blocks );
		};
		for ( $run = 0; $run < 300; $run++ ) {
			$before  = $create( 2 );
			$after   = $change( $before );
			$now     = $change( $after );
			$markups = array_map( static fn( array $blocks ): string => self::join( ...$write( $blocks ) ), array( $before, $after, $now ) );
			$result  = $this->take_back( ...$markups );
			$this->assertSame( array(), WP_Block_Markup::validate( $result['content'], 'page' ), "Run $run" );
			$this->assertSame( $result['content'], serialize_blocks( parse_blocks( $result['content'] ) ), "Run $run" );
			$this->assertSame( $markups[0], $this->take_back( $markups[0], $markups[1], $markups[1] )['content'], "Run $run: Without changes after it, all of it goes back." );
			$this->assertSame( $markups[2], $this->take_back( $markups[1], $markups[1], $markups[2] )['content'], "Run $run: A change of nothing takes nothing back." );
		}
	}

	public function test_styles_go_back_on_their_own() {
		switch_theme( 'block-theme' );
		$id   = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		$save = static function ( array $styles ) use ( $id ): void {
			self::save(
				$id,
				wp_json_encode(
					array(
						'version'                     => 3,
						'isGlobalStylesUserThemeJSON' => true,
						'styles'                      => $styles,
					)
				)
			);
		};
		$get  = static fn(): array => json_decode( self::get_content( $id ), true )['styles'] ?? array();
		$link = array( 'link' => array( 'color' => array( 'text' => '#111111' ) ) );

		wp_run_as_change(
			'first',
			static fn() => $save(
				array(
					'color' => array(
						'background' => '#222222',
						'text'       => '#ffffff',
					),
				)
			)
		);
		wp_run_as_change(
			'second',
			static fn() => $save(
				array(
					'color'    => array(
						'background' => '#222222',
						'text'       => '#eeeeee',
					),
					'elements' => $link,
				)
			)
		);
		$undo = wp_undo_change( 'first' );
		$this->assertSame(
			array(
				'color'    => array( 'text' => '#eeeeee' ),
				'elements' => $link,
			),
			$get()
		);
		$this->assertSame( array( 'styles.color.text' ), $undo['others'][0]['blocks'] );
		$this->assertStringStartsWith( 'These styles stay', $undo['others'][0]['reason'] );
	}

	public function test_a_template_from_a_file_keeps_the_newer_change() {
		switch_theme( 'block-theme' );
		$file = get_block_template( 'block-theme//index' );
		$this->assertNull( $file->wp_id );
		$save = static function ( callable $change ) {
			$post = WP_Abilities_Content_Blocks::get_post(
				array(
					'where' => array(
						'type' => 'wp_template',
						'id'   => 'block-theme//index',
					),
				)
			);
			WP_Abilities_Content_Blocks::save( $post, $change( $post->post_content ), 'Changed' );
		};
		wp_run_as_change( 'first', static fn() => $save( static fn( $content ) => self::p( 'First' ) . "\n\n" . $content ) );
		wp_run_as_change( 'second', static fn() => $save( static fn( $content ) => $content . "\n\n" . self::p( 'Second' ) ) );
		$this->assertSame( array(), wp_undo_change( 'first' )['others'] );
		$content = get_block_template( 'block-theme//index' )->content;
		$this->assertStringNotContainsString( 'First', $content );
		$this->assertStringContainsString( 'Second', $content );
	}
}
