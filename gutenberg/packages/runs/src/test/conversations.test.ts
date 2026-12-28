import { describe, expect, it } from 'vitest';
import { createItems } from '../conversations';
import type { RunEvent } from '../types';
import turn from './fixtures/turn.json';

const events = turn.events as RunEvent[];

describe( 'createItems', () => {
	// PHPUnit reads the same file.
	it( 'makes the same items as PHP', () => {
		expect( createItems().add( ...events ) ).toEqual( turn.items );
	} );

	it( 'goes on from what was loaded, without a gap or a repeat', () => {
		for ( let known = 0; known <= events.length; known++ ) {
			const loaded = createItems().add( ...events.slice( 0, known ) );
			const items = createItems( loaded );
			let all = items.get();
			for ( const event of events.slice( known ) ) {
				all = items.add( event );
			}
			// Only the place of a text that ended elsewhere can be another one.
			expect( all ).toHaveLength( turn.items.length );
			expect( all ).toEqual( expect.arrayContaining( turn.items ) );
		}
	} );

	it( 'keeps what did not change', () => {
		const items = createItems();
		const before = items.add( ...events.slice( 0, 6 ) );
		const after = items.add( ...events.slice( 6, 8 ) );
		expect( after[ 0 ] ).toBe( before[ 0 ] );
		expect( after[ 1 ] ).toBe( before[ 1 ] );
	} );

	it( 'takes the whole text at the end in place of its pieces', () => {
		const part = 'agent/model-1';
		const text = ( seq: number, data: object ): RunEvent => ( {
			seq,
			time: seq,
			part,
			type: 'text',
			data,
		} );
		const items = createItems();
		items.add( text( 1, { text: 'One ' } ), text( 2, { text: 'two ' } ) );
		expect(
			items.add( text( 4, { text: 'One two three', from: 1 } ) )
		).toEqual( [ { type: 'text', id: part, text: 'One two three' } ] );
	} );
} );
