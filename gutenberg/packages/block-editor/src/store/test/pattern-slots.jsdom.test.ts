import { afterAll, beforeAll, beforeEach, describe, expect, it } from 'vitest';
import {
	createBlock,
	getBlockTypes,
	registerBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { createRegistry } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';
import { storeConfig } from '..';
import { STORE_NAME } from '../constants';
import * as privateActions from '../private-actions';
import * as privateSelectors from '../private-selectors';
import { unlock } from '../../lock-unlock';

type Registry = ReturnType< typeof createRegistry >;

const BINDINGS = { __default: { source: 'core/pattern-overrides' } };

const slot = ( accepts: unknown, innerBlocks: Block[] = [] ) =>
	createBlock(
		'core/group',
		{ metadata: { name: 'Slot', slot: accepts } },
		innerBlocks
	);

describe( 'pattern slots', () => {
	let registry: Registry;

	const select = () => registry.select( STORE_NAME ) as any;
	const mode = ( { clientId }: Block ) =>
		select().getBlockEditingMode( clientId );

	// Adds instances to the editor, with the blocks that their patterns have.
	const load = ( instances: Array< [ Block, Block[] ] > ) => {
		const {
			insertBlock,
			replaceInnerBlocks,
			setHasControlledInnerBlocks,
			updateBlockListSettings,
		} = registry.dispatch( STORE_NAME ) as any;
		insertBlock( instances[ 0 ][ 0 ] );
		for ( const [ { clientId }, innerBlocks ] of instances ) {
			setHasControlledInnerBlocks( clientId, true );
			replaceInnerBlocks( clientId, innerBlocks );
		}
		for ( const clientId of select().getClientIdsWithDescendants() ) {
			updateBlockListSettings( clientId, {} );
		}
	};

	beforeAll( () => {
		for ( const name of [ 'block', 'group', 'paragraph', 'quote' ] ) {
			registerBlockType( `core/${ name }`, {
				apiVersion: 3,
				title: name,
				category: 'text',
				attributes: {
					metadata: { type: 'object' },
					ref: { type: [ 'number', 'string' ] },
				},
				save: () => null,
			} as any );
		}
	} );

	afterAll( () => {
		getBlockTypes().forEach( ( { name } ) => unregisterBlockType( name ) );
	} );

	beforeEach( () => {
		registry = createRegistry();
		registry.register( noticesStore );
		const store = registry.registerStore( STORE_NAME, storeConfig as any );
		unlock( store ).registerPrivateSelectors( privateSelectors );
		unlock( store ).registerPrivateActions( privateActions );
	} );

	it( 'edits blocks in a slot as if they were outside of the pattern', () => {
		const paragraph = createBlock( 'core/paragraph' );
		const area = slot( { type: 'free' }, [ paragraph ] );
		const fixed = createBlock( 'core/paragraph' );
		const instance = createBlock( 'core/block' );
		load( [ [ instance, [ fixed, area ] ] ] );

		expect( mode( fixed ) ).toBe( 'disabled' );
		expect( mode( area ) ).toBe( 'contentOnly' );
		// People who write get the content of a block, and not its design.
		expect( mode( paragraph ) ).toBe( 'contentOnly' );

		const { canInsertBlockType, canMoveBlock, canRemoveBlock } = select();
		expect( canInsertBlockType( 'core/quote', area.clientId ) ).toBe(
			true
		);
		expect( canInsertBlockType( 'core/quote', instance.clientId ) ).toBe(
			false
		);
		expect( canMoveBlock( paragraph.clientId ) ).toBe( true );
		expect( canRemoveBlock( paragraph.clientId ) ).toBe( true );
		expect( canMoveBlock( area.clientId ) ).toBe( false );
		expect( canRemoveBlock( area.clientId ) ).toBe( false );
		expect( canRemoveBlock( fixed.clientId ) ).toBe( false );
	} );

	it( 'opens the design of blocks in a slot in Design mode, or if the pattern allows it', () => {
		const text = createBlock( 'core/paragraph' );
		const group = createBlock( 'core/group', {}, [ text ] );
		const closed = slot( { type: 'free' }, [ group ] );
		const quote = createBlock( 'core/quote' );
		const open = slot( { type: 'free', name: 'Open', design: true }, [
			quote,
		] );
		load( [ [ createBlock( 'core/block' ), [ closed, open ] ] ] );
		const { updateSettings } = registry.dispatch( STORE_NAME ) as any;

		const { hasEditableSections } = unlock( select() );
		expect( hasEditableSections() ).toBe( true );
		expect( [ group, text, quote ].map( mode ) ).toEqual( [
			'contentOnly',
			'contentOnly',
			'default',
		] );
		updateSettings( { disableContentOnlyForUnsyncedPatterns: true } );
		expect( [ group, text, quote ].map( mode ) ).toEqual( [
			'default',
			'default',
			'default',
		] );
	} );

	it( 'has no modes for a slot with nothing but patterns', () => {
		const card = createBlock( 'core/block' );
		load( [
			[
				createBlock( 'core/block' ),
				[ slot( { type: 'free' }, [ card ] ) ],
			],
			[ card, [ createBlock( 'core/paragraph' ) ] ],
		] );

		expect( unlock( select() ).hasEditableSections() ).toBe( false );
	} );

	it( 'edits the overrides of a pattern in a slot', () => {
		const title = createBlock( 'core/paragraph', {
			metadata: { name: 'Title', bindings: BINDINGS },
		} );
		const fixed = createBlock( 'core/paragraph' );
		const card = createBlock( 'core/block' );
		load( [
			[
				createBlock( 'core/block' ),
				[ slot( { type: 'free' }, [ card ] ) ],
			],
			[ card, [ title, fixed ] ],
		] );

		expect( mode( card ) ).toBe( 'default' );
		expect( mode( title ) ).toBe( 'contentOnly' );
		expect( mode( fixed ) ).toBe( 'disabled' );
	} );

	it( 'keeps the slots of a pattern closed that is a fixed part of another pattern', () => {
		const paragraph = createBlock( 'core/paragraph' );
		const area = slot( { type: 'free' }, [ paragraph ] );
		const card = createBlock( 'core/block' );
		load( [
			[ createBlock( 'core/block' ), [ card ] ],
			[ card, [ area ] ],
		] );

		expect( mode( card ) ).toBe( 'disabled' );
		expect( mode( area ) ).toBe( 'disabled' );
		expect( mode( paragraph ) ).toBe( 'disabled' );
		expect(
			select().canInsertBlockType( 'core/quote', area.clientId )
		).toBe( false );
	} );

	it( 'does not treat the container as a slot while the pattern is edited', () => {
		const area = slot( {
			type: 'free',
			allowedBlocks: [ 'core/quote' ],
		} );
		( registry.dispatch( STORE_NAME ) as any ).insertBlock( area );
		( registry.dispatch( STORE_NAME ) as any ).updateBlockListSettings(
			area.clientId,
			{}
		);

		expect( mode( area ) ).toBe( 'default' );
		expect(
			select().canInsertBlockType( 'core/paragraph', area.clientId )
		).toBe( true );
	} );

	it.each( [
		[ {}, true, true ],
		[ { allowedBlocks: [ 'core/quote' ] }, true, false ],
		[ { allowedPatterns: [ 'theme/card' ] }, false, true ],
		[
			{
				allowedBlocks: [ 'core/quote' ],
				allowedPatterns: [ 'theme/card' ],
			},
			true,
			true,
		],
	] )( 'accepts what %j lists', ( accepts, quote, pattern ) => {
		const area = slot( { type: 'free', ...accepts } );
		load( [ [ createBlock( 'core/block' ), [ area ] ] ] );

		const { canInsertBlockType } = select();
		expect( canInsertBlockType( 'core/quote', area.clientId ) ).toBe(
			quote
		);
		expect( canInsertBlockType( 'core/block', area.clientId ) ).toBe(
			pattern
		);
	} );

	it.each( [ true, 'Slot', {}, { optional: true }, { type: 'extend' } ] )(
		'keeps a container closed that is defined as %j',
		( accepts ) => {
			const area = slot( accepts );
			load( [ [ createBlock( 'core/block' ), [ area ] ] ] );
			expect( mode( area ) ).toBe( 'disabled' );
		}
	);

	describe( 'limits', () => {
		const items = ( count: number ) =>
			Array.from( { length: count }, () => createBlock( 'core/quote' ) );
		const loadItems = ( count: number, limits: object ) => {
			const area = slot( { type: 'repeat', ...limits }, items( count ) );
			const outside = createBlock( 'core/quote' );
			load( [ [ createBlock( 'core/block' ), [ area ] ] ] );
			( registry.dispatch( STORE_NAME ) as any ).insertBlock( outside );
			const { insertBlocks, ...actions } = registry.dispatch(
				STORE_NAME
			) as any;
			return {
				...actions,
				area: area.clientId,
				outside: outside.clientId,
				insert: ( blocks: Block[] ) =>
					insertBlocks( blocks, undefined, area.clientId ),
				ids: () => select().getBlockOrder( area.clientId ) as string[],
			};
		};

		it( 'keeps one item by default, and has no maximum', () => {
			const { ids, removeBlocks, insert } = loadItems( 2, {} );
			removeBlocks( ids() );
			expect( ids() ).toHaveLength( 2 );
			removeBlocks( ids()[ 0 ] );
			removeBlocks( ids()[ 0 ] );
			expect( ids() ).toHaveLength( 1 );
			insert( items( 20 ) );
			expect( ids() ).toHaveLength( 21 );
		} );

		it( 'can be empty with a minimum of 0', () => {
			const { ids, removeBlocks } = loadItems( 1, { min: 0 } );
			removeBlocks( ids() );
			expect( ids() ).toHaveLength( 0 );
		} );

		it( 'can be empty if it is optional, but not between that and the minimum', () => {
			const { ids, removeBlocks } = loadItems( 2, {
				min: 2,
				optional: true,
			} );
			removeBlocks( ids()[ 0 ] );
			expect( ids() ).toHaveLength( 2 );
			expect(
				registry.select( noticesStore ).getNotices()
			).toMatchObject( [
				{ content: '“Slot” needs at least 2 items, or none.' },
			] );
			removeBlocks( ids() );
			expect( ids() ).toHaveLength( 0 );
		} );

		it( 'adds all blocks or none', () => {
			const { ids, insert, duplicateBlocks, area } = loadItems( 2, {
				max: 3,
			} );
			insert( items( 2 ) );
			duplicateBlocks( ids() );
			expect( ids() ).toHaveLength( 2 );
			duplicateBlocks( [ ids()[ 0 ] ] );
			expect( ids() ).toHaveLength( 3 );
			expect( select().canInsertBlockType( 'core/quote', area ) ).toBe(
				false
			);
			insert( items( 1 ) );
			expect( ids() ).toHaveLength( 3 );
		} );

		it( 'moves blocks within a full slot, but not in or out', () => {
			const { ids, area, outside, moveBlocksToPosition } = loadItems( 2, {
				min: 2,
				max: 2,
			} );
			const [ first, second ] = ids();
			moveBlocksToPosition( [ first ], area, area, 1 );
			expect( ids() ).toEqual( [ second, first ] );
			moveBlocksToPosition( [ first ], area, '', 0 );
			moveBlocksToPosition( [ outside ], '', area, 0 );
			expect( ids() ).toEqual( [ second, first ] );
			expect( select().canInsertBlocks( [ first ], area ) ).toBe( true );
			expect( select().canInsertBlocks( [ outside ], area ) ).toBe(
				false
			);
		} );

		it( 'replaces blocks in a full slot, if their number stays in the limits', () => {
			const { ids, replaceBlocks } = loadItems( 2, {
				min: 2,
				max: 2,
				allowedBlocks: [ 'core/quote' ],
			} );
			const [ first, second ] = ids();
			const [ replacement ] = items( 1 );
			replaceBlocks( [ first ], [ replacement ] );
			expect( ids() ).toEqual( [ replacement.clientId, second ] );
			replaceBlocks( [ second ], items( 2 ) );
			replaceBlocks( ids(), items( 1 ) );
			replaceBlocks( [ second ], [ createBlock( 'core/paragraph' ) ] );
			expect( ids() ).toEqual( [ replacement.clientId, second ] );
		} );

		it( 'says why nothing happens at a limit', () => {
			const messages = () =>
				registry
					.select( noticesStore )
					.getNotices()
					.map( ( { content }: { content: string } ) => content );
			const { ids, area, outside, ...actions } = loadItems( 2, {
				min: 2,
				max: 2,
			} );
			const most = '“Slot” can have 2 items at most.';
			const least = '“Slot” needs at least 2 items.';
			const [ first ] = ids();

			actions.moveBlocksToPosition( [ first ], area, area, 1 );
			expect( messages() ).toEqual( [] );

			for ( const [ change, message ] of [
				[ () => actions.insert( items( 1 ) ), most ],
				[ () => actions.removeBlocks( first ), least ],
				[ () => actions.duplicateBlocks( [ first ] ), most ],
				[ () => actions.replaceBlocks( ids(), items( 1 ) ), least ],
				[ () => actions.replaceBlocks( first, items( 2 ) ), most ],
				[
					() =>
						actions.moveBlocksToPosition( [ first ], area, '', 0 ),
					least,
				],
				[
					() =>
						actions.moveBlocksToPosition(
							[ outside ],
							'',
							area,
							0
						),
					most,
				],
			] as Array< [ () => void, string ] > ) {
				change();
				// One at a time, so that they do not pile up.
				expect( messages() ).toEqual( [ message ] );
			}
			expect( ids() ).toHaveLength( 2 );
		} );

		it( 'says which block a slot does not accept, and adds none', () => {
			const { ids, insert, area, outside, ...actions } = loadItems( 1, {
				allowedBlocks: [ 'core/quote' ],
				allowedPatterns: [ 'theme/card', 'core/block/7' ],
			} );
			const paragraph = createBlock( 'core/paragraph' );
			const pattern = ( ref: string | number ) =>
				createBlock( 'core/block', { ref } );
			const message = () =>
				registry.select( noticesStore ).getNotices()[ 0 ]?.content;

			insert( [ ...items( 1 ), paragraph ] );
			expect( message() ).toBe(
				'“Slot” does not accept the block “paragraph”.'
			);
			insert( [ pattern( 'theme/hero' ) ] );
			expect( message() ).toBe( '“Slot” does not accept this pattern.' );
			actions.replaceBlocks( ids(), [ paragraph ] );
			expect( message() ).toBe(
				'“Slot” does not accept the block “paragraph”.'
			);
			expect( ids() ).toHaveLength( 1 );

			insert( [ pattern( 'theme/card' ), pattern( 7 ) ] );
			expect( ids() ).toHaveLength( 3 );
			expect( select().canInsertBlocks( [ outside ], area ) ).toBe(
				true
			);
		} );

		it( 'can transform an item when the slot is full', () => {
			const { ids, area } = loadItems( 1, { max: 1 } );
			registerBlockType( 'core/list', {
				apiVersion: 3,
				title: 'list',
				category: 'text',
				attributes: {},
				transforms: {
					from: [
						{
							type: 'block',
							blocks: [ 'core/quote' ],
							transform: () => createBlock( 'core/list' ),
						},
					],
				},
				save: () => null,
			} as any );
			expect(
				select()
					.getBlockTransformItems(
						select().getBlocksByClientId( ids() ),
						area
					)
					.map( ( { name }: { name: string } ) => name )
			).toContain( 'core/list' );
			unregisterBlockType( 'core/list' );
		} );

		it( 'lets an instance get back into limits that changed', () => {
			const over = loadItems( 4, { max: 2 } );
			over.removeBlocks( over.ids()[ 0 ] );
			expect( over.ids() ).toHaveLength( 3 );
			over.insert( items( 1 ) );
			expect( over.ids() ).toHaveLength( 3 );
		} );

		it( 'lets an instance with too few items get more', () => {
			const under = loadItems( 1, { min: 3 } );
			under.insert( items( 1 ) );
			expect( under.ids() ).toHaveLength( 2 );
			under.removeBlocks( under.ids()[ 0 ] );
			expect( under.ids() ).toHaveLength( 2 );
		} );

		it.each( [ 'insertBeforeBlock', 'insertAfterBlock' ] )(
			'copies the whole item with %s',
			( action ) => {
				const { ids, area, updateBlockListSettings, ...actions } =
					loadItems( 1, {} );
				const child = createBlock( 'core/paragraph' );
				updateBlockListSettings( area, {
					defaultBlock: {
						name: 'core/quote',
						attributes: {},
						innerBlocks: [ child ],
					},
				} );
				const [ existing ] = ids();
				actions[ action ]( existing );
				const added = ids().find( ( id: string ) => id !== existing );
				const [ copy ] = select().getBlocks( added );
				expect( copy.name ).toBe( 'core/paragraph' );
				expect( copy.clientId ).not.toBe( child.clientId );
			}
		);
	} );
} );
