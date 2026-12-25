import { describe, expect, it } from 'vitest';
import { getStateImageCSS } from '../image-in-states';

const settings = { narrow: { max: '480px', container: true } };
const part = {
	focalPoint: { x: 0.2, y: 0.5 },
	image: { id: 1, url: 'https://example.com/a.jpg' },
};

describe( 'getStateImageCSS', () => {
	it( 'has another crop and file for a screen size', () => {
		expect( getStateImageCSS( { '@mobile': part }, '.a', settings ) ).toBe(
			'@media (width <= 480px){.a { object-position: 20% 50% !important; content: url("https://example.com/a.jpg"); }}'
		);
	} );

	it( 'has only another crop for a space', () => {
		expect( getStateImageCSS( { '@narrow': part }, '.a', settings ) ).toBe(
			'@container wp-space (width <= 480px){.a { object-position: 20% 50% !important; }}'
		);
	} );

	it( 'has nothing without them', () => {
		expect( getStateImageCSS( undefined, '.a', settings ) ).toBe( '' );
		expect(
			getStateImageCSS( { '@gone': part, '@mobile': {} }, '.a', settings )
		).toBe( '' );
	} );
} );
