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
	'core/separator': { category: 'design' },
	'test/paragraph': { category: 'text', attributes: text },
	'test/heading': { category: 'text', attributes: text },
	'test/buttons': { category: 'design', supports: { contentRole: true } },
	'test/image': { category: 'media', attributes: media },
	'test/cover': { category: 'media', attributes: media },
	'test/spacer': { category: 'design' },
	'test/group': {
		category: 'design',
		attributes: { layout: { type: 'object' } },
	},
	'test/columns': {
		category: 'design',
		supports: { layout: { default: { type: 'flex' } } },
	},
	'test/column': { category: 'design', parent: [ 'test/columns' ] },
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

	it( 'keeps the last text of a content area', () => {
		const hero = createHero();
		const { select, dispatch } = setup( [ hero.root ] );
		const [ heading, paragraph ] = hero.content.innerBlocks;

		expect( select.canRemoveBlock( heading.clientId ) ).toBe( true );
		dispatch.removeBlock( paragraph.clientId, false );
		expect( select.canRemoveBlock( heading.clientId ) ).toBe( false );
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

	it( 'keeps the last card, and closes it when it has no text', () => {
		const cards = [
			block( 'group', [ block( 'image' ) ] ),
			block( 'group', [ block( 'image' ) ] ),
		];
		const grid = block( 'group', cards, { layout: { type: 'grid' } } );
		const { select, dispatch } = setup( [
			block( 'group', [ grid ], pattern ),
		] );

		dispatch.removeBlock( cards[ 0 ].clientId, false );
		expect( select.getBlockCount( grid.clientId ) ).toBe( 1 );
		expect( select.canRemoveBlock( cards[ 1 ].clientId ) ).toBe( false );
		expect( select.getBlockEditingMode( cards[ 1 ].clientId ) ).toBe(
			'disabled'
		);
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
