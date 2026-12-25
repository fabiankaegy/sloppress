<?php
/**
 * Tests for the block "List of Items" and the source of its items.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @group blocks
 * @group block-bindings
 *
 * @covers ::render_block_core_repeat
 * @covers ::_block_bindings_item_get_value
 * @covers ::_wp_get_item_fields
 */
class Tests_Block_Bindings_List_Of_Items extends WP_UnitTestCase {

	private $post_id;
	private $photo_id;

	public function set_up() {
		parent::set_up();
		register_post_type(
			'app_event',
			array(
				'public'   => true,
				'supports' => array( 'title', 'custom-fields' ),
			)
		);
		$this->register_speakers( 'app_event', array( 'name', 'role' ) );
		$this->register( 'pictures', array( 'type' => 'integer' ), array( 'control' => 'gallery' ) );
		$this->register( 'topics', array( 'type' => 'string' ) );
		$this->register(
			'related',
			array( 'type' => 'integer' ),
			array(
				'control'  => 'relation',
				'kind'     => 'postType',
				'name'     => 'post',
				'multiple' => true,
			)
		);

		$this->photo_id = self::factory()->attachment->create_object(
			array(
				'file'           => 'ana.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Ana',
			)
		);
		update_post_meta( $this->photo_id, '_wp_attachment_image_alt', 'Ana on stage' );
		$this->post_id = self::factory()->post->create( array( 'post_type' => 'app_event' ) );
		update_post_meta(
			$this->post_id,
			'speakers',
			array(
				array(
					'name'   => 'Ana',
					'role'   => 'Host',
					'photo'  => $this->photo_id,
					'secret' => 'Nobody declared this',
				),
				array( 'name' => 'Bo' ),
			)
		);
	}

	public function tear_down() {
		foreach ( array( 'app_event', 'post' ) as $post_type ) {
			foreach ( array_keys( get_registered_meta_keys( 'post', $post_type ) ) as $key ) {
				unregister_post_meta( $post_type, $key );
			}
		}
		_unregister_post_type( 'app_event', array( 'public' => true ) );
		unregister_block_bindings_source( 'test/prices' );
		parent::tear_down();
	}

	private function register( $key, $items, $edit = array(), $post_type = 'app_event', $single = true ) {
		register_post_meta(
			$post_type,
			$key,
			array(
				'single'       => $single,
				'type'         => 'array',
				'label'        => ucfirst( $key ),
				'show_in_rest' => array( 'schema' => array( 'items' => $items ) ),
			) + ( $edit ? array( 'field' => array( 'Edit' => $edit ) ) : array() )
		);
	}

	private function register_speakers( $post_type, $texts ) {
		$this->register(
			'speakers',
			array(
				'type'       => 'object',
				'properties' => array_fill_keys( $texts, array( 'type' => 'string' ) ) + array( 'photo' => array( 'type' => 'integer' ) ),
			),
			array(
				'fields' => array(
					array(
						'id'   => 'photo',
						'Edit' => array( 'control' => 'image' ),
					),
				),
			),
			$post_type
		);
	}

	private function bind( $args, $attribute = 'content', $source = 'core/item' ) {
		return array( $attribute => compact( 'source', 'args' ) );
	}

	private function paragraph( $property = null ) {
		$attrs = wp_json_encode( array( 'metadata' => array( 'bindings' => $this->bind( array_filter( compact( 'property' ) ) ) ) ) );
		return "<!-- wp:paragraph $attrs --><p>Saved</p><!-- /wp:paragraph -->";
	}

	/**
	 * Renders a list, and returns its items.
	 */
	private function render( $key, $inner, $attrs = array(), $source = 'core/post-meta' ) {
		return $this->get_items( $this->render_html( $key, $inner, $attrs, $source ) );
	}

	private function render_html( $key, $inner, $attrs = array(), $source = 'core/post-meta' ) {
		$attrs  += array( 'metadata' => array( 'bindings' => $this->bind( array_filter( compact( 'key' ) ), 'items', $source ) ) );
		$context = array(
			'postId'   => $this->post_id,
			'postType' => 'app_event',
		);
		return ( new WP_Block( parse_blocks( '<!-- wp:repeat ' . wp_json_encode( $attrs ) . " -->$inner<!-- /wp:repeat -->" )[0], $context ) )->render();
	}

	private function get_items( $html ) {
		preg_match_all( '~<li class="wp-block-repeat__item">(.*?)</li>~s', $html, $matches );
		return array_map( static fn( $item ) => trim( wp_strip_all_tags( $item ) ), $matches[1] );
	}

	public function test_repeats_its_blocks_for_each_item() {
		$html = $this->render_html( 'speakers', $this->paragraph( 'name' ) . $this->paragraph( 'role' ) );
		$this->assertSame( array( 'AnaHost', 'Bo' ), $this->get_items( $html ), 'The second one has no role, and not the saved text.' );
		$this->assertStringStartsWith( '<ul class="wp-block-repeat', $html );
	}

	public function test_shows_only_declared_parts() {
		$this->assertSame( array( 'Saved', 'Saved' ), $this->render( 'speakers', $this->paragraph( 'secret' ) ) );
	}

	public function test_image_gets_its_id_and_address() {
		$bindings = $this->bind( array( 'property' => 'photo' ), 'id' ) + $this->bind( array( 'property' => 'photo.url' ), 'url' ) + $this->bind( array( 'property' => 'photo.alt' ), 'alt' );
		$attrs    = wp_json_encode( array( 'metadata' => compact( 'bindings' ) ) );
		$html     = $this->render_html( 'speakers', "<!-- wp:image $attrs --><figure class=\"wp-block-image\"><img src=\"\" alt=\"\"/></figure><!-- /wp:image -->" );

		$tags = new WP_HTML_Tag_Processor( $html );
		$tags->next_tag( 'img' );
		$this->assertSame( wp_get_attachment_url( $this->photo_id ), $tags->get_attribute( 'src' ) );
		$this->assertSame( 'Ana on stage', $tags->get_attribute( 'alt' ) );
		$this->assertTrue( $tags->has_class( "wp-image-{$this->photo_id}" ) );
		$this->assertFalse( $tags->next_tag( 'img' ), 'The second one has no photo.' );
	}

	public function test_items_that_are_no_groups() {
		$draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$open  = self::factory()->post->create( array( 'post_title' => 'Tickets' ) );
		update_post_meta( $this->post_id, 'pictures', array( $this->photo_id ) );
		update_post_meta( $this->post_id, 'topics', array( 'a', 'b' ) );
		update_post_meta( $this->post_id, 'related', array( $draft, $open ) );

		$this->assertSame( array( 'Ana' ), $this->render( 'pictures', $this->paragraph( 'name' ) ) );
		$this->assertSame( array( 'a', 'b' ), $this->render( 'topics', $this->paragraph() ) );
		$this->assertSame( array( '', 'Tickets' ), $this->render( 'related', $this->paragraph( 'name' ) ), 'Nobody learns about a draft.' );
	}

	public function test_sentence_and_address_have_parts_of_the_item() {
		$inner = '<!-- wp:paragraph --><p><a href="#wp-bit=core/item&amp;property=photo.url">By <data class="wp-bit" value="core/item" data-property="name">x</data></a></p><!-- /wp:paragraph -->';
		$html  = $this->render_html( 'speakers', $inner );
		$this->assertSame( array( 'By Ana', 'By Bo' ), $this->get_items( $html ) );
		$this->assertStringContainsString( '<a href="' . wp_get_attachment_url( $this->photo_id ) . '">By Ana', $html );
	}

	public function test_shows_up_to_the_maximum() {
		$this->assertSame( array( 'Ana' ), $this->render( 'speakers', $this->paragraph( 'name' ), array( 'maxItems' => 1 ) ) );
	}

	public function test_nothing_shows_without_items_or_a_list() {
		$inner = $this->paragraph( 'name' );
		$this->assertSame( '', $this->render_html( 'topics', $inner ), 'It is empty.' );
		$this->assertSame( '', $this->render_html( 'unknown', $inner ) );
		$this->assertSame( '', $this->render_html( 'speakers', $inner, array( 'metadata' => array() ) ) );
		$this->assertSame( '', $this->render_html( 'speakers', $inner, array(), 'test/unknown' ) );
	}

	public function test_blocks_outside_of_a_list_keep_their_text() {
		$this->assertSame( '<p class="wp-block-paragraph">Saved</p>', do_blocks( $this->paragraph( 'name' ) ) );
	}

	public function test_post_types_can_have_other_lists_with_the_same_name() {
		$this->register_speakers( 'post', array( 'title' ) );
		_unregister_post_type( 'app_event', array( 'public' => true ) );
		register_post_type( 'app_event', array( 'public' => true ) );
		$this->assertSame( array( 'Ana', 'Bo' ), $this->render( 'speakers', $this->paragraph( 'name' ) ) );
	}

	public function test_list_in_several_rows() {
		register_post_meta(
			'app_event',
			'phones',
			array(
				'single'       => false,
				'type'         => 'string',
				'label'        => 'Phones',
				'show_in_rest' => true,
			)
		);
		add_post_meta( $this->post_id, 'phones', '1' );
		add_post_meta( $this->post_id, 'phones', '2' );
		$this->assertSame( array( '1', '2' ), $this->render( 'phones', $this->paragraph() ) );
	}

	public function test_plugin_has_a_list_with_only_php() {
		register_block_bindings_source(
			'test/prices',
			array(
				'label'              => 'Prices',
				'get_value_callback' => static fn() => array(
					array(
						'size'    => 'Small',
						'cost.eu' => '5 <em>€</em>',
					),
				),
				'fields'             => array(
					array(
						'type'  => 'list',
						'items' => array(
							array( 'args' => array( 'property' => 'size' ) ),
							array( 'args' => array( 'property' => 'cost.eu' ) ),
						),
					),
				),
			)
		);
		$this->assertSame( array( 'Small5 €' ), $this->render( null, $this->paragraph( 'size' ) . $this->paragraph( 'cost.eu' ), array(), 'test/prices' ) );
	}

	public function test_block_around_an_empty_list_is_hidden() {
		$attrs = wp_json_encode( array( 'metadata' => array( 'blockVisibility' => array( 'whenEmpty' => false ) ) ) );
		$list  = wp_json_encode( array( 'metadata' => array( 'bindings' => $this->bind( array( 'key' => 'speakers' ), 'items', 'core/post-meta' ) ) ) );
		$block = parse_blocks( "<!-- wp:group $attrs --><div class=\"wp-block-group\"><h2>Speakers</h2><!-- wp:repeat $list -->{$this->paragraph( 'role' )}<!-- /wp:repeat --></div><!-- /wp:group -->" )[0];
		$show  = fn() => ( new WP_Block(
			$block,
			array(
				'postId'   => $this->post_id,
				'postType' => 'app_event',
			)
		) )->render();

		$this->assertStringContainsString( 'Host', $show() );
		update_post_meta( $this->post_id, 'speakers', array( array( 'name' => 'Bo' ) ) );
		$this->assertStringContainsString( 'Speakers', $show(), 'The list has an item, even if that has no role.' );
		update_post_meta( $this->post_id, 'speakers', array() );
		$this->assertSame( '', $show() );
	}

	public function test_items_are_listed_with_the_name_of_their_list() {
		$fields = array_filter( get_block_bindings_source( 'core/item' )->get_fields(), static fn( $field ) => array( 'app_event' ) === $field['post_types'] );
		$labels = array_column( $fields, 'label' );
		$this->assertContains( 'Speakers: Name', $labels );
		$this->assertContains( 'Speakers: Photo', $labels );
		$this->assertContains( 'Topics: Text', $labels );
	}
}
