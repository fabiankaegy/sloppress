import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import '../store';
import { RichTextData } from '../create';
import { registerFormatType } from '../register-format-type';
import { unregisterFormatType } from '../unregister-format-type';

describe( 'toPlainText', () => {
	beforeEach( () => {
		for ( const tagName of [ 'data', 'math' ] ) {
			registerFormatType( `test/${ tagName }`, {
				title: tagName,
				tagName,
				className: null,
				contentEditable: false,
				edit() {},
			} );
		}
	} );

	afterEach( () => {
		unregisterFormatType( 'test/data' );
		unregisterFormatType( 'test/math' );
	} );

	it.each( [
		[ '<em>a</em> b', 'a b' ],
		[
			'By <data>Tom &amp; Jo</data>, <data>today</data>',
			'By Tom & Jo, today',
		],
		[ 'a <math><mi>x</mi></math>b', 'a b' ],
		[ 'a <img src="x">b', 'a b' ],
	] )( 'returns the text of %s', ( html, expected ) => {
		expect( RichTextData.fromHTMLString( html ).toPlainText() ).toBe(
			expected
		);
	} );
} );
