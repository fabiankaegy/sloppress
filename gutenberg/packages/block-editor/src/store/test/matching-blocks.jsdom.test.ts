import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import {
	createBlock,
	registerBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { createRegistry } from '@wordpress/data';
import { store as blockEditorStore } from '..';
import { unlock } from '../../lock-unlock';

const BLOCKS: Record< string, Record< string, unknown > > = {
	'core/block': { category: 'reusable' },
	'test/heading': { category: 'text' },
	'test/paragraph': { category: 'text' },
	'test/button': { category: 'design' },
	'test/buttons': {
		category: 'design',
		supports: { layout: { default: { type: 'flex' } } },
	},
	'test/image': { category: 'media' },
	'test/group': { category: 'design', supports: { layout: true } },
	'test/columns': {
		category: 'design',
		supports: { layout: { default: { type: 'flex' } } },
	},
	'test/column': { category: 'design', supports: { layout: true } },
	'test/query': { category: 'theme' },
	'test/post-template': {
		category: 'theme',
		supports: { layout: { default: { type: 'grid' } } },
	},
};

const block = (
	name: string,
	innerBlocks: Block[] = [],
	attributes: Record< string, unknown > = {}
) => createBlock( `test/${ name }`, attributes, innerBlocks );
const GRID = { layout: { type: 'grid' } };
const ROW = { layout: { type: 'flex' } };
const heading = ( attributes = {} ) => block( 'heading', [], attributes );
const paragraph = ( attributes = {} ) => block( 'paragraph', [], attributes );
const button = ( attributes = {} ) => block( 'button', [], attributes );
const card = ( ...blocks: Block[] ) => block( 'group', blocks );
const grid = ( ...cards: Block[] ) => block( 'group', cards, GRID );

function createCard() {
	const parts = {
		heading: heading(),
		paragraph: paragraph(),
		button: button(),
	};
	const buttons = block( 'buttons', [ parts.button ] );
	return {
		...parts,
		root: card( parts.heading, parts.paragraph, buttons ),
	};
}

describe( 'getMatchingBlocks', () => {
	beforeAll( () => {
		for ( const [ name, settings ] of Object.entries( BLOCKS ) ) {
			registerBlockType( name, {
				apiVersion: 3,
				title: name,
				edit: () => null,
				save: () => null,
				...settings,
				attributes: {
					className: { type: 'string' },
					fontSize: { type: 'string' },
					layout: { type: 'object' },
					lock: { type: 'object' },
					metadata: { type: 'object' },
				},
			} as never );
		}
	} );

	afterAll( () => {
		Object.keys( BLOCKS ).forEach( ( name ) =>
			unregisterBlockType( name )
		);
	} );

	function setup( ...blocks: Block[] ) {
		const registry = createRegistry();
		registry.register( blockEditorStore );
		const dispatch = unlock( registry.dispatch( blockEditorStore ) );
		const select = unlock( registry.select( blockEditorStore ) );
		dispatch.resetBlocks( blocks );
		return {
			dispatch,
			getMatches: ( { clientId }: Block, before?: object ): string[] =>
				select.getMatchingBlocks( clientId, before ),
		};
	}
	const getIds = ( ...blocks: Block[] ) =>
		blocks.map( ( { clientId } ) => clientId );

	it( 'finds the same block in the other cards of a grid', () => {
		const [ a, b, c ] = [ createCard(), createCard(), createCard() ];
		const { getMatches } = setup( grid( a.root, b.root, c.root ) );

		expect( getMatches( a.button ) ).toEqual(
			getIds( b.button, c.button )
		);
		expect( getMatches( b.heading ) ).toEqual(
			getIds( a.heading, c.heading )
		);
		expect( getMatches( a.root ) ).toEqual( getIds( b.root, c.root ) );
	} );

	it( 'finds nothing for a single block, or a single card', () => {
		const alone = button();
		const only = createCard();
		const { getMatches } = setup(
			heading(),
			block( 'buttons', [ alone ] ),
			grid( only.root )
		);

		expect( getMatches( alone ) ).toEqual( [] );
		expect( getMatches( only.button ) ).toEqual( [] );
		expect( getMatches( only.root ) ).toEqual( [] );
	} );

	it( 'does not mix up two buttons next to each other', () => {
		const createPair = () => {
			const pair = [ button(), button() ];
			return {
				pair,
				root: card( heading(), block( 'buttons', pair ) ),
			};
		};
		const [ a, b ] = [ createPair(), createPair() ];
		const { getMatches } = setup( grid( a.root, b.root ) );

		expect( getMatches( a.pair[ 0 ] ) ).toEqual( getIds( b.pair[ 0 ] ) );
		expect( getMatches( a.pair[ 1 ] ) ).toEqual( getIds( b.pair[ 1 ] ) );
	} );

	it( 'takes three images in a row as items, and text below each other not', () => {
		const images = [ block( 'image' ), block( 'image' ), block( 'image' ) ];
		const text = [ paragraph(), paragraph(), paragraph() ];
		const { getMatches } = setup( block( 'group', images, ROW ), ...text );

		expect( getMatches( images[ 0 ] ) ).toEqual(
			getIds( images[ 1 ], images[ 2 ] )
		);
		expect( getMatches( text[ 0 ] ) ).toEqual( [] );
	} );

	it( 'goes through nested grids', () => {
		const createOuter = ( count: number ) => {
			const inner = Array.from( { length: count }, createCard );
			return {
				inner,
				root: card(
					heading(),
					grid( ...inner.map( ( { root } ) => root ) )
				),
			};
		};
		const [ a, b ] = [ createOuter( 2 ), createOuter( 3 ) ];
		const { getMatches } = setup( grid( a.root, b.root ) );

		expect( getMatches( a.inner[ 0 ].button ) ).toEqual(
			getIds(
				a.inner[ 1 ].button,
				...b.inner.map( ( inner ) => inner.button )
			)
		);
	} );

	it( 'finds the right block when a card has one more', () => {
		const name = { fontSize: 'large' };
		const price = { fontSize: 'x-large' };
		const badge = paragraph( { fontSize: 'small' } );
		const a = [ paragraph( name ), paragraph( price ) ];
		const b = [ badge, paragraph( name ), paragraph( price ) ];
		const { getMatches } = setup(
			grid( card( heading(), ...a ), card( heading(), ...b ) )
		);

		expect( getMatches( a[ 0 ] ) ).toEqual( getIds( b[ 1 ] ) );
		expect( getMatches( a[ 1 ] ) ).toEqual( getIds( b[ 2 ] ) );
		expect( getMatches( b[ 2 ] ) ).toEqual( getIds( a[ 1 ] ) );
		// Only one of the cards has it.
		expect( getMatches( badge ) ).toEqual( [] );
	} );

	it( 'compares the look from before the change', () => {
		const a = [
			paragraph( { fontSize: 'huge' } ),
			paragraph( { fontSize: 'small' } ),
		];
		const b = [
			paragraph( { fontSize: 'tiny' } ),
			paragraph( { fontSize: 'large' } ),
			paragraph( { fontSize: 'small' } ),
		];
		const { getMatches } = setup(
			grid( card( heading(), ...a ), card( heading(), ...b ) )
		);

		expect( getMatches( a[ 0 ], { fontSize: 'large' } ) ).toEqual(
			getIds( b[ 1 ] )
		);
	} );

	it( 'leaves out a card without the block', () => {
		const [ a, c ] = [ createCard(), createCard() ];
		const { getMatches } = setup(
			grid( a.root, card( heading(), paragraph() ), c.root )
		);

		expect( getMatches( a.button ) ).toEqual( getIds( c.button ) );
	} );

	it( 'finds blocks in another order', () => {
		const a = createCard();
		const other = { heading: heading(), paragraph: paragraph() };
		const { getMatches } = setup(
			grid( a.root, card( other.paragraph, other.heading ) )
		);

		expect( getMatches( a.heading ) ).toEqual( getIds( other.heading ) );
		expect( getMatches( a.paragraph ) ).toEqual(
			getIds( other.paragraph )
		);
	} );

	it( 'does not take two different columns for the same thing', () => {
		const text = heading();
		const { getMatches } = setup(
			block( 'columns', [
				block( 'column', [ block( 'image' ) ] ),
				block( 'column', [ text, paragraph() ] ),
			] )
		);

		expect( getMatches( text ) ).toEqual( [] );
	} );

	it( 'takes rows of columns that follow each other as one grid', () => {
		const createColumns = () => {
			const headings = [ heading(), heading() ];
			return {
				headings,
				root: block(
					'columns',
					headings.map( ( id ) =>
						block( 'column', [ id, paragraph() ] )
					)
				),
			};
		};
		const [ a, b, c ] = [
			createColumns(),
			createColumns(),
			createColumns(),
		];
		const { getMatches } = setup( a.root, b.root, heading(), c.root );

		// The last one is another section of the page.
		expect( getMatches( a.headings[ 0 ] ) ).toEqual(
			getIds( a.headings[ 1 ], ...b.headings )
		);
		expect( getMatches( c.headings[ 0 ] ) ).toEqual(
			getIds( c.headings[ 1 ] )
		);
	} );

	it( 'finds the rows of a schedule', () => {
		const createRow = () => {
			const time = paragraph();
			return {
				time,
				root: block( 'group', [ time, paragraph() ], ROW ),
			};
		};
		const rows = [ createRow(), createRow(), createRow() ];
		const { getMatches } = setup(
			heading(),
			...rows.map( ( { root } ) => root )
		);

		expect( getMatches( rows[ 0 ].time ) ).toEqual(
			getIds( rows[ 1 ].time, rows[ 2 ].time )
		);
	} );

	it( 'finds nothing in the one template of a Query Loop', () => {
		const title = heading();
		const { getMatches } = setup(
			block( 'query', [
				block( 'post-template', [ title, paragraph() ] ),
			] )
		);

		expect( getMatches( title ) ).toEqual( [] );
	} );

	it( 'leaves out blocks that nobody may style', () => {
		const [ a, b, c, d ] = [
			createCard(),
			createCard(),
			createCard(),
			createCard(),
		];
		const { dispatch, getMatches } = setup(
			grid( a.root, b.root, c.root, d.root )
		);
		dispatch.updateBlockAttributes( b.button.clientId, {
			lock: { edit: true },
		} );
		dispatch.setBlockEditingMode( c.button.clientId, 'contentOnly' );

		expect( getMatches( a.button ) ).toEqual( getIds( d.button ) );
	} );

	it( 'does not go into or out of a synced pattern', () => {
		const inside = createCard();
		const other = createCard();
		const synced = createBlock( 'core/block', { ref: 1 } );
		const outside = [ createCard(), createCard() ];
		const { dispatch, getMatches } = setup(
			grid( synced, ...outside.map( ( { root } ) => root ) )
		);
		dispatch.setHasControlledInnerBlocks( synced.clientId, true );
		dispatch.replaceInnerBlocks( synced.clientId, [
			grid( inside.root, other.root ),
		] );

		expect( getMatches( outside[ 0 ].button ) ).toEqual(
			getIds( outside[ 1 ].button )
		);
		expect( getMatches( inside.button ) ).not.toContain(
			outside[ 0 ].button.clientId
		);
	} );
} );
