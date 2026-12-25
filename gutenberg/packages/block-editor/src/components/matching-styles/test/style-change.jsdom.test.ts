import { describe, expect, it } from 'vitest';
import {
	applyStyleChange,
	getStyleChange,
	isSharedWithSiblings,
} from '../style-change';
import type { Attributes } from '../style-change';

/**
 * Changes one block, and gives the change to another one.
 *
 * @param before Attributes of the block before the change.
 * @param after  Attributes of the block after the change.
 * @param other  Attributes of the other block.
 * @return The attributes that the other block gets.
 */
const give = ( before: Attributes, after: Attributes, other: Attributes ) =>
	applyStyleChange( other, getStyleChange( before, after ) );

describe( 'style change', () => {
	it( 'only has what changed', () => {
		expect(
			give(
				{ textColor: 'red', fontSize: 'large' },
				{ textColor: 'red', fontSize: 'small' },
				{ textColor: 'blue', fontSize: 'large' }
			)
		).toEqual( { fontSize: 'small' } );
	} );

	it( 'never has text, links, images, or anchors', () => {
		expect(
			getStyleChange(
				{ content: 'A', url: '/a', anchor: 'a', id: 1 },
				{
					content: 'B',
					url: '/b',
					anchor: 'b',
					id: 2,
					metadata: { name: 'B' },
					style: {
						background: { backgroundImage: { url: '/b.png' } },
					},
				}
			)
		).toEqual( [] );
	} );

	it( 'keeps the other styles of the other block', () => {
		expect(
			give(
				{ style: { spacing: { padding: { top: '1px' } } } },
				{ style: { spacing: { padding: { top: '2px' } } } },
				{
					style: {
						spacing: { padding: { top: '1px', left: '9px' } },
						border: { radius: '4px' },
					},
				}
			)
		).toEqual( {
			style: {
				spacing: { padding: { top: '2px', left: '9px' } },
				border: { radius: '4px' },
			},
		} );
	} );

	it( 'leaves a block alone that had another value on purpose', () => {
		const dark = { textColor: 'base', fontSize: 'large' };
		expect(
			give( { fontSize: 'large' }, { textColor: 'contrast' }, dark )
		).toEqual( { fontSize: undefined } );
		expect(
			give( {}, { backgroundColor: 'red' }, { gradient: 'sunset' } )
		).toBeUndefined();
		expect(
			give(
				{},
				{ backgroundColor: 'red' },
				{ style: { color: { background: '#00f' } } }
			)
		).toBeUndefined();
	} );

	it( 'keeps colors away from a block on another color', () => {
		const change = getStyleChange(
			{},
			{ textColor: 'contrast', fontSize: 'large' }
		);
		expect(
			applyStyleChange( {}, change, { isOnSameColor: false } )
		).toEqual( { fontSize: 'large' } );
		expect( applyStyleChange( {}, change ) ).toEqual( {
			textColor: 'contrast',
			fontSize: 'large',
		} );
	} );

	it( 'moves a value between a preset and a custom one', () => {
		expect(
			give(
				{ backgroundColor: 'red' },
				{ style: { color: { background: '#f00' } } },
				{ backgroundColor: 'red', textColor: 'base' }
			)
		).toEqual( {
			backgroundColor: undefined,
			style: { color: { background: '#f00' } },
		} );
	} );

	it( 'takes a value away', () => {
		expect(
			give( { fontSize: 'large' }, {}, { fontSize: 'large' } )
		).toEqual( { fontSize: undefined } );
	} );

	it( 'has nothing for a block that looks like that already', () => {
		expect(
			give( {}, { fontSize: 'large' }, { fontSize: 'large' } )
		).toBeUndefined();
		expect(
			give(
				{},
				{ className: 'is-style-outline' },
				{ className: 'is-style-outline wide' }
			)
		).toBeUndefined();
	} );

	it( 'replaces the block style, and keeps other classes', () => {
		expect(
			give(
				{ className: 'is-style-fill one' },
				{ className: 'one is-style-outline' },
				{ className: 'two is-style-fill' }
			)
		).toEqual( { className: 'two is-style-outline' } );
		// Nobody chose the default style, or somebody did. It is the same.
		const change = getStyleChange(
			{ className: 'is-style-fill' },
			{ className: 'is-style-outline' },
			'fill'
		);
		expect(
			applyStyleChange( {}, change, { defaultStyle: 'fill' } )
		).toEqual( { className: 'is-style-outline' } );
		expect(
			getStyleChange( { className: 'one' }, { className: 'two' } )
		).toEqual( [] );
	} );

	it( 'keeps screen sizes and states apart', () => {
		const before = { style: { color: { text: '#111' } } };
		const after = {
			style: {
				color: { text: '#111' },
				'@mobile': { ':hover': { color: { text: '#f00' } } },
			},
		};
		expect(
			give( before, after, {
				textColor: 'base',
				style: { '@mobile': { color: { text: '#0f0' } } },
			} )
		).toEqual( {
			style: {
				'@mobile': {
					color: { text: '#0f0' },
					':hover': { color: { text: '#f00' } },
				},
			},
		} );
	} );

	it( 'keeps the states of a block apart', () => {
		// The preset stays, because the color is only for the open block.
		expect(
			give(
				{},
				{ style: { '-open': { color: { text: '#f00' } } } },
				{ textColor: 'base' }
			)
		).toEqual( { style: { '-open': { color: { text: '#f00' } } } } );
	} );

	it( 'knows that one value for all sides is another one', () => {
		expect(
			give(
				{ style: { border: { radius: { topRight: '2px' } } } },
				{
					style: {
						border: { radius: { topLeft: '1px', topRight: '2px' } },
					},
				},
				{ style: { border: { radius: '9px' } } }
			)
		).toBeUndefined();
	} );

	it( 'leaves the place in a grid alone', () => {
		expect(
			getStyleChange(
				{ style: { layout: { columnStart: 1 } } },
				{ style: { layout: { columnStart: 2, rowStart: 2 } } }
			)
		).toEqual( [] );
	} );

	it( 'knows what blocks next to each other share', () => {
		expect(
			isSharedWithSiblings(
				getStyleChange( { width: '50%' }, { width: '66%' } )
			)
		).toBe( true );
		expect(
			isSharedWithSiblings( getStyleChange( {}, { fontSize: 'large' } ) )
		).toBe( false );
	} );
} );
