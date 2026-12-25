<?php
/**
 * Tests for the parts of a field that blocks and sentences can show.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @group blocks
 * @group block-bindings
 *
 * @covers ::_wp_get_meta_parts
 * @covers ::_wp_get_meta_part
 */
class Tests_Block_Bindings_Post_Meta_Parts extends WP_UnitTestCase {

	private $post_id;
	private $photo_id;

	public function set_up() {
		parent::set_up();
		register_post_type(
			'app_trip',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'custom-fields' ),
			)
		);
		$text = array( 'type' => 'string' );
		$this->register(
			'format',
			array(
				'field' => array(
					'elements' => array(
						array(
							'value' => 'sea',
							'label' => 'By sea & air',
						),
					),
				),
			)
		);
		$this->register( 'photo', $this->get_reference( 'image' ) );
		$this->register( 'plan', $this->get_reference( 'file' ) );
		$this->register( 'next', $this->get_reference( 'relation', 'postType', 'app_trip' ) );
		$this->register( 'topic', $this->get_reference( 'relation', 'taxonomy', 'category' ) );
		$this->register( 'guide', $this->get_reference( 'relation', 'root', 'user' ) );
		$this->register(
			'tags',
			array(
				'type'         => 'array',
				'show_in_rest' => array( 'schema' => array( 'items' => $text ) ),
			)
		);
		$this->register(
			'trips',
			array(
				'type'         => 'array',
				'show_in_rest' => array( 'schema' => array( 'items' => array( 'type' => 'integer' ) ) ),
				'field'        => array(
					'Edit' => array(
						'control'  => 'relation',
						'kind'     => 'postType',
						'name'     => 'app_trip',
						'multiple' => true,
					),
				),
			)
		);
		$this->register(
			'stops',
			array(
				'type'         => 'array',
				'show_in_rest' => array(
					'schema' => array(
						'items' => array(
							'type'       => 'object',
							'properties' => array( 'name' => $text ),
						),
					),
				),
			)
		);
		$this->register(
			'place',
			array(
				'type'         => 'object',
				'show_in_rest' => array(
					'schema' => array(
						'properties' => array(
							'city'  => $text,
							'photo' => array( 'type' => 'integer' ),
						),
					),
				),
				'field'        => array(
					'Edit' => array(
						'fields' => array(
							array(
								'id'   => 'photo',
								'Edit' => array( 'control' => 'image' ),
							),
						),
					),
				),
			)
		);
		$this->photo_id = self::factory()->attachment->create_object(
			array(
				'file'           => 'pier.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Pier',
				'post_excerpt'   => 'At <em>dawn</em>',
			)
		);
		update_post_meta( $this->photo_id, '_wp_attachment_image_alt', 'A "long" pier' );
		$this->post_id = self::factory()->post->create( array( 'post_type' => 'app_trip' ) );
	}

	public function tear_down() {
		_unregister_post_type( 'app_trip' );
		foreach ( array_keys( get_registered_meta_keys( 'post', 'app_trip' ) ) as $key ) {
			unregister_post_meta( 'app_trip', $key );
		}
		parent::tear_down();
	}

	private function register( $key, $args ) {
		register_post_meta(
			'app_trip',
			$key,
			$args + array(
				'single'       => true,
				'type'         => 'string',
				'label'        => ucfirst( $key ),
				'show_in_rest' => true,
			)
		);
	}

	private function get_reference( $control, $kind = '', $name = '' ) {
		return array(
			'type'  => 'integer',
			'field' => array( 'Edit' => array_filter( compact( 'control', 'kind', 'name' ) ) ),
		);
	}

	/**
	 * Returns what a paragraph shows.
	 */
	private function show( $key, $property = null, $value = null ) {
		if ( null !== $value ) {
			update_post_meta( $this->post_id, $key, $value );
		}
		$html = $this->render( 'paragraph', array( 'content' => array_filter( compact( 'key', 'property' ) ) ), '<p>Placeholder</p>' );
		return preg_replace( '~^<p[^>]*>(.*)</p>$~s', '$1', $html );
	}

	private function render( $name, $bindings, $html ) {
		$bindings = array_map(
			static fn( $args ) => array(
				'source' => 'core/post-meta',
				'args'   => $args,
			),
			$bindings
		);
		$attrs    = wp_json_encode( array( 'metadata' => array( 'bindings' => $bindings ) ) );
		$context  = array(
			'postId'   => $this->post_id,
			'postType' => 'app_trip',
		);
		return trim( ( new WP_Block( parse_blocks( "<!-- wp:$name $attrs -->$html<!-- /wp:$name -->" )[0], $context ) )->render() );
	}

	public function test_group_shows_its_fields() {
		$place = array(
			'city'   => 'Aarhus',
			'photo'  => $this->photo_id,
			'secret' => 'Nobody declared this',
		);
		$this->assertSame( 'Aarhus', $this->show( 'place', 'city', $place ) );
		$this->assertSame( 'Pier', $this->show( 'place', 'photo.name' ) );
		$this->assertSame( '', $this->show( 'place', 'secret' ), 'The REST API does not return it either.' );
		$this->assertSame( '', $this->show( 'place', 'city.name' ) );
	}

	public function test_option_shows_its_label() {
		$this->assertSame( 'By sea &amp; air', $this->show( 'format', 'label', 'sea' ) );
		$this->assertSame( 'sea', $this->show( 'format' ) );
		$this->assertSame( '', $this->show( 'format', 'label', 'unknown' ) );
	}

	public function test_image_block_shows_an_image() {
		update_post_meta( $this->post_id, 'photo', $this->photo_id );
		$html = $this->render(
			'image',
			array(
				'id'      => array( 'key' => 'photo' ),
				'url'     => array(
					'key'      => 'photo',
					'property' => 'url',
				),
				'alt'     => array(
					'key'      => 'photo',
					'property' => 'alt',
				),
				'caption' => array(
					'key'      => 'photo',
					'property' => 'caption',
				),
			),
			'<figure class="wp-block-image"><img src="" alt=""/><figcaption class="wp-element-caption"></figcaption></figure>'
		);

		$tags = new WP_HTML_Tag_Processor( $html );
		$tags->next_tag( 'img' );
		$this->assertSame( wp_get_attachment_url( $this->photo_id ), $tags->get_attribute( 'src' ) );
		$this->assertSame( 'A "long" pier', $tags->get_attribute( 'alt' ) );
		$this->assertTrue( $tags->has_class( "wp-image-{$this->photo_id}" ) );
		$this->assertStringContainsString( 'At <em>dawn</em></figcaption>', $html );
	}

	public function test_button_links_to_a_file() {
		update_post_meta( $this->post_id, 'plan', $this->photo_id );
		$html = $this->render(
			'button',
			array(
				'url'  => array(
					'key'      => 'plan',
					'property' => 'url',
				),
				'text' => array(
					'key'      => 'plan',
					'property' => 'name',
				),
			),
			'<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#">Placeholder</a></div>'
		);
		$this->assertStringContainsString( 'href="' . wp_get_attachment_url( $this->photo_id ) . '"', $html );
		$this->assertStringContainsString( '>Pier</a>', $html );
	}

	public function test_related_items_show_their_name_and_link() {
		$trip = self::factory()->post->create(
			array(
				'post_type'  => 'app_trip',
				'post_title' => 'North',
			)
		);
		$term = self::factory()->category->create( array( 'name' => 'Boats & trains' ) );
		$user = self::factory()->user->create( array( 'display_name' => 'Ana & Bo' ) );

		$this->assertSame( 'North', $this->show( 'next', 'name', $trip ) );
		$this->assertSame( esc_url( get_permalink( $trip ) ), $this->show( 'next', 'link' ) );
		$this->assertSame( 'Boats &amp; trains', $this->show( 'topic', 'name', $term ) );
		$this->assertSame( esc_url( get_term_link( $term ) ), $this->show( 'topic', 'link' ) );
		$this->assertSame( 'Ana &amp; Bo', $this->show( 'guide', 'name', $user ) );
		$this->assertSame( '', $this->show( 'next', 'name', $term + 1000 ), 'It was deleted.' );
	}

	public function test_a_user_without_a_display_name_has_no_name() {
		global $wpdb;
		$user = self::factory()->user->create();
		$wpdb->update( $wpdb->users, array( 'display_name' => '' ), array( 'ID' => $user ) );
		clean_user_cache( $user );

		$this->assertSame( '', $this->show( 'guide', 'name', $user ), 'Not the login or the email address.' );
	}

	public function test_nobody_sees_the_title_of_a_related_draft() {
		$draft = self::factory()->post->create(
			array(
				'post_type'   => 'app_trip',
				'post_title'  => 'Not announced',
				'post_status' => 'draft',
			)
		);
		$open  = self::factory()->post->create(
			array(
				'post_type'  => 'app_trip',
				'post_title' => 'South',
			)
		);
		$this->assertSame( '', $this->show( 'next', 'name', $draft ) );
		$this->assertSame( '', $this->show( 'next', 'link' ) );
		$this->assertSame( 'South', $this->show( 'trips', 'name', array( $draft, $open ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'Not announced and South', $this->show( 'trips', 'name' ) );
	}

	public function test_a_list_is_a_text_and_nothing_shows_array() {
		$this->assertSame( 'a, b, and c', $this->show( 'tags', null, array( 'a', 'b', 'c' ) ) );
		$stops = array( array( 'name' => 'One' ) );
		$this->assertSame( 'Placeholder', $this->show( 'stops', null, $stops ) );
		$this->assertSame( 'Placeholder', $this->show( 'place', null, array( 'city' => 'Aarhus' ) ) );
	}

	public function test_source_declares_every_part_once() {
		$fields = array_filter(
			get_block_bindings_source( 'core/post-meta' )->get_fields(),
			static fn( $field ) => array( 'app_trip' ) === $field['post_types'] && ! in_array( $field['type'], array( 'id', 'raw' ), true )
		);
		$labels = array_map( static fn( $field ) => implode( '.', $field['args'] ) . ' ' . $field['type'], $fields );

		$this->assertSame(
			array(
				'format.label string'        => 'Format',
				'photo.url url'              => 'Photo',
				'photo.alt string'           => 'Photo: Alternative text',
				'photo.caption string'       => 'Photo: Caption',
				'photo.name string'          => 'Photo: Name',
				'plan.url url'               => 'Plan',
				'plan.name string'           => 'Plan: Name',
				'next.name string'           => 'Next',
				'next.link url'              => 'Next: Link',
				'topic.name string'          => 'Topic',
				'topic.link url'             => 'Topic: Link',
				'guide.name string'          => 'Guide',
				'guide.link url'             => 'Guide: Link',
				'tags string'                => 'Tags',
				'tags list'                  => 'Tags',
				'trips.name string'          => 'Trips',
				'trips list'                 => 'Trips',
				'stops list'                 => 'Stops',
				'place.city string'          => 'Place: City',
				'place.photo.url url'        => 'Place: Photo',
				'place.photo.alt string'     => 'Place: Photo: Alternative text',
				'place.photo.caption string' => 'Place: Photo: Caption',
				'place.photo.name string'    => 'Place: Photo: Name',
			),
			array_combine( $labels, array_column( $fields, 'label' ) )
		);
	}

	public function test_sentence_shows_a_part_with_unsaved_arguments_dropped() {
		$this->show( 'place', 'city', array( 'city' => 'Aarhus' ) );
		$GLOBALS['post'] = get_post( $this->post_id );
		$html            = do_blocks( '<!-- wp:paragraph --><p>In <data class="wp-bit" value="core/post-meta" data-key="place" data-property="city">x</data>, <data class="wp-bit" value="core/post-meta" data-key="place" data-property="secret">y</data></p><!-- /wp:paragraph -->' );
		$this->assertStringContainsString( 'In Aarhus, y', $html );
	}
}
