import { describe, expect, it } from 'vitest';
import { getShortTime } from '../time';

describe( 'getShortTime', () => {
	const now = Date.UTC( 2026, 11, 25, 12 ) / 1000;

	it.each( [
		[ 20, 'now' ],
		[ 130, '2 min' ],
		[ 3 * 3600 + 5, '3 hr' ],
		[ 2 * 86400, '2 days' ],
		[ 10 * 86400, 'Dec 15' ],
		[ 400 * 86400, 'Nov 20, 2025' ],
	] )( 'says when something was %d seconds ago', ( seconds, text ) => {
		document.documentElement.lang = 'en-US';
		expect( getShortTime( now - seconds, now ) ).toBe( text );
	} );

	it( 'works with a language that only WordPress knows', () => {
		document.documentElement.lang = 'de-DE-formal';
		expect( getShortTime( now - 7200, now ) ).toBe( '2 Std.' );
	} );
} );
