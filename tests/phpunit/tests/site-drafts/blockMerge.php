<?php
/**
 * Tests for WP_Block_Merge.
 *
 * @package WordPress
 *
 * @covers WP_Block_Merge
 *
 * @group site-drafts
 */
class Tests_SiteDrafts_BlockMerge extends WP_UnitTestCase {

	/**
	 * Creates paragraphs from their texts.
	 */
	private static function text( string ...$texts ): string {
		return implode( "\n\n", array_map( static fn( string $text ): string => "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->", $texts ) );
	}

	/**
	 * Creates a group.
	 */
	private static function group( string $attributes, string $content ): string {
		return "<!-- wp:group $attributes-->\n<div class=\"wp-block-group\">$content</div>\n<!-- /wp:group -->";
	}

	/**
	 * @dataProvider data_merges
	 */
	public function test_keeps_both_changes( string $base, string $ours, string $live, string $expected ) {
		$this->assertSame(
			array(
				'content'   => $expected,
				'conflicts' => array(),
			),
			WP_Block_Merge::merge( $base, $ours, $live )
		);
	}

	public static function data_merges(): array {
		$base = self::text( 'a', 'b', 'c' );
		return array(
			'nothing changed live'      => array( $base, self::text( 'a', 'B', 'c' ), $base, self::text( 'a', 'B', 'c' ) ),
			'nothing changed here'      => array( $base, $base, self::text( 'a', 'B', 'c' ), self::text( 'a', 'B', 'c' ) ),
			'the same change'           => array( $base, self::text( 'a', 'B', 'c' ), self::text( 'a', 'B', 'c' ), self::text( 'a', 'B', 'c' ) ),
			'different blocks'          => array( $base, self::text( 'A', 'b', 'c' ), self::text( 'a', 'b', 'C' ), self::text( 'A', 'b', 'C' ) ),
			'blocks next to each other' => array( $base, self::text( 'A', 'b', 'c' ), self::text( 'a', 'B', 'c' ), self::text( 'A', 'B', 'c' ) ),
			'one added, one removed'    => array( $base, self::text( 'new', 'a', 'b', 'c' ), self::text( 'a', 'b' ), self::text( 'new', 'a', 'b' ) ),
			'inside of the same group'  => array(
				self::group( '', self::text( 'a', 'b' ) ),
				self::group( '', self::text( 'A', 'b' ) ),
				self::group( '', self::text( 'a', 'B' ) ),
				self::group( '', self::text( 'A', 'B' ) ),
			),
			'a group and its content'   => array(
				self::group( '', self::text( 'a', 'b' ) ),
				self::group( '{"tagName":"main"} ', self::text( 'a', 'b' ) ),
				self::group( '', self::text( 'a', 'B' ) ),
				self::group( '{"tagName":"main"} ', self::text( 'a', 'B' ) ),
			),
		);
	}

	/**
	 * @dataProvider data_conflicts
	 */
	public function test_finds_conflicts( string $base, string $ours, string $live, array $expected ) {
		$this->assertSame( array( $expected ), WP_Block_Merge::merge( $base, $ours, $live )['conflicts'] );
	}

	public static function data_conflicts(): array {
		return array(
			'the same block'          => array(
				self::text( 'a', 'b' ),
				self::text( 'ours', 'b' ),
				self::text( 'live', 'b' ),
				array(
					'base' => self::text( 'a' ),
					'ours' => self::text( 'ours' ),
					'live' => self::text( 'live' ),
				),
			),
			'added at the same place' => array(
				self::text( 'a' ),
				self::text( 'a', 'ours' ),
				self::text( 'a', 'live' ),
				array(
					'base' => '',
					'ours' => self::text( 'ours' ),
					'live' => self::text( 'live' ),
				),
			),
			'removed and changed'     => array(
				self::text( 'a', 'b' ),
				self::text( 'b' ),
				self::text( 'live', 'b' ),
				array(
					'base' => self::text( 'a' ),
					'ours' => '',
					'live' => self::text( 'live' ),
				),
			),
			'without blocks'          => array(
				'<p>a</p>',
				'<p>ours</p>',
				'<p>live</p>',
				array(
					'base' => '<p>a</p>',
					'ours' => '<p>ours</p>',
					'live' => '<p>live</p>',
				),
			),
		);
	}
}
