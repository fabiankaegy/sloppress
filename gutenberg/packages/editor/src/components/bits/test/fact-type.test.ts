import { afterEach, describe, expect, it } from 'vitest';
import { getSettings, setSettings } from '@wordpress/date';
import { detectFact } from '../fact-type';

describe( 'detectFact', () => {
	const settings = getSettings();
	afterEach( () => setSettings( settings ) );

	it.each( [
		[ 'https://example.com/tickets', 'url', 'https://example.com/tickets' ],
		[ ' www.example.com ', 'url', 'https://www.example.com' ],
		[ 'mailto:info@example.com', 'url', 'mailto:info@example.com' ],
		[ '2027-03-20', 'date', '2027-03-20' ],
		[ 'March 20, 2027', 'date', '2027-03-20' ],
		[ '20 Mar 2027', 'date', '2027-03-20' ],
		[ '20.3.2027', 'date', '2027-03-20' ],
		[ '3/4/2027', 'date', '2027-03-04' ],
		[ '2027-02-30', 'string', '2027-02-30' ],
		[ 'Since March 20, 2027', 'string', 'Since March 20, 2027' ],
		[ 'See https://example.com', 'string', 'See https://example.com' ],
		[ '555-0100', 'string', '555-0100' ],
		[ '2027', 'string', '2027' ],
		[ '€14', 'string', '€14' ],
	] )( 'reads %j as %s', ( text, type, value ) => {
		expect( detectFact( text ) ).toEqual( { type, value } );
	} );

	it( 'reads the months and the order of the site', () => {
		setSettings( {
			...settings,
			l10n: {
				...settings.l10n,
				months: ( settings.l10n.months as string[] ).map( ( name ) =>
					name === 'March' ? 'März' : name
				),
			},
			formats: { ...settings.formats, date: 'j. F Y' },
		} );
		expect( detectFact( '20. März 2027' ).value ).toBe( '2027-03-20' );
		expect( detectFact( '3/4/2027' ).value ).toBe( '2027-04-03' );
	} );
} );
