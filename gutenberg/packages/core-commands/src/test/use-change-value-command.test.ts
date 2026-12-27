import { describe, expect, it } from 'vitest';
import { isValue } from '../use-change-value-command';

describe( 'isValue', () => {
	it.each( [
		'240 €',
		'€240',
		'240,00 EUR',
		'$12.50',
		'10–22 Uhr',
		'9 am – 5 pm',
		'030 555 0142',
		'+49 (30) 5550142',
		'mail@example.org',
	] )( 'knows that “%s” is one', ( text ) => {
		expect( isValue( text ) ).toBe( true );
	} );

	it.each( [ 'Prices', 'Course 2', 'Twenty Twenty-Five', '2026', '404' ] )(
		'leaves “%s” to the search',
		( text ) => {
			expect( isValue( text ) ).toBe( false );
		}
	);
} );
