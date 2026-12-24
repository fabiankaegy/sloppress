import { describe, expect, it } from 'vitest';
import { escapeText, getPlainText, sanitizeInlineHTML } from '../html';

describe( 'sanitizeInlineHTML', () => {
	it.each( [
		[ 'Tom &amp; Jo', 'Tom &amp; Jo' ],
		[ '<em class="a">a</em>', '<em>a</em>' ],
		[ '<a href="javascript:alert(1)" onclick="x">a</a>', '<a>a</a>' ],
		[ '<img src="x" onerror="alert(1)">a', 'a' ],
		[ '<script>alert(1)</script>a', 'a' ],
		[ '<p><div><strong>a</strong></div></p>', '<strong>a</strong>' ],
		[ '<svg><a href="x">a</a></svg>', '<a>a</a>' ],
	] )( 'makes %s safe', ( html, expected ) => {
		expect( sanitizeInlineHTML( html ) ).toBe( expected );
	} );
} );

describe( 'getPlainText', () => {
	it( 'returns the text of HTML', () => {
		expect( getPlainText( '<a>Tom &amp; Jo</a>' ) ).toBe( 'Tom & Jo' );
		expect( getPlainText( 'Tom &amp; Jo' ) ).toBe( 'Tom & Jo' );
	} );

	it( 'is the reverse of escapeText', () => {
		const text = 'a < b & c > d &amp;';
		expect( getPlainText( escapeText( text ) ) ).toBe( text );
	} );
} );
