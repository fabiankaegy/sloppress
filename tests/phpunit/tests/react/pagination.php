<?php
/**
 * Tests the pages of the posts that a component shows.
 *
 * @package WordPress
 * @subpackage React
 *
 * @group react
 * @group blocks
 *
 * @requires PHP 8.4
 *
 * @covers WordPress\React\Api\ReactServer::getPages
 * @covers WordPress\React\Blocks::add_region
 */
class Tests_React_Pagination extends WP_UnitTestCase {

	private const QUERY = array(
		'perPage' => 2,
		'orderBy' => 'title',
		'order'   => 'asc',
	);

	private string $uri;

	public function set_up() {
		parent::set_up();
		$this->uri = $_SERVER['REQUEST_URI'] ?? '';
		wp_register_react_app( DIR_TESTDATA . '/react/blocks' );
		register_block_type(
			'test/pages',
			array(
				'attributes' => array(
					'query'            => array( 'type' => 'object' ),
					'clientNavigation' => array( 'type' => 'boolean' ),
				),
			)
		);
		foreach ( range( 'A', 'G' ) as $title ) {
			self::factory()->post->create( array( 'post_title' => $title ) );
		}
		self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$_SERVER['REQUEST_URI'] = '/news/';
	}

	public function tear_down() {
		unregister_block_type( 'test/pages' );
		$_SERVER['REQUEST_URI'] = $this->uri;
		parent::tear_down();
	}

	/** @return array{titles: string, total: int, previous: ?string, next: ?string, numbers: string, links: list<string>} */
	private function render( array $query = self::QUERY ): array {
		$document = Dom\HTMLDocument::createFromString( '<!DOCTYPE html>' . do_blocks( '<!-- wp:test/pages ' . wp_json_encode( array( 'query' => $query ) ) . ' /-->' ) );
		$links    = $document->querySelectorAll( 'nav > a' );
		return array(
			'titles'   => $document->querySelector( 'ul' )->textContent,
			'total'    => (int) $document->querySelector( 'nav' )->getAttribute( 'title' ),
			'previous' => $links[0]->getAttribute( 'href' ),
			'next'     => $links[1]->getAttribute( 'href' ),
			'numbers'  => preg_replace( '/\s+/', ' ', $document->querySelector( 'b' )->textContent ),
			'links'    => array_map( static fn ( $link ) => $link->getAttribute( 'href' ), iterator_to_array( $document->querySelectorAll( 'b > a' ) ) ),
		);
	}

	/** Opens a link, as the browser does. */
	private function open( string $link ): void {
		$_SERVER['REQUEST_URI'] = '/news/' . $link;
		wp_parse_str( substr( $link, 1 ), $_GET );
	}

	public function test_links_lead_through_all_pages() {
		$first = $this->render();
		$this->assertSame( array( 'AB', 4, null, '1 2 … 4' ), array( $first['titles'], $first['total'], $first['previous'], $first['numbers'] ) );

		$this->open( $first['next'] );
		$second = $this->render();
		$this->assertSame( array( 'CD', '1 2 3 4' ), array( $second['titles'], $second['numbers'] ) );
		$this->assertSame( '?', $second['previous'], 'The first page has the same URL as without a page.' );
		$this->assertSame( array( '?', $second['next'] ), array_slice( $second['links'], 0, 2 ) );

		$this->open( $second['links'][2] );
		$last = $this->render();
		$this->assertSame( array( 'G', null, '1 … 3 4' ), array( $last['titles'], $last['next'], $last['numbers'] ) );
	}

	public function test_links_keep_the_rest_of_the_url() {
		$this->open( '?s=a%26b&tag[]=<x>' );
		$next = $this->render()['next'];
		wp_parse_str( substr( $next, 1 ), $arguments );
		$this->assertSame( array( 'a&b', array( '<x>' ), '2' ), array_values( $arguments ) );
		$this->open( $next );
		$this->assertSame( array( 's', 'tag' ), array_keys( wp_parse_args( substr( $this->render()['previous'], 1 ) ) ) );
		$this->assertSame( $this->render()['previous'], $this->render()['links'][0] );
	}

	public function test_links_never_lead_to_another_site() {
		$_SERVER['REQUEST_URI'] = '//example.org/?a=1';
		$this->assertStringStartsWith( '?a=1&', $this->render()['next'] );
	}

	public function test_other_queries_stay_on_their_page() {
		$this->open( $this->render()['next'] );
		$this->assertSame( 'CD', $this->render()['titles'] );
		$this->assertSame( 'GF', $this->render( array( 'order' => 'desc' ) + self::QUERY )['titles'] );
	}

	public function test_offset_is_not_a_part_of_the_pages() {
		$query = array( 'offset' => 3 ) + self::QUERY;
		$pages = $this->render( $query );
		$this->assertSame( array( 'DE', 2 ), array( $pages['titles'], $pages['total'] ) );
		$this->open( $pages['next'] );
		$this->assertSame( 'FG', $this->render( $query )['titles'] );
		$this->assertSame( 0, $this->render( array( 'offset' => 9 ) + self::QUERY )['total'] );
	}

	/**
	 * @dataProvider data_pages_that_do_not_exist
	 */
	public function test_pages_that_do_not_exist( string $page, string $titles ) {
		$key = key( wp_parse_args( substr( $this->render()['next'], 1 ) ) );
		$this->open( "?$key$page" );
		$pages = $this->render();
		$this->assertSame( $titles, $pages['titles'] );
		if ( '' === $titles ) {
			$this->assertStringEndsWith( "$key=4", $pages['previous'], 'This goes back to the last page.' );
			$this->assertNull( $pages['next'] );
		}
	}

	public static function data_pages_that_do_not_exist(): array {
		return array(
			'too high'    => array( '=99', '' ),
			'zero'        => array( '=0', 'AB' ),
			'negative'    => array( '=-2', 'AB' ),
			'text'        => array( '=x', 'AB' ),
			'list'        => array( '[]=1', 'AB' ),
		);
	}

	/** @return array{0: ?string, 1: bool, 2: bool} The region of the block, whether its links have directives, and whether there is a script. */
	private function navigation( string $inner = '', bool $client_navigation = true ): array {
		$modules = $GLOBALS['wp_script_modules'] ?? null;
		$GLOBALS['wp_script_modules'] = new WP_Script_Modules();
		wp_default_script_modules();
		$attributes = array(
			'query'            => self::QUERY,
			'clientNavigation' => $client_navigation,
		);
		$document   = Dom\HTMLDocument::createFromString( '<!DOCTYPE html>' . do_blocks( '<!-- wp:test/pages ' . wp_json_encode( $attributes ) . " -->$inner<!-- /wp:test/pages -->" ) );
		$is_queued  = in_array( '@wordpress/block-library/query/view', wp_script_modules()->get_queue(), true );

		$GLOBALS['wp_script_modules'] = $modules;
		return array(
			$document->querySelector( 'body > div' )->getAttribute( 'data-wp-router-region' ),
			2 === $document->querySelectorAll( 'b > a[data-wp-on--click="core/query::actions.navigate"]' )->length,
			$is_queued,
		);
	}

	public function test_browser_can_replace_the_block() {
		[ $region, $has_directives, $is_queued ] = $this->navigation( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' );
		$this->assertStringStartsWith( 'react-query-', $region );
		$this->assertTrue( $has_directives );
		$this->assertTrue( $is_queued );
	}

	public function test_browser_only_replaces_blocks_that_want_it() {
		$this->assertSame( array( null, false, false ), $this->navigation( '', false ) );
	}

	/**
	 * @dataProvider data_blocks_that_need_a_new_page
	 */
	public function test_browser_does_not_replace_other_blocks( string $block ) {
		register_block_type( 'test/plain', array( 'render_callback' => static fn () => '<i>1</i>' ) );
		register_block_type( 'test/client' );
		[ $region, , $is_queued ] = $this->navigation( $block );
		unregister_block_type( 'test/plain' );
		unregister_block_type( 'test/client' );
		$this->assertNull( $region );
		$this->assertFalse( $is_queued );
	}

	public static function data_blocks_that_need_a_new_page(): array {
		return array(
			'without support'          => array( '<!-- wp:test/plain /-->' ),
			'without support in a group' => array( '<!-- wp:group --><div class="wp-block-group"><!-- wp:test/plain /--></div><!-- /wp:group -->' ),
			'with React'               => array( '<!-- wp:test/client /-->' ),
		);
	}
}
