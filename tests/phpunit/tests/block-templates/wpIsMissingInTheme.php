<?php
/**
 * Tests that a page does not ask the database for each template that nobody edited.
 *
 * @group block-templates
 * @group query
 *
 * @covers ::_wp_is_missing_in_theme
 */
class Tests_Block_Templates_WpIsMissingInTheme extends WP_UnitTestCase {

	private function create( $slug, $args = array(), $theme = 'my-theme' ) {
		$id = self::factory()->post->create(
			$args + array(
				'post_type' => 'wp_template_part',
				'post_name' => $slug,
			)
		);
		wp_set_post_terms( $id, $theme, 'wp_theme' );
		return $id;
	}

	private function find( $slug, $args = array() ) {
		$query = new WP_Query(
			$args + array(
				'post_type'      => 'wp_template_part',
				'post_status'    => 'publish',
				'post_name__in'  => array( $slug ),
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'tax_query'      => array(
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => 'my-theme',
					),
				),
			)
		);
		return array_map( static fn( $post ) => $post->ID ?? $post, $query->posts );
	}

	public function test_all_templates_that_nobody_edited_need_one_query_together() {
		$this->create( 'header' );
		$this->find( 'something', array( 'title' => 'Looks for the term, which counts for all of them' ) );
		wp_cache_set_posts_last_changed();

		$before = get_num_queries();
		foreach ( array( '', 'ids', 'id=>parent' ) as $fields ) {
			$this->assertSame( array(), $this->find( 'footer', array( 'fields' => $fields ) ) );
		}
		$this->assertSame( array(), $this->find( 'sidebar' ) );
		$this->assertSame( array(), $this->find( 'header', array( 'post_type' => 'wp_template' ) ) );
		$this->assertSame(
			array(),
			$this->find(
				'x',
				array(
					'post_type'     => 'wp_global_styles',
					'post_name__in' => array(),
				)
			)
		);

		$this->assertSame( 1, get_num_queries() - $before );
	}

	public function test_edited_templates_are_found_with_one_query_each() {
		$header = $this->create( 'header' );
		$footer = $this->create( 'footer' );
		$this->find( 'something' );
		wp_cache_delete_multiple( array( $header, $footer ), 'posts' );

		$args   = array(
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		$before = get_num_queries();
		$this->assertSame( array( $header ), $this->find( 'header', $args ) );
		$this->assertSame( array( $footer ), $this->find( 'footer', $args ) );
		$this->assertSame( 2, get_num_queries() - $before );
	}

	public function test_a_change_counts_at_once() {
		$this->create( 'header' );
		$this->assertSame( array(), $this->find( 'footer' ) );

		$footer = $this->create( 'footer' );
		$this->assertSame( array( $footer ), $this->find( 'footer' ) );

		wp_delete_post( $footer, true );
		$this->assertSame( array(), $this->find( 'footer' ) );
	}

	public function test_drafts_and_names_with_other_letters_are_found() {
		$draft = $this->create( 'header', array( 'post_status' => 'draft' ) );
		$this->assertSame( array(), $this->find( 'header' ) );
		$this->assertSame( array( $draft ), $this->find( 'header', array( 'post_status' => array( 'publish', 'draft' ) ) ) );

		$other = $this->create( 'フッター' );
		$this->assertSame( array( $other ), $this->find( 'フッター' ) );

		// The database does not see a difference between these.
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_name' => 'Side' ), array( 'ID' => $other ) );
		clean_post_cache( $other );
		$this->assertSame( array( $other ), $this->find( 'side' ) );
	}

	/**
	 * The query for one post by its name ignores the theme.
	 */
	public function test_a_post_of_another_theme_is_found_by_its_name() {
		$this->create( 'header' );
		$other = $this->create( 'footer', array(), 'other-theme' );

		$this->assertSame( array(), $this->find( 'footer' ) );
		$this->assertSame(
			array( $other ),
			$this->find(
				'',
				array(
					'post_name__in' => array(),
					'name'          => 'footer',
				)
			)
		);
	}

	public function test_a_query_for_one_of_two_things_asks_the_database() {
		$this->create( 'header' );
		$footer = $this->create( 'footer', array(), 'other-theme' );
		$clause = static fn( $theme ) => array(
			'taxonomy' => 'wp_theme',
			'field'    => 'name',
			'terms'    => $theme,
		);

		$this->assertSame(
			array( $footer ),
			$this->find(
				'footer',
				array(
					'tax_query' => array(
						'relation' => 'OR',
						$clause( 'my-theme' ),
						$clause( 'other-theme' ),
					),
				)
			)
		);
		$this->assertSame(
			array( $footer ),
			$this->find( 'footer', array( 'tax_query' => array( array( 'operator' => 'NOT IN' ) + $clause( 'my-theme' ) ) ) )
		);
	}

	/**
	 * @dataProvider data_filters
	 *
	 * @param string $filter Name of a filter for the SQL.
	 */
	public function test_a_plugin_can_find_something_else( $filter ) {
		$this->create( 'header' );
		$other = $this->create( 'footer-de' );
		add_filter(
			$filter,
			static fn( $sql ) => is_array( $sql )
				? array( 'where' => str_replace( "'footer'", "'footer-de'", $sql['where'] ) ) + $sql
				: str_replace( "'footer'", "'footer-de'", $sql )
		);

		$this->assertSame( array( $other ), $this->find( 'footer' ) );
	}

	public function test_a_plugin_can_find_the_templates_of_another_theme() {
		$this->create( 'header' );
		$other = $this->create( 'footer', array(), 'other-theme' );
		$mine  = (int) get_term_by( 'name', 'my-theme', 'wp_theme' )->term_taxonomy_id;
		$their = (int) get_term_by( 'name', 'other-theme', 'wp_theme' )->term_taxonomy_id;
		$table = $GLOBALS['wpdb']->term_relationships;
		add_filter( 'posts_join', static fn( $join ) => str_replace( "JOIN $table ON", "JOIN (SELECT object_id, IF(term_taxonomy_id = $their, $mine, term_taxonomy_id) AS term_taxonomy_id FROM $table) AS $table ON", $join ) );

		$this->assertSame( array( $other ), $this->find( 'footer' ) );
	}

	/**
	 * @dataProvider data_vars_that_replace_the_names
	 *
	 * @param string $key Name of the query variable.
	 */
	public function test_a_plugin_can_look_for_another_name( $key ) {
		$header = $this->create( 'header' );
		add_action(
			'pre_get_posts',
			static function ( $query ) use ( $key, $header ) {
				$query->set( $key, 'name' === $key ? 'header' : $header );
			}
		);

		$this->assertSame( array( $header ), $this->find( 'footer' ) );
	}

	public static function data_vars_that_replace_the_names() {
		return array(
			'name'    => array( 'name' ),
			'page_id' => array( 'page_id' ),
		);
	}

	public function test_names_that_are_not_a_list_do_not_count() {
		$header = $this->create( 'header' );

		$this->assertSame( array( $header ), $this->find( '', array( 'post_name__in' => 'footer' ) ) );
	}

	public function test_a_query_without_the_cache_asks_the_database() {
		global $wpdb;
		$header = $this->create( 'header' );
		$this->assertSame( array(), $this->find( 'footer' ) );
		$wpdb->update( $wpdb->posts, array( 'post_name' => 'footer' ), array( 'ID' => $header ) );

		$this->assertSame(
			array( $header ),
			$this->find(
				'footer',
				array(
					'cache_results' => false,
					'fields'        => 'ids',
				)
			)
		);
	}

	public static function data_filters() {
		return array(
			'posts_where'       => array( 'posts_where' ),
			'posts_clauses'     => array( 'posts_clauses' ),
			'posts_request'     => array( 'posts_request' ),
			'posts_request_ids' => array( 'posts_request_ids' ),
		);
	}

	public function test_a_theme_with_very_many_templates_asks_the_database() {
		global $wpdb;
		$header = $this->create( 'header' );
		$tt_id  = (int) get_the_terms( $header, 'wp_theme' )[0]->term_taxonomy_id;
		foreach ( range( 1, 500 ) as $i ) {
			$wpdb->insert(
				$wpdb->posts,
				array(
					'post_type' => 'wp_template',
					'post_name' => "template-$i",
				)
			);
			$wpdb->insert(
				$wpdb->term_relationships,
				array(
					'object_id'        => $wpdb->insert_id,
					'term_taxonomy_id' => $tt_id,
				)
			);
		}
		$last = $this->create( 'the-last-one' );

		$this->assertSame( array( $last ), $this->find( 'the-last-one' ) );
		$this->assertSame( array(), $this->find( 'footer' ) );
	}
}
