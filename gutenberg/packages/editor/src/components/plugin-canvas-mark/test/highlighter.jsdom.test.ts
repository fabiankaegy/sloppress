import { describe, expect, it } from 'vitest';
import { moveRange } from '../highlighter';

const text = 'One two three.';
const two = { start: 4, end: 7 };

/**
 * Returns the text of the range after an edit.
 *
 * @param newText The text after the edit.
 * @return The text that is still marked.
 */
function getMarked( newText: string ) {
	const { start, end } = moveRange( two, text, newText );
	return newText.slice( start, Math.max( start, end ) );
}

describe( 'moveRange', () => {
	it.each( [
		[ 'before it', 'Zero. One two three.', 'two' ],
		[ 'after it', 'One two and three.', 'two' ],
		[ 'at its start', 'One and two three.', 'two' ],
		[ 'at its end', 'One twoo three.', 'two' ],
		[ 'inside it', 'One t-wo three.', 't-wo' ],
	] )( 'follows the text when somebody writes %s', ( _, newText, marked ) => {
		expect( getMarked( newText ) ).toBe( marked );
	} );

	it( 'is empty when the text is gone', () => {
		expect( getMarked( 'One  three.' ) ).toBe( '' );
		expect( getMarked( '' ) ).toBe( '' );
	} );

	it( 'stays empty when other text is added later', () => {
		const empty = moveRange( two, text, 'One  three.' );
		const { start, end } = moveRange( empty, 'One  three.', text );
		expect( start ).toBeGreaterThanOrEqual( end );
	} );
} );
