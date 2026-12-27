<?php
/**
 * Tests for the different ways to write a value.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @since 7.3.0
 *
 * @group blocks
 *
 * @covers WP_Written_Value
 */
class Tests_Blocks_wpWrittenValue extends WP_UnitTestCase {

	/**
	 * Loads the code, which most requests do not need.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		WP_Block_Markup::load();
	}

	/**
	 * @dataProvider data_values
	 *
	 * @param string  $old   Value.
	 * @param string  $next   New value.
	 * @param array[] $texts Texts, each with what it becomes, or null if the value is not in it, and the doubt.
	 */
	public function test_finds_a_value_and_keeps_how_it_is_written( string $old, string $next, array $texts ) {
		$value  = WP_Written_Value::parse( $old );
		$next   = WP_Written_Value::parse( $next );
		$actual = array();
		foreach ( $texts as list( $text ) ) {
			$places = $value->find( $text );
			$after  = $text;
			foreach ( array_reverse( $places ) as $place ) {
				$after = substr_replace( $after, $value->convert( $place['written'], $next ), $place['start'], strlen( $place['written'] ) );
			}
			$actual[] = array( $text, $places ? $after : null, $places[0]['doubt'] ?? '' );
		}
		$this->assertSame( $texts, $actual );
	}

	/**
	 * Data provider.
	 *
	 * @return array[] Tests.
	 */
	public static function data_values(): array {
		return array(
			'240 € to 260 €'                        => array(
				'240 €',
				'260 €',
				array(
					array( 'Kosten: 240 €.', 'Kosten: 260 €.', '' ),
					array( '€240 now', '€260 now', '' ),
					array( '240,00 €', '260,00 €', '' ),
					array( '240.00 EUR', '260.00 EUR', '' ),
					array( 'EUR 240', 'EUR 260', '' ),
					array( '€ 240', '€ 260', '' ),
					array( '240€/Monat', '260€/Monat', '' ),
					array( '240,- €', '260,- €', '' ),
					array( 'der 240-Euro-Kurs', 'der 260-Euro-Kurs', '' ),
					array( '240 Euro', '260 Euro', '' ),
					array( '1.240 €', null, '' ),
					array( '2400 €', null, '' ),
					array( '240,50 €', null, '' ),
					array( '240 $', null, '' ),
					array( '240–300 €', '260–300 €', 'range' ),
					array( '200 bis 240 €', '200 bis 260 €', 'range' ),
					array( '240', '260', 'no_unit' ),
					array( 'im Jahr 240 Leute', null, '' ),
					array( 'zweimal 120 €', null, '' ),
					array( "240\u{a0}€", "260\u{a0}€", '' ),
					array( "240\u{202f}€", "260\u{202f}€", '' ),
					array( 'A$240', null, '' ),
					array( '5240 €', null, '' ),
					array( '€240.00 per month', '€260.00 per month', '' ),
					array( 'ab 240 € bis Mai', 'ab 260 € bis Mai', '' ),
					array( '24 0€', null, '' ),
				),
			),
			'240 € to 1.260,50 €'                   => array(
				'240 €',
				'1.260,50 €',
				array(
					array( '240 €', '1.260,50 €', '' ),
					array( '€240', '€1.260,50', '' ),
					array( '240,00 €', '1.260,50 €', '' ),
					array( '240,- €', '1.260,50 €', '' ),
					array( '240.00 €', '1,260.50 €', '' ),
				),
			),
			'1.240 € to 990 €'                      => array(
				'1.240 €',
				'990 €',
				array(
					array( '1.240 €', '990 €', '' ),
					array( '1240 €', '990 €', '' ),
					array( '1 240 €', '990 €', '' ),
					array( '1\'240 €', '990 €', '' ),
					array( '1,240.00 €', '990.00 €', '' ),
					array( '€1,240', '€990', '' ),
					array( '1.240,00 Euro', '990,00 Euro', '' ),
					array( '11.240 €', null, '' ),
				),
			),
			'$49 to $59'                            => array(
				'$49',
				'$59',
				array(
					array( '$49/month', '$59/month', '' ),
					array( '49 dollars', '59 dollars', '' ),
					array( 'US$49', 'US$59', '' ),
					array( '$490', null, '' ),
					array( '$49.00', '$59.00', '' ),
					array( '$49.99', null, '' ),
				),
			),
			'19 % to 21 %'                          => array(
				'19 %',
				'21 %',
				array(
					array( '19 % MwSt.', '21 % MwSt.', '' ),
					array( '19% VAT', '21% VAT', '' ),
					array( '19 Prozent', '21 Prozent', '' ),
					array( '119 %', null, '' ),
					array( '1,19 %', null, '' ),
					array( '19,0 %', '21,0 %', '' ),
				),
			),
			'030 555 0100 to 030 555 0199'          => array(
				'030 555 0100',
				'030 555 0199',
				array(
					array( '030 555 0100', '030 555 0199', '' ),
					array( '+49 30 5550100', '+49 30 5550199', '' ),
					array( '0049 30 555 01 00', '0049 30 555 01 99', '' ),
					array( '+49 (0)30 555 0100', '+49 (0)30 555 0199', '' ),
					array( '(030) 5550100', '(030) 5550199', '' ),
					array( '030/5550100', '030/5550199', '' ),
					array( '030-555-0100', '030-555-0199', '' ),
					array( '0305550100', '0305550199', '' ),
					array( '555 0100', '555 0199', 'no_area_code' ),
					array( '030 555 0100-12', '030 555 0199-12', 'longer_number' ),
					array( '040 555 0100', null, '' ),
					array( '030 555 01001', null, '' ),
					array( '+4930 5550100', '+4930 5550199', '' ),
					array( 'Tel. 030 5550100, Fax 030 5550101', 'Tel. 030 5550199, Fax 030 5550101', '' ),
					array( '+43 30 5550100', '+43 30 5550199', '' ),
					array( 'Mo 030 555 0100 12:00', 'Mo 030 555 0199 12:00', '' ),
				),
			),
			'+49 30 5550100 to +49 40 123456'       => array(
				'+49 30 5550100',
				'+49 40 123456',
				array(
					array( '030 555 0100', '040 123456', '' ),
					array( '+49 30 555 0100', '+49 40 123456', '' ),
					array( '+43 30 5550100', null, '' ),
					array( '555 0100', '040 123456', 'no_area_code' ),
					array( '(030) 555 01 00', '040 123456', '' ),
				),
			),
			'+49 30 5550100 to +43 1 5550100'       => array(
				'+49 30 5550100',
				'+43 1 5550100',
				array(
					array( '030 555 0100', '+43 1 5550100', '' ),
					array( '+49 30 555 0100', '+43 1 5550100', '' ),
				),
			),
			'(212) 555-0100 to (212) 555-0199'      => array(
				'(212) 555-0100',
				'(212) 555-0199',
				array(
					array( '212-555-0100', '212-555-0199', '' ),
					array( '+1 212 555 0100', '+1 212 555 0199', '' ),
					array( '1-212-555-0100', '1-212-555-0199', '' ),
					array( '212.555.0100', '212.555.0199', '' ),
					array( '555-0100', '555-0199', 'no_area_code' ),
					array( '(212) 555-0100', '(212) 555-0199', '' ),
					array( '312 555 0100', null, '' ),
				),
			),
			'18 Uhr to 19:30 Uhr'                   => array(
				'18 Uhr',
				'19:30 Uhr',
				array(
					array( 'bis 18 Uhr', 'bis 19:30 Uhr', '' ),
					array( '18:00 Uhr', '19:30 Uhr', '' ),
					array( '18.00 Uhr', '19.30 Uhr', '' ),
					array( '9–18 Uhr', '9–19:30 Uhr', 'range' ),
					array( '9:00–18:00', '9:00–19:30', 'range' ),
					array( '6 pm', '7:30 pm', '' ),
					array( '6:00 PM', '7:30 PM', '' ),
					array( '9 am – 6 pm', '9 am – 7:30 pm', 'range' ),
					array( '18 Leute', null, '' ),
					array( '18:00', '19:30', '' ),
					array( '118 Uhr', null, '' ),
					array( '2026-01-01T18:00:00', null, '' ),
					array( '6 p.m.', '7:30 p.m.', '' ),
					array( '18:30', null, '' ),
					array( 'am 18.12.', null, '' ),
					array( '18.00 €', null, '' ),
				),
			),
			'9–17 Uhr to 10–18:30 Uhr'              => array(
				'9–17 Uhr',
				'10–18:30 Uhr',
				array(
					array( '9–17 Uhr', '10–18:30 Uhr', '' ),
					array( '9 – 17 Uhr', '10 – 18:30 Uhr', '' ),
					array( '9 bis 17 Uhr', '10 bis 18:30 Uhr', '' ),
					array( '09:00–17:00', '10:00–18:30', '' ),
					array( 'von 9:00 bis 17:00 Uhr', 'von 10:00 bis 18:30 Uhr', '' ),
					array( '9 am – 5 pm', '10 am – 6:30 pm', '' ),
					array( '9am-5pm', '10am-6:30pm', '' ),
					array( '9.00 - 17.00 Uhr', '10.00 - 18.30 Uhr', '' ),
					array( '9–5 pm', '10–6:30 pm', '' ),
					array( '9–18 Uhr', null, '' ),
				),
			),
			'2 pm to 3 pm'                          => array(
				'2 pm',
				'3 pm',
				array(
					array( '2 pm', '3 pm', '' ),
					array( '2–5 pm', '3–5 pm', 'range' ),
					array( '14–17 Uhr', '15–17 Uhr', 'range' ),
					array( '2 pm – 5 pm', '3 pm – 5 pm', 'range' ),
					array( '2:00–5:00 pm', '3:00–5:00 pm', 'range' ),
				),
			),
			'2 pm to 11 am'                         => array(
				'2 pm',
				'11 am',
				array(
					array( '2–5 pm', '11–5 pm', 'range' ),
					array( '2–5 p.m.', '11–5 p.m.', 'range' ),
				),
			),
			'5 pm to 6 pm'                          => array(
				'5 pm',
				'6 pm',
				array(
					array( '9–5 pm', '9–6 pm', 'range' ),
					array( '2–5 pm', '2–6 pm', 'range' ),
					array( '9 am–5 pm', '9 am–6 pm', 'range' ),
					array( '9–17 Uhr', '9–18 Uhr', 'range' ),
					array( '09:00–17:00', '09:00–18:00', 'range' ),
				),
			),
			'info@example.com to hello@example.com' => array(
				'info@example.com',
				'hello@example.com',
				array(
					array( 'Mail INFO@example.com.', 'Mail hello@example.com.', '' ),
					array( 'info@example.com.au', null, '' ),
					array( 'xinfo@example.com', null, '' ),
				),
			),
			'Studio Nord to Studio Süd'             => array(
				'Studio Nord',
				'Studio Süd',
				array(
					array( 'das Studio Nord ist', 'das Studio Süd ist', '' ),
					array( "Studio\u{a0}Nord", 'Studio Süd', '' ),
					array( 'STUDIO NORD', 'Studio Süd', 'case' ),
					array( 'Studio Norden', null, '' ),
					array( '„Studio Nord“', '„Studio Süd“', '' ),
				),
			),
		);
	}

	/**
	 * @dataProvider data_links
	 *
	 * @param string      $old      Value.
	 * @param string      $next      New value.
	 * @param string      $url      Address of a link.
	 * @param string|null $expected The new address, or null if the link does not lead to the value.
	 */
	public function test_links( string $old, string $next, string $url, ?string $expected ) {
		$value = WP_Written_Value::parse( $old );
		$this->assertSame( null !== $expected, $value->is_link( $url ) );
		if ( null !== $expected ) {
			$this->assertSame( $expected, $value->convert_link( $url, WP_Written_Value::parse( $next ) ) );
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array[] Tests.
	 */
	public static function data_links(): array {
		return array(
			array( '030 555 0100', '030 555 0199', 'tel:+49305550100', 'tel:+49305550199' ),
			array( '030 555 0100', '030 555 0199', 'tel:0305550100', 'tel:0305550199' ),
			array( '030 555 0100', '030 555 0199', 'tel:+49-30-5550100', 'tel:+49305550199' ),
			array( '030 555 0100', '0171 1234567', 'tel:+49305550100', 'tel:+491711234567' ),
			array( '+49 30 5550100', '+49 30 5550199', 'https://wa.me/49305550100?text=Hi', 'https://wa.me/49305550199?text=Hi' ),
			array( '030 555 0100', '030 555 0199', 'tel:+49305550101', null ),
			array( 'info@a.de', 'x@a.de', 'mailto:info@a.de?subject=Hi', 'mailto:x@a.de?subject=Hi' ),
			array( 'info@a.de', 'x%40a.de?bcc=y@b.de', 'mailto:info@a.de', 'mailto:x%2540a.de%3Fbcc%3Dy@b.de' ),
			array( 'info@a.de', 'x@a.de', 'https://a.de', null ),
		);
	}
}
