<?php

use WordPress\React\JS\DateObj;
use WordPress\React\JS\Intl;
use WordPress\React\JS\Intl\DateTimeFormatProto;
use WordPress\React\JS\Intl\Data;
use WordPress\React\JS\Intl\English;
use WordPress\React\JS\Intl\Tag;
use WordPress\React\JS\Obj;
use WordPress\React\Page;

/**
 * Tests what `Intl` does in WordPress. `tests/react/language/intl.mjs` compares it with Node.js.
 *
 * @package WordPress
 * @subpackage React
 *
 * @group react
 *
 * @requires PHP 8.4
 * @requires extension intl
 */
class Tests_React_Intl extends WP_UnitTestCase {

	public function tear_down() {
		parent::tear_down();
		Page::init();
	}

	private function format( array $options, ?string $locale = 'en-US' ): string {
		return DateTimeFormatProto::toText( new DateObj( 1709629629045 ), $locale, new Obj( $options ), 'any', 'date' );
	}

	/**
	 * @covers WordPress\React\Page::init
	 */
	public function test_uses_the_language_and_the_time_zone_of_the_site() {
		update_option( 'timezone_string', 'Asia/Tokyo' );
		add_filter( 'locale', static fn () => 'de_DE_formal' );
		Page::init();
		$this->assertSame( 'de-DE', Intl::locale() );
		$this->assertSame( '5. März 2024', $this->format( array( 'dateStyle' => 'long' ), null ) );
		$this->assertSame( '18:07', $this->format( array( 'timeStyle' => 'short' ), null ) );
	}

	/**
	 * Before PHP 8.5, `Intl` finds the script and region itself, in what ICU has for all languages.
	 *
	 * @dataProvider data_likely
	 *
	 * @covers WordPress\React\JS\Intl\Tag::maximize
	 */
	public function test_knows_the_script_and_region_of_a_language( string $tag, string $expected ) {
		$tag = Tag::from( $tag );
		$tag->maximize();
		$this->assertSame( $expected, (string) $tag );
	}

	public static function data_likely(): array {
		return array(
			array( 'de', 'de-Latn-DE' ),
			array( 'nb', 'nb-Latn-NO' ),
			array( 'sr', 'sr-Cyrl-RS' ),
			array( 'zh-TW', 'zh-Hant-TW' ),
		);
	}

	/**
	 * What is between a weekday and a time depends on the version of ICU. This is the text of browsers.
	 *
	 * @covers WordPress\React\JS\Intl\English
	 */
	public function test_english_weekday_and_time_without_the_extension() {
		$this->assertSame( 'EEE h a', English::pattern( array( 'weekday' => 'short', 'hour' => 'numeric' ), null ) );
		$this->assertSame( 'EEEE h a', English::pattern( array( 'weekday' => 'long', 'hour' => 'numeric' ), null ) );
	}

	/**
	 * Without the intl extension, the text has to be the same as in the browser too.
	 *
	 * @dataProvider data_english
	 *
	 * @covers WordPress\React\JS\Intl\English
	 */
	public function test_english_without_the_extension( array $options ) {
		$cycle  = $options['hourCycle'] ?? null;
		$fields = array_diff_key( $options, array( 'hourCycle' => true ) );
		$is_own = ! isset( $options['dateStyle'] ) && ! isset( $options['timeStyle'] );
		$tokens = new ReflectionMethod( DateTimeFormatProto::class, 'tokens' );
		$text   = $is_own ? English::pattern( $fields, $cycle ) : English::stylePattern( $options['dateStyle'] ?? null, $options['timeStyle'] ?? null, $cycle );
		$zone   = new DateTimeZone( 'America/New_York' );
		$this->assertSame(
			$this->format( $options + array( 'timeZone' => 'America/New_York' ) ),
			English::formatter( $tokens->invoke( null, $text ), $zone )->format( 1709629629045 / 1000 )
		);
	}

	public static function data_english(): array {
		$cases = array();
		foreach ( array( 'full', 'long', 'medium', 'short' ) as $date ) {
			$cases[] = array( 'dateStyle' => $date );
			foreach ( array( 'medium', 'short' ) as $time ) {
				$cases[] = array( 'dateStyle' => $date, 'timeStyle' => $time );
				$cases[] = array( 'dateStyle' => $date, 'timeStyle' => $time, 'hourCycle' => 'h23' );
			}
		}
		foreach ( array( 'numeric', '2-digit', 'short', 'long' ) as $month ) {
			$cases[] = array( 'month' => $month );
			$cases[] = array( 'month' => $month, 'day' => 'numeric' );
			$cases[] = array( 'month' => $month, 'year' => 'numeric' );
			$cases[] = array( 'month' => $month, 'day' => 'numeric', 'year' => 'numeric' );
			$cases[] = array( 'weekday' => 'short', 'month' => $month, 'day' => 'numeric' );
			$cases[] = array( 'month' => $month, 'day' => 'numeric', 'hour' => 'numeric', 'minute' => '2-digit' );
		}
		$cases[] = array( 'weekday' => 'long' );
		$cases[] = array( 'year' => 'numeric' );
		$cases[] = array( 'hour' => 'numeric' );
		$cases[] = array( 'hour' => '2-digit', 'minute' => '2-digit' );
		$cases[] = array( 'hour' => '2-digit', 'minute' => '2-digit', 'second' => '2-digit', 'hourCycle' => 'h23' );
		foreach ( array( 'short', 'long' ) as $width ) {
			$cases[] = array(
				'weekday' => $width,
				'month'   => $width,
				'day'     => 'numeric',
				'year'    => 'numeric',
				'hour'    => 'numeric',
				'minute'  => '2-digit',
			);
		}
		$names   = array_map( static fn ( array $options ): string => http_build_query( $options, '', ', ' ), $cases );
		return array_combine( $names, array_map( static fn ( array $options ): array => array( $options ), $cases ) );
	}

	/**
	 * @covers WordPress\React\JS\Intl\Data::get
	 */
	public function test_languages_inherit_data() {
		$this->assertSame( Data::get( 'es_419', 'ICUDATA', 'NumberElements', 'latn', 'symbols', 'decimal' ), Data::get( 'es_MX', 'ICUDATA', 'NumberElements', 'latn', 'symbols', 'decimal' ) );
		$this->assertNull( Data::get( 'de', 'ICUDATA', 'nothing', 'here' ) );
	}
}
