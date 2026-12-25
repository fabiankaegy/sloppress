import { act, renderHook } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { showMessage, useMessages } from '../messages';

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
