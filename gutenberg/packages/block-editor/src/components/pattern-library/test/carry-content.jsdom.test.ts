import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import {
	createBlock,
	registerBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { carryContent } from '../carry-content';

const BLOCKS = [ 'test/text', 'test/image', 'test/group' ];

const text = ( content: string, attributes = {} ) =>
	createBlock( 'test/text', { content, ...attributes } );
const image = ( url: string ) => createBlock( 'test/image', { url } );
const group = ( ...innerBlocks: Block[] ) =>
	createBlock( 'test/group', {}, innerBlocks );
const named = ( name: string, bindings?: object ) => ( {
	metadata: { name, bindings },
} );
const OVERRIDES = { __default: { source: 'core/pattern-overrides' } };

const getText = ( blocks: Block[] ): unknown[] =>
	blocks.flatMap( ( { attributes, innerBlocks } ) => [
		...[ attributes.content ?? attributes.url ].filter( Boolean ),
		...getText( innerBlocks ),
	] );

describe( 'carryContent', () => {
	beforeAll( () => {
		BLOCKS.forEach( ( name ) =>
			registerBlockType( name, {
				apiVersion: 3,
				title: name,
				attributes: {
					content: { type: 'string', role: 'content' },
					url: { type: 'string', role: 'content' },
					color: { type: 'string' },
					metadata: { type: 'object' },
				},
				save: () => null,
			} )
		);
	} );
	afterAll( () => {
		BLOCKS.forEach( unregisterBlockType );
	} );

	it( 'moves the content, and leaves the design', () => {
		const { blocks, lost } = carryContent(
			[ group( text( 'Mine', { color: 'red' } ), image( 'mine.jpg' ) ) ],
			[],
			[ image( 'new.jpg' ), group( text( 'New', { color: 'blue' } ) ) ]
		);
		expect( getText( blocks ) ).toEqual( [ 'mine.jpg', 'Mine' ] );
		expect( blocks[ 1 ].innerBlocks[ 0 ].attributes.color ).toBe( 'blue' );
		expect( lost ).toEqual( [] );
	} );

	it( 'does not move what the old pattern came with', () => {
		const { blocks, lost } = carryContent(
			[ text( 'Sample 1' ), text( 'Mine' ) ],
			[ text( 'Sample 1' ), text( 'Sample 2' ) ],
			[ text( 'New 1' ), text( 'New 2' ), text( 'New 3' ) ]
		);
		expect( getText( blocks ) ).toEqual( [ 'New 1', 'Mine', 'New 3' ] );
		expect( lost ).toEqual( [] );
	} );

	it( 'prefers the block with the same name', () => {
		const { blocks } = carryContent(
			[ text( 'Mine', named( 'Price' ) ) ],
			[],
			[ text( 'New 1' ), text( 'New 2', named( 'Price' ) ) ]
		);
		expect( getText( blocks ) ).toEqual( [ 'New 1', 'Mine' ] );
	} );

	it( 'finds another place, and returns what has none', () => {
		const { blocks, lost } = carryContent(
			[ text( 'Sample' ), text( 'Mine 1' ), text( 'Mine 2' ) ],
			[ text( 'Sample' ) ],
			[ text( 'New' ) ]
		);
		expect( getText( blocks ) ).toEqual( [ 'Mine 1' ] );
		expect( getText( lost ) ).toEqual( [ 'Mine 2' ] );
	} );

	it( 'only changes what an instance of a synced pattern can change', () => {
		const { overrides, lost } = carryContent(
			[ text( 'Mine 1' ), text( 'Mine 2' ) ],
			[],
			[
				text( 'Fixed', named( 'Label' ) ),
				text( 'Open', named( 'Title', OVERRIDES ) ),
			],
			true
		);
		expect( overrides ).toEqual( {
			Title: expect.objectContaining( { content: 'Mine 1' } ),
		} );
		expect( getText( lost ) ).toEqual( [ 'Mine 2' ] );
	} );

	it( 'does not change the pattern', () => {
		const pattern = [ group( text( 'New' ) ) ];
		carryContent( [ text( 'Mine' ) ], [], pattern );
		expect( getText( pattern ) ).toEqual( [ 'New' ] );
	} );
} );
