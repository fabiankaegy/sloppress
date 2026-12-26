import { act, renderHook } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { removeTopic, showMessage, useMessages } from '../messages';

describe( 'showMessage', () => {
	it( 'replaces only the last message about the same topic', () => {
		const { result } = renderHook( () => useMessages() );
		act( () => {
			showMessage( 'Comment approved.' );
			showMessage( { content: 'Not saved.', topic: 'form' } );
			showMessage( 'Plugin activated.' );
			showMessage( { content: 'Book updated.', topic: 'form' } );
		} );
		expect( result.current.map( ( { content } ) => content ) ).toEqual( [
			'Comment approved.',
			'Plugin activated.',
			'Book updated.',
		] );
	} );
} );

describe( 'removeTopic', () => {
	it( 'removes what is wrong by now, and nothing else', () => {
		const { result } = renderHook( () => useMessages() );
		const count = result.current.length;
		act( () => {
			showMessage( 'Post moved to the trash.' );
			showMessage( { content: 'It is off.', topic: 'switch' } );
			removeTopic( undefined );
		} );
		expect( result.current ).toHaveLength( count + 2 );
		act( () => void removeTopic( 'switch' ) );
		expect( result.current ).toHaveLength( count + 1 );
	} );
} );
