import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import {
	registerBlockType,
	unregisterBlockType,
	type Block,
} from '@wordpress/blocks';
import { getElementExample, getStateExamples } from '../states';

const button = {
	name: 'core/button',
	title: 'Button',
	category: 'design',
	blocks: {
		name: 'core/button',
		attributes: { text: 'Go' },
	} as unknown as Block,
};
const styles = [
	{ name: 'fill', label: 'Fill', isDefault: true },
	{ name: 'outline', label: 'Outline' },
];
const config = {
	styles: {
		elements: { button: { ':hover': { color: { text: 'red' } } } },
		blocks: {
			'core/button': {
				':hover': { color: { background: 'blue' } },
				variations: {
					outline: { ':hover': { color: { background: 'green' } } },
				},
			},
		},
	},
} as Parameters< typeof getStateExamples >[ 1 ];

describe( 'getStateExamples()', () => {
	beforeAll( () => {
		registerBlockType( 'core/button', {
			apiVersion: 3,
			title: 'Button',
			category: 'design',
			attributes: {},
			selectors: { root: '.wp-block-button .wp-block-button__link' },
		} );
	} );
	afterAll( () => {
		unregisterBlockType( 'core/button' );
	} );

	it( 'shows a block with its states and its other styles', () => {
		const examples = getStateExamples( button, config, styles );
		expect( examples.map( ( { title } ) => title ) ).toEqual( [
			'Default',
			'Hover',
			'Focus',
			'Focus-visible',
			'Active',
			'Outline',
		] );
		expect( ( examples[ 5 ].blocks as Block ).attributes.className ).toBe(
			'is-style-outline'
		);
	} );

	it( 'has the styles of the element and the block for a state, only in its example', () => {
		const [ , hover, focus ] = getStateExamples( button, config );
		expect( hover.css ).toContain( 'color: red' );
		expect( hover.css ).toContain( 'background-color: blue' );
		for ( const rule of hover.css!.split( '}' ).slice( 0, -1 ) ) {
			expect( rule ).toContain( '[id="example-core/button:hover"]' );
		}
		expect( focus.css ).toBe( '' );
	} );

	it( 'shows what the keyboard focus looks like, with the styles for any focus', () => {
		const css = getStateExamples( button, {
			styles: {
				elements: {
					button: { ':focus': { outline: { color: 'orange' } } },
				},
			},
		} as typeof config )[ 3 ].css!;
		expect( css ).toMatch( /outline: auto 1px[^]*outline-color: orange/ );
	} );

	it( 'shows the states of a block style', () => {
		const examples = getStateExamples( button, config, styles, 'outline' );
		expect( examples ).toHaveLength( 5 );
		expect( examples[ 1 ].css ).toContain( 'background-color: green' );
		expect( ( examples[ 1 ].blocks as Block ).attributes.className ).toBe(
			'is-style-outline'
		);
	} );

	it( 'leaves a block without states and styles as it is', () => {
		const paragraph = { ...button, name: 'core/paragraph' };
		expect( getStateExamples( paragraph, config ) ).toEqual( [
			paragraph,
		] );
	} );

	it( 'shows the states of the elements that have some', () => {
		expect( getElementExample( 'caption' ) ).toBeUndefined();
		const examples = getStateExamples(
			getElementExample( 'link' )!,
			config
		);
		expect( examples.map( ( { title } ) => title ) ).toEqual( [
			'Default',
			'Visited',
			'Hover',
			'Focus',
			'Focus-visible',
			'Active',
		] );
	} );
} );
