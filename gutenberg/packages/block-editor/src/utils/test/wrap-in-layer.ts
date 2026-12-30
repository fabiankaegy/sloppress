import { describe, expect, it } from 'vitest';
import wrapInLayer from '../transform-styles/wrap-in-layer';
import transformStyles from '../transform-styles';

describe( 'wrapInLayer', () => {
	it( 'leaves CSS without a layer, and a layer without CSS, alone', () => {
		expect( wrapInLayer( '.a{}' ) ).toBe( '.a{}' );
		expect( wrapInLayer( ' ', 'blocks' ) ).toBe( ' ' );
	} );

	it( 'takes `!important` away from the margins of a layout only in the layer of the supports', () => {
		const css = 'margin-left: auto !important;display: none !important';
		expect( wrapInLayer( css, 'utilities.wp' ) ).toBe(
			'@layer utilities.wp {\nmargin-left: auto;display: none !important\n}'
		);
		expect( wrapInLayer( css, 'blocks.wp' ) ).toContain( css );
	} );
} );

describe( 'transformStyles with a layer', () => {
	it( 'puts the scoped rules into the layer', () => {
		expect(
			transformStyles(
				[ { css: 'a{color:red}', layer: 'blocks' }, { css: 'b{}' } ],
				'.editor'
			)
		).toEqual( [
			expect.stringMatching(
				/^@layer blocks \{\n\.editor a\{color:red\}\n\}$/
			),
			'.editor b{}',
		] );
	} );
} );
