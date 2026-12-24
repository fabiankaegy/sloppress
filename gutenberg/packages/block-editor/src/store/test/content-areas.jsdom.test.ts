import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import {
	createBlock,
	registerBlockType,
	unregisterBlockType,
	setDefaultBlockName,
	getDefaultBlockName,
} from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { createRegistry } from '@wordpress/data';
import { store as blockEditorStore } from '..';
import { unlock } from '../../lock-unlock';

const text = { content: { type: 'string', role: 'content' } };
const media = { url: { type: 'string', role: 'content' } };

const BLOCKS: Record< string, Record< string, unknown > > = {
	'core/block': { category: 'reusable' },
	'core/separator': { category: 'design' },
	'test/paragraph': { category: 'text', attributes: text },
	'test/heading': { category: 'text', attributes: text },
	'test/buttons': { category: 'design', supports: { contentRole: true } },
	'test/image': { category: 'media', attributes: media },
	'test/cover': { category: 'media', attributes: media },
	'test/spacer': { category: 'design' },
	'test/group': {
		category: 'design',
		supports: { layout: true },
		attributes: { layout: { type: 'object' } },
	},
	'test/columns': {
		category: 'design',
		supports: { layout: { default: { type: 'flex' } } },
		allowedBlocks: [ 'test/column' ],
	},
	'test/column': {
		category: 'design',
		parent: [ 'test/columns' ],
		supports: { layout: true },
	},
};

const pattern = { metadata: { patternName: 'theme/hero' } };
const block = (
	name: string,
	innerBlocks: Block[] = [],
	attributes: Record< string, unknown > = {}
) => createBlock( `test/${ name }`, attributes, innerBlocks );

describe( 'content areas of patterns', () => {
	let previousDefaultBlockName: string | null | undefined;

	beforeAll( () => {
		previousDefaultBlockName = getDefaultBlockName();
		for ( const [ name, settings ] of Object.entries( BLOCKS ) ) {
			registerBlockType( name, {
				apiVersion: 3,
				title: name,
				edit: () => null,
				save: () => null,
				...settings,
				attributes: {
					metadata: { type: 'object' },
					...( settings.attributes as object ),
				},
			} as never );
		}
		setDefaultBlockName( 'test/paragraph' );
	} );

	afterAll( () => {
		setDefaultBlockName( previousDefaultBlockName! );
		Object.keys( BLOCKS ).forEach( ( name ) =>
			unregisterBlockType( name )
		);
	} );

	// Nothing is rendered, so this registers the inner blocks instead.
	function setup(
		blocks: Block[],
		{ lock, settings }: { lock?: Block; settings?: object } = {}
	) {
		const registry = createRegistry();
		registry.register( blockEditorStore );
		const dispatch = unlock( registry.dispatch( blockEditorStore ) );
		const select = unlock( registry.select( blockEditorStore ) );
		if ( settings ) {
			dispatch.updateSettings( settings );
		}
		dispatch.resetBlocks( blocks );
		const visit = ( { clientId, innerBlocks }: Block ) => {
			dispatch.updateBlockListSettings( clientId, {
				templateLock:
					clientId === lock?.clientId ? 'contentOnly' : undefined,
			} );
			innerBlocks.forEach( visit );
		};
		blocks.forEach( visit );
		return { dispatch, select };
	}

	// The hero from the feedback: a decorative cover next to the text.
	function createHero() {
		const heading = block( 'heading' );
		const paragraph = block( 'paragraph' );
		const cover = block( 'cover', [ block( 'spacer' ) ] );
		const media_ = block( 'column', [ cover ] );
		const content = block( 'column', [ heading, paragraph ] );
		const columns = block( 'columns', [ media_, content ] );
		const root = block( 'group', [ columns ], pattern );
		return { root, columns, media: media_, content, cover, heading };
	}

	function createCards( count = 3 ) {
		const cards = Array.from( { length: count }, () =>
			block( 'group', [ block( 'image' ), block( 'heading' ) ] )
		);
		const grid = block( 'group', cards, { layout: { type: 'grid' } } );
		const root = block( 'group', [ block( 'heading' ), grid ], pattern );
		return { root, grid, cards };
	}

	it( 'accepts any content next to text, but not next to decoration', () => {
		const hero = createHero();
		const { select } = setup( [ hero.root ] );
		const canInsert = ( name: string, { clientId }: Block ) =>
			select.canInsertBlockType( `test/${ name }`, clientId );

		expect( canInsert( 'buttons', hero.content ) ).toBe( true );
		expect( canInsert( 'image', hero.content ) ).toBe( true );
		expect( canInsert( 'spacer', hero.content ) ).toBe( false );
		expect( canInsert( 'group', hero.content ) ).toBe( false );

		expect( canInsert( 'buttons', hero.cover ) ).toBe( false );
		expect( canInsert( 'buttons', hero.media ) ).toBe( false );
		expect( canInsert( 'buttons', hero.root ) ).toBe( false );
	} );

	it( 'accepts content in an empty cover', () => {
		const cover = block( 'cover' );
		const { select } = setup( [ block( 'group', [ cover ], pattern ) ] );
		expect(
			select.canInsertBlockType( 'test/buttons', cover.clientId )
		).toBe( true );
	} );

	it( 'accepts a separator in a content area, but not in a locked one', () => {
		const createText = () => [
			createBlock( 'core/separator' ),
			block( 'heading' ),
		];
		const open = block( 'group', createText(), pattern );
		const locked = block( 'group', createText() );
		const { select } = setup( [ open, locked ], { lock: locked } );
		const [ divider ] = open.innerBlocks;
		const [ lockedDivider ] = locked.innerBlocks;

		expect(
			select.canInsertBlockType( 'core/separator', open.clientId )
		).toBe( true );
		expect( select.getBlockEditingMode( divider.clientId ) ).toBe(
			'contentOnly'
		);
		expect( select.canMoveBlock( divider.clientId ) ).toBe( true );
		expect( select.canRemoveBlock( divider.clientId ) ).toBe( true );

		expect(
			select.canInsertBlockType( 'core/separator', locked.clientId )
		).toBe( false );
		expect( select.getBlockEditingMode( lockedDivider.clientId ) ).toBe(
			'disabled'
		);
	} );

	it( 'only opens the containers that people need', () => {
		const wrapper = block( 'group', [ block( 'group' ) ] );
		const hero = createHero();
		const root = block( 'group', [ hero.columns, wrapper ], pattern );
		const { select } = setup( [ root ] );

		expect( select.getBlockEditingMode( hero.content.clientId ) ).toBe(
			'contentOnly'
		);
		expect( select.getBlockEditingMode( wrapper.clientId ) ).toBe(
			'disabled'
		);
	} );

	it( 'removes all content, and stays open to fill it again', () => {
		const hero = createHero();
		const { select, dispatch } = setup( [ hero.root ] );
		const { clientId } = hero.content;

		expect( select.canRemoveBlock( clientId ) ).toBe( false );
		dispatch.removeBlocks(
			hero.content.innerBlocks.map( ( inner ) => inner.clientId ),
			false
		);
		expect( select.getBlockCount( clientId ) ).toBe( 0 );
		expect( select.canInsertBlockType( 'test/image', clientId ) ).toBe(
			true
		);
		expect( select.canRemoveBlock( clientId ) ).toBe( true );
	} );

	it( 'does not select the layout after a block was removed', () => {
		const hero = createHero();
		const note = block( 'paragraph' );
		const root = block( 'group', [ hero.columns, note ], pattern );
		const { select, dispatch } = setup( [ root ] );
		dispatch.removeBlock( note.clientId );
		expect( select.getSelectedBlockClientId() ).toBe( root.clientId );
	} );

	it( 'removes and moves media that is alone in a column', () => {
		const hero = createHero();
		const { select } = setup( [ hero.root ] );
		expect( select.canRemoveBlock( hero.cover.clientId ) ).toBe( true );
		expect( select.canMoveBlock( hero.cover.clientId ) ).toBe( true );
	} );

	it( 'does not take the columns of a layout for items', () => {
		const hero = createHero();
		const createPlan = () =>
			block( 'column', [
				block( 'columns', [
					block( 'column', [ block( 'heading' ) ] ),
					block( 'column', [ block( 'heading' ) ] ),
				] ),
				block( 'paragraph' ),
			] );
		const plan = createPlan();
		const plans = block( 'columns', [ plan, createPlan() ] );
		const { select } = setup( [
			hero.root,
			block( 'group', [ plans ], pattern ),
		] );

		expect( select.isContentItem( hero.content.clientId ) ).toBe( false );
		expect( select.isContentItem( plan.clientId ) ).toBe( true );
		const [ name ] = plan.innerBlocks[ 0 ].innerBlocks;
		expect( select.isContentItem( name.clientId ) ).toBe( false );
	} );

	it( 'finds the cards of a grid that also has a heading in it', () => {
		const { grid, cards } = createCards();
		const title = block( 'group', [ block( 'paragraph' ) ] );
		const root = block(
			'group',
			[
				block( 'group', [ title, ...cards ], {
					layout: ( grid.attributes as { layout: object } ).layout,
				} ),
			],
			pattern
		);
		const { select } = setup( [ root ] );
		expect( select.isContentItem( title.clientId ) ).toBe( false );
		expect( select.isContentItem( cards[ 0 ].clientId ) ).toBe( true );
	} );

	it( 'finds rows that repeat below each other', () => {
		const createRow = () =>
			block( 'columns', [
				block( 'column', [ block( 'image' ) ] ),
				block( 'column', [ block( 'heading' ), block( 'paragraph' ) ] ),
			] );
		const rows = [ createRow(), createRow() ];
		const intro = block( 'group', [ block( 'heading' ) ] );
		const root = block( 'group', [ intro, ...rows ], pattern );
		const { select, dispatch } = setup( [ root ] );
		const [ first ] = rows;

		expect( select.canMoveBlock( first.clientId ) ).toBe( true );
		expect( select.canMoveBlock( intro.clientId ) ).toBe( false );
		expect( select.isContentItem( first.innerBlocks[ 0 ].clientId ) ).toBe(
			false
		);

		// More content does not make it something else.
		dispatch.insertBlock(
			block( 'buttons' ),
			undefined,
			first.innerBlocks[ 1 ].clientId,
			false
		);
		expect( select.canMoveBlock( first.clientId ) ).toBe( true );
	} );

	it( 'lets people arrange, copy, and remove cards', () => {
		const { root, grid, cards } = createCards();
		const { select, dispatch } = setup( [ root ] );
		const [ first ] = cards;

		expect( select.getBlockEditingMode( first.clientId ) ).toBe(
			'contentOnly'
		);
		expect( select.canMoveBlock( first.clientId ) ).toBe( true );
		expect( select.canRemoveBlock( first.clientId ) ).toBe( true );
		expect( select.canMoveBlock( grid.clientId ) ).toBe( false );
		expect( select.canRemoveBlock( grid.clientId ) ).toBe( false );

		dispatch.duplicateBlocks( [ first.clientId ] );
		expect( select.getBlockCount( grid.clientId ) ).toBe( 4 );
		const copy = select.getBlockOrder( grid.clientId )[ 1 ];
		expect( select.getBlockEditingMode( copy ) ).toBe( 'contentOnly' );

		dispatch.moveBlocksDown( [ first.clientId ], grid.clientId );
		expect( select.getBlockIndex( first.clientId ) ).toBe( 1 );
	} );

	it( 'does not offer empty cards in the inserter', () => {
		const { root, grid } = createCards();
		const { select } = setup( [ root ] );
		const names = select
			.getInserterItems( grid.clientId )
			.map( ( { name }: { name: string } ) => name );
		expect( names ).not.toContain( 'test/group' );
	} );

	it( 'can still add cards when only one is left', () => {
		const { root, grid, cards } = createCards( 2 );
		const { select, dispatch } = setup( [ root ] );

		dispatch.removeBlock( cards[ 0 ].clientId, false );
		dispatch.duplicateBlocks( [ cards[ 1 ].clientId ] );
		expect( select.getBlockCount( grid.clientId ) ).toBe( 2 );
	} );

	it( 'moves content from one pattern to another', () => {
		const from = createHero();
		const to = createHero();
		const { select, dispatch } = setup( [ from.root, to.root ] );
		const { clientId } = from.heading;

		dispatch.moveBlocksToPosition(
			[ clientId ],
			from.content.clientId,
			to.content.clientId,
			0
		);
		expect( select.getBlockRootClientId( clientId ) ).toBe(
			to.content.clientId
		);
	} );

	it( 'opens a pattern in the slot of a synced pattern, but not around it', () => {
		const inSlot = createHero();
		const slot = block( 'group', [ inSlot.root ], {
			metadata: { name: 'Slot', slot: { type: 'free' } },
		} );
		const outside = createHero();
		const { select } = setup( [
			createBlock( 'core/block', {}, [ outside.root, slot ] ),
		] );
		const canInsert = ( { clientId }: Block ) =>
			select.canInsertBlockType( 'test/buttons', clientId );

		expect( canInsert( inSlot.content ) ).toBe( true );
		expect( canInsert( inSlot.media ) ).toBe( false );
		expect( canInsert( outside.content ) ).toBe( false );
		expect( select.canRemoveBlock( inSlot.heading.clientId ) ).toBe( true );
		expect( select.canRemoveBlock( inSlot.columns.clientId ) ).toBe(
			false
		);
		expect( select.canRemoveBlock( inSlot.root.clientId ) ).toBe( true );
	} );

	it( 'leaves an explicit content lock as strict as it was', () => {
		const hero = createHero();
		const { select } = setup( [ hero.root ], { lock: hero.root } );

		expect(
			select.canInsertBlockType( 'test/buttons', hero.content.clientId )
		).toBe( false );
		expect( select.getBlockEditingMode( hero.content.clientId ) ).toBe(
			'disabled'
		);
	} );

	it( 'does not open patterns for people who have to stay in Write mode', () => {
		const hero = createHero();
		const { select, dispatch } = setup( [ hero.root ], {
			settings: { canEditContentOnlySections: false },
		} );
		dispatch.editContentOnlySection( hero.root.clientId );
		expect( select.getEditedContentOnlySection() ).toBeUndefined();
	} );

	it( 'opens everything in Design mode', () => {
		const hero = createHero();
		const { select, dispatch } = setup( [ hero.root ] );
		dispatch.updateSettings( {
			disableContentOnlyForUnsyncedPatterns: true,
		} );
		expect( select.getBlockEditingMode( hero.columns.clientId ) ).toBe(
			'default'
		);
		expect( select.canRemoveBlock( hero.columns.clientId ) ).toBe( true );
		expect( select.hasEditableSections() ).toBe( true );
	} );
} );
