import { describe, expect, it } from 'vitest';
import { create } from '@wordpress/rich-text';
import { getSelectedValue } from '../change-value-format';

const select = ( text: string, start: number, end: number ) =>
	getSelectedValue( { ...create( { text } ), start, end } );

describe( 'getSelectedValue', () => {
	it( 'returns the selected text', () => {
		expect( select( 'It costs 240 € now', 8, 15 ) ).toBe( '240 €' );
	} );

	it( 'returns nothing without a selection', () => {
		expect( select( 'It costs 240 € now', 8, 8 ) ).toBe( '' );
	} );

	it( 'returns nothing for several lines, an image, or a long text', () => {
		expect( select( '240 €\nnow', 0, 9 ) ).toBe( '' );
		expect( select( '240 \uFFFC', 0, 5 ) ).toBe( '' );
		expect( select( 'a'.repeat( 201 ), 0, 201 ) ).toBe( '' );
	} );
} );
