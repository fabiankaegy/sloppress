import { describe, expect, it } from 'vitest';
import { RequestError } from '../requests';

describe( 'RequestError', () => {
	it.each( [
		[ 'Too large', 'Too large' ],
		[ 'You &amp; <strong>me</strong>', 'You & me' ],
	] )( 'has the text of %s', ( message, text ) => {
		expect( new RequestError( message ).message ).toBe( text );
	} );
} );
