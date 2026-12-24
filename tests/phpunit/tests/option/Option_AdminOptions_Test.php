<?php
/**
 * Tests that the admin loads the options that all screens read with one query.
 *
 * @group option
 *
 * @covers ::_wp_prime_admin_options
 * @covers ::_wp_learn_admin_options
 */
class Option_AdminOptions_Test extends WP_UnitTestCase {

	/**
	 * Opens a screen that reads some options, and returns how many queries that takes.
	 *
	 * @param string   $screen  The screen.
	 * @param string[] $options The options that it reads.
	 * @return int The number of queries.
	 */
	private function open( string $screen, array $options ): int {
		remove_all_actions( 'admin_footer' );
		remove_all_actions( 'shutdown' );
		wp_cache_flush();
		set_current_screen( $screen );
		wp_load_alloptions();

		$before = get_num_queries();
		_wp_prime_admin_options();
		array_map( 'get_option', $options );
		$queries = get_num_queries() - $before;

		do_action( 'admin_footer', '' );
		do_action( 'shutdown' );
		return $queries;
	}

	public function set_up() {
		parent::set_up();
		if ( wp_using_ext_object_cache() ) {
			$this->markTestSkipped( 'An object cache keeps all options.' );
		}
		delete_option( 'admin_option_names' );
		foreach ( array( 'shop_color', 'shop_size', 'shop_report' ) as $name ) {
			add_option( $name, "The $name", '', false );
		}
	}

	private const SHARED = array( 'shop_color', 'shop_size', 'shop_missing' );

	/**
	 * Teaches the shared options with two screens.
	 *
	 * @param string[] $more Options that both screens read, too.
	 */
	private function learn( array $more = array() ): void {
		$this->open( 'edit-post', array( ...self::SHARED, ...$more ) );
		$this->open( 'users', array( ...self::SHARED, ...$more, 'shop_report' ) );
	}

	public function test_two_screens_teach_which_options_belong_together(): void {
		$this->assertSame( 4, $this->open( 'edit-post', self::SHARED ), 'It also looks for the names.' );
		$this->assertSame( 3, $this->open( 'edit-post', self::SHARED ), 'The same screen does not count as a second one.' );
		$this->assertSame( 4, $this->open( 'users', array( ...self::SHARED, 'shop_report' ) ) );

		$this->assertSame( 1, $this->open( 'edit-post', self::SHARED ) );
		$this->assertSame( 2, $this->open( 'users', array( ...self::SHARED, 'shop_report' ) ), 'Only one screen reads the report.' );
		$this->assertSame( 1, $this->open( 'plugins', self::SHARED ) );
	}

	public function test_values_are_always_new(): void {
		global $wpdb;
		$this->learn();
		$wpdb->update( $wpdb->options, array( 'option_value' => 'Blue' ), array( 'option_name' => 'shop_color' ) );
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => 'shop_missing',
				'option_value' => 'Found',
			)
		);

		$this->assertSame( 1, $this->open( 'edit-post', self::SHARED ) );
		$this->assertSame( 'Blue', get_option( 'shop_color' ) );
		$this->assertSame( 'Found', get_option( 'shop_missing' ) );
	}

	/**
	 * A lock only helps when its value is not from the start of the request.
	 */
	public function test_leaves_out_locks_and_names_with_a_hash(): void {
		$this->learn( array( 'shop.lock', 'shop_lock_orders', 'shop_blocks', '_transient_shop_' . md5( 'a' ) ) );
		$this->assertSameSets( array( ...self::SHARED, 'shop_blocks' ), get_option( 'admin_option_names' )['names'] );
	}

	public function test_forgets_after_a_week_what_nobody_reads(): void {
		$this->learn();
		$this->open( 'edit-post', array( 'shop_color' ) );
		$this->assertContains( 'shop_size', get_option( 'admin_option_names' )['names'] );

		update_option( 'admin_option_names', array( 'time' => time() - WEEK_IN_SECONDS ) + get_option( 'admin_option_names' ) );
		$this->open( 'edit-post', array( 'shop_color' ) );
		$this->open( 'users', array( 'shop_color' ) );
		$this->assertSame( array( 'shop_color' ), get_option( 'admin_option_names' )['names'] );
	}

	public function test_learns_again_when_there_are_many_new_ones(): void {
		$this->learn();
		$many  = array_map( static fn( $i ) => "forms_$i", range( 1, 41 ) );
		$names = get_option( 'admin_option_names' );
		$this->open( 'plugins', $many );
		$this->assertSame( $names, get_option( 'admin_option_names' ), 'Not right after it learned.' );

		update_option( 'admin_option_names', array( 'time' => time() - HOUR_IN_SECONDS ) + $names );
		$this->open( 'plugins', $many );
		$this->open( 'users', $many );
		$this->assertSameSets( $many, get_option( 'admin_option_names' )['names'] );
	}

	/**
	 * An object cache keeps all options already, so this would only add a request to it.
	 */
	public function test_does_nothing_with_an_object_cache(): void {
		wp_using_ext_object_cache( true );
		$first  = $this->open( 'edit-post', self::SHARED );
		$second = $this->open( 'users', self::SHARED );
		$has    = has_action( 'admin_footer' );
		wp_using_ext_object_cache( false );

		$this->assertSame( array( 3, 3, false ), array( $first, $second, $has ), 'Only the options themselves.' );
		$this->assertFalse( get_option( 'admin_option_names' ) );
	}

	public function test_does_nothing_outside_of_the_admin(): void {
		$this->learn();
		$this->assertSame( 3, $this->open( 'front', self::SHARED ) );
	}
}
