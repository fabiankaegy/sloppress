<?php

use WordPress\React\Api\Date;
use WordPress\React\JS\DateObj;
use WordPress\React\Modules;
use WordPress\React\Page;

/**
 * Tests the modules that compiled code can import.
 *
 * @package WordPress
 * @subpackage React
 *
 * @group react
 */
class Tests_React_Modules extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wp_scripts'] = null;
	}

	public function tear_down() {
		$GLOBALS['wp_scripts'] = null;
		parent::tear_down();
		Page::init();
	}

	/**
	 * PHP cannot declare the class of a file twice, so the second component has to get the same error.
	 *
	 * @covers WordPress\React\Modules::load
	 */
	public function test_a_file_that_fails_can_be_loaded_again() {
		for ( $count = 0; $count < 2; $count++ ) {
			try {
				Modules::load( DIR_TESTDATA . '/react/fails.php' );
				$this->fail( 'There is no error.' );
			} catch ( RuntimeException $error ) {
				$this->assertSame( 'Cannot start.', $error->getMessage() );
			}
		}
	}

	/**
	 * @covers WordPress\React\Api\Date
	 */
	public function test_dates_have_the_time_zone_and_the_language_of_the_site() {
		update_option( 'timezone_string', 'Asia/Tokyo' );
		update_option( 'date_format', 'j. F Y' );
		Page::init();
		$locale                            = $GLOBALS['wp_locale'];
		$GLOBALS['wp_locale']              = clone $locale;
		$GLOBALS['wp_locale']->weekday[2]  = 'Dienstag';
		$GLOBALS['wp_locale']->month['03'] = 'März';
		wp_scripts();
		$GLOBALS['wp_locale'] = $locale;

		$time = new DateObj( 1709629629045 );
		$this->assertSame( 'Dienstag, 5. März 2024, 18:07', Date::dateI18n( null, 'l, j. F Y, H:i', $time ) );
		$this->assertSame( 'Tuesday, 5. March 2024, 18:07', Date::date( null, 'l, j. F Y, H:i', $time ) );
		$this->assertSame( '09:07', Date::gmdate( null, 'H:i', $time ) );
		$this->assertSame( 'j. F Y', Date::getSettings()->get( 'formats' )->get( 'date' ) );
	}

	/**
	 * @covers WordPress\React\Api\Date
	 */
	public function test_dates_use_the_offset_of_the_site() {
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 5.5 );
		Page::init();
		$this->assertSame( '14:37 +05:30', Date::dateI18n( null, 'H:i P', new DateObj( 1709629629045 ) ) );
	}

	/**
	 * @covers WordPress\React\Api\HtmlEntities
	 */
	public function test_entities_are_decoded_without_a_document() {
		$decode = static fn ( $html ) => ( Modules::get( '@wordpress/html-entities' )->get( 'decodeEntities' )->call )( null, $html );
		$this->assertSame( 'Tea & <em>coffee</em> – “now” & AT&T', $decode( 'Tea &amp; <em>coffee</em> &#8211; &ldquo;now&#x201D; & AT&T' ) );
		$this->assertSame( 'Tea', $decode( 'Tea' ) );
		$this->assertNull( $decode( null ) );
	}

	/**
	 * Components can call these with values that PHP would refuse.
	 *
	 * @covers WordPress\React\Api\I18n
	 */
	public function test_translations_accept_what_the_browser_does() {
		$i18n = Modules::get( '@wordpress/i18n' );
		$call = static fn ( string $name, ...$arguments ) => ( $i18n->get( $name )->call )( null, ...$arguments );
		$this->assertNull( WordPress\React\JS\Interop::toPhp( $call( '__', null ) ) );
		$this->assertSame( 'Close', $call( '__', 'Close' ) );
		$this->assertSame( 'star', $call( '_n', 'star', 'stars', 1 ) );
		$this->assertSame( 'star', $call( '_n', 'star', 'stars', '1' ) );
		foreach ( array( null, 0, 1.5, '3', 'many' ) as $count ) {
			$this->assertSame( 'stars', $call( '_n', 'star', 'stars', $count ) );
			$this->assertSame( 'stars', $call( '_nx', 'star', 'stars', $count, 'sky' ) );
		}
	}
}
