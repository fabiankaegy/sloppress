/** What counts as a difference between the site and the editor, and what does not. */

import assert from 'node:assert/strict';
import test from 'node:test';
import { compareItems } from '../../tools/slopfork/storybook/preview/compare.mjs';

const STYLES = { color: 'black', fontSize: '16px', textWrapStyle: 'pretty' };
const text = ( content, y, { x = 0, width = 100, height = 20, lines = [], ...styles } = {} ) => ( { text: content, x, y, width, height, lines, styles: { ...STYLES, ...styles } } );
const image = ( y, { x = 0, width = 100, height = 100 } = {} ) => ( { text: '<img>', x, y, width, height } );
const causes = ( ...sides ) => compareItems( ...sides ).map( ( { cause, texts } ) => `${ cause } (${ texts.join( ', ' ) })` );

test( 'the same on both sides', () => {
	assert.deepEqual( causes( [ text( 'One', 0 ), image( 20 ) ], [ text( 'One', 0.6 ), image( 20 ) ] ), [] );
} );

test( 'the same cause in several places is one difference', () => {
	assert.deepEqual( causes( [ text( 'One', 0 ), text( 'Two', 20 ) ], [ text( 'One', 0, { color: 'red' } ), text( 'Two', 20, { color: 'red' } ) ] ), [ '`color` is black on the site and red in the editor (One, Two)' ] );
} );

test( 'what moves because of something before it does not count', () => {
	const site = [ text( 'One', 0, { lines: [ 'at the' ], height: 40 } ), text( 'Two', 40 ), image( 60 ) ];
	const editor = [ text( 'One', 0, { lines: [ 'at the end', 'of' ], height: 60, textWrapStyle: 'auto' } ), text( 'Two', 60 ), image( 80 ) ];
	assert.deepEqual( causes( site, editor ), [ '`text-wrap: pretty` is missing in the editor (One)' ] );
} );

test( 'another gap in a list is one difference', () => {
	assert.deepEqual( causes( [ text( 'One', 0 ), text( 'Two', 30 ), text( 'Three', 60 ), text( 'Four', 90 ) ], [ text( 'One', 0 ), text( 'Two', 34 ), text( 'Three', 68 ), text( 'Four', 102 ) ] ), [ '4px lower in the editor (Two)' ] );
} );

test( 'what is only on one side', () => {
	assert.deepEqual( causes( [ text( 'One', 0 ), text( '+', 20 ), text( 'Two', 40 ) ], [ text( 'One', 0 ), text( 'Two', 20 ) ] ), [ 'Only on the site: + (+)' ] );
} );

test( 'the order in the code does not matter', () => {
	assert.deepEqual( causes( [ image( 0 ), text( 'One', 0, { x: 200 } ) ], [ text( 'One', 0, { x: 200 } ), image( 0 ) ] ), [] );
} );

test( 'another color does not explain another place, but another font size does', () => {
	assert.deepEqual( causes( [ text( 'One', 0 ) ], [ text( 'One', 0, { x: 20, color: 'red' } ) ] ), [ '`color` is black on the site and red in the editor (One)', '20px more to the right in the editor (One)' ] );
	assert.deepEqual( causes( [ text( 'One', 0 ) ], [ text( 'One', 0, { x: 20, fontSize: '20px' } ) ] ), [ '`font-size` is 16px on the site and 20px in the editor (One)' ] );
} );
