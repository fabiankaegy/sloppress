import { describe, expect, it } from 'vitest';
import { readJson } from '../requests';

describe( 'readJson', () => {
	it( 'returns what the action returned', () => {
		expect( readJson( '{"success":true,"data":{"id":1}}' ) ).toEqual( {
			id: 1,
		} );
	} );

	it.each( [
		[ '{"success":false,"data":"Too large"}', 'Too large' ],
		[ '{"success":false,"data":{"message":"No space"}}', 'No space' ],
		[ '{"success":false,"data":[{"message":"No post"}]}', 'No post' ],
		[
			'{"success":false,"data":{"message":{"error":"No editor"}}}',
			'No editor',
		],
		[ '<b>Fatal error</b>', 'The server could not do that' ],
	] )( 'finds the error in %s', ( text, message ) => {
		expect( () => readJson( text ) ).toThrow( message );
	} );
} );
