import { describe, expect, it } from 'vitest';
import { getRelativeDateText } from '../relative-date';

const toSeconds = ( date: string ) => Date.parse( date ) / 1000;

function getText( date: string, now: string, locale = 'en-US', offset = 0 ) {
	return getRelativeDateText(
		// Rendered long before, so that every text is new.
		{ date, now: toSeconds( '2000-01-01T00:00:00Z' ), offset },
		toSeconds( now ),
		locale
	);
}

describe( 'getRelativeDateText', () => {
	it.each( [
		[ '2026-03-01T12:00:00+00:00', '1 second ago' ],
		[ '2026-03-01T11:59:20+00:00', '40 seconds ago' ],
		[ '2026-03-01T13:55:00+02:00', '5 minutes ago' ],
		[ '2026-03-01T10:20:00+00:00', '2 hours ago' ],
		[ '2026-02-27T12:00:00+00:00', '2 days ago' ],
		[ '2026-02-15T12:00:00+00:00', '2 weeks ago' ],
		[ '2025-12-01T12:00:00+00:00', '3 months ago' ],
		[ '2024-03-01T12:00:00+00:00', '2 years ago' ],
		[ '2026-03-04T12:00:00+00:00', 'in 3 days' ],
	] )( 'steps like the server: %s', ( date, expected ) => {
		expect( getText( date, '2026-03-01T12:00:00Z' ) ).toBe( expected );
	} );

	it( 'compares a day with the day of the site', () => {
		const now = '2026-03-01T23:30:00Z';
		expect( getText( '2026-03-02', now ) ).toBe( 'in 1 day' );
		expect( getText( '2026-03-02', now, 'en-US', 3600 ) ).toBe( 'today' );
	} );

	it( 'uses the language of the page', () => {
		const args = [
			'2026-02-26T12:00:00Z',
			'2026-03-01T12:00:00Z',
		] as const;
		expect( getText( ...args, 'de-DE' ) ).toBe( 'vor 3 Tagen' );
		expect( getText( ...args, 'xx-XX' ) ).toBeUndefined();
		expect( getText( ...args, '' ) ).toBeUndefined();
	} );

	it( 'keeps the text of the server until it is out of date', () => {
		const date = {
			date: '2026-03-01T12:00:00+00:00',
			now: toSeconds( '2026-03-01T12:05:00Z' ),
			offset: 0,
		};
		const { now } = date;
		expect( getRelativeDateText( date, now + 20, 'en' ) ).toBeUndefined();
		expect( getRelativeDateText( date, now + 60, 'en' ) ).toBe(
			'6 minutes ago'
		);
	} );
} );
