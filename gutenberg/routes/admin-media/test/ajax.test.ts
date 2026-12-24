import { describe, expect, it } from 'vitest';
import { readAnswer } from '../ajax';

describe( 'readAnswer', () => {
	it( 'returns what the action returned', () => {
		expect( readAnswer( '{"success":true,"data":{"id":1}}' ) ).toEqual( {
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
		[ '-1', 'Something went wrong' ],
		[ '<b>Fatal error</b>', 'Something went wrong' ],
	] )( 'finds the error in %s', ( text, message ) => {
		expect( () => readAnswer( text ) ).toThrow( message );
	} );
} );
