import { describe, expect, it } from 'vitest';
import { getHue, getInitials } from '../tile';

describe( 'getInitials', () => {
	it.each( [
		[ 'WordPress', 'WO' ],
		[ 'Blogger', 'BL' ],
		[ 'RSS feeds', 'RF' ],
		[ '(old) Categories & Tags', 'OC' ],
		[ 'éclair', 'ÉC' ],
		[ '…', '' ],
	] )( 'has two letters for %s', ( name, expected ) => {
		expect( getInitials( name ) ).toBe( expected );
	} );
} );

describe( 'getHue', () => {
	it( 'is always the same for a name', () => {
		expect( getHue( 'Tumblr' ) ).toBe( getHue( 'Tumblr' ) );
		expect( getHue( 'Tumblr' ) ).not.toBe( getHue( 'Blogger' ) );
		expect( getHue( 'A very long name 🎉'.repeat( 9 ) ) ).toBeLessThan(
			360
		);
		expect( getHue( '' ) ).toBe( 0 );
	} );
} );
