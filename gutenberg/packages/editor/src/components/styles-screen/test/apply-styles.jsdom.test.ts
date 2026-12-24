import { beforeEach, describe, expect, it } from 'vitest';
import { applyStyles } from '../apply-styles';

const createPage = ( head: string ) =>
	new DOMParser().parseFromString(
		`<head>${ head }</head><body></body>`,
		'text/html'
	);

const CONFIG = {
	settings: {
		useRootPaddingAwareAlignments: true,
		typography: {
			fontFamilies: {
				custom: [
					{
						name: 'Lora',
						slug: 'lora',
						fontFamily: 'Lora, serif',
						fontFace: [
							{
								fontFamily: 'Lora',
								fontWeight: '700',
								src: 'https://example.org/lora.woff2',
							},
						],
					},
				],
			},
		},
	},
	styles: { color: { background: '#123456' }, css: 'a { color: red; }' },
} as Parameters< typeof applyStyles >[ 1 ];

describe( 'applyStyles()', () => {
	let doc: Document;

	beforeEach( () => {
		doc = createPage(
			'<style id="global-styles-inline-css">body{color:blue}</style><style id="block-style-variation-styles-inline-css">.a{}</style>'
		);
	} );

	it( 'replaces the styles from PHP', () => {
		applyStyles( doc, CONFIG );
		const { textContent } = doc.getElementById(
			'global-styles-inline-css'
		)!;

		expect( textContent ).toContain( 'background-color: #123456' );
		expect( textContent ).toContain( 'a { color: red; }' );
		expect( textContent ).toContain( '.wp-site-blocks{padding-top' );
		expect( textContent ).not.toContain( 'color:blue' );
		expect(
			doc.getElementById( 'block-style-variation-styles-inline-css' )
		).toBeNull();
	} );

	it( 'adds the fonts of the font library once', () => {
		applyStyles( doc, CONFIG );
		applyStyles( doc, CONFIG );
		const fonts = doc.querySelectorAll( '#wp-styles-screen-fonts' );

		expect( fonts ).toHaveLength( 1 );
		const { textContent } = fonts[ 0 ];
		expect( textContent ).toBe(
			'@font-face{font-family:Lora;font-style:normal;font-weight:700;font-display:fallback;src:url("https://example.org/lora.woff2")}'
		);
	} );

	it( 'leaves a page alone that is not a preview', () => {
		const other = createPage( '<style id="other">body{}</style>' );
		applyStyles( other, CONFIG );
		expect( other.querySelectorAll( 'style' ) ).toHaveLength( 1 );
	} );
} );
